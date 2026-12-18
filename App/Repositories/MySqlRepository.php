<?php

namespace App\Repositories;

use App\Database\MySqlDatabase;
use App\Entities\Entity;
use PDO;

class MySqlRepository implements Repository
{
    /** @var MySqlDatabase */
    protected MySqlDatabase $database;

    /** @var string */
    protected string $table;

    /** @var class-string<Entity> */
    protected string $entityClass;

    /**
     * Only ever written to by withConstraint(), on a clone.
     *
     * @var array<int, array{attribute: string, operator: string, value: mixed}>
     */
    protected array $constraints = [];

    /**
     * @param MySqlDatabase $database
     */
    public function __construct(MySqlDatabase $database)
    {
        $this->database = $database;
    }

    /**
     * @param Entity $entity
     * @return bool
     */
    protected function saveInsert(Entity $entity): bool
    {
        $columns = [];
        $placeholders = [];
        $values = [];

        foreach ($entity->getAttributes() as $attribute) {
            $columns[] = snake_case($attribute);
            $placeholders[] = ':' . $attribute;
            $values[':' . $attribute] = $entity->getAttribute($attribute);
        }

        $columnsString = implode(', ', $columns);
        $placeholdersString = implode(', ', $placeholders);

        $statement = $this->database->prepare("INSERT INTO {$this->table} ({$columnsString}) VALUES ({$placeholdersString})");

        if (!$statement->execute($values)) {
            return false;
        }

        $entity->setAttribute($entity->getPrimaryKeyName(), $this->database->lastInsertId());

        return true;
    }

    /**
     * @param Entity $entity
     * @return bool
     */
    protected function saveUpdate(Entity $entity): bool
    {
        $primaryKey = $entity->getPrimaryKeyName();
        $primaryKeyColumn = snake_case($primaryKey);

        $columns = [];
        $values = [];

        foreach ($entity->getAttributes() as $attribute) {
            if ($attribute !== $entity->getPrimaryKeyName()) {
                $columns[] = snake_case($attribute) . ' = :' . $attribute;
            }

            $values[':' . $attribute] = $entity->getAttribute($attribute);
        }

        $columnsString = implode(', ', $columns);

        $constraintsString = $this->constraintsToSql();

        $statement = $this->database->prepare("UPDATE {$this->table} SET {$columnsString} WHERE {$primaryKeyColumn} = :{$primaryKey}" . ($constraintsString ? " AND {$constraintsString}" : ''));

        return $statement->execute($values + $this->constraintParameters());
    }

    /**
     * @param Entity $entity
     * @return bool
     */
    public function save(Entity $entity): bool
    {
        if ($entity->exists()) {
            return $this->saveUpdate($entity);
        }

        return $this->saveInsert($entity);
    }

    /**
     * @param Entity $entity
     * @return bool
     */
    public function delete(Entity $entity): bool
    {
        $primaryKey = $entity->getPrimaryKeyName();
        $primaryKeyColumn = snake_case($primaryKey);

        $constraintsString = $this->constraintsToSql();

        $statement = $this->database->prepare("DELETE FROM {$this->table} WHERE {$primaryKeyColumn} = :{$primaryKey}" . ($constraintsString ? " AND {$constraintsString}" : ''));

        return $statement->execute([
            ':' . $primaryKey => $entity->getAttribute($primaryKey),
        ] + $this->constraintParameters());
    }

    /**
     * @param int $page
     * @param int $perPage
     * @param string $orderBy
     * @param string $direction
     * @return Entity[]
     */
    public function page(int $page, int $perPage, string $orderBy = 'id', string $direction = 'desc'): array
    {
        $offset = ($page - 1) * $perPage;

        $constraintsString = $this->constraintsToSql();

        $statement = $this->database->prepare("SELECT * FROM {$this->table}" . ($constraintsString ? " WHERE {$constraintsString}" : '') . " ORDER BY `{$orderBy}` {$direction} LIMIT :limit OFFSET :offset");
        $statement->execute([
            ':limit' => $perPage,
            ':offset' => $offset,
        ] + $this->constraintParameters());

        return $statement->fetchAll($this->entityClass);
    }

    /**
     * @param int $id
     * @return Entity|null
     */
    public function find(int $id): ?Entity
    {
        $primaryKey = (new $this->entityClass())->getPrimaryKeyName();
        $primaryKeyColumn = snake_case($primaryKey);

        $constraintsString = $this->constraintsToSql();

        $statement = $this->database->prepare("SELECT * FROM {$this->table} WHERE {$primaryKeyColumn} = :{$primaryKey}" . ($constraintsString ? " AND {$constraintsString}" : ''));
        $statement->execute([
            ':' . $primaryKey => $id,
        ] + $this->constraintParameters());

        return $statement->fetch($this->entityClass);
    }

    /**
     * Returns a copy of this repository with an additional constraint applied. This repository is left untouched.
     *
     * Intentionally not public: expose constraints as named methods on the concrete repository instead
     * (see BidRepository::forItem()), so attributes and operators never come from the caller.
     *
     * @param string $attribute
     * @param string $operator
     * @param mixed $value
     * @return static
     */
    protected function withConstraint(string $attribute, string $operator, mixed $value): static
    {
        $clone = clone $this;

        $clone->constraints[] = [
            'attribute' => $attribute,
            'operator' => $operator,
            'value' => $value,
        ];

        return $clone;
    }

    /**
     * @return string
     */
    protected function constraintsToSql(): string
    {
        $sql = [];

        foreach ($this->constraints as $index => $constraint) {
            $sql[] = sprintf(
                '`%s`.`%s` %s :constraint_%d',
                $this->table,
                snake_case($constraint['attribute']),
                $constraint['operator'],
                $index,
            );
        }

        return implode(' AND ', $sql);
    }

    /**
     * @return array<string, mixed> Values for the placeholders in constraintsToSql().
     */
    protected function constraintParameters(): array
    {
        $parameters = [];

        foreach ($this->constraints as $index => $constraint) {
            $parameters[':constraint_' . $index] = $constraint['value'];
        }

        return $parameters;
    }
}
