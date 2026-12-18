<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Database\Statement;
use stdClass;

/**
 * Records what it was executed with instead of talking to a database.
 */
class FakeStatement implements Statement
{
    public function __construct(protected FakeDatabase $database, protected string $sql)
    {
    }

    public function execute(array $params = []): bool
    {
        $this->database->queries[] = [
            'sql' => $this->sql,
            'params' => $params,
        ];

        return true;
    }

    public function fetch(string $class = stdClass::class): object|false|null
    {
        return array_shift($this->database->rows) ?? false;
    }

    public function fetchAll(string $class = stdClass::class): array
    {
        $rows = $this->database->rows;

        $this->database->rows = [];

        return $rows;
    }
}
