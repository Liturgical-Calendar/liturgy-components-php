<?php

namespace LiturgicalCalendar\Components\Http;

use Psr\Http\Message\ResponseInterface;
use Nyholm\Psr7\Response;

/**
 * Legacy HTTP Client using file_get_contents()
 *
 * Fallback implementation for environments where PSR-18 clients are not available.
 * Uses native PHP file_get_contents() with stream contexts.
 * Returns PSR-7 Response objects for consistency.
 *
 * Redirects are followed by this class rather than by PHP (up to MAX_REDIRECTS),
 * so that `X-Api-Key`, `Authorization`, `Proxy-Authorization` and `Cookie` are
 * never sent to an origin other than that of the requested URL.
 */
class FileGetContentsClient implements HttpClientInterface
{
    /**
     * Redirects followed before giving up. Matches PHP's own default for the
     * http stream wrapper (`max_redirects`), which this client used to rely on.
     */
    public const MAX_REDIRECTS = 20;

    /** Redirect statuses this client follows. */
    private const REDIRECT_STATUSES = [301, 302, 303, 307, 308];

    /**
     * Request headers never sent to an origin other than the one of the original
     * request. Lower case; HTTP header names are case-insensitive.
     */
    private const CROSS_ORIGIN_STRIPPED_HEADERS = ['x-api-key', 'authorization', 'proxy-authorization', 'cookie'];

    /**
     * @param int $timeout HTTP request timeout in seconds (default: 30)
     */
    public function __construct(
        private int $timeout = 30
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function get(string $url, array $headers = []): ResponseInterface
    {
        return $this->send('GET', $url, $headers, null, "Failed to fetch URL: {$url}");
    }

    /**
     * {@inheritDoc}
     */
    public function post(string $url, array|string $body, array $headers = []): ResponseInterface
    {
        $bodyContent = is_array($body) ? json_encode($body) : $body;
        if ($bodyContent === false) {
            throw new HttpException('Failed to encode request body as JSON');
        }

        // Auto-add Content-Type for JSON bodies if not specified (case-insensitive check)
        if (is_array($body) && !$this->hasHeader($headers, 'Content-Type')) {
            $headers['Content-Type'] = 'application/json';
        }

        return $this->send('POST', $url, $headers, $bodyContent, "Failed to post to URL: {$url}");
    }

    /**
     * Send a request, following redirects without leaking credentials.
     *
     * PHP's http stream wrapper follows redirects itself and sends custom
     * headers, such as the project key in `X-Api-Key`, to whatever origin the
     * `Location` names. So automatic redirects are off and this loop follows
     * them instead: `Location` is resolved against the current URL, and the
     * headers in CROSS_ORIGIN_STRIPPED_HEADERS are left out of every request to
     * an origin (scheme, host and port) other than that of the original URL.
     *
     * Methods change as PHP changed them: a POST answered by 301, 302 or 303 is
     * repeated as a GET without its body; 307 and 308 keep the method and body.
     *
     * @param string $method HTTP method
     * @param string $url The URL requested by the caller
     * @param array<string,string> $headers Request headers
     * @param string|null $body Request body
     * @param string $failureMessage Message of the HttpException thrown when a request fails
     * @return ResponseInterface The response that ends the redirect chain
     * @throws HttpException
     */
    private function send(string $method, string $url, array $headers, ?string $body, string $failureMessage): ResponseInterface
    {
        $originalOrigin = self::origin($url);
        $currentUrl     = $url;

        for ($redirects = 0;; $redirects++) {
            $requestHeaders = $originalOrigin !== null && self::origin($currentUrl) !== $originalOrigin
                ? self::withoutHeaders($headers, self::CROSS_ORIGIN_STRIPPED_HEADERS)
                : $headers;

            $context = $this->createContext($method, $requestHeaders, $body);

            // Suppress errors; failures are reported as HttpException
            $content = @file_get_contents($currentUrl, false, $context);

            if ($content === false) {
                throw new HttpException($failureMessage);
            }

            // Parse response headers from $http_response_header magic variable
            // This variable is populated by file_get_contents when using stream context
            // @phpstan-ignore-next-line - $http_response_header is a magic variable
            $responseHeaderLines = isset($http_response_header) ? $http_response_header : [];
            $statusCode          = $this->parseStatusCode($responseHeaderLines, $currentUrl);
            $responseHeaders     = $this->parseHeaders($responseHeaderLines);
            $location            = self::headerValue($responseHeaders, 'Location');

            if ($originalOrigin === null || $location === null || !in_array($statusCode, self::REDIRECT_STATUSES, true)) {
                return new Response($statusCode, $responseHeaders, $content);
            }

            if ($redirects >= self::MAX_REDIRECTS) {
                throw new HttpException(sprintf('Too many redirects (more than %d) for URL: %s', self::MAX_REDIRECTS, $url));
            }

            $nextUrl = self::resolveUrl($currentUrl, $location);
            if ($nextUrl === null) {
                throw new HttpException("Refusing to follow a redirect to a non-HTTP(S) location from URL: {$url}");
            }

            if ($statusCode !== 307 && $statusCode !== 308 && $method !== 'GET' && $method !== 'HEAD') {
                $method  = 'GET';
                $body    = null;
                $headers = self::withoutHeaders($headers, ['content-type', 'content-length']);
            }

            $currentUrl = $nextUrl;
        }
    }

    /**
     * The origin of an HTTP(S) URL: scheme, host and port, with default ports made explicit.
     *
     * @param string $url
     * @return string|null The origin, or null for a URL that is not HTTP(S) with a host
     */
    private static function origin(string $url): ?string
    {
        $parts = parse_url($url);
        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            return null;
        }
        $scheme = strtolower($parts['scheme']);
        if ($scheme !== 'http' && $scheme !== 'https') {
            return null;
        }
        $port = $parts['port'] ?? ( $scheme === 'https' ? 443 : 80 );
        return $scheme . '://' . strtolower($parts['host']) . ':' . $port;
    }

    /**
     * Resolve a `Location` value against the URL that answered with it (RFC 3986, section 5.2).
     *
     * @param string $base The current HTTP(S) URL
     * @param string $reference The `Location` header value
     * @return string|null The absolute target, or null when it is not an HTTP(S) URL
     */
    private static function resolveUrl(string $base, string $reference): ?string
    {
        $reference = trim($reference);
        $ref       = parse_url($reference);
        if ($ref === false) {
            return null;
        }
        if (isset($ref['scheme'])) {
            return self::origin($reference) !== null ? $reference : null;
        }

        $baseParts = parse_url($base);
        if ($baseParts === false || !isset($baseParts['scheme'], $baseParts['host'])) {
            return null;
        }
        $scheme = $baseParts['scheme'];

        // Network-path reference: same scheme, new authority
        if (str_starts_with($reference, '//')) {
            return self::origin($scheme . ':' . $reference) !== null ? $scheme . ':' . $reference : null;
        }

        $authority = $baseParts['host'] . ( isset($baseParts['port']) ? ':' . $baseParts['port'] : '' );
        if (isset($baseParts['user'])) {
            $authority = $baseParts['user'] . ( isset($baseParts['pass']) ? ':' . $baseParts['pass'] : '' ) . '@' . $authority;
        }
        $basePath = $baseParts['path'] ?? '';

        // The fragment is never sent, so it is dropped
        $withoutFragment = explode('#', $reference, 2)[0];
        $pathAndQuery    = explode('?', $withoutFragment, 2);
        $refPath         = $pathAndQuery[0];
        $refQuery        = $pathAndQuery[1] ?? null;

        if ($refPath === '') {
            $path  = $basePath === '' ? '/' : $basePath;
            $query = $refQuery ?? ( $baseParts['query'] ?? null );
        } else {
            if (str_starts_with($refPath, '/')) {
                $path = $refPath;
            } else {
                $lastSlash = strrpos($basePath, '/');
                $path      = ( $lastSlash === false ? '/' : substr($basePath, 0, $lastSlash + 1) ) . $refPath;
            }
            $query = $refQuery;
        }

        return $scheme . '://' . $authority . self::removeDotSegments($path) . ( $query !== null ? '?' . $query : '' );
    }

    /**
     * Remove `.` and `..` segments from an absolute path (RFC 3986, section 5.2.4).
     *
     * @param string $path
     * @return string
     */
    private static function removeDotSegments(string $path): string
    {
        $input  = explode('/', $path);
        $output = [];
        foreach ($input as $segment) {
            if ($segment === '..') {
                if (count($output) > 1) {
                    array_pop($output);
                }
            } elseif ($segment !== '.') {
                $output[] = $segment;
            }
        }
        $last = end($input);
        if ($last === '.' || $last === '..') {
            $output[] = '';
        }
        $result = implode('/', $output);
        return str_starts_with($result, '/') ? $result : '/' . $result;
    }

    /**
     * Copy of the headers without the named ones (case-insensitive).
     *
     * @param array<string,string> $headers
     * @param string[] $lowerCaseNames Header names to remove, in lower case
     * @return array<string,string>
     */
    private static function withoutHeaders(array $headers, array $lowerCaseNames): array
    {
        return array_filter(
            $headers,
            static fn (string|int $name): bool => !in_array(strtolower((string) $name), $lowerCaseNames, true),
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * A response header value, looked up case-insensitively.
     *
     * @param array<string,string> $headers
     * @param string $name
     * @return string|null The value, or null when absent or empty
     */
    private static function headerValue(array $headers, string $name): ?string
    {
        foreach ($headers as $headerName => $value) {
            if (strcasecmp((string) $headerName, $name) === 0) {
                return trim($value) === '' ? null : $value;
            }
        }
        return null;
    }

    /**
     * Create stream context for file_get_contents
     *
     * @param string $method HTTP method (GET, POST, etc.)
     * @param array<string,string> $headers Request headers
     * @param string|null $body Request body
     * @return resource Stream context
     */
    private function createContext(string $method, array $headers, ?string $body = null)
    {
        $options = [
            'http' => [
                'method'          => $method,
                'header'          => $this->formatHeaders($headers),
                'ignore_errors'   => true,
                'timeout'         => $this->timeout,
                // Redirects are followed by send(), which keeps credentials on their origin
                'follow_location' => 0,
            ]
        ];

        if ($body !== null) {
            $options['http']['content'] = $body;
        }

        return stream_context_create($options);
    }

    /**
     * Check if a header exists (case-insensitive)
     *
     * HTTP header names are case-insensitive per RFC 7230.
     *
     * @param array<string,string> $headers
     * @param string $headerName Header name to check
     * @return bool True if header exists (case-insensitive)
     */
    private function hasHeader(array $headers, string $headerName): bool
    {
        $headerNameLower = strtolower($headerName);
        foreach (array_keys($headers) as $name) {
            if (strtolower($name) === $headerNameLower) {
                return true;
            }
        }
        return false;
    }

    /**
     * Format headers array into HTTP header string
     *
     * @param array<string,string> $headers
     * @return string
     */
    private function formatHeaders(array $headers): string
    {
        $formatted = [];
        foreach ($headers as $name => $value) {
            $formatted[] = "{$name}: {$value}";
        }
        return implode("\r\n", $formatted);
    }

    /**
     * Parse HTTP status code from response headers
     *
     * Supports all HTTP versions (HTTP/1.0, HTTP/1.1, HTTP/2, HTTP/3).
     * For HTTP/HTTPS URLs, strictly validates the status line and throws exceptions for malformed responses.
     * For non-HTTP protocols (data://, file://, etc.), returns 200 as they don't provide HTTP headers.
     *
     * @param array<int,string> $headers Response header lines
     * @param string $url The request URL (used to determine protocol strictness)
     * @return int HTTP status code
     * @throws HttpException When HTTP/HTTPS response has invalid or missing status line
     */
    private function parseStatusCode(array $headers, string $url): int
    {
        $isHttpProtocol = preg_match('/^https?:\/\//i', $url);

        if (empty($headers)) {
            if ($isHttpProtocol) {
                throw new HttpException('No HTTP response headers received - unable to determine status code');
            }
            // Non-HTTP protocols (data://, file://, etc.) don't provide HTTP headers
            return 200;
        }

        $statusLine = $headers[0];
        // Match HTTP versions: HTTP/1.0, HTTP/1.1, HTTP/2, HTTP/2.0, HTTP/3
        // Pattern allows optional minor version to support both HTTP/1.1 and HTTP/2 formats
        if (preg_match('/HTTP\/\d+(?:\.\d+)?\s+(\d+)/', $statusLine, $matches)) {
            return (int) $matches[1];
        }

        if ($isHttpProtocol) {
            throw new HttpException("Invalid HTTP status line received: {$statusLine}");
        }

        // Non-HTTP protocols may have unexpected header format
        return 200;
    }

    /**
     * Parse response headers into associative array
     *
     * @param array<int,string> $headers
     * @return array<string,string>
     */
    private function parseHeaders(array $headers): array
    {
        $parsed = [];
        // Skip first line (status line)
        foreach (array_slice($headers, 1) as $header) {
            if (str_contains($header, ':')) {
                [$name, $value]      = explode(':', $header, 2);
                $parsed[trim($name)] = trim($value);
            }
        }
        return $parsed;
    }
}
