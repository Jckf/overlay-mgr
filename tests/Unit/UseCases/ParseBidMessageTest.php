<?php

declare(strict_types=1);

namespace Tests\Unit\UseCases;

use App\UseCases\ParseBidMessage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ParseBidMessageTest extends TestCase
{
    #[DataProvider('messages')]
    public function testParsesItemKeyAndAmount(string $message, string $itemKey, int $amount): void
    {
        $this->assertSame(
            ['item_key' => $itemKey, 'amount' => $amount],
            (new ParseBidMessage($message))(),
        );
    }

    public static function messages(): array
    {
        return [
            'plain' => ['BUD f40 100', 'f40', 100],
            'lower case prefix' => ['bud vase 5500', 'vase', 5500],
            'currency suffix' => ['bud f40 1000 kr', 'f40', 1000],
            'currency suffix without space' => ['bud f40 1000kr', 'f40', 1000],
            'surrounding whitespace' => ["  bud candles 250 \n", 'candles', 250],
            'key case is preserved' => ['bud F40 100', 'F40', 100],
        ];
    }

    public function testIsReachableThroughThePerformHelper(): void
    {
        $this->assertSame(
            ['item_key' => 'f40', 'amount' => 100],
            perform(ParseBidMessage::class, ['message' => 'bud f40 100']),
        );
    }

    public function testParsesAmountsWithThousandSeparators(): void
    {
        $this->markTestIncomplete(
            'Known bug: intval() stops at the first non-digit, so "bud f40 1 000" is a bid of 1, '
            . '"10.000" a bid of 10 and "5,500" a bid of 5.'
        );
    }

    public function testRejectsMessagesWithoutKeyOrAmount(): void
    {
        $this->markTestIncomplete(
            'Known bug: messages with fewer than three words ("bud f40", "hei") raise undefined index '
            . 'warnings and yield a null key or a zero amount. Negative amounts are accepted too.'
        );
    }
}
