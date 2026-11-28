<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Enums\ItemStatus;
use App\Http\Resources\DishResource;
use App\Models\Shop;
use App\Services\ShopBoard;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BoardController extends OwnerController
{
    /**
     * My board for today: every dish still on the menu, with today's status.
     */
    public function show(Request $request): JsonResponse
    {
        $shop = $this->ownedShop($request);

        return response()->json(['data' => $this->board($shop)]);
    }

    /**
     * Change one dish for today. Send only the fields you want to change:
     * status, price, is_special, special_note.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', Rule::enum(ItemStatus::class)],
            'price' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:99999'],
            'is_special' => ['sometimes', 'boolean'],
            'special_note' => ['sometimes', 'nullable', 'string', 'max:80'],
        ]);

        $shop = $this->ownedShop($request);
        $item = $shop->items()->where('is_archived', false)->findOrFail($id);
        $board = new ShopBoard($shop);

        // The special goes first: if a 4th special is refused, nothing else is saved.
        if (array_key_exists('is_special', $data)) {
            $isSpecial = (bool) ($board->statuses()->get($item->id)->is_special ?? false);

            if ((bool) $data['is_special'] !== $isSpecial) {
                try {
                    $board->toggleSpecial($item);
                } catch (DomainException $e) {
                    throw ValidationException::withMessages(['is_special' => $e->getMessage()]);
                }
            }
        }

        if (array_key_exists('status', $data)) {
            $board->setStatus($item, ItemStatus::from((string) $data['status']));
        }

        if (array_key_exists('price', $data)) {
            $board->setPrice($item, $data['price'] === null ? null : (int) $data['price']);
        }

        if (array_key_exists('special_note', $data)) {
            $board->setSpecialNote($item, $data['special_note'] === null ? null : (string) $data['special_note']);
        }

        $item->load(['dailyStatuses' => fn ($q) => $q->where('board_date', $board->date())]);

        return response()->json([
            'data' => new DishResource($item),
            'specials' => ['count' => $board->specialsCount(), 'max' => ShopBoard::MAX_SPECIALS],
        ]);
    }

    /**
     * Copy yesterday's status, prices and specials onto today.
     */
    public function copyYesterday(Request $request): JsonResponse
    {
        $shop = $this->ownedShop($request);
        $copied = (new ShopBoard($shop))->copyYesterday();

        return response()->json([
            'copied' => $copied,
            'message' => $copied > 0
                ? trans_choice(':count dish copied from yesterday.|:count dishes copied from yesterday.', $copied)
                : __('Nothing to copy: the board was not updated yesterday.'),
            'data' => $this->board($shop),
        ]);
    }

    /**
     * Mark every dish on the menu as available for today.
     */
    public function allAvailable(Request $request): JsonResponse
    {
        $shop = $this->ownedShop($request);
        $updated = (new ShopBoard($shop))->resetAllToAvailable();

        return response()->json([
            'updated' => $updated,
            'message' => __('All dishes marked available.'),
            'data' => $this->board($shop),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function board(Shop $shop): array
    {
        $board = new ShopBoard($shop);
        $date = $board->date();

        $items = $shop->items()
            ->active()
            ->with(['dailyStatuses' => fn ($q) => $q->where('board_date', $date)])
            ->get();

        return [
            'date' => $date,
            'updated_at' => $board->lastUpdatedAt()?->toIso8601String(),
            'streak' => $board->streak(),
            'specials' => ['count' => $board->specialsCount(), 'max' => ShopBoard::MAX_SPECIALS],
            'dishes' => DishResource::collection($items),
        ];
    }
}
