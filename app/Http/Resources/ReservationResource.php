<?php

namespace App\Http\Resources;

use App\Models\Reservation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What the customer may see about their reservation. Never their phone number.
 *
 * @mixin Reservation
 */
class ReservationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'token' => $this->public_token,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'decline_reason' => $this->decline_reason?->value,
            'decline_reason_label' => $this->decline_reason?->label(),
            'quantity' => $this->quantity,
            'date' => $this->board_date->toDateString(),
            'dish' => [
                'id' => $this->item->id,
                'name' => $this->item->name,
            ],
            'shop' => [
                'slug' => $this->shop->slug,
                'name' => $this->shop->name,
                'phone' => $this->shop->phone,
            ],
            'created_at' => $this->created_at?->toIso8601String(),
            'status_url' => route('reservation.show', $this->public_token),
            'api_url' => route('api.v1.reservations.show', $this->public_token),
        ];
    }
}
