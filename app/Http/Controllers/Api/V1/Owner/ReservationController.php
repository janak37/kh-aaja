<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Enums\DeclineReason;
use App\Http\Resources\OwnerReservationResource;
use App\Models\Reservation;
use Closure;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class ReservationController extends OwnerController
{
    /**
     * My inbox: new first, then confirmed, then finished. Today, or the last 7 days.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'days' => ['nullable', 'integer', Rule::in([1, 7])],
        ]);

        $shop = $this->ownedShop($request);
        $from = now($shop->timezone)->subDays((int) ($data['days'] ?? 1) - 1)->toDateString();

        $reservations = $shop->reservations()
            ->with(['item', 'shop'])
            ->where('board_date', '>=', $from)
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'confirmed' THEN 1 ELSE 2 END")
            ->orderByDesc('board_date')
            ->latest()
            ->get();

        return OwnerReservationResource::collection($reservations);
    }

    public function confirm(Request $request, int $id): OwnerReservationResource
    {
        return $this->change($request, $id, fn (Reservation $r) => $r->confirm());
    }

    public function decline(Request $request, int $id): OwnerReservationResource
    {
        $data = $request->validate([
            'reason' => ['required', Rule::enum(DeclineReason::class)],
        ]);

        $reason = DeclineReason::from((string) $data['reason']);

        return $this->change($request, $id, fn (Reservation $r) => $r->decline($reason));
    }

    public function collected(Request $request, int $id): OwnerReservationResource
    {
        return $this->change($request, $id, fn (Reservation $r) => $r->markCollected());
    }

    /**
     * Finds the reservation inside the owner's shop (anything else is a 404), then
     * applies the change. A step that isn't allowed is answered with 409 Conflict.
     */
    private function change(Request $request, int $id, Closure $action): OwnerReservationResource
    {
        $reservation = $this->ownedShop($request)->reservations()->findOrFail($id);

        try {
            $action($reservation);
        } catch (DomainException $e) {
            abort(409, $e->getMessage());
        }

        return new OwnerReservationResource($reservation->refresh()->load(['item', 'shop']));
    }
}
