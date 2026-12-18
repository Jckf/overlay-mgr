<?php

namespace App\Controllers;

use App\Repositories\BidRepository;
use App\Request;
use Psr\Http\Message\ResponseInterface;

class ItemBidController extends CrudController
{
    protected BidRepository $bidRepository;

    public function __construct(BidRepository $repository)
    {
        $this->repository = $this->bidRepository = $repository;
    }

    public function bidIndex(Request $request, int $itemId): ResponseInterface
    {
        return response()->json(
            $this->bidRepository->forItem($itemId)->page(
                $request->get('page', 1),
                $request->get('limit', 10),
                'amount',
            )
        );
    }
}
