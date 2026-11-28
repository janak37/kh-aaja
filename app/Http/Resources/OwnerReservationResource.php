<?php

namespace App\Http\Resources;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A reservation as the shop owner sees it. The phone is shown only while the
 * website would show it too (until 2 days after the reservation date).
 *
 * @mixin Reservation
 */
class OwnerReservationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'status_label' => $this->status === ReservationStatus::Pending ? __('New') : $this->status->label(),
            'decline_reason' => $this->decline_reason?->value,
            'decline_reason_label' => $this->decline_reason?->label(),
            'quantity' => $this->quantity,
            'date' => $this->board_date->toDateString(),
            'dish' => [
                'id' => $this->item->id,
                'name' => $this->item->name,
            ],
            'customer' => [
                'name' => $this->customer_name,
                'phone' => $this->phoneVisibleToOwner() ? $this->customer_phone : null,
                'note' => $this->note,
            ],
            'created_at' => $this->created_at?->toIso8601String(),
            'decided_at' => $this->decided_at?->toIso8601String(),
        ];
    }
}
