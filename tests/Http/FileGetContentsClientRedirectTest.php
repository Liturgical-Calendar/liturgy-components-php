<?php

namespace LiturgicalCalendar\Components\Tests\Http;

use LiturgicalCalendar\Components\Http\FileGetContentsClient;
use LiturgicalCalendar\Components\Http\HttpException;
use PHPUnit\Framework\TestCase;

/**
 * Redirect handling of FileGetContentsClient, against two of PHP's built-in
 * servers on different ports, hence different origins.
 *
 * PHP's own redirect following forwards custom headers such as `X-Api-Key` to
 * any origin, so the client follows redirects itself and drops credentials when
 * a redirect leaves the origin of the original request.
 */
final class FileGetContentsClientRedirectTest extends TestCase
{
    private const SECRET = 'lc_test_REDIRECT_SECRET';

    /** @var array<int,resource> */
    private static array $servers = [];

    private static string $origin = '';

    private static string $otherOrigin = '';

    private FileGetContentsClient $client;

    public static function setUpBeforeClass(): void
    {
        self::$origin      = self::startServer();
        self::$otherOrigin = self::startServer();
    }

    public static function tearDownAfterClass(): void
    {
        foreach (self::$servers as $process) {
            proc_terminate($process);
            proc_close($process);
        }
        self::$servers = [];
    }

    protected function setUp(): void
    {
        $this->client = new FileGetContentsClient(timeout: 5);
    }

    private static function startServer(): string
    {
        $probe = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if ($probe === false) {
            self::markTestSkipped("Cannot reserve a local port: {$errstr}");
        }
        $name = (string) stream_socket_get_name($probe, false);
        fclose($probe);
        $port = (int) substr($name, strrpos($name, ':') + 1);

        $command = [PHP_BINARY, '-S', "127.0.0.1:{$port}", __DIR__ . '/fixtures/redirect-router.php'];
        $null    = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $process = proc_open($command, [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']], $pipes);
        if (!is_resource($process)) {
            self::markTestSkipped('Cannot start the PHP built-in server');
        }
        self::$servers[] = $process;

        $deadline = microtime(true) + 5;
        while (microtime(true) < $deadline) {
            $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
            if ($socket !== false) {
                fclose($socket);
                return "http://127.0.0.1:{$port}";
            }
            usleep(50000);
        }
        self::markTestSkipped("The PHP built-in server did not start on port {$port}");
    }

    /**
     * @return array<string,string>
     */
    private function credentials(): array
    {
        return [
            'X-Api-Key'     => self::SECRET,
            'Authorization' => 'Bearer token',
            'Cookie'        => 'session=abc',
            'Accept'        => 'application/json',
        ];
    }

    private function redirectUrl(string $to, int $code = 302): string
    {
        return self::$origin . '/redirect?' . http_build_query(['to' => $to, 'code' => $code]);
    }

    /**
     * @return array<string,mixed>
     */
    private function echoed(string $body): array
    {
        $decoded = json_decode($body, true);
        $this->assertIsArray($decoded, "Unexpected response body: {$body}");
        /** @var array<string,mixed> $decoded */
        return $decoded;
    }

    public function testDirectRequestSendsTheKey(): void
    {
        $response = $this->client->get(self::$origin . '/echo', $this->credentials());

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(self::SECRET, $this->echoed((string) $response->getBody())['x-api-key']);
    }

    public function testCrossOriginRedirectDropsCredentials(): void
    {
        $response = $this->client->get($this->redirectUrl(self::$otherOrigin . '/echo'), $this->credentials());

        $this->assertSame(200, $response->getStatusCode());
        $echo = $this->echoed((string) $response->getBody());
        $this->assertSame('/echo', $echo['path']);
        $this->assertNull($echo['x-api-key']);
        $this->assertNull($echo['authorization']);
        $this->assertNull($echo['cookie']);
    }

    public function testCrossOriginRedirectDropsTheKeyWhateverItsCase(): void
    {
        $response = $this->client->get($this->redirectUrl(self::$otherOrigin . '/echo'), ['x-API-key' => self::SECRET]);

        $this->assertNull($this->echoed((string) $response->getBody())['x-api-key']);
    }

    public function testCrossOriginPostRedirectDropsTheKey(): void
    {
        $response = $this->client->post($this->redirectUrl(self::$otherOrigin . '/echo', 307), ['year' => 2026], $this->credentials());

        $echo = $this->echoed((string) $response->getBody());
        $this->assertNull($echo['x-api-key']);
        $this->assertSame('POST', $echo['method']);
    }

    public function testSameOriginAbsoluteRedirectKeepsTheKey(): void
    {
        $response = $this->client->get($this->redirectUrl(self::$origin . '/echo'), $this->credentials());

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(self::SECRET, $this->echoed((string) $response->getBody())['x-api-key']);
    }

    public function testRootRelativeRedirectIsResolvedAndKeepsTheKey(): void
    {
        $response = $this->client->get($this->redirectUrl('/echo/next'), $this->credentials());

        $echo = $this->echoed((string) $response->getBody());
        $this->assertSame('/echo/next', $echo['path']);
        $this->assertSame(self::SECRET, $echo['x-api-key']);
    }

    public function testPathRelativeRedirectIsResolvedAgainstTheCurrentUrl(): void
    {
        $response = $this->client->get(self::$origin . '/a/b/go?to=sibling', $this->credentials());

        $this->assertSame('/a/b/sibling', $this->echoed((string) $response->getBody())['path']);
    }

    public function testRedirectBackToTheOriginalOriginSendsTheKeyAgain(): void
    {
        $back = self::$otherOrigin . '/redirect?' . http_build_query(['to' => self::$origin . '/echo']);

        $response = $this->client->get($this->redirectUrl($back), $this->credentials());

        $this->assertSame(self::SECRET, $this->echoed((string) $response->getBody())['x-api-key']);
    }

    public function testPostFollowedBy303BecomesGetWithoutBody(): void
    {
        $response = $this->client->post($this->redirectUrl('/echo', 303), ['year' => 2026], $this->credentials());

        $echo = $this->echoed((string) $response->getBody());
        $this->assertSame('GET', $echo['method']);
        $this->assertSame('', $echo['body']);
        $this->assertNull($echo['content-type']);
    }

    public function testPostFollowedBy302BecomesGetLikePhpDid(): void
    {
        $response = $this->client->post($this->redirectUrl('/echo', 302), 'payload', $this->credentials());

        $echo = $this->echoed((string) $response->getBody());
        $this->assertSame('GET', $echo['method']);
        $this->assertSame('', $echo['body']);
    }

    public function testPostFollowedBy307KeepsMethodAndBody(): void
    {
        $response = $this->client->post($this->redirectUrl('/echo', 307), 'payload', $this->credentials());

        $echo = $this->echoed((string) $response->getBody());
        $this->assertSame('POST', $echo['method']);
        $this->assertSame('payload', $echo['body']);
        $this->assertSame(self::SECRET, $echo['x-api-key']);
    }

    public function testRedirectLoopIsCapped(): void
    {
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Too many redirects');

        $this->client->get(self::$origin . '/loop');
    }

    public function testRedirectWithoutLocationIsReturnedAsIs(): void
    {
        // A 3xx with an empty Location: nothing to follow
        $response = $this->client->get(self::$origin . '/redirect?code=300&to=');

        $this->assertSame(300, $response->getStatusCode());
    }

    public function testRedirectToANonHttpSchemeIsRefused(): void
    {
        $this->expectException(HttpException::class);

        $this->client->get($this->redirectUrl('file:///etc/passwd'));
    }
}
