<?php

namespace App\Services;

use App\Models\Subscription;
use App\Support\CollectionScheduler;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Renewing a subscription for a new cycle -- every rule in ONE place, used
 * by the subscription/customer pages (SubscriptionController::renew) and the
 * Terminal's renew slide-over, so they can never drift apart:
 *
 *  - the subscription row is locked, so two simultaneous renewals can't
 *    both go through (the second finds the new cycle not exhausted);
 *  - only an ACTIVE subscription renews;
 *  - its current cycle must be finished (exhausted);
 *  - the customer must owe nothing;
 *  - the new cycle always starts TODAY (never a picked date).
 *
 * The plan (package, collection type, visits, clothes cap) may change.
 */
class SubscriptionRenewalService
{
    public function __construct(protected CustomerBalanceService $balances) {}

    /**
     * @param  array{subscription_package_id: int|string, collection_type: string, collections_per_month: int|string, max_clothes_per_cycle: int|string}  $plan
     *
     * @throws SubscriptionRenewalException
     * @throws \DomainException CollectionScheduler::renew()'s own re-check under the lock
     */
    public function renew(Subscription $subscription, array $plan): Subscription
    {
        return DB::transaction(function () use ($subscription, $plan) {
            $locked = Subscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'active') {
                throw new SubscriptionRenewalException('Only an active subscription can be renewed.', SubscriptionRenewalException::NOT_ACTIVE);
            }

            $currentCycle = $locked->cycles()->latest('id')->lockForUpdate()->first();

            if ($currentCycle && ! $currentCycle->isExhausted()) {
                throw new SubscriptionRenewalException('This subscription still has open collections in its current cycle.', SubscriptionRenewalException::CYCLE_STILL_OPEN);
            }

            $customer = $locked->customer;

            if (! $customer) {
                throw new SubscriptionRenewalException('The customer for this subscription could not be found.', SubscriptionRenewalException::NO_CUSTOMER);
            }

            if ($this->balances->hasOutstandingBalance($customer)) {
                throw new SubscriptionRenewalException(
                    'This customer has an outstanding balance. Please settle it before renewing a subscription.',
                    SubscriptionRenewalException::OUTSTANDING_BALANCE,
                    $customer->id,
                );
            }

            $locked->update([
                'subscription_package_id' => $plan['subscription_package_id'],
                'collection_type' => $plan['collection_type'],
                'collections_per_month' => (int) $plan['collections_per_month'],
                'max_clothes_per_cycle' => (int) $plan['max_clothes_per_cycle'],
            ]);

            $locked->refresh();

            // Always today; renew() re-checks status and exhaustion under the
            // same lock and sets end_date for a scheduled subscription.
            CollectionScheduler::renew($locked, Carbon::today());

            return $locked->fresh();
        });
    }
}
