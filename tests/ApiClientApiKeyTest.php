<?php

namespace LiturgicalCalendar\Components\Tests;

use LiturgicalCalendar\Components\ApiClient;
use LiturgicalCalendar\Components\Cache\ArrayCache;
use LiturgicalCalendar\Components\Http\ApiKeyHttpClient;
use LiturgicalCalendar\Components\Http\CachingHttpClient;
use LiturgicalCalendar\Components\Http\HttpClientInterface;
use LiturgicalCalendar\Components\Metadata\MetadataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use Psr\SimpleCache\CacheInterface;

/**
 * Covers the `apiKey` option and LITCAL_API_KEY: the project key is sent as
 * X-Api-Key on every request, as the outermost HTTP client layer.
 */
final class ApiClientApiKeyTest extends TestCase
{
    private const SECRET = 'lc_test_SECRET_VALUE';

    /** @var string|false */
    private string|false $originalEnv;

    /** @var array<int,array<string,string>> */
    private array $seenHeaders = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalEnv = getenv('LITCAL_API_KEY');
        putenv('LITCAL_API_KEY');
        ApiClient::resetForTesting();
        MetadataProvider::resetForTesting();
    }

    protected function tearDown(): void
    {
        if (false === $this->originalEnv) {
            putenv('LITCAL_API_KEY');
        } else {
            putenv('LITCAL_API_KEY=' . $this->originalEnv);
        }
        ApiClient::resetForTesting();
        MetadataProvider::resetForTesting();
        parent::tearDown();
    }

    private function fake(): HttpClientInterface
    {
        $body = $this->createStub(StreamInterface::class);
        $body->method('getContents')->willReturn('{}');
        $body->method('__toString')->willReturn('{}');
        $response = $this->createStub(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn(200);
        $response->method('getBody')->willReturn($body);
        $response->method('getHeaders')->willReturn([]);

        return new class ($response, $this->seenHeaders) implements HttpClientInterface {
            /** @param array<int,array<string,string>> $seen */
            public function __construct(private ResponseInterface $response, private array &$seen)
            {
            }

            public function get(string $url, array $headers = []): ResponseInterface
            {
                $this->seen[] = $headers;
                return $this->response;
            }

            public function post(string $url, array|string $body, array $headers = []): ResponseInterface
            {
                $this->seen[] = $headers;
                return $this->response;
            }
        };
    }

    public function testSendsTheHeaderOnAMetadataStyleGet(): void
    {
        ApiClient::getInstance(['apiUrl' => 'https://t.test', 'httpClient' => $this->fake(), 'apiKey' => self::SECRET]);

        ApiClient::getHttpClient()?->get('https://t.test/calendars');

        $this->assertSame(self::SECRET, $this->seenHeaders[0]['X-Api-Key']);
    }

    public function testSendsTheHeaderOnACalendarStylePost(): void
    {
        ApiClient::getInstance(['apiUrl' => 'https://t.test', 'httpClient' => $this->fake(), 'apiKey' => self::SECRET]);

        ApiClient::getHttpClient()?->post('https://t.test/calendar', ['year' => 2026]);

        $this->assertSame(self::SECRET, $this->seenHeaders[0]['X-Api-Key']);
    }

    public function testWrapsAsTheOutermostLayer(): void
    {
        ApiClient::getInstance(['apiUrl' => 'https://t.test', 'httpClient' => $this->fake(), 'apiKey' => self::SECRET]);

        $this->assertInstanceOf(ApiKeyHttpClient::class, ApiClient::getHttpClient());
    }

    public function testWrapsTheClientBuiltFromCache(): void
    {
        ApiClient::getInstance(['apiUrl' => 'https://t.test', 'cache' => new ArrayCache(), 'apiKey' => self::SECRET]);

        $this->assertInstanceOf(ApiKeyHttpClient::class, ApiClient::getHttpClient());
    }

    public function testEmptyKeySendsNoHeader(): void
    {
        $fake = $this->fake();
        ApiClient::getInstance(['apiUrl' => 'https://t.test', 'httpClient' => $fake, 'apiKey' => '']);

        $this->assertSame($fake, ApiClient::getHttpClient());
        ApiClient::getHttpClient()?->get('https://t.test/calendars');
        $this->assertArrayNotHasKey('X-Api-Key', $this->seenHeaders[0]);
    }

    public function testNullKeySendsNoHeader(): void
    {
        ApiClient::getInstance(['apiUrl' => 'https://t.test', 'httpClient' => $this->fake(), 'apiKey' => null]);

        ApiClient::getHttpClient()?->get('https://t.test/calendars');
        $this->assertArrayNotHasKey('X-Api-Key', $this->seenHeaders[0]);
    }

    public function testEnvironmentVariableIsUsedWhenOptionAbsent(): void
    {
        putenv('LITCAL_API_KEY=' . self::SECRET);
        ApiClient::getInstance(['apiUrl' => 'https://t.test', 'httpClient' => $this->fake()]);

        ApiClient::getHttpClient()?->get('https://t.test/calendars');
        $this->assertSame(self::SECRET, $this->seenHeaders[0]['X-Api-Key']);
    }

    public function testOptionBeatsTheEnvironmentVariable(): void
    {
        putenv('LITCAL_API_KEY=from-env');
        ApiClient::getInstance(['apiUrl' => 'https://t.test', 'httpClient' => $this->fake(), 'apiKey' => 'from-option']);

        ApiClient::getHttpClient()?->get('https://t.test/calendars');
        $this->assertSame('from-option', $this->seenHeaders[0]['X-Api-Key']);
    }

    public function testDefaultApiKeyReadsTheEnvironment(): void
    {
        $this->assertNull(ApiClient::defaultApiKey());

        putenv('LITCAL_API_KEY=  ' . self::SECRET . '  ');
        $this->assertSame(self::SECRET, ApiClient::defaultApiKey());

        putenv('LITCAL_API_KEY=   ');
        $this->assertNull(ApiClient::defaultApiKey());
    }

    public function testCachingClientKeyDoesNotContainTheApiKey(): void
    {
        $keys  = [];
        $cache = new class ($keys) implements CacheInterface {
            /** @param string[] $keys */
            public function __construct(private array &$keys)
            {
            }

            public function get(string $key, mixed $default = null): mixed
            {
                $this->keys[] = $key;
                return $default;
            }

            public function set(string $key, mixed $value, \DateInterval|int|null $ttl = null): bool
            {
                $this->keys[] = $key;
                return true;
            }

            public function delete(string $key): bool
            {
                return true;
            }

            public function clear(): bool
            {
                return true;
            }

            public function getMultiple(iterable $keys, mixed $default = null): iterable
            {
                return [];
            }

            public function setMultiple(iterable $values, \DateInterval|int|null $ttl = null): bool
            {
                return true;
            }

            public function deleteMultiple(iterable $keys): bool
            {
                return true;
            }

            public function has(string $key): bool
            {
                return false;
            }
        };

        $caching = new CachingHttpClient($this->fake(), $cache);

        $plain = new ApiKeyHttpClient($caching, self::SECRET);
        $plain->get('https://t.test/calendars', ['Accept' => 'application/json']);
        $caching->get('https://t.test/calendars', ['Accept' => 'application/json']);

        $this->assertNotEmpty($keys);
        foreach ($keys as $key) {
            $this->assertStringNotContainsString(self::SECRET, $key);
        }
        // The key is not a cache dimension: with and without it, same entry.
        $this->assertSame(1, count(array_unique($keys)));
        // And the wrapped client still received the header.
        $this->assertSame(self::SECRET, $this->seenHeaders[0]['X-Api-Key']);
    }
}
