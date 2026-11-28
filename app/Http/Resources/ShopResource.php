<?php

namespace App\Http\Resources;

use App\Models\Shop;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A shop's public details. Never the owner, the Pro flag or the suspension date.
 *
 * @mixin Shop
 */
class ShopResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'description' => $this->description,
            'category' => $this->category,
            'category_label' => $this->categoryLabel(),
            'area' => $this->area,
            'address' => $this->address,
            'phone' => $this->phone,
            'whatsapp_url' => $this->whatsappUrl(),
            'opens_at' => $this->opens_at ? substr((string) $this->opens_at, 0, 5) : null,
            'closes_at' => $this->closes_at ? substr((string) $this->closes_at, 0, 5) : null,
            'open_now' => $this->isOpenNow(),
            'updated_today' => $this->when(
                $this->getAttribute('updated_today') !== null,
                fn () => (bool) $this->getAttribute('updated_today'),
            ),
            'favourites_count' => $this->favourites_count,
            'score' => $this->score,
            'board_url' => route('board.show', $this->resource),
            'api_url' => route('api.v1.shops.show', $this->resource),
        ];
    }
}
