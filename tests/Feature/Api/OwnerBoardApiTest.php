<?php

use App\Enums\ItemStatus;
use App\Enums\UserRole;
use App\Models\BoardUpdate;
use App\Models\DailyStatus;
use App\Models\Item;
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

    Sanctum::actingAs($this->owner);
});

function todayRow(Item $item): ?DailyStatus
{
    return $item->dailyStatuses()->where('board_date', '2026-11-05')->first();
}

test('my board lists the dishes still on the menu', function () {
    Item::factory()->for($this->shop)->create(['name' => 'Jhol Momo']);
    Item::factory()->for($this->shop)->archived()->create(['name' => 'Old Dish']);

    $this->getJson(route('api.v1.owner.board.show'))
        ->assertOk()
        ->assertJsonPath('data.date', '2026-11-05')
        ->assertJsonPath('data.specials.max', 3)
        ->assertJsonCount(1, 'data.dishes')
        ->assertJsonPath('data.dishes.0.name', 'Jhol Momo');
});

test('an owner can set a dish\'s status and price for today', function () {
    $item = Item::factory()->for($this->shop)->create();

    $this->patchJson(route('api.v1.owner.items.today', $item->id), ['status' => 'low', 'price' => 160])
        ->assertOk()
        ->assertJsonPath('data.status', 'low')
        ->assertJsonPath('data.price', 160);

    expect(todayRow($item)?->status)->toBe(ItemStatus::Low)
        ->and(todayRow($item)?->price)->toBe(160)
        ->and(BoardUpdate::query()->where('shop_id', $this->shop->id)->where('board_date', '2026-11-05')->exists())->toBeTrue();
});

test('a bad status or price is refused', function () {
    $item = Item::factory()->for($this->shop)->create();

    $this->patchJson(route('api.v1.owner.items.today', $item->id), ['status' => 'tasty', 'price' => -5])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status', 'price']);
});

test('an owner can star a dish as a special with a note, and unstar it', function () {
    $item = Item::factory()->for($this->shop)->create();

    $this->patchJson(route('api.v1.owner.items.today', $item->id), ['is_special' => true, 'special_note' => 'Fresh batch'])
        ->assertOk()
        ->assertJsonPath('data.is_special', true)
        ->assertJsonPath('data.special_note', 'Fresh batch')
        ->assertJsonPath('specials.count', 1);

    $this->patchJson(route('api.v1.owner.items.today', $item->id), ['is_special' => false])
        ->assertOk()
        ->assertJsonPath('data.is_special', false);
});

test('a fourth special is refused and nothing is saved', function () {
    $items = Item::factory()->for($this->shop)->count(4)->create();

    foreach ($items->take(3) as $item) {
        DailyStatus::factory()->for($item)->create(['board_date' => '2026-11-05', 'is_special' => true]);
    }

    $this->patchJson(route('api.v1.owner.items.today', $items[3]->id), ['is_special' => true, 'status' => 'sold_out'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('is_special');

    expect(todayRow($items[3]))->toBeNull();
});

test('an owner cannot change another shop\'s or an archived dish', function () {
    $other = Item::factory()->create();
    $archived = Item::factory()->for($this->shop)->archived()->create();

    $this->patchJson(route('api.v1.owner.items.today', $other->id), ['status' => 'sold_out'])->assertNotFound();
    $this->patchJson(route('api.v1.owner.items.today', $archived->id), ['status' => 'sold_out'])->assertNotFound();

    expect(todayRow($other))->toBeNull();
});

test('copy yesterday copies yesterday\'s board onto today', function () {
    $items = Item::factory()->for($this->shop)->count(2)->create();

    foreach ($items as $item) {
        DailyStatus::factory()->for($item)->create(['board_date' => '2026-11-04', 'status' => ItemStatus::Low, 'price' => 120]);
    }

    $this->postJson(route('api.v1.owner.board.copy-yesterday'))
        ->assertOk()
        ->assertJsonPath('copied', 2);

    expect(todayRow($items[0])?->status)->toBe(ItemStatus::Low)
        ->and(todayRow($items[1])?->price)->toBe(120);
});

test('all available marks every dish available', function () {
    $items = Item::factory()->for($this->shop)->count(3)->create();

    $this->postJson(route('api.v1.owner.board.all-available'))
        ->assertOk()
        ->assertJsonPath('updated', 3);

    foreach ($items as $item) {
        expect(todayRow($item)?->status)->toBe(ItemStatus::Available);
    }
});
