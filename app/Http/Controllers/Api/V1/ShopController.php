<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DishResource;
use App\Http\Resources\ShopResource;
use App\Models\Item;
use App\Models\Shop;
use App\Services\ShopBoard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class ShopController extends Controller
{
    /**
     * Shops, same order as the homepage: updated today first, then by score.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'area' => ['nullable', Rule::in(config('khaaja.areas'))],
            'category' => ['nullable', Rule::in(array_keys(config('khaaja.categories')))],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $today = now('Asia/Kathmandu')->toDateString();
        $search = trim((string) ($data['q'] ?? ''));

        $shops = Shop::query()
            ->whereNull('suspended_at')
            ->when($data['area'] ?? null, fn ($q, $area) => $q->where('area', $area))
            ->when($data['category'] ?? null, fn ($q, $category) => $q->where('category', $category))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', '%'.$search.'%')
                ->orWhereHas('items', fn ($i) => $i->where('is_archived', false)->where('name', 'like', '%'.$search.'%'))))
            ->withExists(['boardUpdates as updated_today' => fn ($q) => $q->where('board_date', $today)])
            ->orderByDesc('updated_today')
            ->orderByDesc('score')
            ->orderBy('name')
            ->paginate((int) ($data['per_page'] ?? 12))
            ->withQueryString();

        return ShopResource::collection($shops);
    }

    /**
     * One shop's board for today: specials first, then the full menu.
     */
    public function show(Shop $shop): ShopResource
    {
        abort_if($shop->isSuspended(), 404);

        $board = new ShopBoard($shop);
        $date = $board->date();

        $shop->loadExists(['boardUpdates as updated_today' => fn ($q) => $q->where('board_date', $date)]);

        $items = $shop->items()
            ->where('is_archived', false)
            ->with(['dailyStatuses' => fn ($q) => $q->where('board_date', $date)])
            ->get();

        $specials = $items
            ->filter(fn (Item $item) => (bool) ($item->dailyStatuses->first()->is_special ?? false))
            ->values();

        return (new ShopResource($shop))->additional([
            'board' => [
                'date' => $date,
                'updated_at' => $board->lastUpdatedAt()?->toIso8601String(),
                'streak' => $board->streak(),
                'reliable' => $board->isReliable(),
                'specials' => DishResource::collection($specials),
                'menu' => DishResource::collection($items),
            ],
        ]);
    }
}
