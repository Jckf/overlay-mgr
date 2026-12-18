<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Exceptions\HttpException;
use App\HttpStatusCodes;
use App\Request;
use App\Router;
use Exception;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Fakes\StubController;

class RouterTest extends TestCase
{
    protected Router $router;

    protected function setUp(): void
    {
        $this->router = new Router();

        StubController::$constructed = 0;
    }

    protected function request(string $method, string $uri): Request
    {
        return (new Request())
            ->setMethod($method)
            ->setUri($uri);
    }

    /**
     * A handler that reports which route it is and what it was called with.
     */
    protected function handler(string $name): callable
    {
        return fn (Request $request, string ...$variables) => [
            'name' => $name,
            'request' => $request,
            'variables' => $variables,
        ];
    }

    protected function assertNotFound(string $method, string $uri): void
    {
        try {
            $this->router->dispatch($this->request($method, $uri));
        } catch (HttpException $exception) {
            $this->assertSame(HttpStatusCodes::NOT_FOUND, $exception->getStatusCode());

            return;
        }

        $this->fail("Expected {$method} {$uri} to be a 404.");
    }

    public function testDispatchesStaticRoute(): void
    {
        $this->router->bind('get', '/items', $this->handler('items'));

        $result = $this->router->dispatch($this->request('GET', '/items'));

        $this->assertSame('items', $result['name']);
        $this->assertSame([], $result['variables']);
    }

    public function testReturnsWhateverTheHandlerReturns(): void
    {
        $this->router->bind('get', '/ping', fn () => 'pong');

        $this->assertSame('pong', $this->router->dispatch($this->request('GET', '/ping')));
    }

    public function testPassesTheRequestToTheHandler(): void
    {
        $this->router->bind('get', '/items', $this->handler('items'));

        $request = $this->request('GET', '/items');

        $this->assertSame($request, $this->router->dispatch($request)['request']);
    }

    #[DataProvider('slashVariants')]
    public function testLeadingAndTrailingSlashesDoNotMatter(string $bound, string $requested): void
    {
        $this->router->bind('get', $bound, $this->handler('items'));

        $this->assertSame('items', $this->router->dispatch($this->request('GET', $requested))['name']);
    }

    public static function slashVariants(): array
    {
        return [
            'bound with trailing, requested without' => ['/items/', '/items'],
            'bound without, requested with trailing' => ['/items', '/items/'],
            'bound without leading' => ['items', '/items'],
            'requested without leading' => ['/items', 'items'],
            'nested' => ['/sms/incoming/', '/sms/incoming'],
        ];
    }

    #[DataProvider('methodVariants')]
    public function testMethodIsCaseInsensitive(string $bound, string $requested): void
    {
        $this->router->bind($bound, '/items', $this->handler('items'));

        $this->assertSame('items', $this->router->dispatch($this->request($requested, '/items'))['name']);
    }

    public static function methodVariants(): array
    {
        return [
            ['get', 'GET'],
            ['GET', 'get'],
            ['Post', 'pOST'],
        ];
    }

    public function testDifferentMethodsOnTheSamePathAreSeparateRoutes(): void
    {
        $this->router->bind('get', '/items', $this->handler('list'));
        $this->router->bind('post', '/items', $this->handler('create'));

        $this->assertSame('list', $this->router->dispatch($this->request('GET', '/items'))['name']);
        $this->assertSame('create', $this->router->dispatch($this->request('POST', '/items'))['name']);
    }

    public function testCapturesAVariable(): void
    {
        $this->router->bind('get', '/items/{item}', $this->handler('item'));

        $result = $this->router->dispatch($this->request('GET', '/items/42'));

        $this->assertSame('item', $result['name']);
        $this->assertSame(['42'], $result['variables']);
    }

    public function testCapturesSeveralVariablesInPathOrder(): void
    {
        $this->router->bind('get', '/items/{item}/bids/{bid}', $this->handler('bid'));

        $result = $this->router->dispatch($this->request('GET', '/items/42/bids/7'));

        $this->assertSame(['42', '7'], $result['variables']);
    }

    public function testRoutesSharingAPrefixAreDistinguished(): void
    {
        $this->router->bind('get', '/items', $this->handler('index'));
        $this->router->bind('get', '/items/{item}', $this->handler('item'));
        $this->router->bind('get', '/items/{item}/bids', $this->handler('bids'));

        $this->assertSame('index', $this->router->dispatch($this->request('GET', '/items'))['name']);
        $this->assertSame('item', $this->router->dispatch($this->request('GET', '/items/3'))['name']);
        $this->assertSame('bids', $this->router->dispatch($this->request('GET', '/items/3/bids'))['name']);
    }

    public function testLiteralSegmentWinsOverVariable(): void
    {
        $this->router->bind('get', '/items/{item}', $this->handler('item'));
        $this->router->bind('get', '/items/new', $this->handler('new'));

        $result = $this->router->dispatch($this->request('GET', '/items/new'));

        $this->assertSame('new', $result['name']);
        $this->assertSame([], $result['variables']);
    }

    public function testRebindingARouteReplacesTheHandler(): void
    {
        $this->router->bind('get', '/items', $this->handler('first'));
        $this->router->bind('get', '/items', $this->handler('second'));

        $this->assertSame('second', $this->router->dispatch($this->request('GET', '/items'))['name']);
    }

    public function testUnknownPathIsNotFound(): void
    {
        $this->router->bind('get', '/items', $this->handler('items'));

        $this->assertNotFound('GET', '/nope');
    }

    public function testPathDeeperThanAnyRouteIsNotFound(): void
    {
        $this->router->bind('get', '/items/{item}', $this->handler('item'));

        $this->assertNotFound('GET', '/items/3/bids/extra');
    }

    public function testPrefixOfARouteIsNotFound(): void
    {
        $this->router->bind('get', '/items/{item}/bids', $this->handler('bids'));

        $this->assertNotFound('GET', '/items');
        $this->assertNotFound('GET', '/items/3');
    }

    public function testKnownPathWithUnboundMethodIsNotFound(): void
    {
        // Router has a TODO to make this a 405. Until then it is a 404.
        $this->router->bind('get', '/items', $this->handler('items'));

        $this->assertNotFound('POST', '/items');
    }

    public function testEmptyRouterIsNotFound(): void
    {
        $this->assertNotFound('GET', '/anything');
    }

    public function testResolvesControllerClassThroughTheContainer(): void
    {
        $this->router->bind('get', '/stub/{id}', [StubController::class, 'show']);

        $result = $this->router->dispatch($this->request('GET', '/stub/9'));

        $this->assertInstanceOf(StubController::class, $result['controller']);
        $this->assertSame(['9'], $result['variables']);
    }

    public function testControllerIsInstantiatedOncePerRouter(): void
    {
        $this->router->bind('get', '/a', [StubController::class, 'show']);
        $this->router->bind('get', '/b', [StubController::class, 'show']);

        $a = $this->router->dispatch($this->request('GET', '/a'))['controller'];
        $b = $this->router->dispatch($this->request('GET', '/b'))['controller'];

        $this->assertSame($a, $b);
        $this->assertSame(1, StubController::$constructed);
    }

    public function testAcceptsAnAlreadyInstantiatedController(): void
    {
        $controller = new StubController();

        $this->router->bind('get', '/stub', [$controller, 'show']);

        $this->assertSame($controller, $this->router->dispatch($this->request('GET', '/stub'))['controller']);
    }

    public function testBindingANonCallableHandlerThrows(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Handler must be callable.');

        $this->router->bind('get', '/items', 'definitely_not_a_function');
    }

    public function testBindingAMissingControllerMethodThrows(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Handler must be callable.');

        $this->router->bind('get', '/items', [StubController::class, 'missing']);
    }

    public function testInternalHandlerKeysAreNotRoutable(): void
    {
        $this->router->bind('get', '/items', $this->handler('items'));

        // Handlers are stored under "_<method>" next to child segments. These land on that
        // entry without finding a handler in it.
        $this->assertNotFound('GET', '/items/_get');
        $this->assertNotFound('GET', '/items/_get/variables');
    }

    public function testLiteralDollarSegmentIsNotTreatedAsTheWildcard(): void
    {
        $this->markTestIncomplete(
            'Known bug: variables are stored under the "$" key, so GET /items/$ matches '
            . '/items/{item} without capturing a variable and the handler is called one argument short.'
        );
    }

    public function testInternalHandlerEntryCannotBeTraversed(): void
    {
        $this->markTestIncomplete(
            'Known bug: GET /items/_get/handler walks into the stored handler and throws an Error '
            . '(a 500) instead of a 404, because route metadata shares an array with path segments.'
        );
    }

    public function testRootRouteCanBeBound(): void
    {
        $this->markTestIncomplete(
            'Known bug: bind() reads $part[0] on the empty segment of "/", '
            . 'which raises an "Uninitialized string offset" warning.'
        );
    }
}
