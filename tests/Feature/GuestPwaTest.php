<?php

use App\Http\Middleware\ResolveGuestSession;
use App\Models\Table;
use App\Models\TableSession;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('renders the guest ordering PWA shell for a valid session', function () {
    $table = Table::factory()->create(['name' => 'T-01']);
    TableSession::factory()->forTable($table)->withToken('tok')->create(['share_code' => '5678']);

    $this->withUnencryptedCookie(ResolveGuestSession::COOKIE, 'tok')
        ->get('/g')
        ->assertOk()
        ->assertSee('T-01')
        ->assertSee('5678')
        ->assertSee('guestMenu'); // the Alpine root that drives the menu/cart
});

it('closes idle sessions and frees their tables, leaving fresh ones open', function () {
    $staleTable = Table::factory()->create(['status' => 'occupied']);
    $stale = TableSession::factory()->forTable($staleTable)->create([
        'status' => 'open',
        'last_activity_at' => now()->subHours(5),
    ]);

    $freshTable = Table::factory()->create(['status' => 'occupied']);
    $fresh = TableSession::factory()->forTable($freshTable)->create([
        'status' => 'open',
        'last_activity_at' => now(),
    ]);

    $this->artisan('sessions:expire-stale', ['--minutes' => 180])->assertSuccessful();

    expect($stale->fresh()->status->value)->toBe('closed')
        ->and($staleTable->fresh()->status->value)->toBe('free')
        ->and($fresh->fresh()->status->value)->toBe('open')
        ->and($freshTable->fresh()->status->value)->toBe('occupied');
});
