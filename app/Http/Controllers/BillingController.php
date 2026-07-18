<?php

namespace App\Http\Controllers;

use App\Actions\VoidOrderItemAction;
use App\Models\OrderItem;
use App\Support\ManagerPin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BillingController extends Controller
{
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
