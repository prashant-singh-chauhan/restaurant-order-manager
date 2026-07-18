<?php

namespace App\Http\Controllers;

use App\Actions\VoidOrderItemAction;
use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Models\Invoice;
use App\Models\OrderItem;
use App\Services\ZReportService;
use App\Support\ManagerPin;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class BillingController extends Controller
{
    /**
     * The Z-report for the owner's restaurant over a date range (default: today).
     */
    public function zReport(Request $request, ZReportService $service): View
    {
        $from = $request->date('from') ?? now()->startOfDay();
        $to = $request->date('to') ?? now()->endOfDay();

        return view('reports.z', [
            'report' => $service->for($request->user()->restaurant, $from, $to),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ]);
    }

    /**
     * The invoice as a downloadable A4 PDF. Reads the invoice (which was built
     * from computeTotals) and its session line snapshots — so PDF == invoice ==
     * computeTotals, one engine, three readers.
     */
    public function pdf(Invoice $invoice): SymfonyResponse
    {
        $this->authorize('view', $invoice->restaurant);

        $filename = 'invoice-'.str_replace('/', '-', $invoice->invoice_no).'.pdf';

        return Pdf::loadView('pdf.invoice', $this->billData($invoice))->download($filename);
    }

    /**
     * The 80mm thermal-optimised bill for in-browser printing.
     */
    public function thermal(Invoice $invoice): View
    {
        $this->authorize('view', $invoice->restaurant);

        return view('billing.thermal', $this->billData($invoice));
    }

    /**
     * @return array{invoice: Invoice, lines: Collection<int, OrderItem>}
     */
    private function billData(Invoice $invoice): array
    {
        $invoice->load(['restaurant', 'session.table', 'session.orders.items']);

        $lines = $invoice->session->orders
            ->reject(fn ($order) => $order->status === OrderStatus::Rejected)
            ->flatMap->items
            ->reject(fn (OrderItem $item) => $item->status === OrderItemStatus::Voided)
            ->values();

        return ['invoice' => $invoice, 'lines' => $lines];
    }

    /**
     * Void a line item — requires a valid manager PIN. Any staff device can
     * reach this, but the void only proceeds if the PIN matches a manager of the
     * item's restaurant (403 otherwise).
     */
    public function voidItem(Request $request, OrderItem $item, VoidOrderItemAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'pin' => ['required', 'string'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $manager = ManagerPin::verify($item->restaurant, $validated['pin']);

        abort_unless($manager !== null, 403, 'A manager PIN is required to void an item.');

        $action->handle($item, $manager, $validated['reason'] ?? null);

        return back()->with('status', 'Item voided.');
    }
}
