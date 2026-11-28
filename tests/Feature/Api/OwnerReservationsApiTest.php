<?php

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Item;
use App\Models\Reservation;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    // 11:45 am in Kathmandu on 5 Nov.
    $this->travelTo(Carbon::parse('2026-11-05 06:00:00', 'UTC'));

    $this->owner = User::factory()->create();
    $this->owner->assignRole(UserRole::ShopOwner);
    $this->shop = Shop::factory()->for($this->owner, 'owner')->create();
    $this->item = Item::factory()->for($this->shop)->create(['name' => 'Jhol Momo']);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function inboxReservation(Shop $shop, Item $item, array $attributes = []): Reservation
{
    return Reservation::factory()->for($shop)->for($item)->create($attributes + ['board_date' => '2026-11-05']);
}

test('the owner api needs a token', function () {
    $this->getJson(route('api.v1.owner.reservations.index'))->assertUnauthorized();
});

test('only shop owners can use the owner api', function () {
    $admin = User::factory()->create();
    $admin->assignRole(UserRole::Admin);
    Sanctum::actingAs($admin);

    $this->getJson(route('api.v1.owner.reservations.index'))->assertForbidden();
});

test('the inbox lists my shop\'s reservations for today, new first, with the phone', function () {
    inboxReservation($this->shop, $this->item, ['customer_name' => 'Hari', 'status' => ReservationStatus::Confirmed]);
    inboxReservation($this->shop, $this->item, ['customer_name' => 'Sita', 'customer_phone' => '9841234567', 'quantity' => 2]);
    Reservation::factory()->create(['customer_name' => 'Other Shop Customer']);

    Sanctum::actingAs($this->owner);

    $this->getJson(route('api.v1.owner.reservations.index'))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.customer.name', 'Sita')
        ->assertJsonPath('data.0.status', 'pending')
        ->assertJsonPath('data.0.customer.phone', '9841234567')
        ->assertJsonPath('data.0.dish.name', 'Jhol Momo')
        ->assertJsonMissing(['name' => 'Other Shop Customer']);
});

test('the inbox can show the last 7 days', function () {
    inboxReservation($this->shop, $this->item);
    inboxReservation($this->shop, $this->item, ['board_date' => '2026-11-01']);

    Sanctum::actingAs($this->owner);

    $this->getJson(route('api.v1.owner.reservations.index'))->assertJsonCount(1, 'data');
    $this->getJson(route('api.v1.owner.reservations.index', ['days' => 7]))->assertJsonCount(2, 'data');
});

test('the owner can confirm, collect and decline', function () {
    $a = inboxReservation($this->shop, $this->item);
    $b = inboxReservation($this->shop, $this->item);

    Sanctum::actingAs($this->owner);

    $this->postJson(route('api.v1.owner.reservations.confirm', $a->id))
        ->assertOk()
        ->assertJsonPath('data.status', 'confirmed');

    $this->postJson(route('api.v1.owner.reservations.collected', $a->id))
        ->assertOk()
        ->assertJsonPath('data.status', 'collected');

    $this->postJson(route('api.v1.owner.reservations.decline', $b->id), ['reason' => 'sold_out'])
        ->assertOk()
        ->assertJsonPath('data.status', 'declined')
        ->assertJsonPath('data.decline_reason', 'sold_out');
});

test('a wrong decline reason or a skipped step is refused', function () {
    $r = inboxReservation($this->shop, $this->item);

    Sanctum::actingAs($this->owner);

    $this->postJson(route('api.v1.owner.reservations.decline', $r->id), ['reason' => 'bored'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('reason');

    // Collecting a reservation that was never confirmed is not allowed.
    $this->postJson(route('api.v1.owner.reservations.collected', $r->id))->assertStatus(409);

    expect($r->fresh()->status)->toBe(ReservationStatus::Pending);
});

test('an owner cannot touch another shop\'s reservation', function () {
    $other = Reservation::factory()->create();

    Sanctum::actingAs($this->owner);

    $this->postJson(route('api.v1.owner.reservations.confirm', $other->id))->assertNotFound();

    expect($other->fresh()->status)->toBe(ReservationStatus::Pending);
});
