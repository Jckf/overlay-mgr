<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Controllers\Controller;
use App\Entities\Entity;
use App\Request;

class NoConstructor
{
}

class Dependency
{
}

interface Contract
{
}

class Implementation implements Contract
{
}

class NeedsDependency
{
    public function __construct(public Dependency $dependency)
    {
    }
}

class NeedsNested
{
    public function __construct(public NeedsDependency $inner, public Contract $contract)
    {
    }
}

class NeedsEverything
{
    public function __construct(
        public Dependency $dependency,
        public string $string,
        public int $int,
        public float $float,
        public bool $bool,
        public array $array,
        public ?Dependency $nullable,
        public $untyped,
    ) {
    }
}

class StubController extends Controller
{
    public static int $constructed = 0;

    public function __construct()
    {
        static::$constructed++;
    }

    public function show(Request $request, string ...$variables): array
    {
        return ['controller' => $this, 'variables' => $variables];
    }
}

/**
 * @method string|null getName()
 * @method $this setName(string $name)
 * @method string|null getLongAttributeName()
 * @method $this setLongAttributeName(string $value)
 */
class Widget extends Entity
{
    protected ?int $id = null;

    protected ?string $name = null;

    protected ?string $longAttributeName = null;
}

class Gadget extends Entity
{
    protected ?int $id = null;

    protected ?string $serial = null;
}
