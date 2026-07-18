<?php

use App\Actions\GenerateInvoiceAction;
use App\Enums\InvoiceStatus;
use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Enums\SessionStatus;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Outlet;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

function uiBillableSession(Restaurant $restaurant, int $price = 200): TableSession
{
    $table = Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create();
    $session = TableSession::factory()->forTable($table)->create();
    $order = Order::factory()->forSession($session)->create(['status' => OrderStatus::Accepted]);
    OrderItem::factory()->forOrder($order)->create([
        'item_name_snapshot' => 'Paneer Tikka',
        'unit_price' => $price,
        'qty' => 1,
        'status' => OrderItemStatus::Accepted,
    ]);

    return $session;
}

it('renders the invoice with totals matching the invoice (one engine, three readers)', function () {
    $restaurant = Restaurant::factory()->create(['service_charge_pct' => 10, 'tax_mode' => 'gst']);
    $session = uiBillableSession($restaurant, 200);
    $invoice = (new GenerateInvoiceAction)->handle($session);

    $html = view('pdf.invoice', [
        'invoice' => $invoice->load('restaurant', 'session.table'),
        'lines' => $session->orders->flatMap->items,
    ])->render();

    expect($html)->toContain('230.00')          // total (200 + 20 service + 10 GST)
        ->and($html)->toContain($invoice->tax_breakup['cgst']) // 5.00
        ->and($html)->toContain('Paneer Tikka');
});

it('serves the invoice PDF to a manager', function () {
    $restaurant = Restaurant::factory()->create();
    $invoice = (new GenerateInvoiceAction)->handle(uiBillableSession($restaurant));
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create();

    $response = $this->actingAs($owner)->get(route('billing.pdf', $invoice));

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf');
});

it('lets reception generate a bill and settle it, closing the session', function () {
    Event::fake();
    $restaurant = Restaurant::factory()->create();
    $session = uiBillableSession($restaurant);
    $this->actingAs(User::factory()->forRestaurant($restaurant)->role('receptionist')->create());

    Livewire::test('reception-board')
        ->call('openBill', $session->id)
        ->call('settle', 'cash');

    $invoice = Invoice::withoutGlobalScopes()->where('session_id', $session->id)->first();

    expect($invoice->status)->toBe(InvoiceStatus::Paid)
        ->and($session->fresh()->status)->toBe(SessionStatus::Closed);
});

it('shows the Z-report to an owner and blocks a waiter', function () {
    $restaurant = Restaurant::factory()->create();
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create();
    $waiter = User::factory()->forRestaurant($restaurant)->role('waiter')->create();

    $this->actingAs($owner)->get(route('reports.z'))->assertOk()->assertSee('Z-Report');
    $this->actingAs($waiter)->get(route('reports.z'))->assertForbidden();
});
