<?php

use App\Enums\ItemStatus;
use App\Models\BoardUpdate;
use App\Models\DailyStatus;
use App\Models\Item;
use App\Models\Reservation;
use App\Models\Shop;
use Illuminate\Support\Carbon;

beforeEach(function () {
    // 11:45 am in Kathmandu on 5 Nov.
    $this->travelTo(Carbon::parse('2026-11-05 06:00:00', 'UTC'));
});

/**
 * @param  array<string, mixed>  $attributes
 */
function apiShop(array $attributes = []): Shop
{
    return Shop::factory()->create($attributes + [
        'name' => 'Momo Ghar',
        'slug' => 'momo-ghar',
        'area' => 'Thamel',
        'category' => 'momo',
    ]);
}

/**
 * @param  array<string, mixed>  $today
 */
function apiDish(Shop $shop, string $name, array $today = []): Item
{
    $item = Item::factory()->for($shop)->create(['name' => $name, 'default_price' => 150]);

    DailyStatus::factory()->for($item)->create($today + [
        'board_date' => '2026-11-05',
        'status' => ItemStatus::Available,
        'is_special' => false,
        'price' => null,
    ]);

    return $item;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function reservePayload(Item $item, array $overrides = []): array
{
    return $overrides + [
        'item_id' => $item->id,
        'name' => 'Sita',
        'phone' => '9841234567',
        'quantity' => 2,
        'note' => 'I will pick up at 1 pm',
        'consent' => true,
    ];
}

// Shops

test('the shops list is public and hides suspended shops', function () {
    Shop::factory()->create(['name' => 'Open Shop']);
    Shop::factory()->suspended()->create(['name' => 'Hidden Shop']);

    $this->getJson(route('api.v1.shops.index'))
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.name', 'Open Shop')
        ->assertJsonMissingPath('data.0.user_id')
        ->assertJsonMissingPath('data.0.is_pro');
});

test('shops can be filtered by area and category', function () {
    Shop::factory()->create(['name' => 'Thamel Momo', 'area' => 'Thamel', 'category' => 'momo']);
    Shop::factory()->create(['name' => 'Patan Bakery', 'area' => 'Patan', 'category' => 'bakery']);

    $this->getJson(route('api.v1.shops.index', ['area' => 'Patan']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Patan Bakery');

    $this->getJson(route('api.v1.shops.index', ['category' => 'momo']))
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Thamel Momo');

    $this->getJson(route('api.v1.shops.index', ['area' => 'Mars']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('area');
});

test('a shop board shows today\'s menu, prices and specials', function () {
    $shop = apiShop();
    apiDish($shop, 'Jhol Momo', ['is_special' => true, 'special_note' => 'Fresh batch', 'price' => 180]);
    apiDish($shop, 'Samosa', ['status' => ItemStatus::SoldOut]);
    BoardUpdate::factory()->for($shop)->create(['board_date' => '2026-11-05']);

    $this->getJson(route('api.v1.shops.show', $shop))
        ->assertOk()
        ->assertJsonPath('data.name', 'Momo Ghar')
        ->assertJsonPath('data.updated_today', true)
        ->assertJsonPath('board.date', '2026-11-05')
        ->assertJsonCount(1, 'board.specials')
        ->assertJsonPath('board.specials.0.name', 'Jhol Momo')
        ->assertJsonPath('board.specials.0.price', 180)
        ->assertJsonFragment(['name' => 'Samosa', 'status' => 'sold_out', 'can_reserve' => false]);
});

test('a suspended shop board is not found', function () {
    $shop = Shop::factory()->suspended()->create();

    $this->getJson(route('api.v1.shops.show', $shop))->assertNotFound();
});

// Specials

test('today\'s specials skip sold-out dishes', function () {
    $shop = apiShop();
    apiDish($shop, 'Jhol Momo', ['is_special' => true]);
    apiDish($shop, 'Buff Momo', ['is_special' => true, 'status' => ItemStatus::SoldOut]);
    apiDish($shop, 'Milk Tea');

    $this->getJson(route('api.v1.specials.index'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Jhol Momo')
        ->assertJsonPath('data.0.shop.slug', 'momo-ghar');
});

// Reservations

test('a customer can reserve an available dish', function () {
    $shop = apiShop();
    $item = apiDish($shop, 'Jhol Momo');

    $response = $this->postJson(route('api.v1.reservations.store', $shop), reservePayload($item))
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.quantity', 2)
        ->assertJsonPath('data.dish.name', 'Jhol Momo')
        ->assertJsonMissingPath('data.customer_phone');

    $saved = Reservation::query()->where('public_token', $response->json('data.token'))->firstOrFail();

    expect($saved->customer_phone)->toBe('9841234567');
});

test('a sold-out dish cannot be reserved', function () {
    $shop = apiShop();
    $item = apiDish($shop, 'Jhol Momo', ['status' => ItemStatus::SoldOut]);

    $this->postJson(route('api.v1.reservations.store', $shop), reservePayload($item))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('item_id');
});

test('a dish from another shop cannot be reserved', function () {
    $shop = apiShop();
    $otherItem = apiDish(Shop::factory()->create(), 'Other Momo');

    $this->postJson(route('api.v1.reservations.store', $shop), reservePayload($otherItem))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('item_id');
});

test('a visitor can make only 5 reservations in 10 minutes', function () {
    $shop = apiShop();
    $item = apiDish($shop, 'Jhol Momo');

    foreach (range(1, 5) as $i) {
        $this->postJson(route('api.v1.reservations.store', $shop), reservePayload($item))->assertCreated();
    }

    $this->postJson(route('api.v1.reservations.store', $shop), reservePayload($item))
        ->assertTooManyRequests();
});

test('a reservation status can be read with its token', function () {
    $shop = apiShop();
    $item = apiDish($shop, 'Jhol Momo');
    $reservation = Reservation::factory()->for($shop)->for($item)->confirmed()->create(['board_date' => '2026-11-05']);

    $this->getJson(route('api.v1.reservations.show', $reservation->public_token))
        ->assertOk()
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.shop.name', 'Momo Ghar')
        ->assertJsonMissingPath('data.customer_phone');
});

test('unknown and old reservation links are not found', function () {
    $this->getJson(route('api.v1.reservations.show', 'not-a-real-token'))->assertNotFound();

    $old = Reservation::factory()->create(['board_date' => '2026-11-01']);

    $this->getJson(route('api.v1.reservations.show', $old->public_token))->assertNotFound();
});
