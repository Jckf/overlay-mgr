<?php

namespace App\Repositories;

use App\Entities\Bid;

class BidRepository extends MySqlRepository
{
    protected string $table = 'bids';

    protected string $entityClass = Bid::class;

    /**
     * @param int $itemId
     * @return static A copy of this repository that only sees bids on the given item.
     */
    public function forItem(int $itemId): static
    {
        return $this->withConstraint('itemId', '=', $itemId);
    }
}
