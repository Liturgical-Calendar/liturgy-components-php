<?php

namespace LiturgicalCalendar\Components\Http;

use Psr\Http\Message\ResponseInterface;

/**
 * HTTP client decorator that sends a project key as the `X-Api-Key` header.
 *
 * The key identifies the project making the requests (it is issued from the
 * developer dashboard) and is required by the Liturgical Calendar API from
 * v6. It is a secret: use it server-side only and never print it into a page,
 * a log line or an error message. A header a caller sets explicitly
 * (`X-Api-Key`, any capitalisation) is left alone.
 *
 * Wrap this as the OUTERMOST layer so that it also wraps a caller-supplied
 * `httpClient`. Every inner layer still receives the `X-Api-Key` header. The key
 * stays out of caches and logs only because the bundled `CachingHttpClient` keys
 * on just the URL, `Accept` and `Accept-Language` (hashed), and `LoggingHttpClient`
 * redacts `x-api-key`; a custom cache or logging layer must do the same.
 */
final class ApiKeyHttpClient implements HttpClientInterface
{
    private const HEADER = 'X-Api-Key';

    /**
     * @param HttpClientInterface $client The client to delegate to
     * @param string $apiKey The secret project key (server-side only)
     */
    public function __construct(
        private HttpClientInterface $client,
        #[\SensitiveParameter]
        private string $apiKey
    ) {
    }

    /**
     * @param string $url
     * @param array<string,string> $headers
     * @return ResponseInterface
     * @throws HttpException
     */
    public function get(string $url, array $headers = []): ResponseInterface
    {
        return $this->client->get($url, $this->withKey($headers));
    }

    /**
     * @param string $url
     * @param array<string,mixed>|string $body
     * @param array<string,string> $headers
     * @return ResponseInterface
     * @throws HttpException
     */
    public function post(string $url, array|string $body, array $headers = []): ResponseInterface
    {
        return $this->client->post($url, $body, $this->withKey($headers));
    }

    /**
     * @param array<string,string> $headers
     * @return array<string,string>
     */
    private function withKey(array $headers): array
    {
        foreach (array_keys($headers) as $name) {
            if (strtolower((string) $name) === 'x-api-key') {
                return $headers;
            }
        }
        $headers[self::HEADER] = $this->apiKey;
        return $headers;
    }
}
