<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property-read string|null $refunded_total Only on queries that select it
 *                                            alongside netOfRefunds() (the revenue export).
 */
class Payment extends Model
{
    protected $fillable = [
        'order_id',
        'subscription_id',
        'subscription_cycle_id',
        'amount',
        'credit_applied',
        'method',
        'method_note',
        'received_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'credit_applied' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /** @return BelongsTo<SubscriptionCycle, $this> */
    public function subscriptionCycle(): BelongsTo
    {
        return $this->belongsTo(SubscriptionCycle::class);
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    /**
     * What a payment really brought in: its amount minus anything refunded
     * on it. Use with netOfRefunds(), e.g. ->sum(DB::raw(Payment::NET_AMOUNT)).
     * (Revenue used to sum `amount` and only skip FULLY refunded payments,
     * so a GMD 200 payment with GMD 50 refunded still counted as 200.)
     */
    public const NET_AMOUNT = 'payments.amount - COALESCE(payment_refunds.refunded, 0)';

    /**
     * Joins each payment's refund total (as payment_refunds.refunded) and
     * leaves out fully refunded payments. Every revenue figure -- dashboard,
     * reports, exports -- goes through this.
     *
     * @param  Builder<Payment>  $query
     */
    public function scopeNetOfRefunds(Builder $query): void
    {
        $query->leftJoinSub(
            Refund::query()->selectRaw('payment_id, SUM(amount) as refunded')->groupBy('payment_id'),
            'payment_refunds',
            'payment_refunds.payment_id',
            '=',
            'payments.id'
        )->where('payments.status', '!=', 'refunded');
    }

    public function remainingRefundable(): float
    {
        return max(0, round($this->amount - $this->refunds()->sum('amount'), 2));
    }

    /**
     * Centralizes the "cash" / "store credit" display formatting used
     * across receipts, order/customer payment history, etc. -- for
     * 'other', appends the staff-entered note so it's not just a bare,
     * unexplained label wherever it's shown.
     */
    public function methodLabel(): string
    {
        $label = ucfirst(str_replace('_', ' ', $this->method));

        return $this->method === 'other' && $this->method_note
            ? "{$label} — {$this->method_note}"
            : $label;
    }
}
