<?php

use App\Http\Middleware\ResolveGuestSession;
use App\Models\Table;
use App\Models\TableSession;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('opens a session and sets the device cookie when scanning a free table', function () {
    $table = Table::factory()->create();

    $this->get($table->qrUrl())
        ->assertRedirect(route('guest.session'))
        ->assertCookie(ResolveGuestSession::COOKIE);

    $session = TableSession::withoutGlobalScopes()->where('table_id', $table->id)->first();

    expect($session)->not->toBeNull()
        ->and($session->status->value)->toBe('open')
        ->and($session->devices()->count())->toBe(1)
        ->and($table->fresh()->status->value)->toBe('occupied');
});

it('shows the session to a device holding a valid cookie', function () {
    $table = Table::factory()->create(['name' => 'T-01']);
    TableSession::factory()->forTable($table)->withToken('valid-token')->create(['share_code' => '4321']);

    $this->withUnencryptedCookie(ResolveGuestSession::COOKIE, 'valid-token')
        ->get('/g')
        ->assertOk()
        ->assertSee('T-01')
        ->assertSee('4321');
});

it('rejects a guest with no cookie', function () {
    $this->get('/g')->assertUnauthorized();
});

it('rejects a tampered or unknown cookie', function () {
    TableSession::factory()->withToken('real-token')->create();

    $this->withUnencryptedCookie(ResolveGuestSession::COOKIE, 'not-the-real-token')
        ->get('/g')
        ->assertUnauthorized();
});

it('resolves only the cookie holder\'s own session, never another table\'s', function () {
    $sessionA = TableSession::factory()->withToken('token-a')->create();
    $sessionB = TableSession::factory()->withToken('token-b')->create();

    // Cookie A resolves session A; there is no endpoint that accepts a session id,
    // so session B is simply unreachable with cookie A — isolation by construction.
    $this->withUnencryptedCookie(ResolveGuestSession::COOKIE, 'token-a')
        ->get('/g')
        ->assertOk()
        ->assertSee($sessionA->table->name)
        ->assertDontSee($sessionB->table->name);
});

it('does not resolve a closed session', function () {
    TableSession::factory()->withToken('closed-token')->closed()->create();

    $this->withUnencryptedCookie(ResolveGuestSession::COOKIE, 'closed-token')
        ->get('/g')
        ->assertUnauthorized();
});

it('routes a scan of an occupied table to the join screen', function () {
    $table = Table::factory()->create();
    TableSession::factory()->forTable($table)->withToken('someone-else')->create();

    $this->get($table->qrUrl())->assertRedirect(route('guest.join', ['table' => $table->uuid]));
});

it('resumes the same session when the holder re-scans', function () {
    $table = Table::factory()->create();
    TableSession::factory()->forTable($table)->withToken('mine')->create();

    $this->withUnencryptedCookie(ResolveGuestSession::COOKIE, 'mine')
        ->get($table->qrUrl())
        ->assertRedirect(route('guest.session'));

    expect(TableSession::withoutGlobalScopes()->where('table_id', $table->id)->count())->toBe(1);
});

it('joins an occupied table with the correct share code and authorises a new device', function () {
    $table = Table::factory()->create();
    $session = TableSession::factory()->forTable($table)->withToken('opener')->create(['share_code' => '1234']);

    $this->post(route('guest.join.store', ['table' => $table->uuid]), ['share_code' => '1234'])
        ->assertRedirect(route('guest.session'))
        ->assertCookie(ResolveGuestSession::COOKIE);

    expect($session->devices()->count())->toBe(2); // opener + joiner, one tab
});

it('refuses a wrong share code and adds no device', function () {
    $table = Table::factory()->create();
    $session = TableSession::factory()->forTable($table)->withToken('opener')->create(['share_code' => '1234']);

    $this->from(route('guest.join', ['table' => $table->uuid]))
        ->post(route('guest.join.store', ['table' => $table->uuid]), ['share_code' => '9999'])
        ->assertSessionHasErrors('share_code');

    expect($session->devices()->count())->toBe(1);
});
