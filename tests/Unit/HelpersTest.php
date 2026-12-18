<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Response\ResponseFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Fakes\NeedsDependency;

class HelpersTest extends TestCase
{
    #[DataProvider('cases')]
    public function testSnakeCase(string $camel, string $snake): void
    {
        $this->assertSame($snake, snake_case($camel));
    }

    #[DataProvider('cases')]
    public function testCamelCase(string $camel, string $snake): void
    {
        $this->assertSame($camel, camel_case($snake));
    }

    public static function cases(): array
    {
        return [
            ['id', 'id'],
            ['itemId', 'item_id'],
            ['originalMessage', 'original_message'],
            ['currentBid', 'current_bid'],
            ['aLongerAttributeName', 'a_longer_attribute_name'],
        ];
    }

    public function testMillitimeIsCurrentTimeInMilliseconds(): void
    {
        $before = (int) floor(microtime(true) * 1000);
        $millitime = millitime();
        $after = (int) ceil(microtime(true) * 1000);

        $this->assertGreaterThanOrEqual($before, $millitime);
        $this->assertLessThanOrEqual($after, $millitime);
    }

    public function testEnvReadsValueAndFallsBackToDefault(): void
    {
        $_ENV['OVERLAY_MGR_TEST'] = 'value';

        try {
            $this->assertSame('value', env('OVERLAY_MGR_TEST', 'default'));
            $this->assertSame('default', env('OVERLAY_MGR_MISSING', 'default'));
            $this->assertNull(env('OVERLAY_MGR_MISSING'));
        } finally {
            unset($_ENV['OVERLAY_MGR_TEST']);
        }
    }

    public function testPerformMakesAndInvokesWithParameters(): void
    {
        $useCase = new class ('') {
            public function __construct(public string $message)
            {
            }

            public function __invoke(): string
            {
                return strtoupper($this->message);
            }
        };

        $this->assertSame('HELLO', perform($useCase::class, ['message' => 'hello']));
    }

    public function testContainerHelperPassesParameters(): void
    {
        $made = container(NeedsDependency::class);

        $this->assertInstanceOf(NeedsDependency::class, $made);
    }

    public function testResponseHelperWithoutBodyReturnsFactory(): void
    {
        $this->assertInstanceOf(ResponseFactory::class, response());
    }

    public function testResponseHelperWithBodyBuildsResponse(): void
    {
        $response = response('hello', 201, ['X-Test' => 'yes']);

        $this->assertSame(201, $response->getStatusCode());
        $this->assertSame('hello', (string) $response->getBody());
        $this->assertSame('yes', $response->getHeaderLine('X-Test'));
    }
}
