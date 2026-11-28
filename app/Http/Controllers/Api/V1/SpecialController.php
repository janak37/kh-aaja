<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ItemStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\DishResource;
use App\Models\Item;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SpecialController extends Controller
{
    /**
     * Today's specials from every active shop. Sold-out specials are left out.
     */
    public function index(): AnonymousResourceCollection
    {
        $today = now('Asia/Kathmandu')->toDateString();

        $items = Item::query()
            ->where('is_archived', false)
            ->whereHas('shop', fn ($q) => $q->whereNull('suspended_at'))
            ->whereHas('dailyStatuses', fn ($q) => $q
                ->where('board_date', $today)
                ->where('is_special', true)
                ->where('status', '!=', ItemStatus::SoldOut->value))
            ->with(['shop', 'dailyStatuses' => fn ($q) => $q->where('board_date', $today)])
            ->limit(30)
            ->get();

        return DishResource::collection($items);
    }
}
