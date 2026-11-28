<?php

namespace App\Http\Resources;

use App\Enums\ItemStatus;
use App\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A dish with today's status. Expects `dailyStatuses` to be loaded for today only.
 *
 * @mixin Item
 */
class DishResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $today = $this->dailyStatuses->first();
        $status = $today?->status;

        $data = [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'is_veg' => (bool) $this->is_veg,
            'photo_url' => $this->photoUrl(),
            'price' => $today->price ?? $this->default_price,
            'status' => $status?->value,
            'status_label' => $status?->label(),
            'is_special' => (bool) ($today->is_special ?? false),
            'special_note' => $today?->special_note,
            'can_reserve' => in_array($status, [ItemStatus::Available, ItemStatus::Low], true),
            'favourites_count' => $this->favourites_count,
        ];

        // The specials list loads each dish's shop; a shop's own board does not.
        if ($this->relationLoaded('shop')) {
            $data['shop'] = [
                'slug' => $this->shop->slug,
                'name' => $this->shop->name,
                'area' => $this->shop->area,
            ];
        }

        return $data;
    }
}
