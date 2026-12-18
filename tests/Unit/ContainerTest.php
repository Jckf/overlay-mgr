<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Container;
use Error;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionException;
use stdClass;
use Tests\Fakes\Contract;
use Tests\Fakes\Dependency;
use Tests\Fakes\Implementation;
use Tests\Fakes\NeedsDependency;
use Tests\Fakes\NeedsEverything;
use Tests\Fakes\NeedsNested;
use Tests\Fakes\NoConstructor;

class ContainerTest extends TestCase
{
    protected Container $container;

    protected function setUp(): void
    {
        // A fresh instance per test, so nothing leaks through the global singleton.
        $this->container = new Container();
    }

    public function testGetInstanceAlwaysReturnsTheSameContainer(): void
    {
        $this->assertSame(Container::getInstance(), Container::getInstance());
    }

    public function testContainerHelperReturnsTheSingleton(): void
    {
        $this->assertSame(Container::getInstance(), container());
    }

    public function testContainerHelperMakesClasses(): void
    {
        $this->assertInstanceOf(NoConstructor::class, container(NoConstructor::class));
    }

    public function testMakesClassWithoutConstructor(): void
    {
        $this->assertInstanceOf(NoConstructor::class, $this->container->make(NoConstructor::class));
    }

    public function testMakesANewInstanceEveryTimeWhenNothingIsBound(): void
    {
        $this->assertNotSame(
            $this->container->make(NoConstructor::class),
            $this->container->make(NoConstructor::class),
        );
    }

    public function testAutowiresConstructorDependencies(): void
    {
        $made = $this->container->make(NeedsDependency::class);

        $this->assertInstanceOf(Dependency::class, $made->dependency);
    }

    public function testAutowiresNestedDependencies(): void
    {
        $this->container->bind(Contract::class, new Implementation());

        $made = $this->container->make(NeedsNested::class);

        $this->assertInstanceOf(Dependency::class, $made->inner->dependency);
        $this->assertInstanceOf(Implementation::class, $made->contract);
    }

    public function testExplicitParametersWinOverAutowiring(): void
    {
        $dependency = new Dependency();

        $made = $this->container->make(NeedsDependency::class, ['dependency' => $dependency]);

        $this->assertSame($dependency, $made->dependency);
    }

    public function testExplicitParametersAreMatchedByName(): void
    {
        $made = $this->container->make(NeedsEverything::class, ['int' => 42, 'string' => 'hello']);

        $this->assertSame(42, $made->int);
        $this->assertSame('hello', $made->string);
    }

    public function testScalarParametersGetEmptyDefaults(): void
    {
        $made = $this->container->make(NeedsEverything::class);

        $this->assertInstanceOf(Dependency::class, $made->dependency);
        $this->assertSame('', $made->string);
        $this->assertSame(0, $made->int);
        $this->assertSame(0.0, $made->float);
        $this->assertFalse($made->bool);
        $this->assertSame([], $made->array);
    }

    public function testNullableAndUntypedParametersGetNull(): void
    {
        $made = $this->container->make(NeedsEverything::class);

        $this->assertNull($made->nullable);
        $this->assertNull($made->untyped);
    }

    #[DataProvider('scalarTypes')]
    public function testMakesScalarTypes(string $type, mixed $expected): void
    {
        $this->assertSame($expected, $this->container->make($type));
    }

    public static function scalarTypes(): array
    {
        return [
            'string' => ['string', ''],
            'int' => ['int', 0],
            'float' => ['float', 0.0],
            'bool' => ['bool', false],
            'array' => ['array', []],
        ];
    }

    public function testMakesObjectTypeAsStdClass(): void
    {
        $this->assertInstanceOf(stdClass::class, $this->container->make('object'));
    }

    public function testBindReturnsTheInstance(): void
    {
        $instance = new Dependency();

        $this->assertSame($instance, $this->container->bind(Dependency::class, $instance));
    }

    public function testBoundInstanceIsReturnedByMake(): void
    {
        $instance = $this->container->bind(Dependency::class, new Dependency());

        $this->assertSame($instance, $this->container->make(Dependency::class));
        $this->assertSame($instance, $this->container->make(Dependency::class));
    }

    public function testBoundInstanceIsInjectedIntoDependants(): void
    {
        $instance = $this->container->bind(Dependency::class, new Dependency());

        $this->assertSame($instance, $this->container->make(NeedsDependency::class)->dependency);
    }

    public function testBindAcceptsSeveralAbstractsForOneInstance(): void
    {
        $instance = $this->container->bind([Contract::class, Implementation::class], new Implementation());

        $this->assertSame($instance, $this->container->make(Contract::class));
        $this->assertSame($instance, $this->container->make(Implementation::class));
    }

    public function testBoundClosureActsAsFactory(): void
    {
        $calls = 0;

        $this->container->bind(Dependency::class, function () use (&$calls) {
            $calls++;

            return new Dependency();
        });

        $first = $this->container->make(Dependency::class);
        $second = $this->container->make(Dependency::class);

        $this->assertInstanceOf(Dependency::class, $first);
        $this->assertNotSame($first, $second);
        $this->assertSame(2, $calls);
    }

    public function testUnbindRemovesTheBinding(): void
    {
        $instance = $this->container->bind(Dependency::class, new Dependency());

        $this->container->unbind(Dependency::class);

        $this->assertNotSame($instance, $this->container->make(Dependency::class));
    }

    public function testAliasResolvesToClass(): void
    {
        $this->container->setAlias('thing', Implementation::class);

        $this->assertSame(Implementation::class, $this->container->getClass('thing'));
        $this->assertInstanceOf(Implementation::class, $this->container->make('thing'));
    }

    public function testGetClassReturnsInputWhenNoAliasExists(): void
    {
        $this->assertSame(Dependency::class, $this->container->getClass(Dependency::class));
    }

    public function testAliasCanPointAnInterfaceAtAnImplementation(): void
    {
        $this->container->setAlias(Contract::class, Implementation::class);

        $this->assertInstanceOf(Implementation::class, $this->container->make(NeedsNested::class)->contract);
    }

    public function testAliasResolvesToBoundInstance(): void
    {
        $instance = $this->container->bind(Implementation::class, new Implementation());

        $this->container->setAlias(Contract::class, Implementation::class);

        $this->assertSame($instance, $this->container->make(Contract::class));
    }

    public function testUnboundInterfaceCannotBeMade(): void
    {
        $this->expectException(Error::class);

        $this->container->make(Contract::class);
    }

    public function testUnknownClassThrows(): void
    {
        $this->expectException(ReflectionException::class);

        $this->container->make('Tests\Fakes\DoesNotExist');
    }

    public function testBoundInvokableObjectIsReturnedNotInvoked(): void
    {
        $this->markTestIncomplete(
            'Known bug: make() treats any bound callable as a factory, so an invokable object '
            . '(e.g. a UseCase) bound as an instance is called instead of returned.'
        );
    }
}
