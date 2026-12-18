<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use App\Entities\Bid;
use App\Repositories\BidRepository;
use App\Repositories\ItemRepository;
use PHPUnit\Framework\TestCase;
use Tests\Fakes\FakeDatabase;

class MySqlRepositoryTest extends TestCase
{
    protected FakeDatabase $database;

    protected BidRepository $bids;

    protected function setUp(): void
    {
        $this->database = new FakeDatabase();
        $this->bids = new BidRepository($this->database);
    }

    public function testPageIsUnconstrainedByDefault(): void
    {
        $this->bids->page(1, 10);

        $this->assertSame(
            'SELECT * FROM bids ORDER BY `id` desc LIMIT :limit OFFSET :offset',
            $this->database->lastQuery()['sql'],
        );
        $this->assertSame([':limit' => 10, ':offset' => 0], $this->database->lastQuery()['params']);
    }

    public function testPageCalculatesOffsetAndAppliesOrdering(): void
    {
        $this->bids->page(3, 25, 'amount', 'asc');

        $this->assertStringContainsString('ORDER BY `amount` asc', $this->database->lastQuery()['sql']);
        $this->assertSame([':limit' => 25, ':offset' => 50], $this->database->lastQuery()['params']);
    }

    public function testPageReturnsFetchedEntities(): void
    {
        $this->database->rows = [Bid::create()->setId(1), Bid::create()->setId(2)];

        $page = $this->bids->page(1, 10);

        $this->assertCount(2, $page);
        $this->assertSame(2, $page[1]->getId());
    }

    public function testFindLooksUpByPrimaryKey(): void
    {
        $bid = Bid::create()->setId(7);

        $this->database->rows = [$bid];

        $this->assertSame($bid, $this->bids->find(7));
        $this->assertSame('SELECT * FROM bids WHERE id = :id', $this->database->lastQuery()['sql']);
        $this->assertSame([':id' => 7], $this->database->lastQuery()['params']);
    }

    public function testFindReturnsNullWhenNothingMatches(): void
    {
        $this->markTestIncomplete(
            'Known bug: find() passes on the false it gets from fetch(), which violates its ?Entity '
            . 'return type and throws a TypeError. ItemRepository::find() has the same problem.'
        );
    }

    public function testSaveInsertsNewEntityAndAssignsItsId(): void
    {
        $this->database->lastInsertId = '42';

        $bid = Bid::create()->setSender('93613740')->setAmount(100);

        $this->assertTrue($this->bids->save($bid));
        $this->assertSame(42, $bid->getId());
        $this->assertTrue($bid->exists());

        $query = $this->database->lastQuery();

        $this->assertSame(
            'INSERT INTO bids (id, recipient, sender, original_message, item_id, amount, timestamp) '
            . 'VALUES (:id, :recipient, :sender, :originalMessage, :itemId, :amount, :timestamp)',
            $query['sql'],
        );
        $this->assertSame('93613740', $query['params'][':sender']);
        $this->assertSame(100, $query['params'][':amount']);
        $this->assertNull($query['params'][':id']);
    }

    public function testSaveUpdatesExistingEntity(): void
    {
        $bid = Bid::create()->setId(5)->setAmount(200);

        $this->assertTrue($this->bids->save($bid));

        $query = $this->database->lastQuery();

        $this->assertSame(
            'UPDATE bids SET recipient = :recipient, sender = :sender, original_message = :originalMessage, '
            . 'item_id = :itemId, amount = :amount, timestamp = :timestamp WHERE id = :id',
            $query['sql'],
        );
        $this->assertSame(5, $query['params'][':id']);
        $this->assertSame(200, $query['params'][':amount']);
    }

    public function testDeleteRemovesByPrimaryKey(): void
    {
        $this->assertTrue($this->bids->delete(Bid::create()->setId(5)));

        $this->assertSame('DELETE FROM bids WHERE id = :id', $this->database->lastQuery()['sql']);
        $this->assertSame([':id' => 5], $this->database->lastQuery()['params']);
    }

    public function testScopeReturnsACopyOfTheSameRepositoryClass(): void
    {
        $scoped = $this->bids->forItem(3);

        $this->assertInstanceOf(BidRepository::class, $scoped);
        $this->assertNotSame($this->bids, $scoped);
    }

    public function testScopeConstrainsQueriesWithABoundValue(): void
    {
        $this->bids->forItem(3)->page(1, 10, 'amount');

        $query = $this->database->lastQuery();

        $this->assertSame(
            'SELECT * FROM bids WHERE `bids`.`item_id` = :constraint_0 ORDER BY `amount` desc LIMIT :limit OFFSET :offset',
            $query['sql'],
        );
        $this->assertSame([':limit' => 10, ':offset' => 0, ':constraint_0' => 3], $query['params']);
    }

    public function testScopeDoesNotLeakIntoTheOriginalRepository(): void
    {
        // Regression: constraints used to be state on the repository, which lives as long as the
        // RoadRunner worker, so a constraint from one request could affect the next.
        $this->bids->forItem(3)->page(1, 10);
        $this->bids->page(1, 10);

        $query = $this->database->lastQuery();

        $this->assertStringNotContainsString('WHERE', $query['sql']);
        $this->assertSame([':limit' => 10, ':offset' => 0], $query['params']);
    }

    public function testScopesStackWithoutAffectingEarlierCopies(): void
    {
        $first = $this->bids->forItem(3);
        $second = $first->forItem(4);

        // find() needs a row to return; see testFindReturnsNullWhenNothingMatches().
        $this->database->rows = [Bid::create()];
        $second->find(7);

        $this->assertSame(
            'SELECT * FROM bids WHERE id = :id AND `bids`.`item_id` = :constraint_0 AND `bids`.`item_id` = :constraint_1',
            $this->database->lastQuery()['sql'],
        );
        $this->assertSame([':id' => 7, ':constraint_0' => 3, ':constraint_1' => 4], $this->database->lastQuery()['params']);

        $this->database->rows = [Bid::create()];
        $first->find(7);

        $this->assertSame(
            'SELECT * FROM bids WHERE id = :id AND `bids`.`item_id` = :constraint_0',
            $this->database->lastQuery()['sql'],
        );
        $this->assertSame([':id' => 7, ':constraint_0' => 3], $this->database->lastQuery()['params']);
    }

    public function testScopeAppliesToUpdatesAndDeletes(): void
    {
        $scoped = $this->bids->forItem(3);
        $bid = Bid::create()->setId(5);

        $scoped->save($bid);

        $this->assertStringEndsWith('WHERE id = :id AND `bids`.`item_id` = :constraint_0', $this->database->lastQuery()['sql']);
        $this->assertSame(3, $this->database->lastQuery()['params'][':constraint_0']);

        $scoped->delete($bid);

        $this->assertSame(
            'DELETE FROM bids WHERE id = :id AND `bids`.`item_id` = :constraint_0',
            $this->database->lastQuery()['sql'],
        );
        $this->assertSame([':id' => 5, ':constraint_0' => 3], $this->database->lastQuery()['params']);
    }

    public function testScopedCopySharesTheDatabaseConnection(): void
    {
        $this->bids->forItem(3)->page(1, 10);

        $this->assertCount(1, $this->database->queries);
    }

    public function testItemRepositoryJoinsCurrentBid(): void
    {
        (new ItemRepository($this->database))->page(2, 10);

        $query = $this->database->lastQuery();

        $this->assertStringContainsString('MAX(`bids`.`amount`) AS `current_bid`', $query['sql']);
        $this->assertStringContainsString('LEFT OUTER JOIN `bids` ON `items`.`id` = `bids`.`item_id`', $query['sql']);
        $this->assertSame([':limit' => 10, ':offset' => 10], $query['params']);
    }

    public function testItemRepositoryFindByKeyReturnsNullWhenNothingMatches(): void
    {
        $this->assertNull((new ItemRepository($this->database))->findByKey('missing'));

        $this->assertStringContainsString('WHERE `items`.`key` = :key', $this->database->lastQuery()['sql']);
        $this->assertSame([':key' => 'missing'], $this->database->lastQuery()['params']);
    }
}
