<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Database\MySqlDatabase;
use App\Database\Statement;

/**
 * Extends MySqlDatabase because that is what MySqlRepository type-hints. Never connects.
 */
class FakeDatabase extends MySqlDatabase
{
    /** @var array<int, array{sql: string, params: array<string, mixed>}> Every executed query, in order. */
    public array $queries = [];

    /** @var object[] Rows handed out by the next fetch()/fetchAll(). */
    public array $rows = [];

    public string|false $lastInsertId = '1';

    public function __construct()
    {
        parent::__construct('fake', 0, 'fake', 'fake', 'fake');
    }

    public function connect(): void
    {
    }

    public function prepare(string $sql): Statement
    {
        return new FakeStatement($this, $sql);
    }

    public function lastInsertId(): string|false
    {
        return $this->lastInsertId;
    }

    /**
     * @return array{sql: string, params: array<string, mixed>}
     */
    public function lastQuery(): array
    {
        return $this->queries[array_key_last($this->queries)];
    }
}
