<?php

namespace App\Http\Controllers;

use App\Actions\GenerateInvoiceAction;
use App\Actions\PlaceOrderRoundAction;
use App\Actions\PrepareBillAction;
use App\Actions\RequestBillAction;
use App\Actions\RequestService;
use App\Enums\ServiceRequestType;
use App\Enums\SessionStatus;
use App\Exceptions\AiCreditsExhaustedException;
use App\Http\Resources\OrderResource;
use App\Http\Resources\TableSessionResource;
use App\Models\MenuItem;
use App\Models\TableSession;
use App\Services\MenuAssistant;
use App\Services\MenuService;
use App\Services\UpsellService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Guest API v1 (spec §7). Every action operates on the cookie-resolved session
 * only — there is no session id in any route, so a guest can only ever touch
 * their own tab.
 */
class GuestApiController extends Controller
{
    public function __construct(private readonly MenuService $menu) {}

    /**
     * The cached menu read model for the session's restaurant.
     */
    public function menu(Request $request): JsonResponse
    {
        $session = $this->resolveSession($request);

        return response()->json(
            $this->menu->forRestaurant($session->restaurant, $request->query('locale'))
        );
    }

    /**
     * The session with its rounds and live totals.
     */
    public function session(Request $request): TableSessionResource
    {
        $session = $this->resolveSession($request);
        $session->load('table', 'restaurant', 'orders.items');

        return new TableSessionResource($session);
    }

    /**
     * @return AnonymousResourceCollection<int, OrderResource>
     */
    public function rounds(Request $request): AnonymousResourceCollection
    {
        $session = $this->resolveSession($request);

        return OrderResource::collection(
            $session->orders()->with('items')->orderBy('round_no')->get()
        );
    }

    /**
     * Place an order round into the tab (re-order into the same session).
     */
    public function placeRound(Request $request, PlaceOrderRoundAction $action): OrderResource
    {
        $session = $this->resolveSession($request);

        abort_unless($session->isOpen(), 422, 'This tab is no longer open for orders.');

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_uuid' => ['required', 'uuid'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.variant_id' => ['nullable', 'integer'],
            'items.*.addon_ids' => ['nullable', 'array'],
            'items.*.addon_ids.*' => ['integer'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $idempotencyKey = $request->header('Idempotency-Key') ?? $request->input('idempotency_key');
        abort_unless(is_string($idempotencyKey) && $idempotencyKey !== '', 422, 'Missing Idempotency-Key.');

        $order = $action->handle(
            $session,
            $validated['items'],
            $idempotencyKey,
            notes: $validated['notes'] ?? null,
        );

        return new OrderResource($order);
    }

    /**
     * The guest asks for the bill — the tab freezes and reception is notified.
     */
    public function requestBill(Request $request, RequestBillAction $action): JsonResponse
    {
        $session = $this->resolveSession($request);

        $action->handle($session);

        return response()->json(['status' => SessionStatus::BillRequested->value], 200);
    }

    /**
     * Open a Razorpay checkout for the whole tab. Freezes the tab (bill request),
     * generates the invoice, and pre-creates the gateway order so checkout opens
     * with no further server calls. 503 when online payment isn't configured.
     */
    public function paymentIntent(
        Request $request,
        RequestBillAction $requestBill,
        GenerateInvoiceAction $generate,
        PrepareBillAction $prepare,
    ): JsonResponse {
        $session = $this->resolveSession($request);

        abort_unless(filled(config('services.razorpay.key')), 503, 'Online payment is unavailable.');

        if ($session->status === SessionStatus::Open) {
            $requestBill->handle($session);
        }

        $invoice = $prepare->handle($generate->handle($session));

        return response()->json([
            'key' => config('services.razorpay.key'),
            'order_id' => $invoice->gateway_order_id,
            'amount' => $invoice->total,
            'invoice_uuid' => $invoice->uuid,
            'restaurant' => $session->restaurant->name,
        ]);
    }

    /**
     * A guest calls for service (waiter / water / cutlery / cleanup).
     */
    public function requestService(Request $request, RequestService $action): JsonResponse
    {
        $session = $this->resolveSession($request);

        $validated = $request->validate([
            'type' => ['required', Rule::enum(ServiceRequestType::class)],
        ]);

        $action->handle($session, ServiceRequestType::from($validated['type']));

        return response()->json(['status' => 'requested'], 201);
    }

    /**
     * The menu assistant — grounded strictly in this restaurant's menu, refuses
     * off-menu questions. Only available on an AI plan.
     */
    public function assistant(Request $request, MenuAssistant $assistant): JsonResponse
    {
        $session = $this->resolveSession($request);

        abort_unless($session->restaurant->hasFeature('ai'), 404);

        $validated = $request->validate(['question' => ['required', 'string', 'max:500']]);

        try {
            return response()->json($assistant->ask($session->restaurant, $validated['question']));
        } catch (AiCreditsExhaustedException) {
            return response()->json([
                'answer' => __('Our menu assistant is taking a short break — please ask a staff member.'),
                'on_topic' => false,
                'recommendations' => [],
            ]);
        }
    }

    /**
     * "Goes well with…" suggestions for the current cart, from order history.
     */
    public function upsell(Request $request, UpsellService $upsell): JsonResponse
    {
        $session = $this->resolveSession($request);

        $validated = $request->validate([
            'item_uuids' => ['required', 'array', 'max:20'],
            'item_uuids.*' => ['uuid'],
        ]);

        $ids = MenuItem::withoutGlobalScopes()
            ->where('restaurant_id', $session->restaurant_id)
            ->whereIn('uuid', $validated['item_uuids'])
            ->pluck('id')
            ->all();

        $suggestions = $upsell->suggestFor($session->restaurant_id, $ids)
            ->map(fn (MenuItem $item) => [
                'uuid' => $item->uuid,
                'name' => $item->translate('name'),
                'price' => $item->priceFor(),
            ])
            ->all();

        return response()->json(['suggestions' => $suggestions]);
    }

    private function resolveSession(Request $request): TableSession
    {
        $session = $request->attributes->get('guestSession');

        abort_unless($session instanceof TableSession, 401);

        return $session;
    }
}
