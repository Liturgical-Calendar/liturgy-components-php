<?php

namespace LiturgicalCalendar\Components\Tests\Http;

use LiturgicalCalendar\Components\Http\ApiKeyHttpClient;
use LiturgicalCalendar\Components\Http\HttpClientInterface;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

/**
 * Unit tests for ApiKeyHttpClient
 */
class ApiKeyHttpClientTest extends TestCase
{
    /** @var array<int,array{method:string,url:string,headers:array<string,string>}> */
    private array $calls = [];

    private function recordingClient(): HttpClientInterface
    {
        $response = $this->createStub(ResponseInterface::class);
        return new class ($response, $this->calls) implements HttpClientInterface {
            /** @param array<int,array<string,mixed>> $calls */
            public function __construct(private ResponseInterface $response, private array &$calls)
            {
            }

            public function get(string $url, array $headers = []): ResponseInterface
            {
                $this->calls[] = ['method' => 'GET', 'url' => $url, 'headers' => $headers];
                return $this->response;
            }

            public function post(string $url, array|string $body, array $headers = []): ResponseInterface
            {
                $this->calls[] = ['method' => 'POST', 'url' => $url, 'headers' => $headers];
                return $this->response;
            }
        };
    }

    public function testImplementsHttpClientInterface(): void
    {
        $this->assertInstanceOf(HttpClientInterface::class, new ApiKeyHttpClient($this->recordingClient(), 'k'));
    }

    public function testGetAddsTheHeader(): void
    {
        $client = new ApiKeyHttpClient($this->recordingClient(), 'secret-key');
        $client->get('https://example.test/calendars', ['Accept' => 'application/json']);

        $this->assertSame('secret-key', $this->calls[0]['headers']['X-Api-Key']);
        $this->assertSame('application/json', $this->calls[0]['headers']['Accept']);
    }

    public function testGetAddsTheHeaderWhenNoHeadersGiven(): void
    {
        $client = new ApiKeyHttpClient($this->recordingClient(), 'secret-key');
        $client->get('https://example.test/calendars');

        $this->assertSame(['X-Api-Key' => 'secret-key'], $this->calls[0]['headers']);
    }

    public function testPostAddsTheHeader(): void
    {
        $client = new ApiKeyHttpClient($this->recordingClient(), 'secret-key');
        $client->post('https://example.test/calendar', ['a' => 1], ['Content-Type' => 'application/json']);

        $this->assertSame('POST', $this->calls[0]['method']);
        $this->assertSame('secret-key', $this->calls[0]['headers']['X-Api-Key']);
    }

    public function testKeepsACallersOwnHeaderExactCase(): void
    {
        $client = new ApiKeyHttpClient($this->recordingClient(), 'secret-key');
        $client->get('https://example.test/x', ['X-Api-Key' => 'caller-key']);

        $this->assertSame(['X-Api-Key' => 'caller-key'], $this->calls[0]['headers']);
    }

    public function testKeepsACallersOwnHeaderLowerCase(): void
    {
        $client = new ApiKeyHttpClient($this->recordingClient(), 'secret-key');
        $client->post('https://example.test/x', 'body', ['x-api-key' => 'caller-key']);

        $this->assertSame(['x-api-key' => 'caller-key'], $this->calls[0]['headers']);
    }
}
