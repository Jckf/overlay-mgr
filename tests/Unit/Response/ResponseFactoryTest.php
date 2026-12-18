<?php

declare(strict_types=1);

namespace Tests\Unit\Response;

use App\HttpStatusCodes;
use App\Response\JsonResponse;
use App\Response\ResponseFactory;
use JsonException;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

class ResponseFactoryTest extends TestCase
{
    protected ResponseFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new ResponseFactory();
    }

    public function testCreateResponseDefaultsToEmptyOk(): void
    {
        $response = $this->factory->createResponse();

        $this->assertInstanceOf(ResponseInterface::class, $response);
        $this->assertSame(HttpStatusCodes::OK, $response->getStatusCode());
        $this->assertSame('', (string) $response->getBody());
    }

    public function testCreateResponseSetsBodyStatusAndHeaders(): void
    {
        $response = $this->factory->createResponse('body', HttpStatusCodes::CREATED, ['X-One' => '1', 'X-Two' => '2']);

        $this->assertSame(HttpStatusCodes::CREATED, $response->getStatusCode());
        $this->assertSame('body', (string) $response->getBody());
        $this->assertSame('1', $response->getHeaderLine('X-One'));
        $this->assertSame('2', $response->getHeaderLine('X-Two'));
    }

    public function testRedirectSetsLocationAndStatus(): void
    {
        $response = $this->factory->redirect('/app/');

        $this->assertSame(HttpStatusCodes::FOUND, $response->getStatusCode());
        $this->assertSame('/app/', $response->getHeaderLine('Location'));
    }

    public function testRedirectAcceptsAnotherStatus(): void
    {
        $response = $this->factory->redirect('/app/', HttpStatusCodes::MOVED_PERMANENTLY);

        $this->assertSame(HttpStatusCodes::MOVED_PERMANENTLY, $response->getStatusCode());
    }

    public function testJsonEncodesBodyAndSetsContentType(): void
    {
        $response = $this->factory->json(['amount' => 100]);

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertSame(HttpStatusCodes::OK, $response->getStatusCode());
        $this->assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        $this->assertSame('{"amount":100}', (string) $response->getBody());
    }

    public function testJsonSetsStatusAndHeaders(): void
    {
        $response = $this->factory->json([], HttpStatusCodes::NOT_FOUND, ['X-Test' => 'yes']);

        $this->assertSame(HttpStatusCodes::NOT_FOUND, $response->getStatusCode());
        $this->assertSame('yes', $response->getHeaderLine('X-Test'));
    }

    public function testJsonLeavesUnicodeUnescaped(): void
    {
        $this->assertSame('"Blåbærsyltetøy"', (string) $this->factory->json('Blåbærsyltetøy')->getBody());
    }

    public function testJsonThrowsOnUnencodableData(): void
    {
        $this->expectException(JsonException::class);

        $this->factory->json("\xB1\x31");
    }

    public function testResponsesAreImmutable(): void
    {
        $original = $this->factory->createResponse('body');
        $changed = $original->withStatus(HttpStatusCodes::NOT_FOUND)->withHeader('X-Test', 'yes');

        $this->assertNotSame($original, $changed);
        $this->assertSame(HttpStatusCodes::OK, $original->getStatusCode());
        $this->assertFalse($original->hasHeader('X-Test'));
        $this->assertSame(HttpStatusCodes::NOT_FOUND, $changed->getStatusCode());
    }
}
