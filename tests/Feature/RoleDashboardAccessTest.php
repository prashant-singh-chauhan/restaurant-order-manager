<?php

use App\Models\Restaurant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

/**
 * @return array<string, string> role => its own dashboard path
 */
function roleDashboardMap(): array
{
    return [
        'owner' => '/owner',
        'receptionist' => '/reception',
        'kitchen' => '/kitchen',
        'waiter' => '/waiter',
        'super-admin' => '/admin',
    ];
}

function staffForRole(string $role, Restaurant $restaurant): User
{
    return $role === 'super-admin'
        ? User::factory()->role('super-admin')->create()
        : User::factory()->forRestaurant($restaurant)->role($role)->create();
}

it('lets each role reach its own dashboard', function () {
    $restaurant = Restaurant::factory()->create();

    foreach (roleDashboardMap() as $role => $path) {
        $this->actingAs(staffForRole($role, $restaurant))->get($path)->assertOk();
    }
});

it('blocks each role from every other role\'s dashboard', function () {
    $restaurant = Restaurant::factory()->create();
    $map = roleDashboardMap();

    foreach ($map as $role => $ownPath) {
        $user = staffForRole($role, $restaurant);

        foreach ($map as $otherRole => $otherPath) {
            if ($otherRole === $role) {
                continue;
            }

            $this->actingAs($user)->get($otherPath)->assertForbidden();
        }
    }
});
