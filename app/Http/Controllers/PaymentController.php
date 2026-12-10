<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Payment;
use App\Models\SubscriptionCycle;
use App\Support\Money;
use App\Support\OrderPaymentRecorder;
use App\Support\SubscriptionCyclePaymentRecorder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function index(Request $request): View
    {
        $tile = array_key_exists((string) $request->get('tile'), self::TILES) ? $request->get('tile') : null;
        $when = array_key_exists((string) $request->get('when'), self::PERIODS) ? $request->get('when') : 'all';

        $inPeriod = fn ($q) => match ($when) {
            'today' => $q->whereDate('payments.created_at', today()),
            'week' => $q->where('payments.created_at', '>=', now()->startOfWeek()),
            'month' => $q->where('payments.created_at', '>=', now()->startOfMonth()),
            default => $q,
        };

        // Money in: a fully refunded payment no longer counts.
        $takings = fn ($from) => Payment::where('status', '!=', 'refunded')->where('created_at', '>=', $from);
        $summary = [
            'today' => [(float) $takings(today())->sum('amount'), $takings(today())->count(), $takings(today())->where('credit_applied', '>', 0)->count()],
            'week' => [(float) $takings(now()->startOfWeek())->sum('amount'), $takings(now()->startOfWeek())->count()],
            'month' => [(float) $takings(now()->startOfMonth())->sum('amount'), $takings(now()->startOfMonth())->count()],
            'split' => $takings(now()->startOfMonth())->selectRaw('method, SUM(amount) AS total')->groupBy('method')->pluck('total', 'method')->map(fn ($v) => (float) $v),
        ];

        $tiles = collect(self::TILES)->map(function ($label, $key) use ($inPeriod) {
            $q = self::applyTile($inPeriod(Payment::query()), $key);

            return ['count' => (clone $q)->count(), 'sum' => (float) $q->sum('amount')];
        })->all();
        $allInPeriod = $inPeriod(Payment::query());
        $tiles = ['all' => ['count' => (clone $allInPeriod)->count(), 'sum' => (float) $allInPeriod->sum('amount')]] + $tiles;

        $payments = Payment::with(['order.customer', 'subscription.customer', 'subscriptionCycle'])
            ->tap($inPeriod)
            ->when($tile, fn ($q) => self::applyTile($q, $tile))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->get('status')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->get('q').'%';
                $q->where(function ($sub) use ($term) {
                    $sub->whereHas('order.customer', fn ($c) => $c->where('full_name', 'like', $term))
                        ->orWhereHas('subscription.customer', fn ($c) => $c->where('full_name', 'like', $term))
                        ->orWhereHas('order', fn ($o) => $o->where('order_number', 'like', $term));
                });
            })
            ->latest()
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('payments.index', compact('payments', 'tiles', 'tile', 'when', 'summary'));
    }

    /** The filter tiles: one per payment method, plus refunds. */
    public const TILES = ['cash' => 'Cash', 'wave' => 'Wave', 'aps' => 'APS', 'other' => 'Other', 'refunds' => 'Refunds'];

    public const PERIODS = ['today' => 'Today', 'week' => 'This week', 'month' => 'This month', 'all' => 'All time'];

    /**
     * @param  Builder<Payment>  $query
     * @return Builder<Payment>
     */
    private static function applyTile($query, string $tile)
    {
        return $tile === 'refunds'
            ? $query->where('status', '!=', 'completed')
            : $query->where('method', $tile);
    }

    /**
     * Closes (all or part of) an order's balance after the Terminal collected
     * less than the full total at drop-off. trg_payments_cap_guard is still
     * the real backstop against overshooting; the balanceDue() checks here
     * are just so staff see a clear message instead of a raw DB error.
     *
     * A subscription order's own balance is normally 0 -- its flat monthly
     * fee lives on the cycle instead -- so this settles the order's own
     * balance first if it has one (e.g. a cycle-overage charge), otherwise
     * falls back to the cycle, same preference OrderController::advanceToCollection()
     * uses. Without this, the order page's "Record Payment" would only ever
     * work for walk-in orders, even though it's the button shown here.
     */
    public function record(Request $request, Order $order, OrderPaymentRecorder $recorder, SubscriptionCyclePaymentRecorder $cycleRecorder): RedirectResponse
    {
        // Paying an order is as much "acting on it" as advancing or
        // cancelling it, so it has the same assignment boundary.
        abort_unless($order->isAccessibleBy(auth()->user()), 403, 'This order is not assigned to you.');

        $validated = $request->validate([
            'credit_applied' => ['nullable', 'numeric', 'min:0', Money::maxRule()],
            'amount' => ['required', 'numeric', 'min:0', Money::maxRule()],
            'method' => [$request->float('amount') > 0 ? 'required' : 'nullable', 'in:cash,wave,aps,other'],
            'method_note' => ['required_if:method,other', 'nullable', 'string', 'max:255'],
        ]);

        try {
            // A cancelled order's own remaining balance is never directly
            // payable here -- that service was never rendered, so there's
            // nothing to collect on (see Order::balanceDue()'s docblock).
            // The cycle's own balance (if any) is unaffected -- it's
            // independent money for service already rendered elsewhere in
            // the same cycle, so that fallback stays exactly as it was.
            if ($order->status !== 'cancelled' && $order->balanceDue() > 0) {
                $recorder->record($order, $validated);
            } elseif ($cycle = $order->subscriptionCycle()) {
                $cycleRecorder->record($cycle, $validated);
            } else {
                throw new \RuntimeException($order->status === 'cancelled'
                    ? 'This order was cancelled — its balance is no longer collectible.'
                    : 'This order is already fully paid.');
            }
        } catch (\RuntimeException $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        }

        return back()->with('status', 'Payment recorded.');
    }

    /**
     * Same as record() above, but for a subscription cycle's flat price
     * directly -- it isn't attached to any one collection's order, since
     * every collection in the cycle shares the same balance.
     */
    public function recordForCycle(Request $request, SubscriptionCycle $subscriptionCycle, SubscriptionCyclePaymentRecorder $recorder): RedirectResponse
    {
        $validated = $request->validate([
            'credit_applied' => ['nullable', 'numeric', 'min:0', Money::maxRule()],
            'amount' => ['required', 'numeric', 'min:0', Money::maxRule()],
            'method' => [$request->float('amount') > 0 ? 'required' : 'nullable', 'in:cash,wave,aps,other'],
            'method_note' => ['required_if:method,other', 'nullable', 'string', 'max:255'],
        ]);

        try {
            $recorder->record($subscriptionCycle, $validated);
        } catch (\RuntimeException $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        }

        return back()->with('status', 'Payment recorded.');
    }
}
