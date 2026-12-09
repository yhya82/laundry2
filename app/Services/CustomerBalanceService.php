<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Subscription;
use App\Models\SubscriptionCycle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CustomerBalanceService
{
    public function hasOutstandingBalance(Customer $customer): bool
    {
        // Check balances belonging directly to orders.
        // Cancelled orders do not contribute their own balance.
        $hasUnpaidOrder = $customer->orders()
            ->where('status', '!=', 'cancelled')
            ->get()
            ->contains(
                fn (Order $order) => $order->balanceDue() > 0
            );

        if ($hasUnpaidOrder) {
            return true;
        }

        // Check each subscription cycle exactly once.
        // A cycle's monthly fee is shared across its collections.
        $hasUnpaidCycle = $customer->subscriptions()
            ->with('cycles')
            ->get()
            ->flatMap(
                fn (Subscription $subscription) => $subscription->cycles
            )
            ->contains(
                fn (SubscriptionCycle $cycle) => $cycle->balanceDue() > 0
            );

        return $hasUnpaidCycle;
    }

    /**
     * Everything the customer owes, OLDEST FIRST -- the same debts
     * hasOutstandingBalance() looks at (unpaid non-cancelled orders, unpaid
     * subscription cycles), itemised so staff can see where the total comes
     * from and so a payment can be spread oldest-first.
     *
     * @return Collection<int, array{type: string, model: Order|SubscriptionCycle, label: string, date: Carbon, due: float}>
     */
    public function outstandingItems(Customer $customer): Collection
    {
        $orders = $customer->orders()
            ->where('status', '!=', 'cancelled')
            ->get()
            ->filter(fn (Order $order) => $order->balanceDue() > 0)
            ->map(fn (Order $order) => [
                'type' => 'order',
                'model' => $order,
                'label' => 'Order '.$order->order_number,
                'date' => $order->created_at,
                'due' => $order->balanceDue(),
            ]);

        $cycles = $customer->subscriptions()
            ->with('cycles')
            ->get()
            ->flatMap(fn (Subscription $subscription) => $subscription->cycles)
            ->filter(fn (SubscriptionCycle $cycle) => $cycle->balanceDue() > 0)
            ->map(fn (SubscriptionCycle $cycle) => [
                'type' => 'cycle',
                'model' => $cycle,
                'label' => 'Subscription cycle '.$cycle->starts_on?->format('j M').' – '.$cycle->ends_on?->format('j M Y'),
                'date' => $cycle->starts_on ?? $cycle->created_at,
                'due' => $cycle->balanceDue(),
            ]);

        return $orders->concat($cycles)
            ->sortBy(fn (array $item) => $item['date']?->getTimestamp() ?? 0)
            ->values();
    }

    /**
     * Does the customer owe on a WALK-IN order (not just subscription fees)?
     * Owing only subscription fees still lets them record visits on their
     * running subscription; an unpaid walk-in order blocks that too.
     */
    public function owesOnWalkInOrders(Customer $customer): bool
    {
        return self::hasWalkInDebt($this->outstandingItems($customer));
    }

    /**
     * @param  Collection<int, array{type: string, model: Order|SubscriptionCycle, label: string, date: Carbon, due: float}>  $items  from outstandingItems()
     */
    public static function hasWalkInDebt(Collection $items): bool
    {
        return $items->contains(fn (array $item) => $item['type'] === 'order' && $item['model']->order_source === 'walk_in');
    }

    public function outstandingTotal(Customer $customer): float
    {
        return round($this->outstandingItems($customer)->sum('due'), 2);
    }

    /**
     * Everyone who owes, in one query instead of one per customer: the same
     * debts outstandingItems() counts (unpaid non-cancelled orders, unpaid
     * subscription cycles, paid = non-refunded payments, cycles also less
     * partial refunds), summed per customer. Biggest debt first.
     * Used by the dashboard's Outstanding Balance card.
     *
     * @return Collection<int, float> customer_id => total owed
     */
    public function debtorTotals(): Collection
    {
        $orders = DB::table('orders')
            ->where('orders.status', '!=', 'cancelled')
            ->selectRaw('orders.customer_id, ROUND(orders.total_amount - COALESCE((
                SELECT SUM(p.amount) FROM payments p WHERE p.order_id = orders.id AND p.status != ?
            ), 0), 2) AS due', ['refunded']);

        $cycles = DB::table('subscription_cycles')
            ->join('subscriptions', 'subscriptions.id', '=', 'subscription_cycles.subscription_id')
            ->selectRaw('subscriptions.customer_id, ROUND(subscription_cycles.monthly_price_snapshot - (COALESCE((
                SELECT SUM(p.amount) FROM payments p WHERE p.subscription_cycle_id = subscription_cycles.id AND p.status != ?
            ), 0) - COALESCE((
                SELECT SUM(r.amount) FROM refunds r JOIN payments p ON p.id = r.payment_id
                WHERE p.subscription_cycle_id = subscription_cycles.id AND p.status = ?
            ), 0)), 2) AS due', ['refunded', 'partially_refunded']);

        return DB::query()
            ->fromSub($orders->unionAll($cycles), 'debts')
            ->where('due', '>', 0)
            ->selectRaw('customer_id, SUM(due) AS total')
            ->groupBy('customer_id')
            ->orderByDesc('total')
            ->pluck('total', 'customer_id')
            ->map(fn ($total) => round((float) $total, 2));
    }
}
