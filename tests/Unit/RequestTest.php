<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Request;
use PHPUnit\Framework\TestCase;

class RequestTest extends TestCase
{
    protected array $server;

    protected array $get;

    protected array $post;

    protected function setUp(): void
    {
        $this->server = $_SERVER;
        $this->get = $_GET;
        $this->post = $_POST;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        $_GET = $this->get;
        $_POST = $this->post;
    }

    protected function request(string $query = '', string $body = '', array $headers = [], array $post = []): Request
    {
        return (new Request())
            ->setMethod('GET')
            ->setUri('/')
            ->setQuery($query)
            ->setHeaders($headers)
            ->setBody($body)
            ->setGet([])
            ->setPost($post);
    }

    public function testCaptureReadsMethodPathAndQuery(): void
    {
        // RoadRunner hands over the full URL in REQUEST_URI.
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = 'http://localhost/items/?page=2&limit=5';
        $_GET = [];
        $_POST = [];

        $request = Request::capture();

        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/items/', $request->getUri());
        $this->assertSame('page=2&limit=5', $request->getQuery());
        $this->assertSame('2', $request->get('page'));
    }

    public function testCaptureHandlesUriWithoutQuery(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/items';

        $request = Request::capture();

        $this->assertSame('/items', $request->getUri());
        $this->assertSame('', $request->getQuery());
    }

    public function testCaptureNormalisesHeaderNames(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '10.0.0.1';
        $_SERVER['HTTP_ACCEPT'] = 'application/json';

        $request = Request::capture();

        $this->assertSame('10.0.0.1', $request->header('X-Forwarded-For'));
        $this->assertSame('application/json', $request->header('Accept'));
    }

    public function testHeaderReturnsNullWhenMissing(): void
    {
        $this->assertNull($this->request()->header('X-Missing'));
    }

    public function testGetParsesTheQueryString(): void
    {
        $request = $this->request('page=2&limit=5');

        $this->assertSame('2', $request->get('page'));
        $this->assertSame('5', $request->get('limit'));
    }

    public function testGetWithoutKeyReturnsEverything(): void
    {
        $this->assertSame(['page' => '2', 'limit' => '5'], $this->request('page=2&limit=5')->get());
    }

    public function testGetFallsBackToDefault(): void
    {
        $request = $this->request('page=2');

        $this->assertSame(10, $request->get('limit', 10));
        $this->assertNull($request->get('limit'));
    }

    public function testGetDecodesUrlEncoding(): void
    {
        $this->assertSame('bud f40 100', $this->request('msg=bud+f40%20100')->get('msg'));
    }

    public function testPostDecodesJsonBody(): void
    {
        $request = $this->request('', '{"amount": 100, "key": "f40"}', ['Content-Type' => 'application/json']);

        $this->assertSame(100, $request->post('amount'));
        $this->assertSame(['amount' => 100, 'key' => 'f40'], $request->post());
    }

    public function testPostIgnoresBodyThatIsNotJson(): void
    {
        $request = $this->request('', 'amount=100', ['Content-Type' => 'text/plain']);

        $this->assertNull($request->post('amount'));
        $this->assertSame('fallback', $request->post('amount', 'fallback'));
    }

    public function testPostUsesFormDataWhenPresent(): void
    {
        $this->assertSame('100', $this->request(post: ['amount' => '100'])->post('amount'));
    }

    public function testInputPrefersPostOverGet(): void
    {
        $request = $this->request('key=from-query', post: ['key' => 'from-post']);

        $this->assertSame('from-post', $request->input('key'));
    }

    public function testInputFallsBackToGetThenDefault(): void
    {
        $request = $this->request('key=from-query');

        $this->assertSame('from-query', $request->input('key'));
        $this->assertSame('default', $request->input('missing', 'default'));
        $this->assertNull($request->input('missing'));
    }
}
