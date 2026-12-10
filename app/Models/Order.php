<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    /**
     * Mirrors trg_orders_status_transition_guard exactly -- kept here so the
     * UI only ever offers the one valid next stage, never a jump. The
     * trigger is still the real enforcement; this just avoids the UI
     * offering something the DB would reject.
     */
    public const STAGE_SEQUENCE = [
        'received' => 'wash',
        'wash' => 'completed',
        'completed' => 'collection',
    ];

    public const TERMINAL_STATUSES = ['collection', 'cancelled'];

    protected $fillable = [
        'order_number',
        'customer_id',
        'collection_id',
        'washing_machine_id',
        'user_id',
        'assigned_to',
        'order_source',
        'subtotal',
        'discount',
        'discount_reason',
        'extra_charge',
        'extra_charge_reason',
        'cycle_overage_charge',
        'cancellation_reason',
        'collected_by_type',
        'collected_by_name',
        'collected_by_phone',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'extra_charge' => 'decimal:2',
            'cycle_overage_charge' => 'decimal:2',
            'total_amount' => 'decimal:2',
        ];
    }

    /**
     * withTrashed() -- a soft-deleted customer's past orders still need a
     * real customer to render/settle against (name display, store credit,
     * receiving a payment), not a silently-null relation.
     *
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /** @return BelongsTo<Collection, $this> */
    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class);
    }

    /** @return BelongsTo<WashingMachine, $this> */
    public function washingMachine(): BelongsTo
    {
        return $this->belongsTo(WashingMachine::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasMany<DamageRecord, $this> */
    public function damageRecords(): HasMany
    {
        return $this->hasMany(DamageRecord::class);
    }

    /** @return HasMany<OrderStatusHistory, $this> */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class);
    }

    /** @return HasMany<OrderPackageLine, $this> */
    public function packageLines(): HasMany
    {
        return $this->hasMany(OrderPackageLine::class);
    }

    /** @return HasOne<Receipt, $this> */
    public function receipt(): HasOne
    {
        return $this->hasOne(Receipt::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Purely informational -- see OrderController::assign() -- never gates
     * who can actually act on the order, only (when
     * order.assignment_enabled is on) who a view-only staff member sees it
     * in their own list at all.
     *
     * @return BelongsTo<User, $this>
     */
    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function nextStatus(): ?string
    {
        return self::STAGE_SEQUENCE[$this->status] ?? null;
    }

    /**
     * The order-assignment boundary in ONE place: with "assignment" switched
     * on in Settings, staff who can't assign orders may only act on orders
     * assigned to them. Used by every route that reaches an order by its id
     * (view, receipt, advance, cancel, pay, report damage).
     */
    public function isAccessibleBy(User $user): bool
    {
        if (Setting::get('order.assignment_enabled', 'false') !== 'true' || $user->can('orders.assign')) {
            return true;
        }

        return $this->assigned_to === $user->id;
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, self::TERMINAL_STATUSES, true);
    }

    /**
     * An order is "high" priority if any of its package lines used a
     * laundry package flagged high priority in the catalog. A subscription
     * order's one package line is never a real pick -- just an arbitrary
     * active package used as a placeholder to satisfy
     * order_package_lines.laundry_package_id (see the Terminal's
     * createSubscriptionLineItems()) -- so its priority is meaningless and
     * must not leak into this order's own priority.
     */
    public function priority(): string
    {
        if ($this->order_source === 'subscription') {
            return 'normal';
        }

        return $this->packageLines->contains(fn (OrderPackageLine $line) => $line->laundryPackage?->priority === 'high')
            ? 'high'
            : 'normal';
    }

    /**
     * Same '!= refunded' convention used everywhere else money is summed
     * (Dashboard, reports) -- a partially_refunded payment still means that
     * much was paid toward the order; only a fully refunded one doesn't.
     * Memoized per instance -- balanceDue()/paymentStatus()/
     * combinedPaymentStatus() all call this independently, and every caller
     * across the app only ever reads it before creating a new payment on
     * this instance within a request, never after, so a cached value never
     * goes stale in practice.
     */
    protected ?float $amountPaidCache = null;

    public function amountPaid(): float
    {
        return $this->amountPaidCache ??= (float) $this->payments()->where('status', '!=', 'refunded')->sum('amount');
    }

    /**
     * The true remaining amount, even once cancelled -- a partially-paid
     * order that gets cancelled still only had part of it collected, and
     * silently zeroing this out made it read as fully "paid" (see
     * paymentStatus() below) despite money never actually being settled.
     * Callers that offer to *collect* the remainder (Record Payment,
     * PaymentController::record()) are the ones responsible for refusing a
     * cancelled order specifically -- that service was never rendered, so
     * it's shown as the true balance but isn't payable through the normal
     * flow, unlike an ordinary unpaid order.
     */
    public function balanceDue(): float
    {
        return max(0, round($this->total_amount - $this->amountPaid(), 2));
    }

    /**
     * 'paid'/'partial'/'unpaid' -- reflects the true balanceDue() now, so a
     * cancelled order that was only partially paid correctly reads
     * 'partial', not 'paid'.
     */
    public function paymentStatus(): string
    {
        if ($this->balanceDue() <= 0) {
            return $this->amountPaid() > 0 ? 'paid' : 'unpaid';
        }

        return $this->amountPaid() > 0 ? 'partial' : 'unpaid';
    }

    /**
     * The actual amount still owed across both this order and (if any) its
     * subscription cycle -- balanceDue() alone is always 0 for a
     * subscription order, since the flat fee lives on the cycle, not the
     * order. Walk-in orders (no cycle) fall back to balanceDue() unchanged.
     *
     * This order's own share drops out entirely once cancelled -- that
     * service was never rendered, so it isn't real, actionable debt (see
     * balanceDue()'s own docblock). The cycle's share, if any, is
     * independent money for service already rendered elsewhere in the same
     * cycle, so it still counts regardless of this one order's status.
     */
    public function combinedBalanceDue(): float
    {
        $ownShare = $this->status !== 'cancelled' ? $this->balanceDue() : 0;

        return $ownShare + ($this->subscriptionCycle()?->balanceDue() ?? 0);
    }

    /**
     * Same as paymentStatus(), but folds in the subscription cycle's
     * balance too. A subscription order's own subtotal is always 0 -- the
     * flat monthly fee lives on the cycle -- so an order with no
     * over-allowance extra_charge would otherwise show "unpaid" here even
     * when the whole cycle is fully settled, contradicting the cycle-status
     * line shown alongside it. Walk-in orders (no cycle) fall back to
     * paymentStatus() unchanged.
     */
    public function combinedPaymentStatus(): string
    {
        $cycle = $this->subscriptionCycle();

        if (! $cycle) {
            return $this->paymentStatus();
        }

        $totalDue = $this->combinedBalanceDue();
        $totalPaid = $this->amountPaid() + $cycle->amountPaid();

        if ($totalDue <= 0) {
            return $totalPaid > 0 ? 'paid' : 'unpaid';
        }

        return $totalPaid > 0 ? 'partial' : 'unpaid';
    }

    /**
     * The billing cycle this collection's flat subscription fee actually
     * lives on -- null for walk-in orders, and for a legacy subscription
     * order that predates cycles (its own subtotal carries the price
     * instead, see the Terminal's submitSubscriptionCollection()).
     */
    public function subscriptionCycle(): ?SubscriptionCycle
    {
        return $this->collection?->subscriptionCycle;
    }

    /**
     * Who physically picked this order up -- the customer themself (their
     * own name, not a generic "Customer" label) or the recorded stand-in.
     * Null until the order actually reaches the collection stage.
     */
    public function collectedByDisplayName(): ?string
    {
        if ($this->collected_by_type === 'customer') {
            return $this->customer->full_name;
        }

        return $this->collected_by_type === 'other' ? $this->collected_by_name : null;
    }

    /**
     * What a damage report on this order can name: the clothes on its line
     * items, or the packages themselves when no clothes were listed. Empty
     * for an order with no line items at all, which keeps a free-text item.
     *
     * @return list<string>
     */
    public function damageItemOptions(): array
    {
        return array_keys($this->damageItemQuantities());
    }

    /**
     * Each item a damage report can name => [pieces on the order, pieces
     * still free to report]. A piece already covered by a report (unless
     * that report was rejected) can't be reported again.
     *
     * @return array<string, array{total: int, available: int}>
     */
    public function damageItemQuantities(): array
    {
        $this->loadMissing('packageLines.clothesLines');

        $clothes = $this->packageLines->flatMap(fn (OrderPackageLine $line) => $line->clothesLines
            ->map(fn (OrderClothesLine $c) => ['name' => trim((string) $c->item_name_snapshot), 'qty' => (int) $c->quantity]));

        $items = $clothes->isNotEmpty()
            ? $clothes
            : $this->packageLines->map(fn (OrderPackageLine $line) => ['name' => trim((string) $line->package_name_snapshot), 'qty' => (int) $line->quantity]);

        $reported = $this->damageRecords()
            ->where('status', '!=', 'rejected')
            ->selectRaw('item_description, SUM(quantity) AS pieces')
            ->groupBy('item_description')
            ->pluck('pieces', 'item_description');

        return $items->filter(fn ($item) => $item['name'] !== '')
            ->groupBy('name')
            ->map(function ($group, $name) use ($reported) {
                $total = max(1, (int) $group->sum('qty'));

                return ['total' => $total, 'available' => max(0, $total - (int) ($reported[$name] ?? 0))];
            })
            ->all();
    }

    /**
     * SQL twin of combinedBalanceDue(), for filtering and sorting a whole
     * list at once: this order's own remainder (0 once cancelled) plus its
     * subscription cycle's remainder (cycle payments less partial refunds,
     * as SubscriptionCycle::amountPaid() counts them).
     *
     * @return array{0: string, 1: list<string>} [expression, bindings]
     */
    public static function combinedDueSql(): array
    {
        $own = "CASE WHEN orders.status = 'cancelled' THEN 0 ELSE GREATEST(0, ROUND(orders.total_amount - COALESCE((
            SELECT SUM(p.amount) FROM payments p WHERE p.order_id = orders.id AND p.status != ?
        ), 0), 2)) END";

        $cycle = 'COALESCE((
            SELECT GREATEST(0, ROUND(sc.monthly_price_snapshot - (COALESCE((
                SELECT SUM(p.amount) FROM payments p WHERE p.subscription_cycle_id = sc.id AND p.status != ?
            ), 0) - COALESCE((
                SELECT SUM(r.amount) FROM refunds r JOIN payments p ON p.id = r.payment_id
                WHERE p.subscription_cycle_id = sc.id AND p.status = ?
            ), 0)), 2))
            FROM collections c JOIN subscription_cycles sc ON sc.id = c.subscription_cycle_id
            WHERE c.id = orders.collection_id
        ), 0)';

        return ["($own + $cycle)", ['refunded', 'refunded', 'partially_refunded']];
    }

    /**
     * Orders with money still owed on them -- the same ones the orders list
     * shows a Pay button for (combinedBalanceDue() > 0).
     *
     * @param  Builder<Order>  $query
     */
    public function scopeOwing(Builder $query): void
    {
        [$sql, $bindings] = self::combinedDueSql();

        $query->whereRaw("$sql > 0", $bindings);
    }
}
