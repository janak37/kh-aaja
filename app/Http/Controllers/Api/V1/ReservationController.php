<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ItemStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ReservationResource;
use App\Models\Reservation;
use App\Models\Shop;
use App\Services\ShopBoard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReservationController extends Controller
{
    /** Same limit as the website's reserve form (they share the counter). */
    private const MAX_PER_IP = 5;

    private const WINDOW_SECONDS = 600;

    /**
     * Reserve one of today's available dishes.
     */
    public function store(Request $request, Shop $shop): JsonResponse
    {
        abort_if($shop->isSuspended(), 404);

        $data = $request->validate([
            'item_id' => [
                'required',
                'integer',
                Rule::exists('items', 'id')->where('shop_id', $shop->id)->where('is_archived', false),
            ],
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'regex:/^9[678]\d{8}$/'],
            'quantity' => ['required', 'integer', 'min:1', 'max:20'],
            'note' => ['nullable', 'string', 'max:200'],
            'consent' => ['accepted'],
        ]);

        $key = 'reserve:'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_PER_IP)) {
            abort(429, __('Too many reservations. Please try again in a few minutes.'));
        }

        $item = $shop->items()->findOrFail((int) $data['item_id']);
        $status = (new ShopBoard($shop))->statuses()->get($item->id)?->status;

        if (! in_array($status, [ItemStatus::Available, ItemStatus::Low], true)) {
            throw ValidationException::withMessages([
                'item_id' => __('Sorry, this dish is no longer available today.'),
            ]);
        }

        RateLimiter::hit($key, self::WINDOW_SECONDS);

        $reservation = $shop->reservations()->make([
            'board_date' => (new ShopBoard($shop))->date(),
            'customer_name' => $data['name'],
            'customer_phone' => $data['phone'],
            'quantity' => (int) $data['quantity'],
            'note' => ($data['note'] ?? null) ?: null,
            'consent_at' => now(),
        ]);
        $reservation->item()->associate($item);
        $reservation->save();

        // refresh() reads the default "pending" status the database filled in.
        return (new ReservationResource($reservation->refresh()->load(['shop', 'item'])))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * A reservation's status, by its private token. Old links stop working after 2 days.
     */
    public function show(Reservation $reservation): ReservationResource
    {
        $reservation->loadMissing(['shop', 'item']);

        abort_if($reservation->statusLinkExpired(), 404);

        return new ReservationResource($reservation);
    }
}
