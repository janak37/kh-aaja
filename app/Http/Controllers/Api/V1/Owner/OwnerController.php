<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Every owner endpoint works on the logged-in owner's own shop, and nothing else.
 */
abstract class OwnerController extends Controller
{
    protected function ownedShop(Request $request): Shop
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->hasRole(UserRole::ShopOwner), 403, 'Only shop owners can use this.');

        $shop = $user->shop;

        abort_if($shop === null, 403, 'Set up your shop first.');

        return $shop;
    }
}
