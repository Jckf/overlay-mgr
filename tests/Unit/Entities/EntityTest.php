<?php

declare(strict_types=1);

namespace Tests\Unit\Entities;

use App\Entities\Bid;
use Exception;
use PHPUnit\Framework\TestCase;
use Tests\Fakes\Gadget;
use Tests\Fakes\Widget;

class EntityTest extends TestCase
{
    public function testCreateReturnsAnInstanceOfTheCalledClass(): void
    {
        $this->assertInstanceOf(Widget::class, Widget::create());
        $this->assertInstanceOf(Gadget::class, Gadget::create());
    }

    public function testMagicSettersAreFluentAndGettersReadBack(): void
    {
        $widget = Widget::create();

        $this->assertSame($widget, $widget->setName('Sprocket'));
        $this->assertSame('Sprocket', $widget->getName());
    }

    public function testMagicAccessorsHandleMultiWordAttributes(): void
    {
        $widget = Widget::create()->setLongAttributeName('value');

        $this->assertSame('value', $widget->getLongAttributeName());
        $this->assertSame('value', $widget->getAttribute('longAttributeName'));
    }

    public function testUnsetAttributesAreNull(): void
    {
        $this->assertNull(Widget::create()->getName());
    }

    public function testUnknownMethodThrows(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Method not found');

        Widget::create()->frobnicate();
    }

    public function testGetAttributesListsDeclaredProperties(): void
    {
        $this->assertSame(['id', 'name', 'longAttributeName'], Widget::create()->getAttributes());
    }

    public function testGetAttributesIsKeptPerEntityClass(): void
    {
        // Regression: the attribute cache is static and used to be shared between entity classes.
        $widget = Widget::create()->getAttributes();
        $gadget = Gadget::create()->getAttributes();

        $this->assertSame(['id', 'name', 'longAttributeName'], $widget);
        $this->assertSame(['id', 'serial'], $gadget);
        $this->assertSame($widget, Widget::create()->getAttributes());
    }

    public function testExistsOnceThePrimaryKeyIsSet(): void
    {
        $widget = Widget::create();

        $this->assertSame('id', $widget->getPrimaryKeyName());
        $this->assertFalse($widget->exists());
        $this->assertTrue($widget->setId(1)->exists());
    }

    public function testAssigningSnakeCaseColumnsMapsToCamelCaseAttributes(): void
    {
        // This is how PDO hydrates columns that don't match a property name.
        $widget = Widget::create();

        $widget->long_attribute_name = 'from the database';

        $this->assertSame('from the database', $widget->getLongAttributeName());
    }

    public function testJsonSerializeIncludesEveryAttribute(): void
    {
        $widget = Widget::create()->setId(3)->setName('Sprocket');

        $this->assertSame(
            ['id' => 3, 'name' => 'Sprocket', 'longAttributeName' => null],
            $widget->jsonSerialize(),
        );
        $this->assertSame('{"id":3,"name":"Sprocket","longAttributeName":null}', json_encode($widget));
    }

    public function testBidJsonMasksAllButTheLastThreeDigitsOfSender(): void
    {
        $bid = Bid::create()->setSender('93613740');

        $this->assertSame('*****740', $bid->jsonSerialize()['sender']);
    }

    public function testBidJsonDoesNotExposeTheRawMessageOrRecipient(): void
    {
        $bid = Bid::create()
            ->setId(1)
            ->setRecipient('27333')
            ->setSender('93613740')
            ->setOriginalMessage('bud f40 1000')
            ->setItemId(3)
            ->setAmount(1000)
            ->setTimestamp(1460000000000);

        $this->assertSame(
            ['id' => 1, 'sender' => '*****740', 'itemId' => 3, 'amount' => 1000, 'timestamp' => 1460000000000],
            $bid->jsonSerialize(),
        );
    }

    public function testBidJsonHandlesSendersShorterThanThreeCharacters(): void
    {
        $this->markTestIncomplete(
            'Known bug: a sender shorter than three characters makes str_repeat() throw a ValueError, '
            . 'and a three character sender is shown unmasked.'
        );
    }
}
