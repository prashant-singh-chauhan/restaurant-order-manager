<?php

use App\Models\ActivityLog;
use App\Models\Outlet;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

function tableOwner(Restaurant $restaurant): User
{
    return User::factory()->forRestaurant($restaurant)->role('owner')->create();
}

function tableFor(Restaurant $restaurant): Table
{
    return Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create();
}

it('serves the QR as SVG to the owner', function () {
    $restaurant = Restaurant::factory()->create();
    $table = tableFor($restaurant);

    $response = $this->actingAs(tableOwner($restaurant))->get("/tables/{$table->uuid}/qr.svg");

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('image/svg+xml')
        ->and($response->getContent())->toContain('<svg');
});

it('does not serve another tenant\'s QR', function () {
    $restaurantA = Restaurant::factory()->create();
    $tableB = tableFor(Restaurant::factory()->create());

    $this->actingAs(tableOwner($restaurantA))->get("/tables/{$tableB->uuid}/qr.svg")->assertNotFound();
});

it('blocks non-owners from table management', function () {
    $restaurant = Restaurant::factory()->create();
    $table = tableFor($restaurant);
    $waiter = User::factory()->forRestaurant($restaurant)->role('waiter')->create();

    $this->actingAs($waiter)->get("/tables/{$table->uuid}/qr.svg")->assertForbidden();
});

it('bulk-creates a run of zero-padded tables with distinct UUIDs', function () {
    $restaurant = Restaurant::factory()->create();
    $outlet = Outlet::factory()->forRestaurant($restaurant)->create();

    $this->actingAs(tableOwner($restaurant))->post('/tables/bulk', [
        'outlet_id' => $outlet->id,
        'prefix' => 'T-',
        'from' => 1,
        'to' => 20,
        'zone' => 'Ground',
        'seats' => 4,
    ])->assertRedirect();

    $tables = Table::withoutGlobalScopes()->where('outlet_id', $outlet->id)->get();

    expect($tables)->toHaveCount(20)
        ->and($tables->pluck('uuid')->unique())->toHaveCount(20)
        ->and($tables->pluck('name'))->toContain('T-01')->toContain('T-20');
});

it('generates a tent-card PDF', function () {
    $restaurant = Restaurant::factory()->create();
    $table = tableFor($restaurant);

    $response = $this->actingAs(tableOwner($restaurant))->get("/tables/{$table->uuid}/tent-card.pdf");

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf');
});

it('embeds the QR in the tent-card PDF (not a blank card)', function () {
    $table = Table::factory()->create();
    $qrImg = 'data:image/svg+xml;base64,'.base64_encode(
        QrCode::format('svg')->size(420)->generate($table->qrUrl())
    );

    $withQr = Pdf::loadView('pdf.tent-card', ['table' => $table, 'qrImg' => $qrImg])->output();
    $withoutQr = Pdf::loadView('pdf.tent-card', ['table' => $table, 'qrImg' => null])->output();

    // The QR's vector paths add material content — a blank card is a silent failure (Finding 4).
    expect(strlen($withQr))->toBeGreaterThan(strlen($withoutQr) + 1000);
});

it('generates a QR sheet PDF for all tables', function () {
    $restaurant = Restaurant::factory()->create();
    $outlet = Outlet::factory()->forRestaurant($restaurant)->create();
    Table::factory()->forOutlet($outlet)->count(3)->create();

    $response = $this->actingAs(tableOwner($restaurant))->get('/tables/qr-sheet.pdf');

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf');
});

it('regenerates a QR, audits it, and kills the old print', function () {
    $restaurant = Restaurant::factory()->create();
    $table = tableFor($restaurant);
    $oldUrl = $table->qrUrl();

    $this->actingAs(tableOwner($restaurant))->post("/tables/{$table->uuid}/regenerate")->assertRedirect();

    expect($table->fresh()->qr_signature_version)->toBe(2)
        ->and(ActivityLog::withoutGlobalScopes()->where('action', 'table.qr_regenerated')->count())->toBe(1);

    $this->get($oldUrl)->assertForbidden();
});
