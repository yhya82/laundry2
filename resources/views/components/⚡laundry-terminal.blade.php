<?php

use App\Events\CollectionStatusChanged;
use App\Events\OrderStatusChanged;
use App\Events\PaymentReceived;
use App\Models\ClothesCategory;
use App\Models\ClothingItem;
use App\Models\Collection;
use App\Models\Customer;
use App\Models\LaundryPackage;
use App\Models\Order;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\SubscriptionCycle;
use App\Models\SubscriptionPackage;
use App\Support\BalanceSettler;
use App\Support\Numbering;
use App\Rules\UniquePhone;
use App\Support\PhoneNumber;
use App\Services\CustomerBalanceService;
use App\Services\SubscriptionCreationException;
use App\Services\SubscriptionCreationService;
use App\Services\SubscriptionRenewalService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    /**
     * How many clothing item cards are shown initially / added per
     * "Load more" click.
     */
    const CLOTHES_PAGE_SIZE = 60;

    public ?int $customerId = null;

    /**
     * True while $newCustomerName/$newCustomerPhone hold a walk-in
     * customer's details that have been filled in and confirmed via the
     * modal, but deliberately not yet written to the customers table --
     * see createCustomer()'s doc comment for why. Never true for a
     * subscription-type new customer -- see $creatingSubscriptionCustomer.
     */
    public bool $usingPendingCustomer = false;

    /**
     * True while the subscription slide-over is open for a brand-new
     * customer. Their name/phone sit in $newCustomerName/$newCustomerPhone,
     * unsaved, until createSubscription() writes the customer and the
     * subscription together in one transaction. Closing the panel saves
     * nothing.
     */
    public bool $creatingSubscriptionCustomer = false;

    /**
     * True only after staff click "Set up subscription" for an EXISTING
     * subscription customer with no active subscription. Selecting such a
     * customer never opens the slide-over by itself -- they already exist,
     * so the Terminal just shows a notice with the choice.
     */
    public bool $settingUpSubscription = false;

    /**
     * Set while the slide-over is open in RENEW mode (openRenewal()): the
     * subscription being renewed. Same panel as a new subscription.
     */
    public ?int $renewingSubscriptionId = null;

    /**
     * The slide-over's plan fields. Picking a package fills in its defaults
     * for visits and clothes cap (updatedPlanPackageId()). There's no start
     * date -- a subscription always starts today.
     */
    public string $planPackageId = '';

    public string $planCollectionType = 'scheduled';

    public ?int $planCollectionsPerMonth = 1;

    public ?int $planMaxClothesPerCycle = null;

    public string $customerSearch = '';

    public bool $showNewCustomerForm = false;

    public string $newCustomerName = '';

    public string $newCustomerPhone = '';

    public string $newCustomerType = '';

    /**
     * @var list<array{laundry_package_id: int, name: string, price: float, quantity: int, clothes: list<array{clothing_item_id: int, name: string, quantity: int}>}>
     */
    public array $cart = [];

    /**
     * Which cart line newly-clicked clothes cards are added to -- kept in
     * sync by addPackage()/removePackage() so it's always a valid index
     * into $cart whenever the cart isn't empty.
     */
    public ?int $activePackageLineIndex = null;

    /**
     * Subscription mode's own clothes list -- kept separate from $cart
     * entirely, since a subscription collection was never really "picking a
     * package"; that concept only ever existed as a container to satisfy
     * order_package_lines.laundry_package_id (see createSubscriptionLineItems()).
     * Not showing that container in the UI at all means there's nothing here
     * for staff to accidentally remove and get stuck behind.
     *
     * @var list<array{clothing_item_id: int, name: string, quantity: int}>
     */
    public array $subscriptionClothes = [];

    public string $selectedPackageId = '';

    public ?int $activeCategoryFilter = null;

    /**
     * How many of the (possibly category-filtered) clothing items are
     * currently rendered in the grid -- bumped by loadMoreClothingItems()
     * instead of paginating, since staff click through this grid
     * repeatedly while building one order and paging would scatter
     * already-added items across pages. Reset back to the default
     * whenever the category filter changes, so switching categories
     * doesn't carry over an inflated count from a different filter.
     */
    public int $clothesVisibleCount = self::CLOTHES_PAGE_SIZE;

    public float $discount = 0;

    public string $discountReason = '';

    /**
     * Walk-in only -- a manual addition to the order total (rush service,
     * special handling, etc.), the mirror image of discount. Gated by its
     * own Settings toggle, same shape as discount: a reason is required
     * once the amount is above 0. Entirely separate from cycleOverageCharge
     * below, which is the subscription side's own charge concept.
     */
    public float $walkInExtraCharge = 0;

    public string $walkInExtraChargeReason = '';

    /**
     * The only chargeable "over the limit" event for a subscription
     * collection: against the subscription's own max_clothes_per_cycle,
     * accumulated across every collection in the cycle. A single visit
     * running over the package's per-visit clothes_allowance is shown for
     * context (see allowance()/overAllowanceCount()) but is never itself
     * chargeable -- only the cycle-wide total crossing its cap is.
     */
    public float $cycleOverageCharge = 0;

    public float $creditToApply = 0;

    public string $paymentMethod = 'cash';

    public string $paymentMethodNote = '';

    /**
     * Wave and APS have no amount field: they always pay the full amount
     * due, and staff must tick this once the transfer has arrived. Cleared
     * whenever the method changes.
     */
    public bool $paymentConfirmed = false;

    /**
     * The cart's store-credit checkbox. When on, creditToApply follows the
     * most credit that can go on this order (see syncStoreCredit()).
     */
    public bool $useStoreCredit = false;

    public string $notes = '';

    /**
     * 'pay_now' (default) collects an amount immediately; 'pay_on_pickup'
     * skips payment entirely and leaves the full remainingDue as balance,
     * settled later via Order Detail's "Record Payment" action.
     */
    public string $paymentTiming = 'pay_now';

    /**
     * Left null (not pre-filled) so staff always type a deliberate amount
     * for a partial collection rather than editing down from a full total.
     * trg_payments_cap_guard already allows multiple payments to accumulate
     * up to total_amount, so collecting less than the full remaining due
     * here just leaves a real balance for later.
     */
    public ?float $customAmount = null;

    /**
     * Set right after a successful submit instead of redirecting away --
     * drives the View Order / New Order confirmation modal. The rest of the
     * Terminal's state is already fully reset by that point (see
     * resetForNewOrder()), so dismissing the modal via New Order is just
     * clearing this one property.
     */
    public ?int $lastSubmittedOrderId = null;

    /**
     * When set, the Terminal is in subscription mode: customer is locked to
     * the collection's subscription, packages/clothes are priced at 0
     * (covered by the subscription fee), and only over-allowance clothes
     * carry a manual extra charge. See Master Document §2.2.
     */
    public ?int $collectionId = null;

    /**
     * Set when arriving via the customer profile's "Walk-in Order" choice
     * (see maybeEnterExistingSubscription()) -- keeps a subscription-type
     * customer out of subscription mode entirely for this visit, so a
     * one-off item can be rung up separately from their plan. Only relevant
     * pre-entry; mounting straight into a specific collectionId already
     * bypasses this decision entirely.
     */
    public bool $forceWalkIn = false;

    /**
     * The "Pay balance" slide-over: settling what the selected customer
     * already owes, before any new order (see blockedByBalance()).
     */
    public bool $settlingBalance = false;

    public ?float $settleAmount = null;

    public float $settleCredit = 0;

    public string $settleMethod = 'cash';

    public string $settleMethodNote = '';

    /** Same tick box as $paymentConfirmed, for paying a balance by Wave or APS. */
    public bool $settleConfirmed = false;

    /**
     * Running total received through "Pay balance" for this customer, for
     * the green "Balance settled" note. Cleared with the customer.
     */
    public ?float $settledAmount = null;

    /** Change handed back on the last cash balance payment, for the green note. */
    public ?float $settledChange = null;

    public function mount(?int $collectionId = null, ?int $customerId = null, bool $forceWalkIn = false): void
    {
        // The page route already requires terminal.use; checked here too so
        // the component is safe wherever it's embedded.
        abort_unless(auth()->user()?->can('terminal.use'), 403);

        $this->forceWalkIn = $forceWalkIn;

        if ($collectionId !== null) {
            // Livewire has already copied the mount argument into the public
            // $collectionId property; only keep it once it passes the checks.
            $this->collectionId = null;
            $collection = Collection::with('subscription')->find($collectionId);

            if ($collection && $collection->status === 'scheduled' && $collection->subscription->status === 'active') {
                $this->customerId = $collection->subscription->customer_id;

                // Same rule as "Use Subscription": an unpaid walk-in order
                // blocks recording visits. They land on the customer with the
                // balance card (Pay balance) instead.
                if (! $this->owesOnWalkIn) {
                    $this->collectionId = $collectionId;
                }
            }
        } elseif ($customerId !== null && Customer::whereKey($customerId)->exists()) {
            $this->customerId = $customerId;
            $this->resolveSubscriptionFromQueryString();
        }
    }

    #[Computed]
    public function isSubscriptionMode(): bool
    {
        return $this->collectionId !== null;
    }

    #[Computed]
    public function collection()
    {
        return $this->collectionId
            ? Collection::with('subscription.customer', 'subscription.subscriptionPackage')->find($this->collectionId)
            : null;
    }

    #[Computed]
    public function allowance(): int
    {
        $base = $this->collection?->subscription?->subscriptionPackage?->clothes_allowance ?? 0;

        // A cancelled collection combined into this one folds its whole
        // slot in here -- one visit, full allowance for each slot it covers.
        $slots = 1 + ($this->collection ? $this->collection->absorbedCollections()->count() : 0);

        return $base * $slots;
    }

    #[Computed]
    public function clothesCount(): int
    {
        if ($this->isSubscriptionMode) {
            return collect($this->subscriptionClothes)->sum('quantity');
        }

        return collect($this->cart)->sum(fn ($line) => collect($line['clothes'])->sum('quantity'));
    }

    /**
     * Informational only -- see the cycleOverageCharge doc comment above for
     * why a single visit running over this never itself requires a charge.
     */
    #[Computed]
    public function overAllowanceCount(): int
    {
        return max(0, $this->clothesCount - $this->allowance);
    }

    /**
     * The cycle-wide cap -- the cycle's own snapshot once one exists, else
     * the subscription's current value for a legacy collection that
     * predates cycles.
     */
    #[Computed]
    public function cycleMaxClothes(): int
    {
        if (! $this->isSubscriptionMode) {
            return 0;
        }

        $cycle = $this->collection?->subscriptionCycle;

        return $cycle
            ? $cycle->max_clothes_snapshot
            : (int) ($this->collection?->subscription?->max_clothes_per_cycle ?? 0);
    }

    /**
     * Clothes already recorded against this cycle from earlier collections
     * in it -- this visit's own (not yet submitted) cart is added on top by
     * cycleOverageCount(), not counted here.
     */
    #[Computed]
    public function cycleClothesCollectedSoFar(): int
    {
        $cycle = $this->isSubscriptionMode ? $this->collection?->subscriptionCycle : null;

        return $cycle ? $cycle->clothesCollected() : 0;
    }

    #[Computed]
    public function cycleOverageCount(): int
    {
        if (! $this->isSubscriptionMode) {
            return 0;
        }

        return max(0, ($this->cycleClothesCollectedSoFar + $this->clothesCount) - $this->cycleMaxClothes);
    }

    #[Computed]
    public function chargeForCycleOverage(): bool
    {
        return Setting::get('subscription.charge_for_cycle_overage', 'false') === 'true';
    }

    #[Computed]
    public function discountEnabled(): bool
    {
        return Setting::get('order.discount_enabled', 'false') === 'true';
    }

    #[Computed]
    public function walkInExtraChargeEnabled(): bool
    {
        return Setting::get('subscription.walkin_extra_charge_enabled', 'false') === 'true';
    }

    #[Computed]
    public function lastSubmittedOrder()
    {
        // Loaded with everything the receipt printer's paper shows
        // (orders/_receipt-body), so rendering it costs no extra queries.
        return $this->lastSubmittedOrderId
            ? Order::with([
                'customer',
                'packageLines.clothesLines',
                'payments',
                'receipt',
                'collection.subscriptionCycle.payments',
                'collection.subscription.subscriptionPackage',
            ])->find($this->lastSubmittedOrderId)
            : null;
    }

    #[Computed]
    public function customerResults()
    {
        if ($this->customerId !== null || $this->usingPendingCustomer || trim($this->customerSearch) === '') {
            return collect();
        }

        $term = '%'.$this->customerSearch.'%';

        // A phone matches in either form: 5190199 also finds 835190199, and
        // 835190199 finds a customer still stored as 5190199.
        return Customer::where(function ($q) use ($term) {
            $q->where('full_name', 'like', $term)->orWhere('phone', 'like', $term);
            PhoneNumber::whereMatches($q, 'phone', $this->customerSearch);
        })
            ->orderBy('full_name')
            ->limit(8)
            ->get();
    }

    /**
     * A pending walk-in customer (see $usingPendingCustomer) has no id yet,
     * so this returns an unsaved Customer built from the staged name/phone
     * instead of querying for one -- every existing ->full_name/->phone/
     * ->customer_type/->store_credit_balance read elsewhere keeps working
     * unchanged (an unsaved model's balance is simply null, same as ??0
     * already treats a real new customer with nothing credited yet).
     */
    #[Computed]
    public function selectedCustomer()
    {
        if ($this->usingPendingCustomer) {
            return new Customer([
                'full_name' => $this->newCustomerName,
                'phone' => $this->newCustomerPhone,
                'customer_type' => 'walk_in',
            ]);
        }

        return $this->customerId ? Customer::find($this->customerId) : null;
    }

    #[Computed]
    public function packages()
    {
        return LaundryPackage::where('is_active', true)->orderBy('name')->get();
    }

    /**
     * Feeds the New Subscription / Renew modals -- never touched by the
     * plain walk-in package picker above.
     */
    #[Computed]
    public function subscriptionPackages()
    {
        return SubscriptionPackage::where('is_active', true)->orderBy('name')->get();
    }

    /**
     * A subscription-type customer whose subscription state hasn't been
     * resolved yet (no decision made: not walk-in, not already recording a
     * collection) needs one of the subscription modals shown instead of the
     * plain package picker -- see subscriptionOrderState().
     */
    #[Computed]
    public function needsSubscriptionDecision(): bool
    {
        return ! $this->isSubscriptionMode && ! $this->forceWalkIn && $this->selectedCustomer?->customer_type === 'subscription';
    }

    /**
     * Same 4-way classification as CustomerController::show()'s
     * $subscriptionOrderState -- which modal (if any) the Terminal should
     * show for the selected customer. Only meaningful when
     * needsSubscriptionDecision is true.
     */
    /**
     * The subscription slide-over shows for a brand-new subscription
     * customer, or -- only once staff ask for it (openSubscriptionSetup()) --
     * for an existing subscription customer with no active subscription
     * (plan section only). Selecting an existing customer never opens it.
     */
    #[Computed]
    public function showsSubscriptionPanel(): bool
    {
        return $this->creatingSubscriptionCustomer
            || $this->renewingSubscriptionId !== null
            || ($this->settingUpSubscription && $this->needsSubscriptionDecision && $this->subscriptionOrderState === 'none');
    }

    /**
     * subscriptionOrderState() only counts active subscriptions, so a
     * customer whose subscription is paused also reads 'none'. They can't
     * get a new one (one active-or-paused per customer) -- the notice tells
     * staff to resume it instead of offering setup.
     */
    #[Computed]
    public function selectedCustomerHasPausedSubscription(): bool
    {
        return $this->selectedCustomer?->exists
            && Subscription::where('customer_id', $this->selectedCustomer->id)->where('status', 'paused')->exists();
    }

    #[Computed]
    public function subscriptionOrderState(): string
    {
        $active = Subscription::where('customer_id', $this->selectedCustomer->id)
            ->where('status', 'active')
            ->with(['cycles' => fn ($q) => $q->latest('id')->limit(1)])
            ->get();

        return match (true) {
            $active->count() > 1 => 'multiple',
            $active->count() === 1 && $active->first()->cycles->isNotEmpty() && $active->first()->cycles->first()->isExhausted() => 'exhausted',
            $active->count() === 1 => 'open',
            default => 'none',
        };
    }

    /**
     * The single active subscription behind an 'open'/'exhausted'
     * subscriptionOrderState() -- null for 'none'/'multiple', where there's
     * no single subscription to hand the choice modal.
     */
    #[Computed]
    public function activeSubscriptionForDecision(): ?Subscription
    {
        if (! in_array($this->subscriptionOrderState, ['open', 'exhausted'], true)) {
            return null;
        }

        return Subscription::where('customer_id', $this->selectedCustomer->id)
            ->where('status', 'active')
            ->first();
    }

    /**
     * Whether the selected (saved) customer owes anything -- an unpaid order
     * or subscription cycle. Used to hide Renew in the choice modal up front;
     * SubscriptionController::renew() refuses it server-side regardless.
     */
    #[Computed]
    public function selectedCustomerHasOutstandingBalance(): bool
    {
        return $this->outstandingTotal > 0;
    }

    /**
     * What the selected (saved) customer owes, oldest first. Empty for a
     * new, unsaved customer.
     */
    #[Computed]
    public function outstandingItems()
    {
        $customer = $this->selectedCustomer;

        return $customer?->exists
            ? app(CustomerBalanceService::class)->outstandingItems($customer)
            : collect();
    }

    #[Computed]
    public function outstandingTotal(): float
    {
        return round($this->outstandingItems->sum('due'), 2);
    }

    /**
     * A customer who owes anything can't start NEW business here -- a
     * walk-in order, a renewal, or a new subscription -- until it's settled
     * (same rule as the customer profile). Checked the moment they're
     * selected, so staff never build an order that would be refused.
     *
     * Recording a visit on their RUNNING subscription is separate: allowed
     * while they owe only subscription fees, blocked once a walk-in order
     * is unpaid (see owesOnWalkIn / canUseSubscriptionWhileOwing).
     */
    #[Computed]
    public function blockedByBalance(): bool
    {
        return ! $this->isSubscriptionMode && $this->outstandingTotal > 0;
    }

    /** Does the selected customer owe on a walk-in order (not just subscription fees)? */
    #[Computed]
    public function owesOnWalkIn(): bool
    {
        return CustomerBalanceService::hasWalkInDebt($this->outstandingItems);
    }

    /**
     * Owes money, but only subscription fees, and has a running cycle: the
     * red balance card still offers "Use Subscription".
     */
    #[Computed]
    public function canUseSubscriptionWhileOwing(): bool
    {
        return $this->blockedByBalance
            && ! $this->owesOnWalkIn
            && $this->needsSubscriptionDecision
            && $this->subscriptionOrderState === 'open';
    }

    /**
     * Search results' "Owes GMD X" tags, keyed by customer id (only the
     * ones who owe).
     */
    #[Computed]
    public function resultBalances(): array
    {
        $service = app(CustomerBalanceService::class);

        return $this->customerResults
            ->mapWithKeys(fn (Customer $c) => [$c->id => $service->outstandingTotal($c)])
            ->filter(fn (float $due) => $due > 0)
            ->all();
    }

    public function openSettleBalance(): void
    {
        if (! $this->blockedByBalance || ! auth()->user()->can('payments.manage')) {
            return;
        }

        $this->resetErrorBag('settle');
        // Left empty on purpose: staff type what was actually received.
        $this->settleAmount = null;
        $this->settleCredit = 0;
        $this->settleMethod = 'cash';
        $this->settleMethodNote = '';
        $this->settleConfirmed = false;
        $this->settlingBalance = true;
    }

    /**
     * What's left to pay once store credit is used -- the most cash that
     * can go towards the balance.
     */
    #[Computed]
    public function settleLeftAfterCredit(): float
    {
        return max(0, round($this->outstandingTotal - (float) $this->settleCredit, 2));
    }

    /**
     * The money actually recorded: the whole balance for Wave / APS, else
     * what was typed -- with cash capped at the balance (the rest is change).
     */
    #[Computed]
    public function settleCashAmount(): float
    {
        if (self::isTransferMethod($this->settleMethod)) {
            return $this->settleLeftAfterCredit;
        }

        $typed = max(0, (float) ($this->settleAmount ?? 0));

        return $this->settleMethod === 'cash' ? min($typed, $this->settleLeftAfterCredit) : $typed;
    }

    #[Computed]
    public function settleChange(): float
    {
        if ($this->settleMethod !== 'cash') {
            return 0.0;
        }

        return max(0, round((float) ($this->settleAmount ?? 0) - $this->settleLeftAfterCredit, 2));
    }

    public function closeSettleBalance(): void
    {
        $this->settlingBalance = false;
        $this->resetErrorBag('settle');
    }

    /**
     * Pays the balance from the Terminal (BalanceSettler: oldest debt first,
     * all or nothing). A part payment is kept; the customer stays blocked
     * until nothing is owed.
     */
    public function settleBalance(BalanceSettler $settler): void
    {
        abort_unless(auth()->user()->can('payments.manage'), 403);

        $customer = $this->selectedCustomer;

        if (! $customer?->exists) {
            return;
        }

        $transfer = self::isTransferMethod($this->settleMethod);

        $this->validate([
            // Store credit alone can cover it, so the amount may be blank
            // then. Wave / APS have no amount: they pay the whole balance.
            'settleAmount' => [(float) $this->settleCredit > 0 || $transfer ? 'nullable' : 'required', 'numeric', 'min:0', \App\Support\Money::maxRule()],
            'settleCredit' => ['nullable', 'numeric', 'min:0', \App\Support\Money::maxRule()],
            'settleMethod' => ['required', 'in:cash,wave,aps,other'],
            'settleMethodNote' => ['required_if:settleMethod,other', 'nullable', 'string', 'max:255'],
            'settleConfirmed' => $transfer ? ['accepted'] : ['boolean'],
        ], [
            'settleAmount.required' => 'Enter the amount received.',
            'settleMethodNote.required_if' => 'Say how they paid.',
            'settleConfirmed.accepted' => 'Check the box to confirm the '.self::methodLabel($this->settleMethod).' payment.',
        ]);

        try {
            $result = $settler->settle($customer, [
                'amount' => $this->settleCashAmount,
                'credit_applied' => (float) $this->settleCredit,
                'method' => $this->settleMethod,
                'method_note' => $this->settleMethod === 'other' ? $this->settleMethodNote : null,
            ]);
        } catch (\RuntimeException $e) {
            $this->addError('settle', $e->getMessage());

            return;
        }

        $this->settledAmount = round(($this->settledAmount ?? 0) + $result['paid'], 2);
        $this->settledChange = $this->settleChange > 0 ? $this->settleChange : null;
        $this->settlingBalance = false;
        $this->settleConfirmed = false;
        unset($this->outstandingItems, $this->outstandingTotal, $this->blockedByBalance, $this->selectedCustomerHasOutstandingBalance, $this->selectedCustomer, $this->availableCredit);
    }

    /**
     * "Walk-in order" buttons set forceWalkIn directly; refuse it while the
     * customer owes anything.
     */
    public function updatedForceWalkIn(bool $value): void
    {
        if ($value && $this->blockedByBalance) {
            $this->forceWalkIn = false;
        }
    }

    /** The "Walk-in order" card: same rule as setting forceWalkIn directly. */
    public function startWalkIn(): void
    {
        if ($this->isSubscriptionMode || $this->blockedByBalance) {
            return;
        }

        $this->forceWalkIn = true;
    }

    #[Computed]
    public function clothesCategories()
    {
        return ClothesCategory::orderBy('name')->get();
    }

    #[Computed]
    public function filteredClothingItems()
    {
        return ClothingItem::with('category')
            ->when($this->activeCategoryFilter, fn ($q) => $q->where('clothes_category_id', $this->activeCategoryFilter))
            ->orderBy('name')
            ->limit($this->clothesVisibleCount)
            ->get();
    }

    /**
     * Total count behind the same filter, ignoring $clothesVisibleCount --
     * lets the view decide whether a "Load more" button is still needed
     * without fetching every row.
     */
    #[Computed]
    public function filteredClothingItemsTotalCount(): int
    {
        return ClothingItem::when($this->activeCategoryFilter, fn ($q) => $q->where('clothes_category_id', $this->activeCategoryFilter))
            ->count();
    }

    public function loadMoreClothingItems(): void
    {
        $this->clothesVisibleCount += self::CLOTHES_PAGE_SIZE;
    }

    public function updatedActiveCategoryFilter(): void
    {
        $this->clothesVisibleCount = self::CLOTHES_PAGE_SIZE;
    }

    /**
     * What's left of the current cycle's flat monthly price -- shared across
     * every collection in that cycle, not just this one. Starts at the
     * package's price snapshot and drops as payments land against the
     * cycle's anchor order, from any collection in it. A collection with no
     * cycle (legacy, predating this) behaves as its own lone cycle of one.
     */
    #[Computed]
    public function cycleBalanceDue(): float
    {
        if (! $this->isSubscriptionMode) {
            return 0.0;
        }

        $cycle = $this->collection?->subscriptionCycle;

        if ($cycle) {
            return $cycle->balanceDue();
        }

        return (float) ($this->collection?->subscription?->subscriptionPackage?->monthly_price ?? 0);
    }

    #[Computed]
    public function cyclePaymentCompleted(): bool
    {
        return $this->isSubscriptionMode && $this->cycleBalanceDue <= 0;
    }

    #[Computed]
    public function subtotal(): float
    {
        if ($this->isSubscriptionMode) {
            return $this->cycleBalanceDue;
        }

        return collect($this->cart)->sum(fn ($line) => $line['price'] * $line['quantity']);
    }

    #[Computed]
    public function total(): float
    {
        if ($this->isSubscriptionMode) {
            return max(0, $this->subtotal + $this->cycleOverageCharge);
        }

        return max(0, $this->subtotal - $this->discount + $this->walkInExtraCharge);
    }

    #[Computed]
    public function availableCredit(): float
    {
        return (float) ($this->selectedCustomer->store_credit_balance ?? 0);
    }

    #[Computed]
    public function maxApplicableCredit(): float
    {
        return round(min($this->availableCredit, $this->total), 2);
    }

    #[Computed]
    public function remainingDue(): float
    {
        return max(0, round($this->total - $this->creditToApply, 2));
    }

    /**
     * The cash/card portion actually being collected right now. Pay on
     * Pickup collects nothing regardless of what's in customAmount; Pay Now
     * clamps whatever's typed to remainingDue.
     */
    #[Computed]
    public function amountToCollect(): float
    {
        if ($this->paymentTiming === 'pay_on_pickup') {
            return 0.0;
        }

        // Wave and APS have no amount field: they pay everything due.
        if (self::isTransferMethod($this->paymentMethod)) {
            return $this->remainingDue;
        }

        return min(max(0, (float) ($this->customAmount ?? 0)), $this->remainingDue);
    }

    /**
     * Cash handed over beyond what's due. Only the amount due is recorded;
     * this is what staff give back.
     */
    #[Computed]
    public function changeDue(): float
    {
        if ($this->paymentTiming === 'pay_on_pickup' || $this->paymentMethod !== 'cash') {
            return 0.0;
        }

        return max(0, round((float) ($this->customAmount ?? 0) - $this->remainingDue, 2));
    }

    /** Wave and APS: a mobile transfer, always for the full amount due. */
    public static function isTransferMethod(?string $method): bool
    {
        return in_array($method, ['wave', 'aps'], true);
    }

    public static function methodLabel(?string $method): string
    {
        return match ($method) {
            'wave' => 'Wave',
            'aps' => 'APS',
            'other' => 'Other',
            default => 'Cash',
        };
    }

    public function updatedPaymentMethod(): void
    {
        $this->paymentConfirmed = false;
    }

    public function updatedSettleMethod(): void
    {
        $this->settleConfirmed = false;
    }

    /**
     * Keeps the store-credit checkbox's amount in step with the total, which
     * moves as packages, discounts and charges change.
     */
    protected function syncStoreCredit(): void
    {
        if (! $this->useStoreCredit) {
            return;
        }

        unset($this->total, $this->maxApplicableCredit, $this->remainingDue, $this->amountToCollect, $this->changeDue);
        $this->creditToApply = $this->maxApplicableCredit;
        unset($this->remainingDue, $this->amountToCollect, $this->changeDue);
    }

    public function toggleStoreCredit(): void
    {
        $this->useStoreCredit = ! $this->useStoreCredit;

        if (! $this->useStoreCredit) {
            $this->creditToApply = 0;
        }
    }

    public function rendering(): void
    {
        $this->syncStoreCredit();
    }

    /** The quick-note chips under Notes. */
    public const QUICK_NOTES = ['No bleach', 'Hang dry', 'Fold only', 'Light starch'];

    public function toggleQuickNote(string $note): void
    {
        if (! in_array($note, self::QUICK_NOTES, true)) {
            return;
        }

        $parts = collect(explode(',', $this->notes))->map(fn ($p) => trim($p))->filter()->values();
        $has = $parts->contains(fn ($p) => strcasecmp($p, $note) === 0);

        $parts = $has
            ? $parts->reject(fn ($p) => strcasecmp($p, $note) === 0)
            : $parts->push($note);

        $this->notes = Str::limit($parts->implode(', '), 255, '');
    }

    /**
     * "Add “…” as a new customer" under a search with no matches: opens the
     * New Customer pop-up with what was typed -- as the phone when it looks
     * like a number, otherwise as the name.
     */
    public function addCustomerFromSearch(): void
    {
        if ($this->isSubscriptionMode) {
            return;
        }

        $typed = trim($this->customerSearch);
        $looksLikePhone = strlen(preg_replace('/\D/', '', $typed)) >= 3 && ! preg_match('/[a-z]/i', $typed);

        $this->resetErrorBag();
        $this->newCustomerName = $looksLikePhone ? '' : $typed;
        $this->newCustomerPhone = $looksLikePhone ? $typed : '';
        $this->newCustomerType = '';
        $this->showNewCustomerForm = true;
    }





public function selectCustomer(int $id): void
{
    if ($this->collectionId !== null) {
        return;
    }

    $customer = Customer::find($id);

    if (! $customer) {
        $this->addError('customerId', 'Customer not found.');
        return;
    }

    $this->resetErrorBag('customerId');

    $this->customerId = $customer->id;
    $this->customerSearch = '';
}





    /**
     * Only for the mount()-time query-string entry point (?customer= links
     * from the customer profile's own Use Subscription / Walk-in choice) --
     * that decision was already made before navigating here, so it's safe to
     * auto-resolve straight into subscription mode without asking again.
     * Selecting/creating a customer from inside the Terminal itself never
     * calls this -- see needsSubscriptionDecision()/subscriptionOrderState(),
     * which show the same choice modal instead of guessing.
     */
    protected function resolveSubscriptionFromQueryString(): void
    {
        // An unpaid walk-in order blocks recording a subscription visit,
        // even through a direct ?customer= link.
        if ($this->forceWalkIn || $this->owesOnWalkIn) {
            return;
        }

        if ($this->selectedCustomer?->customer_type !== 'subscription') {
            return;
        }

        $subscriptions = Subscription::where('customer_id', $this->customerId)
            ->where('status', 'active')
            ->get();

        if ($subscriptions->count() !== 1) {
            return;
        }

        $collection = $this->nextOpenCollection($subscriptions->first());

        if ($collection) {
            $this->collectionId = $collection->id;
        }
    }

    /**
     * The next still-scheduled collection in the subscription's *current*
     * cycle only -- so a visit is never charged against an older or newer
     * cycle's clothes cap and balance. Dated collections first, earliest
     * first; then undated (non-scheduled) ones in creation order. A legacy
     * subscription with no cycles at all falls back to any of its own.
     */
    protected function nextOpenCollection(Subscription $subscription): ?Collection
    {
        $cycle = $subscription->currentCycle();

        return $subscription->collections()
            ->where('status', 'scheduled')
            ->when($cycle, fn ($q) => $q->where('subscription_cycle_id', $cycle->id))
            ->orderByRaw('scheduled_date IS NULL, scheduled_date')
            ->orderBy('id')
            ->first();
    }

    /**
     * Backs the subscription-order-choice-modal's "Use Subscription" button
     * -- the in-place equivalent of resolveSubscriptionFromQueryString(),
     * triggered explicitly now instead of guessed automatically.
     */
    public function useExistingSubscription(): void
    {
        // Owing only subscription fees is fine; an unpaid walk-in order isn't.
        if ($this->selectedCustomer?->customer_type !== 'subscription' || $this->owesOnWalkIn) {
            return;
        }

        $subscription = Subscription::where('customer_id', $this->selectedCustomer->id)
            ->where('status', 'active')
            ->first();

        if (! $subscription) {
            return;
        }

        $collection = $this->nextOpenCollection($subscription);

        if ($collection) {
            $this->collectionId = $collection->id;
        }
    }

    /**
     * Also available (and fully functional, not just visible) mid-subscription
     * -- picking the wrong customer/plan shouldn't strand the cashier, so this
     * unwinds the whole in-progress collection: cart, active line, and the
     * collection lock itself, back to a blank slate.
     */
    public function clearCustomer(): void
    {
        $this->customerId = null;
        $this->usingPendingCustomer = false;
        $this->creatingSubscriptionCustomer = false;
        $this->settingUpSubscription = false;
        $this->renewingSubscriptionId = null;
        $this->newCustomerName = '';
        $this->newCustomerPhone = '';
        $this->newCustomerType = '';
        $this->collectionId = null;
        $this->cart = [];
        $this->subscriptionClothes = [];
        $this->activePackageLineIndex = null;
        $this->selectedPackageId = '';
        $this->clothesVisibleCount = self::CLOTHES_PAGE_SIZE;
        $this->customAmount = null;
        $this->paymentTiming = 'pay_now';
        $this->settlingBalance = false;
        $this->settledAmount = null;
        $this->settledChange = null;
        $this->settleConfirmed = false;
        $this->paymentConfirmed = false;
        $this->useStoreCredit = false;
        $this->creditToApply = 0;
    }

    /**
     * Opens the subscription slide-over for a brand-new customer -- picking
     * "Subscription" in the New Customer pop-up lands here. Whatever name
     * and phone were already typed carry over into the panel. Nothing is
     * saved until createSubscription().
     */
    public function openSubscriptionPanelForNewCustomer(): void
    {
        if ($this->isSubscriptionMode) {
            return;
        }

        $this->resetErrorBag();
        $this->resetPlan();
        $this->showNewCustomerForm = false;
        $this->creatingSubscriptionCustomer = true;
    }

    /**
     * The Walk-in / Subscription switch inside the one New Customer modal,
     * while the plan steps are showing: going back to Walk-in drops the plan
     * and adds the customer as a walk-in, the same as picking Walk-in first.
     */
    public function switchNewCustomerToWalkIn(): void
    {
        if (! $this->creatingSubscriptionCustomer || $this->isSubscriptionMode) {
            return;
        }

        $this->validateNewCustomerDetails();

        $this->resetPlan();
        $this->creatingSubscriptionCustomer = false;
        $this->newCustomerType = 'walk_in';
        $this->usingPendingCustomer = true;
        $this->showNewCustomerForm = false;
    }

    /**
     * The New Customer pop-up has no submit button -- choosing the type is
     * the action. Name and phone are checked first for BOTH types: Walk-in
     * then adds the customer, Subscription opens the slide-over. If either
     * field is invalid, the errors show and the choice is cleared, so staff
     * fix the fields and pick again.
     */
    public function updatedNewCustomerType(string $value): void
    {
        if (! $this->showNewCustomerForm || ! in_array($value, ['walk_in', 'subscription'], true)) {
            return;
        }

        try {
            if ($value === 'subscription') {
                $this->validateNewCustomerDetails();
                $this->openSubscriptionPanelForNewCustomer();

                return;
            }

            $this->createCustomer();
        } catch (ValidationException $e) {
            $this->newCustomerType = '';

            throw $e;
        }
    }

    /**
     * The one set of name/phone rules for a new customer in the Terminal --
     * same as the Customers page: 7 or 9 digits after +220 (typed bare or
     * with +220, spaces and dashes ignored), and not already in use.
     */
    protected function newCustomerDetailRules(): array
    {
        return [
            'newCustomerName' => ['required', 'string', 'max:255'],
            'newCustomerPhone' => ['required', 'string', 'regex:'.PhoneNumber::VALID_PATTERN, new UniquePhone('customers', null, 'A customer with this phone number already exists.')],
        ];
    }

    protected function newCustomerDetailMessages(): array
    {
        return [
            'newCustomerName.required' => 'Enter the customer\'s name.',
            'newCustomerPhone.required' => 'Enter a phone number.',
            'newCustomerPhone.regex' => PhoneNumber::INVALID_MESSAGE,
        ];
    }

    /**
     * Normalizes the phone (bare digits get +220) before checking, so the
     * uniqueness check compares the same stored shape.
     */
    protected function validateNewCustomerDetails(): void
    {
        $this->newCustomerPhone = PhoneNumber::normalize($this->newCustomerPhone);

        $this->validate(
            $this->newCustomerDetailRules(),
            $this->newCustomerDetailMessages(),
            ['newCustomerName' => 'name', 'newCustomerPhone' => 'phone']
        );
    }

    /**
     * Live feedback: each field is checked as staff leave it (wire:model.blur),
     * while the New Customer pop-up or the new-customer slide-over is open.
     * Never on an empty field -- that would flag "required" before they've
     * had a chance to type.
     */
    public function updatedNewCustomerName(): void
    {
        $this->validateNewCustomerFieldLive('newCustomerName');
    }

    public function updatedNewCustomerPhone(): void
    {
        $this->validateNewCustomerFieldLive('newCustomerPhone');
    }

    protected function validateNewCustomerFieldLive(string $field): void
    {
        if (! $this->showNewCustomerForm && ! $this->creatingSubscriptionCustomer) {
            return;
        }

        if (trim($this->{$field}) === '') {
            $this->resetErrorBag($field);

            return;
        }

        if ($field === 'newCustomerPhone') {
            $this->newCustomerPhone = PhoneNumber::normalize($this->newCustomerPhone);
        }

        $this->validateOnly(
            $field,
            $this->newCustomerDetailRules(),
            $this->newCustomerDetailMessages(),
            ['newCustomerName' => 'name', 'newCustomerPhone' => 'phone']
        );
    }

    /**
     * Closing the panel saves nothing. A brand-new customer's details are
     * kept (and the type choice cleared), so reopening New Customer
     * doesn't lose what was typed. An existing customer stays selected, back
     * on their "no active subscription" notice.
     */
    public function closeSubscriptionPanel(): void
    {
        $this->resetErrorBag();
        $this->resetPlan();

        $this->renewingSubscriptionId = null;

        if ($this->creatingSubscriptionCustomer) {
            $this->creatingSubscriptionCustomer = false;
            $this->newCustomerType = '';

            return;
        }

        $this->settingUpSubscription = false;
    }

    /**
     * The notice's "Set up subscription" button: opens the slide-over with
     * the plan section only, for the existing customer already selected.
     */
    public function openSubscriptionSetup(): void
    {
        if (! $this->needsSubscriptionDecision || $this->subscriptionOrderState !== 'none' || $this->selectedCustomerHasPausedSubscription || $this->blockedByBalance) {
            return;
        }

        $this->resetErrorBag();
        $this->resetPlan();
        $this->settingUpSubscription = true;
    }

    /**
     * Applies the chosen package's defaults for visits and clothes cap;
     * staff can still change them before creating.
     */
    public function updatedPlanPackageId(string $value): void
    {
        $package = SubscriptionPackage::where('is_active', true)->find($value);

        if ($package) {
            $this->planCollectionsPerMonth = min(4, max(1, (int) $package->collections_per_month));
            $this->planMaxClothesPerCycle = max(1, (int) $package->max_clothes_per_cycle);
        }
    }

    /** The package picked in the subscription panel, or null. */
    #[Computed]
    public function chosenPlanPackage(): ?SubscriptionPackage
    {
        return $this->planPackageId === ''
            ? null
            : $this->subscriptionPackages->firstWhere('id', (int) $this->planPackageId);
    }

    /**
     * Step 1 of the panel is done: an existing customer, or a new one whose
     * name and phone pass the same checks createSubscription() runs.
     */
    #[Computed]
    public function planCustomerReady(): bool
    {
        if (! $this->creatingSubscriptionCustomer) {
            return true;
        }

        $errors = $this->getErrorBag();

        return trim($this->newCustomerName) !== ''
            && PhoneNumber::isValid(PhoneNumber::normalize($this->newCustomerPhone))
            && ! $errors->has('newCustomerName')
            && ! $errors->has('newCustomerPhone');
    }

    /** The visits stepper: 1 to 4 visits per cycle (same limits as planValidation). */
    public function stepPlanVisits(int $delta): void
    {
        $this->planCollectionsPerMonth = min(4, max(1, (int) $this->planCollectionsPerMonth + $delta));
    }

    /** Puts the clothes cap back to the chosen package's default. */
    public function resetPlanMaxClothes(): void
    {
        if ($package = $this->chosenPlanPackage) {
            $this->planMaxClothesPerCycle = max(1, (int) $package->max_clothes_per_cycle);
        }
    }

    /**
     * The panel's one button. In a single transaction: creates the customer
     * (when new), then the subscription and its first cycle through
     * SubscriptionCreationService -- the same rules as the Subscriptions
     * page, including "starts today". Nothing reloads: the Terminal goes
     * straight into recording the first visit.
     */
    public function createSubscription(SubscriptionCreationService $creator): void
    {
        $creatingCustomer = $this->creatingSubscriptionCustomer;

        if (! $creatingCustomer && ! $this->showsSubscriptionPanel) {
            return;
        }

        if ($creatingCustomer) {
            $this->newCustomerPhone = PhoneNumber::normalize($this->newCustomerPhone);
        }

        [$planRules, $planMessages, $planAttributes] = $this->planValidation();

        $this->validate([
            ...($creatingCustomer ? $this->newCustomerDetailRules() : []),
            ...$planRules,
        ], [
            ...$this->newCustomerDetailMessages(),
            ...$planMessages,
        ], [
            'newCustomerName' => 'name',
            'newCustomerPhone' => 'phone',
            ...$planAttributes,
        ]);

        $plan = [
            'subscription_package_id' => $this->planPackageId,
            'collection_type' => $this->planCollectionType,
            'collections_per_month' => $this->planCollectionsPerMonth,
            'max_clothes_per_cycle' => $this->planMaxClothesPerCycle,
        ];

        try {
            $subscription = DB::transaction(function () use ($creator, $creatingCustomer, $plan) {
                $customer = $creatingCustomer
                    ? Customer::create([
                        'full_name' => $this->newCustomerName,
                        'phone' => $this->newCustomerPhone,
                        'customer_type' => 'subscription',
                    ])
                    : Customer::findOrFail($this->customerId);

                return $creator->create($customer, $plan);
            });
        } catch (SubscriptionCreationException $e) {
            $this->addError('plan', $e->getMessage());

            return;
        } catch (QueryException $e) {
            // e.g. the phone number was taken by someone else in the
            // meantime -- nothing was saved either way.
            $this->addError('plan', 'This subscription could not be created. Refresh and try again.');

            return;
        }

        $this->creatingSubscriptionCustomer = false;
        $this->settingUpSubscription = false;
        $this->newCustomerName = '';
        $this->newCustomerPhone = '';
        $this->newCustomerType = '';
        $this->customerSearch = '';
        $this->resetPlan();

        $this->customerId = $subscription->customer_id;
        $this->collectionId = $this->nextOpenCollection($subscription)?->id;

        // Computed values read earlier in this request (customer, mode,
        // panel visibility) are cached until the request ends -- drop them
        // so this render reflects the new subscription.
        unset(
            $this->selectedCustomer,
            $this->isSubscriptionMode,
            $this->collection,
            $this->needsSubscriptionDecision,
            $this->subscriptionOrderState,
            $this->activeSubscriptionForDecision,
            $this->showsSubscriptionPanel,
            $this->selectedCustomerHasPausedSubscription,
        );
    }

    /**
     * "Renew" from the choice modal: opens the SAME slide-over as a new
     * subscription, pre-filled with the current plan (still editable).
     * Only for a finished cycle, and never while the customer owes money.
     */
    public function openRenewal(): void
    {
        if (! auth()->user()->can('subscriptions.manage')
            || ! $this->needsSubscriptionDecision
            || $this->subscriptionOrderState !== 'exhausted'
            || $this->blockedByBalance
            || ! ($subscription = $this->activeSubscriptionForDecision)) {
            return;
        }

        $this->resetErrorBag();
        // Pre-select the current package only if it's still on offer.
        $this->planPackageId = $this->subscriptionPackages->contains('id', $subscription->subscription_package_id)
            ? (string) $subscription->subscription_package_id
            : '';
        $this->planCollectionType = $subscription->collection_type;
        $this->planCollectionsPerMonth = (int) $subscription->collections_per_month;
        $this->planMaxClothesPerCycle = (int) $subscription->max_clothes_per_cycle;
        $this->renewingSubscriptionId = $subscription->id;
    }

    /**
     * Renews in place (SubscriptionRenewalService -- the same rules as the
     * subscription page's Renew), then goes straight into recording the new
     * cycle's first visit.
     */
    public function renewSubscription(SubscriptionRenewalService $renewer): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);

        $subscription = Subscription::where('customer_id', $this->customerId)->find($this->renewingSubscriptionId);

        if (! $subscription) {
            $this->renewingSubscriptionId = null;

            return;
        }

        $this->validate(...$this->planValidation());

        try {
            $renewed = $renewer->renew($subscription, [
                'subscription_package_id' => $this->planPackageId,
                'collection_type' => $this->planCollectionType,
                'collections_per_month' => $this->planCollectionsPerMonth,
                'max_clothes_per_cycle' => $this->planMaxClothesPerCycle,
            ]);
        } catch (\DomainException $e) {
            // SubscriptionRenewalException (debt, still-open visits, paused)
            // or CollectionScheduler's own re-check -- nothing was saved.
            $this->addError('plan', $e->getMessage());

            return;
        }

        $this->renewingSubscriptionId = null;
        $this->resetPlan();
        $this->collectionId = $this->nextOpenCollection($renewed)?->id;

        unset(
            $this->selectedCustomer,
            $this->isSubscriptionMode,
            $this->collection,
            $this->needsSubscriptionDecision,
            $this->subscriptionOrderState,
            $this->activeSubscriptionForDecision,
            $this->showsSubscriptionPanel,
            $this->outstandingItems,
            $this->outstandingTotal,
            $this->blockedByBalance,
        );
    }

    /**
     * The plan fields' rules, shared by create and renew.
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>, 2: array<string, string>}
     */
    protected function planValidation(): array
    {
        return [
            [
                'planPackageId' => ['required', Rule::exists('subscription_packages', 'id')->where('is_active', true)],
                'planCollectionType' => ['required', 'in:scheduled,non_scheduled'],
                'planCollectionsPerMonth' => ['required', 'integer', 'min:1', 'max:4'],
                'planMaxClothesPerCycle' => ['required', 'integer', 'min:1', 'max:10000'],
            ],
            [
                'planPackageId.required' => 'Choose a package.',
                'planCollectionsPerMonth.max' => 'A subscription cannot have more than 4 collections per month.',
            ],
            [
                'planPackageId' => 'package',
                'planCollectionType' => 'collection type',
                'planCollectionsPerMonth' => 'number of collections',
                'planMaxClothesPerCycle' => 'max clothes per cycle',
            ],
        ];
    }

    protected function resetPlan(): void
    {
        $this->planPackageId = '';
        $this->planCollectionType = 'scheduled';
        $this->planCollectionsPerMonth = 1;
        $this->planMaxClothesPerCycle = null;
    }

    /**
     * Runs right after a successful submit, in place of the old redirect --
     * everything gets wiped back to a blank slate immediately (same as
     * clearCustomer() plus the order-level fields it doesn't touch), so the
     * Terminal underneath the View Order / New Order modal is already ready
     * for the next transaction the moment it appears. forceWalkIn is
     * deliberately left alone -- that's a whole-session choice, not
     * per-order state.
     */
    protected function resetForNewOrder(Order $order): void
    {
        $this->clearCustomer();
        $this->customerSearch = '';
        $this->discount = 0;
        $this->discountReason = '';
        $this->walkInExtraCharge = 0;
        $this->walkInExtraChargeReason = '';
        $this->cycleOverageCharge = 0;
        $this->creditToApply = 0;
        $this->paymentMethod = 'cash';
        $this->paymentMethodNote = '';
        $this->paymentConfirmed = false;
        $this->useStoreCredit = false;
        $this->notes = '';
        $this->lastSubmittedOrderId = $order->id;
    }

    /**
     * A walk-in customer's row is deliberately NOT created here -- only
     * staged (see $usingPendingCustomer) and actually written inside
     * submitOrder()'s own transaction, right alongside the order itself, so
     * a failed/abandoned order never leaves an orphaned customer behind.
     * This is Terminal-specific: CustomerController::store() (the Customers
     * page's own "+ New Customer") is a fully independent, standalone path
     * and is untouched by this -- adding a customer there was never
     * conditional on an order.
     *
     * Subscription-type customers never come through here: they go to the
     * subscription slide-over, which creates the customer and the
     * subscription together (createSubscription()).
     */
    public function createCustomer(): void
    {
        if ($this->isSubscriptionMode) {
            return;
        }

        if ($this->newCustomerType === 'subscription') {
            $this->validateNewCustomerDetails();
            $this->openSubscriptionPanelForNewCustomer();

            return;
        }

        $this->validateNewCustomerDetails();

        $this->usingPendingCustomer = true;
        $this->showNewCustomerForm = false;
    }

    public function addPackage(): void
    {
        if ($this->selectedPackageId === '' || $this->blockedByBalance) {
            $this->selectedPackageId = '';

            return;
        }

        $package = LaundryPackage::find($this->selectedPackageId);

        if (! $package) {
            return;
        }

        // The cart holds a single package at a time -- selecting a package
        // replaces whatever was there before rather than adding alongside it.
        $this->cart = [[
            'laundry_package_id' => $package->id,
            'name' => $package->name,
            'price' => $this->isSubscriptionMode ? 0.0 : (float) $package->base_price,
            'quantity' => 1,
            'clothes_allowed' => $package->clothes_allowed,
            'clothes' => [],
        ]];

        $this->selectedPackageId = '';
        $this->activePackageLineIndex = 0;
    }

    public function removePackage(int $index): void
    {
        unset($this->cart[$index]);
        $this->cart = array_values($this->cart);
        $this->activePackageLineIndex = empty($this->cart) ? null : min($this->activePackageLineIndex ?? 0, count($this->cart) - 1);
    }

    public function clearCart(): void
    {
        if ($this->isSubscriptionMode) {
            $this->subscriptionClothes = [];

            return;
        }

        $this->cart = [];
        $this->activePackageLineIndex = null;
    }


    public function addClothingItem(int $packageIndex, int $itemId): void
    {
        $item = ClothingItem::find($itemId);

        if (! $item) {
            return;
        }

        if ($this->isSubscriptionMode) {
            foreach ($this->subscriptionClothes as $ci => $clothesLine) {
                if ($clothesLine['clothing_item_id'] === $item->id) {
                    $this->subscriptionClothes[$ci]['quantity']++;

                    return;
                }
            }

            $this->subscriptionClothes[] = [
                'clothing_item_id' => $item->id,
                'name' => $item->name,
                'quantity' => 1,
            ];

            return;
        }

        if (! isset($this->cart[$packageIndex])) {
            return;
        }

        foreach ($this->cart[$packageIndex]['clothes'] as $ci => $clothesLine) {
            if ($clothesLine['clothing_item_id'] === $item->id) {
                $this->cart[$packageIndex]['clothes'][$ci]['quantity']++;

                return;
            }
        }

        $this->cart[$packageIndex]['clothes'][] = [
            'clothing_item_id' => $item->id,
            'name' => $item->name,
            'quantity' => 1,
        ];
    }

    public function incrementClothingItem(int $packageIndex, int $clothesIndex): void
    {
        if (! isset($this->cart[$packageIndex]['clothes'][$clothesIndex])) {
            return;
        }

        $this->cart[$packageIndex]['clothes'][$clothesIndex]['quantity']++;
    }

    /**
     * Decrementing to 0 removes the line entirely -- a clothes item, unlike
     * a package line, has no reason to stay pinned at a forced minimum of 1.
     */
    public function decrementClothingItem(int $packageIndex, int $clothesIndex): void
    {
        if (! isset($this->cart[$packageIndex]['clothes'][$clothesIndex])) {
            return;
        }

        $this->setClothingItemQuantity($packageIndex, $clothesIndex, $this->cart[$packageIndex]['clothes'][$clothesIndex]['quantity'] - 1);
    }

    public function setClothingItemQuantity(int $packageIndex, int $clothesIndex, int $quantity): void
    {
        if (! isset($this->cart[$packageIndex]['clothes'][$clothesIndex])) {
            return;
        }

        if ($quantity <= 0) {
            $this->removeClothingItem($packageIndex, $clothesIndex);

            return;
        }

        $this->cart[$packageIndex]['clothes'][$clothesIndex]['quantity'] = $quantity;
    }

    public function removeClothingItem(int $packageIndex, int $clothesIndex): void
    {
        unset($this->cart[$packageIndex]['clothes'][$clothesIndex]);
        $this->cart[$packageIndex]['clothes'] = array_values($this->cart[$packageIndex]['clothes']);
    }

    public function incrementSubscriptionClothesLine(int $index): void
    {
        if (! isset($this->subscriptionClothes[$index])) {
            return;
        }

        $this->subscriptionClothes[$index]['quantity']++;
    }

    public function decrementSubscriptionClothesLine(int $index): void
    {
        if (! isset($this->subscriptionClothes[$index])) {
            return;
        }

        $this->setSubscriptionClothesQuantity($index, $this->subscriptionClothes[$index]['quantity'] - 1);
    }

    public function setSubscriptionClothesQuantity(int $index, int $quantity): void
    {
        if (! isset($this->subscriptionClothes[$index])) {
            return;
        }

        if ($quantity <= 0) {
            $this->removeSubscriptionClothesLine($index);

            return;
        }

        $this->subscriptionClothes[$index]['quantity'] = $quantity;
    }

    public function removeSubscriptionClothesLine(int $index): void
    {
        unset($this->subscriptionClothes[$index]);
        $this->subscriptionClothes = array_values($this->subscriptionClothes);
    }


public function submitOrder(CustomerBalanceService $balanceService)
{
    $this->syncStoreCredit();

    // Taking money (cash or store credit) needs payments.manage, the same
    // as everywhere else; "Pay later" still works without it.
    $takesPayment = $this->amountToCollect > 0 || $this->creditToApply > 0;

    if ($takesPayment && ! auth()->user()->can('payments.manage')) {
        $this->addError('customAmount', 'You don\'t have permission to take payments. Choose Pay later, or ask someone who can.');

        return;
    }

    if ($this->isSubscriptionMode) {
        return $this->submitSubscriptionCollection();
    }

    $this->sanitizeCart();

    $maxDiscountPercent = (float) Setting::get('order.max_discount_percent', '100');

    $this->newCustomerPhone = PhoneNumber::normalize($this->newCustomerPhone);

    $this->validate([
        'customerId' => $this->usingPendingCustomer ? ['nullable'] : ['required', 'exists:customers,id'],

        // Re-validated here, not just trusted from createCustomer()'s
        // earlier pass -- phone uniqueness in particular could have
        // changed in the meantime (another order creating the same
        // number), and this is the actual point of commitment.
        'newCustomerName' => [$this->usingPendingCustomer ? 'required' : 'nullable', 'string', 'max:255'],
        'newCustomerPhone' => $this->usingPendingCustomer
            ? ['required', 'string', 'regex:'.PhoneNumber::VALID_PATTERN, new UniquePhone('customers', null, 'A customer with this phone number already exists.')]
            : ['nullable'],

        'discountReason' => [$this->discount > 0 ? 'required' : 'nullable', 'string', 'max:255'],

        'discount' => [
            'numeric',
            'min:0',
            function ($attribute, $value, $fail) use ($maxDiscountPercent) {
                if ($this->subtotal > 0 && ($value / $this->subtotal * 100) > $maxDiscountPercent) {
                    $fail("Discount cannot exceed {$maxDiscountPercent}% of the subtotal.");
                }
            },
        ],

        'walkInExtraChargeReason' => [
            $this->walkInExtraChargeEnabled && $this->walkInExtraCharge > 0 ? 'required' : 'nullable',
            'string',
            'max:255',
        ],

        'walkInExtraCharge' => ['numeric', 'min:0', \App\Support\Money::maxRule()],
        // orders.notes is VARCHAR(255): longer used to crash the save.
        'notes' => ['nullable', 'string', 'max:255'],
        'creditToApply' => ['numeric', 'min:0', 'max:' . $this->maxApplicableCredit],

        ...$this->paymentRules(amountRequired: true),
    ], [
        ...$this->paymentMessages(),
        'customerId.required' => 'Select or add a customer first.',
        'newCustomerName.required' => 'Enter a name for the new customer.',
        'newCustomerPhone.required' => 'Enter a phone number for the new customer.',
        'newCustomerPhone.regex' => PhoneNumber::INVALID_MESSAGE,
        'discountReason.required' => 'A discount needs a reason.',
        'walkInExtraChargeReason.required' => 'An extra charge needs a reason.',
        'creditToApply.max' => 'Cannot apply more than the available store credit (or the order total).',
    ]);

    if (empty($this->cart)) {
        $this->addError('cart', 'Add at least one package before creating the order.');

        return;
    }

    // Setting can be toggled off between an amount being typed and
    // submit -- ignored rather than trusted whenever it's disabled, same
    // as discount already is via discountEnabled not gating anything
    // server-side either (its own cap is what's actually enforced).
    $chargesWalkInExtra = $this->walkInExtraChargeEnabled && $this->walkInExtraCharge > 0;

    try {
        [$order, $payments, $customerId, $blockedByBalance] = DB::transaction(
            function () use ($chargesWalkInExtra, $balanceService) {

                // Create a pending walk-in customer inside the transaction.
                // If anything fails, the customer creation is rolled back too.
                $customerId = $this->usingPendingCustomer
                    ? Customer::create([
                        'full_name' => $this->newCustomerName,
                        'phone' => $this->newCustomerPhone,
                        'customer_type' => 'walk_in',
                    ])->id
                    : $this->customerId;

                /*
                 * Check outstanding balances for existing customers.
                 *
                 * New pending customers have no previous orders or
                 * subscription cycles, so they do not need this check.
                 *
                 * CustomerBalanceService handles the balance calculation.
                 * Cancelled orders are excluded according to its logic.
                 */
                if (! $this->usingPendingCustomer) {
                    $customer = Customer::query()
                        ->whereKey($customerId)
                        ->lockForUpdate()
                        ->first();

                    if (
                        ! $customer ||
                        $balanceService->hasOutstandingBalance($customer)
                    ) {
                        return [null, [], $customerId, true];
                    }
                }

                // Create the new walk-in order.
                $order = Order::create([
                    'order_number' => Numbering::nextOrderNumber(),
                    'customer_id' => $customerId,
                    'user_id' => auth()->id(),
                    'order_source' => 'walk_in',
                    'subtotal' => $this->subtotal,
                    'discount' => $this->discount,
                    'discount_reason' => $this->discount > 0
                        ? $this->discountReason
                        : null,
                    'extra_charge' => $chargesWalkInExtra
                        ? $this->walkInExtraCharge
                        : 0,
                    'extra_charge_reason' => $chargesWalkInExtra
                        ? $this->walkInExtraChargeReason
                        : null,
                    'notes' => trim($this->notes) !== ''
                        ? trim($this->notes)
                        : 'None',
                ]);

                $order->refresh();

                // Create order line items.
                $this->createLineItems($order);

                // Apply customer credit and any payment received.
                $payments = $this->applyCreditAndPayment($order);

                // Generate the receipt.
                $order->receipt()->create([
                    'receipt_number' => Numbering::nextReceiptNumber(),
                    'reprint_count' => 0,
                ]);

                return [$order, $payments, $customerId, false];
            }
        );
    } catch (QueryException $e) {
        $this->addError('cart', $this->friendlyDatabaseError($e));

        return;
    }

    // Stop if the customer has an outstanding balance.
    if ($blockedByBalance) {
        $this->addError(
            'cart',
            'This customer has an outstanding balance. Please settle the balance before creating a walk-in order.'
        );

        return;
    }

    // Continue with the existing successful-order flow.
    $this->customerId = $customerId;
    $this->usingPendingCustomer = false;

    // Broadcast only after the transaction has committed.
    OrderStatusChanged::dispatch($order, null);

    foreach ($payments as $payment) {
        PaymentReceived::dispatch($payment);
    }

    $this->resetForNewOrder($order);
}



   
protected function submitSubscriptionCollection()
    {
   $collection = $this->collection;

if (! $collection || $collection->status !== 'scheduled') {
    $this->addError('cart', 'This collection is no longer available.');

    return;
}

    // A collection can have only one subscription order.
    if (Order::where('collection_id', $collection->id)->exists()) {
    $this->addError(
        'cart',
        'An order has already been created for this collection.'
    );

    return;
}

    $customer = $collection->subscription?->customer;

    if (! $customer) {
        $this->addError('cart', 'The customer for this collection could not be found.');

        return;
    }

    $this->sanitizeSubscriptionClothes();

    $chargesForCycleOverage = $this->chargeForCycleOverage && $this->cycleOverageCount > 0;

    $this->validate([
        // cycleOverageCharge is a float defaulting to 0.0, never null --
        // 'nullable' wouldn't actually skip 'min:0.01' against that
        // default, so the two rule sets are kept fully separate instead.
        'cycleOverageCharge' => $chargesForCycleOverage
            ? ['required', 'numeric', 'min:0.01', \App\Support\Money::maxRule()]
            : ['numeric', 'min:0', \App\Support\Money::maxRule()],

        'notes' => ['nullable', 'string', 'max:255'],

        'creditToApply' => ['numeric', 'min:0', 'max:' . $this->maxApplicableCredit],

        // Paying is optional on a visit: what this cycle still owes is
        // shown, and the collection can be recorded without taking it.
        ...$this->paymentRules(amountRequired: false),
    ], [
        'cycleOverageCharge.required' => 'This cycle is over its max clothes limit — enter the overage charge.',
        'creditToApply.max' => 'Cannot apply more than the available store credit (or the order total).',
        ...$this->paymentMessages(),
    ]);

    if (empty($this->subscriptionClothes)) {
        $this->addError('cart', 'Record at least one clothing item collected.');

        return;
    }

    if (! LaundryPackage::where('is_active', true)->exists()) {
        $this->addError('cart', 'No active laundry package exists to record this collection against.');

        return;
    }

    try {
        [$order, $payments] = DB::transaction(function () use (
            $collection,
            $chargesForCycleOverage
        ) {
            // A cycle's flat monthly price belongs to the cycle itself
            // (payments.subscription_id + subscription_cycle_id), not to
            // any one collection's order -- every collection in the
            // cycle draws against the same shared balance. The order
            // created here only ever carries this visit's own
            // cycle_overage_charge, if any (the only chargeable
            // over-the-limit event -- see cycleOverageCharge's doc
            // comment). A legacy collection predating cycles
            // (subscriptionCycle null) falls back to the old behavior:
            // the price goes directly on its own order, since there's no
            // cycle to attach a cycle-level payment to.
            $cycle = $collection->subscriptionCycle;

            $order = Order::create([
                'order_number' => Numbering::nextOrderNumber(),
                'customer_id' => $collection->subscription->customer_id,
                'collection_id' => $collection->id,
                'user_id' => auth()->id(),
                'order_source' => 'subscription',
                'subtotal' => $cycle ? 0 : $this->subtotal,
                'discount' => 0,
                'extra_charge' => 0,
                'cycle_overage_charge' => $chargesForCycleOverage
                    ? $this->cycleOverageCharge
                    : 0,
                'notes' => trim($this->notes) !== ''
                    ? trim($this->notes)
                    : 'None',
            ]);

            $order->refresh();

            $this->createLineItems($order);

            $payments = $cycle
                ? $this->applyCreditAndPayment($cycle, $order)
                : $this->applyCreditAndPayment($order);

            $order->receipt()->create([
                'receipt_number' => Numbering::nextReceiptNumber(),
                'reprint_count' => 0,
            ]);

            $collection->update([
               'status' => 'collected',
               'collected_at' => now(),
           ]);

            




            $cycle?->closeIfExhausted();

            return [$order, $payments];
        });
    } catch (QueryException $e) {
        $this->addError('cart', $this->friendlyDatabaseError($e));

        return;
    }

    OrderStatusChanged::dispatch($order, null);
    CollectionStatusChanged::dispatch($collection);

    foreach ($payments as $payment) {
        PaymentReceived::dispatch($payment);
    }

    $this->resetForNewOrder($order);
}


    /**
     * $cart is an ordinary public Livewire property, so the client can push
     * an arbitrary syncInput update to any of its values (price, quantity,
     * even the package id) that bypasses addPackage() entirely. Called
     * before subtotal is first read in submitOrder() --
     * once read, Livewire's #[Computed] caches it for the rest of the
     * request, so this has to run first or the tampered value sticks.
     * Re-derives name/price from the real package row and drops any line
     * whose package no longer exists; quantity is clamped, never trusted.
     */
    protected function sanitizeCart(): void
    {
        $packages = LaundryPackage::whereIn('id', collect($this->cart)->pluck('laundry_package_id'))
            ->get()
            ->keyBy('id');

        $this->cart = collect($this->cart)
            ->filter(fn ($line) => $packages->has($line['laundry_package_id']))
            ->map(function ($line) use ($packages) {
                $package = $packages[$line['laundry_package_id']];

                $line['name'] = $package->name;
                $line['price'] = (float) $package->base_price;
                // Lower bound guards against 0/negative; the upper bound is
                // a sanity cap, not a business rule -- no real walk-in visit
                // needs 100+ of the same package line, so anything past that
                // is tampering (or a stuck click), not a legitimate order.
                $line['quantity'] = min(100, max(1, (int) $line['quantity']));

                return $line;
            })
            ->values()
            ->all();
    }

    /**
     * Same tampering exposure as $cart (see sanitizeCart() above), and the
     * stakes are arguably higher here: quantity feeds cycleOverageCount,
     * which decides whether a charge is even required at all -- a tampered
     * negative quantity could zero out an overage that's really there and
     * skip the charge entirely, not just misprice a line. Called before
     * cycleOverageCount is first read in submitSubscriptionCollection().
     * Clothes lines snapshot at price 0 regardless (the cycle's flat price
     * is what's actually charged), so name/id are re-derived for data
     * integrity, not because a tampered price could be smuggled through here.
     */
    protected function sanitizeSubscriptionClothes(): void
    {
        $items = ClothingItem::whereIn('id', collect($this->subscriptionClothes)->pluck('clothing_item_id'))
            ->get()
            ->keyBy('id');

        $this->subscriptionClothes = collect($this->subscriptionClothes)
            ->filter(fn ($line) => $items->has($line['clothing_item_id']))
            ->map(function ($line) use ($items) {
                $line['name'] = $items[$line['clothing_item_id']]->name;
                $line['quantity'] = min(100, max(1, (int) $line['quantity']));

                return $line;
            })
            ->values()
            ->all();
    }

    /**
     * Marks a clothes line as "extra" once the running total for the whole
     * cart passes the subscription's allowance -- line-level granularity,
     * not per-unit, to keep the allocation simple and deterministic.
     */
    protected function createLineItems(Order $order): void
    {
        if ($this->isSubscriptionMode) {
            $this->createSubscriptionLineItems($order);

            return;
        }

        foreach ($this->cart as $line) {
            $packageLine = $order->packageLines()->create([
                'laundry_package_id' => $line['laundry_package_id'],
                'package_name_snapshot' => $line['name'],
                'package_price_snapshot' => $line['price'],
                'quantity' => $line['quantity'],
            ]);

            foreach ($line['clothes'] as $clothesLine) {
                $packageLine->clothesLines()->create([
                    'clothing_item_id' => $clothesLine['clothing_item_id'],
                    'item_name_snapshot' => $clothesLine['name'],
                    'item_price_snapshot' => 0,
                    'quantity' => $clothesLine['quantity'],
                    'is_extra' => false,
                ]);
            }
        }
    }

    /**
     * Subscription clothes never went through a real package pick (see
     * $subscriptionClothes) -- a single container line is created here,
     * invisibly, purely to satisfy order_package_lines.laundry_package_id.
     * Its price always snapshots to 0; the subscription fee is what's
     * actually being charged, via the cycle.
     */
    protected function createSubscriptionLineItems(Order $order): void
    {
        // Guaranteed to exist -- submitSubscriptionCollection() checks
        // before opening the transaction this runs inside.
        $container = LaundryPackage::where('is_active', true)->orderBy('name')->first();

        $packageLine = $order->packageLines()->create([
            'laundry_package_id' => $container->id,
            'package_name_snapshot' => $container->name,
            'package_price_snapshot' => 0,
            'quantity' => 1,
        ]);

        $cumulative = 0;

        foreach ($this->subscriptionClothes as $clothesLine) {
            $cumulative += $clothesLine['quantity'];
            $isExtra = $cumulative > $this->allowance;

            $packageLine->clothesLines()->create([
                'clothing_item_id' => $clothesLine['clothing_item_id'],
                'item_name_snapshot' => $clothesLine['name'],
                'item_price_snapshot' => 0,
                'quantity' => $clothesLine['quantity'],
                'is_extra' => $isExtra,
            ]);
        }
    }

    /**
     * Applies store credit (§2.5: "Apply credit_applied portion, collect the
     * remaining cash/card amount") then records payment, across one or more
     * targets in priority order -- e.g. a subscription cycle's shared flat
     * price first, then the current visit's own order for any
     * over-allowance extra charge left over once the cycle's price is
     * settled. Walk-in orders just pass their single order through. Each
     * target's own balanceDue() is what's drawn against, since a cycle may
     * already carry payments from an earlier collection in it.
     * trg_credit_transactions_overdraft_guard and trg_payments_cap_guard are
     * what actually enforce correctness per target; creditToApply/
     * amountToCollect being pre-validated against the combined total is a UX
     * nicety, not the real guarantee against double-spend or overpaying any
     * single target.
     *
     * @return list<\App\Models\Payment>
     */
    protected function applyCreditAndPayment(Order|SubscriptionCycle ...$targets): array
    {
        $creditRemaining = Setting::get('payment.store_credit_enabled', 'true') === 'true'
            ? $this->creditToApply
            : 0;
        $cashRemaining = $this->amountToCollect;
        $payments = [];

        foreach ($targets as $target) {
            $due = $target->balanceDue();

            if ($due <= 0) {
                continue;
            }

            $creditApplied = min($creditRemaining, $due);
            $cashApplied = min($cashRemaining, $due - $creditApplied);
            $paymentAmount = round($creditApplied + $cashApplied, 2);

            $customer = $target instanceof Order ? $target->customer : $target->subscription->customer;

            if ($creditApplied > 0) {
                $customer->creditTransactions()->create([
                    'type' => 'debit',
                    'amount' => $creditApplied,
                    'reference_type' => $target instanceof Order ? 'order' : 'subscription_cycle',
                    'reference_id' => $target->id,
                    'created_by' => auth()->id(),
                ]);
            }

            if ($paymentAmount > 0) {
                $attributes = [
                    'amount' => $paymentAmount,
                    'credit_applied' => $creditApplied,
                    'method' => $creditApplied >= $paymentAmount ? 'store_credit' : $this->paymentMethod,
                    'method_note' => $creditApplied >= $paymentAmount ? null : ($this->paymentMethod === 'other' ? $this->paymentMethodNote : null),
                    'received_by' => auth()->id(),
                ];

                $payments[] = $target instanceof Order
                    ? $target->payments()->create($attributes)
                    : $target->payments()->create($attributes + ['subscription_id' => $target->subscription_id]);
            }

            $creditRemaining = round($creditRemaining - $creditApplied, 2);
            $cashRemaining = round($cashRemaining - $cashApplied, 2);
        }

        return $payments;
    }

    /**
     * The cart's payment rules, shared by walk-in orders and visits.
     * - Cash: the amount handed over; more than is due is fine (the extra
     *   is change and isn't recorded -- amountToCollect clamps it).
     * - Other: the amount, never more than is due.
     * - Wave / APS: no amount (always the full amount due), but the
     *   "confirm payment" box must be ticked.
     * A walk-in on Pay now must take something; on a visit it's optional.
     *
     * @return array<string, mixed>
     */
    protected function paymentRules(bool $amountRequired): array
    {
        $paying = $this->paymentTiming === 'pay_now' && $this->remainingDue > 0;
        $transfer = self::isTransferMethod($this->paymentMethod);

        $amount = ['nullable', 'numeric', 'min:0'];

        if ($paying && ! $transfer) {
            $amount = $amountRequired
                ? ['required', 'numeric', 'min:0.01']
                : ['nullable', 'numeric', 'min:0'];
            $amount[] = $this->paymentMethod === 'cash'
                ? \App\Support\Money::maxRule()
                : 'max:'.$this->remainingDue;
        }

        return [
            'customAmount' => $amount,
            'paymentMethod' => [$this->amountToCollect > 0 ? 'required' : 'nullable', 'in:cash,wave,aps,other'],
            'paymentMethodNote' => [
                $this->paymentMethod === 'other' && $this->amountToCollect > 0 ? 'required' : 'nullable',
                'string',
                'max:255',
            ],
            'paymentConfirmed' => $paying && $transfer ? ['accepted'] : ['boolean'],
        ];
    }

    /** @return array<string, string> */
    protected function paymentMessages(): array
    {
        return [
            'customAmount.required' => 'Enter the amount received, or switch to Pay on Pickup.',
            'customAmount.min' => 'Amount must be greater than 0.',
            'customAmount.max' => 'Cannot collect more than the remaining due.',
            'paymentMethodNote.required' => 'Specify what "Other" payment method was used.',
            'paymentConfirmed.accepted' => 'Check the box to confirm the '.self::methodLabel($this->paymentMethod).' payment.',
        ];
    }

    /**
     * Translates a trigger's SIGNAL rejection into a message a staff member
     * can act on, instead of a raw SQLSTATE error reaching the UI.
     */
    protected function friendlyDatabaseError(QueryException $e): string
    {
        $message = $e->getMessage();

        return match (true) {
            str_contains($message, 'Payment would exceed order total') => 'This payment would exceed the order total. Refresh and try again.',
            str_contains($message, 'Payment would exceed cycle total') => 'This payment would exceed the subscription cycle total,it may have just been paid elsewhere. Refresh and try again.',
            str_contains($message, 'Insufficient store credit balance') => 'Insufficient store credit balance , it may have just been redeemed elsewhere. Refresh and try again.',
            default => 'Something went wrong saving this order. No charge was made.',
        };
    }
};
?>

<div wire:key="terminal-root">

    @if ($showNewCustomerForm)
        <div class="fixed inset-0 bg-ink/40 backdrop-blur-sm z-40 flex items-center justify-center p-4" wire:click.self="$set('showNewCustomerForm', false)" x-transition.opacity>
            <div class="bg-surface border border-line border-t-4 border-t-accent rounded-2xl shadow-xl w-full max-w-md p-6" wire:click.stop role="dialog" aria-modal="true" aria-labelledby="new-customer-title" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100">
                <div class="flex items-center justify-between mb-4">
                    <h3 id="new-customer-title" class="text-lg font-semibold text-ink">New Customer</h3>
                    <button type="button" wire:click="$set('showNewCustomerForm', false)" class="w-9 h-9 rounded-lg text-ink-faint hover:text-ink hover:bg-surface-2 transition-colors" aria-label="Close">✕</button>
                </div>
                <div class="space-y-4">
                    <div>
                        <x-input-label for="nc_name" value="Full name" />
                        <input id="nc_name" type="text" wire:model.blur="newCustomerName" autocomplete="off" class="mt-1 w-full h-11 bg-surface border-line-strong rounded-lg shadow-sm text-sm focus:border-accent focus:ring-accent @error('newCustomerName') border-critical @enderror">
                        @error('newCustomerName') <p class="text-critical text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <x-input-label for="nc_phone" value="Phone" />
                        <input id="nc_phone" type="tel" inputmode="tel" wire:model.blur="newCustomerPhone" placeholder="835190199" autocomplete="off" class="mt-1 w-full h-11 bg-surface border-line-strong rounded-lg shadow-sm text-sm font-mono focus:border-accent focus:ring-accent @error('newCustomerPhone') border-critical @enderror">
                        @error('newCustomerPhone')
                            <p class="text-critical text-xs mt-1">{{ $message }}</p>
                        @else
                            <p class="text-ink-faint text-xs mt-1">{{ \App\Support\PhoneNumber::HINT }}</p>
                        @enderror
                    </div>

                    {{-- No submit button: choosing the type is the action (see updatedNewCustomerType()). --}}
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-ink-muted mb-2" id="nc_type_label">Customer type</p>
                        {{-- One switch, not two cards. Walk-in adds the customer; Subscription
                             opens the plan steps in this same modal. --}}
                        <div class="grid grid-cols-2 p-1 rounded-xl bg-surface-2 border border-line" role="radiogroup" aria-labelledby="nc_type_label">
                            <label class="flex items-center justify-center h-10 rounded-lg text-sm font-semibold text-ink-muted cursor-pointer transition-colors hover:text-ink has-[:checked]:bg-surface has-[:checked]:text-accent-ink has-[:checked]:shadow-sm has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent">
                                <input type="radio" wire:model.live="newCustomerType" value="walk_in" class="sr-only">
                                Walk-in
                            </label>
                            <label class="flex items-center justify-center h-10 rounded-lg text-sm font-semibold text-ink-muted cursor-pointer transition-colors hover:text-ink has-[:checked]:bg-surface has-[:checked]:text-amber-700 has-[:checked]:shadow-sm has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-amber-500">
                                <input type="radio" wire:model.live="newCustomerType" value="subscription" class="sr-only">
                                Subscription
                            </label>
                        </div>
                        <p class="text-xs text-ink-faint mt-1.5">Walk-in adds them and starts the order. Subscription shows the plans here.</p>
                        @error('newCustomerType') <p class="text-critical text-xs mt-1">{{ $message }}</p> @enderror
                    </div>

                    <p wire:loading wire:target="newCustomerType" class="text-xs text-ink-muted">Working…</p>
                    <div class="flex justify-end">
                        <button type="button" wire:click="$set('showNewCustomerForm', false)" class="inline-flex items-center px-3.5 h-10 rounded-lg border border-line-strong bg-surface text-sm font-medium text-ink-muted hover:bg-surface-2 hover:text-ink transition-colors">Cancel</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if ($this->showsSubscriptionPanel)
        @php
            // Each package keeps one colour (picked by its id), so the same package
            // always looks the same. Classes are written out in full so Tailwind
            // generates them.
            $packageTones = [
                ['band' => 'bg-sky-500', 'chip' => 'bg-sky-500/10 text-sky-600', 'price' => 'text-sky-600', 'pick' => 'has-[:checked]:border-sky-500 has-[:checked]:ring-sky-500 has-[:checked]:bg-sky-500/5', 'dot' => 'group-has-[:checked]:border-sky-500 group-has-[:checked]:bg-sky-500'],
                ['band' => 'bg-violet-500', 'chip' => 'bg-violet-500/10 text-violet-600', 'price' => 'text-violet-600', 'pick' => 'has-[:checked]:border-violet-500 has-[:checked]:ring-violet-500 has-[:checked]:bg-violet-500/5', 'dot' => 'group-has-[:checked]:border-violet-500 group-has-[:checked]:bg-violet-500'],
                ['band' => 'bg-emerald-500', 'chip' => 'bg-emerald-500/10 text-emerald-600', 'price' => 'text-emerald-600', 'pick' => 'has-[:checked]:border-emerald-500 has-[:checked]:ring-emerald-500 has-[:checked]:bg-emerald-500/5', 'dot' => 'group-has-[:checked]:border-emerald-500 group-has-[:checked]:bg-emerald-500'],
                ['band' => 'bg-amber-500', 'chip' => 'bg-amber-500/10 text-amber-600', 'price' => 'text-amber-600', 'pick' => 'has-[:checked]:border-amber-500 has-[:checked]:ring-amber-500 has-[:checked]:bg-amber-500/5', 'dot' => 'group-has-[:checked]:border-amber-500 group-has-[:checked]:bg-amber-500'],
                ['band' => 'bg-rose-500', 'chip' => 'bg-rose-500/10 text-rose-600', 'price' => 'text-rose-600', 'pick' => 'has-[:checked]:border-rose-500 has-[:checked]:ring-rose-500 has-[:checked]:bg-rose-500/5', 'dot' => 'group-has-[:checked]:border-rose-500 group-has-[:checked]:bg-rose-500'],
                ['band' => 'bg-teal-500', 'chip' => 'bg-teal-500/10 text-teal-600', 'price' => 'text-teal-600', 'pick' => 'has-[:checked]:border-teal-500 has-[:checked]:ring-teal-500 has-[:checked]:bg-teal-500/5', 'dot' => 'group-has-[:checked]:border-teal-500 group-has-[:checked]:bg-teal-500'],
            ];
            $currentPackageId = $renewingSubscriptionId ? $this->activeSubscriptionForDecision?->subscription_package_id : null;
            $chosen = $this->chosenPlanPackage;
            $customerReady = $this->planCustomerReady;
            $stepIndex = ! $customerReady ? 0 : (! $chosen ? 1 : 2);
            $panelTitle = $renewingSubscriptionId ? 'Renew Subscription' : ($creatingSubscriptionCustomer ? 'New Subscription Customer' : 'Set Up Subscription');
        @endphp
        <div wire:key="subscription-panel" x-data="{ shown: false }" x-init="$nextTick(() => shown = true)" x-on:keydown.escape.window="$wire.closeSubscriptionPanel()">
            <div x-show="shown" x-transition.opacity class="fixed inset-0 bg-black/40 z-40" wire:click="closeSubscriptionPanel"></div>

            {{-- A brand-new customer gets ONE centred modal (the New Customer pop-up grown
                 to hold the plan); renew / set-up for an existing customer stay a slide-over. --}}
            <div
                x-show="shown"
                @if ($creatingSubscriptionCustomer)
                    x-transition:enter="transition ease-out duration-200"
                    x-transition:enter-start="opacity-0 scale-95"
                    x-transition:enter-end="opacity-100 scale-100"
                    class="fixed z-50 inset-x-0 top-[3vh] mx-auto w-[calc(100%-2rem)] max-w-3xl max-h-[94vh] bg-surface border border-line border-t-4 border-t-accent rounded-2xl shadow-xl flex flex-col"
                    data-new-customer-modal
                @else
                    x-transition:enter="transition ease-out duration-300"
                    x-transition:enter-start="translate-x-full"
                    x-transition:enter-end="translate-x-0"
                    class="fixed inset-y-0 right-0 z-50 w-full sm:w-[40rem] lg:w-[44rem] bg-surface border-l border-line shadow-xl flex flex-col"
                @endif
                role="dialog" aria-modal="true" aria-labelledby="subscription-panel-title"
            >
                {{-- Header + progress --}}
                <div class="flex-none px-5 sm:px-6 pt-4 pb-3.5 border-b border-line space-y-3.5">
                    <div class="flex items-center gap-3">
                        <span class="w-10 h-10 rounded-xl bg-amber-500/15 text-amber-700 dark:text-amber-300 flex items-center justify-center flex-none">
                            <x-nav-icon name="repeat" class="w-5 h-5" />
                        </span>
                        <div class="flex-1 min-w-0">
                            <h3 id="subscription-panel-title" class="text-lg font-semibold text-ink">{{ $panelTitle }}</h3>
                            <p class="text-xs text-ink-muted">Nothing is saved until you press {{ $renewingSubscriptionId ? 'Renew' : 'Create' }}.</p>
                        </div>
                        <button type="button" wire:click="closeSubscriptionPanel" class="w-10 h-10 rounded-lg border border-line-strong text-ink-faint hover:text-ink hover:bg-surface-2 transition-colors" aria-label="Close">✕</button>
                    </div>
                    <ol class="grid grid-cols-3 gap-2" aria-label="Progress">
                        @foreach (['Customer', 'Plan', 'Review'] as $i => $stepLabel)
                            @php $done = $i < $stepIndex; $on = $i === $stepIndex; @endphp
                            <li class="flex items-center gap-2" @if ($on) aria-current="step" @endif>
                                <span class="w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold flex-none {{ $done ? 'bg-success text-white' : ($on ? 'bg-amber-400 text-ink' : 'bg-surface-2 border border-line-strong text-ink-faint') }}">
                                    @if ($done)<span aria-hidden="true">✓</span><span class="sr-only">Done:</span>@else{{ $i + 1 }}@endif
                                </span>
                                <span class="text-sm {{ $on ? 'font-bold text-ink' : ($done ? 'text-success' : 'text-ink-faint') }}">{{ $stepLabel }}</span>
                            </li>
                        @endforeach
                    </ol>
                </div>

                {{-- Scrolling body + footer pinned at the bottom, so Create/Cancel are always in reach. --}}
                <form wire:submit="{{ $renewingSubscriptionId ? 'renewSubscription' : 'createSubscription' }}" class="flex-1 min-h-0 flex flex-col">
                    <div class="flex-1 overflow-y-auto p-5 sm:p-6 space-y-7">

                        {{-- 1 · Customer --}}
                        <section class="space-y-2.5">
                            <div class="text-xs font-bold uppercase tracking-wide text-ink-muted">1 · Customer</div>

                            @if ($creatingSubscriptionCustomer)
                                {{-- Same fields and type switch as the New Customer pop-up -- this is that
                                     pop-up, grown to hold the plan. Switching back to Walk-in adds them as a walk-in. --}}
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <div>
                                        <x-input-label for="sp_name" value="Full name" />
                                        <input id="sp_name" type="text" wire:model.blur="newCustomerName" autocomplete="off" class="mt-1 w-full h-11 bg-surface border-line-strong rounded-lg shadow-sm text-sm focus:border-accent focus:ring-accent @error('newCustomerName') border-critical @enderror">
                                        @error('newCustomerName') <p class="text-critical text-xs mt-1">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <x-input-label for="sp_phone" value="Phone" />
                                        <input id="sp_phone" type="tel" inputmode="tel" wire:model.blur="newCustomerPhone" placeholder="835190199" autocomplete="off" class="mt-1 w-full h-11 bg-surface border-line-strong rounded-lg shadow-sm text-sm font-mono focus:border-accent focus:ring-accent @error('newCustomerPhone') border-critical @enderror">
                                        @error('newCustomerPhone')
                                            <p class="text-critical text-xs mt-1">{{ $message }}</p>
                                        @else
                                            <p class="text-ink-faint text-xs mt-1">{{ \App\Support\PhoneNumber::HINT }}</p>
                                        @enderror
                                    </div>
                                </div>
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wide text-ink-muted mb-2">Customer type</p>
                                    <div class="grid grid-cols-2 p-1 rounded-xl bg-surface-2 border border-line max-w-sm" data-customer-type-switch>
                                        <button type="button" wire:click="switchNewCustomerToWalkIn" class="flex items-center justify-center h-10 rounded-lg text-sm font-semibold text-ink-muted hover:text-ink transition-colors">Walk-in</button>
                                        <span class="flex items-center justify-center h-10 rounded-lg bg-surface text-sm font-semibold text-amber-700 shadow-sm" aria-current="true">Subscription</span>
                                    </div>
                                </div>
                            @else
                                <div class="flex items-center gap-3 p-3 rounded-xl border border-line bg-surface-2">
                                    <span class="w-10 h-10 rounded-full bg-accent text-white flex items-center justify-center text-sm font-bold flex-none" aria-hidden="true">
                                        {{ Str::upper(Str::substr($this->selectedCustomer?->full_name ?? '?', 0, 1)) }}
                                    </span>
                                    <div class="flex-1 min-w-0">
                                        <div class="font-semibold text-ink truncate">{{ $this->selectedCustomer?->full_name }}</div>
                                        <div class="font-mono text-xs text-ink-muted">{{ $this->selectedCustomer?->phone }}</div>
                                        @if ($renewingSubscriptionId && ($current = $this->activeSubscriptionForDecision))
                                            @php $lastCycle = $current->cycles()->latest('id')->first(); @endphp
                                            {{-- What they're renewing from. --}}
                                            <div class="mt-1 text-xs" data-current-plan>
                                                <span class="text-ink-faint">Current plan:</span>
                                                <span class="font-semibold text-ink">{{ $current->subscriptionPackage?->name ?? '—' }}</span>
                                                <span class="text-ink-muted">· {{ $current->collections_per_month }} {{ Str::plural('visit', $current->collections_per_month) }} · {{ $current->max_clothes_per_cycle }} clothes max</span>
                                                @if ($lastCycle?->ends_on)
                                                    <span class="text-ink-muted">· last cycle finished {{ $lastCycle->ends_on->format('j M') }}</span>
                                                @endif
                                            </div>
                                        @else
                                            <div class="text-xs text-ink-muted mt-0.5">Subscription customer with no active subscription yet.</div>
                                        @endif
                                    </div>
                                </div>
                            @endif
                        </section>

                        {{-- 2 · Plan --}}
                        <section class="space-y-2.5">
                            <div class="flex items-baseline justify-between gap-2">
                                <div class="text-xs font-bold uppercase tracking-wide text-ink-muted" id="sp_package_label">2 · Choose a package</div>
                                <span class="text-xs text-ink-faint">From Catalog → Packages</span>
                            </div>

                            @if ($this->subscriptionPackages->isEmpty())
                                <p class="rounded-xl border border-line bg-surface-2 p-3 text-sm text-ink-muted">No active subscription packages. Add one under Catalog → Packages first.</p>
                            @elseif ($this->subscriptionPackages->count() > 3)
                                {{-- More than 3 packages don't fit as cards -- a dropdown, with the chosen one summarised below. --}}
                                <select id="sp_package" aria-labelledby="sp_package_label" wire:model.live="planPackageId" class="block w-full h-11 bg-surface border-line-strong text-ink rounded-lg shadow-sm text-sm focus:border-accent focus:ring-accent">
                                    <option value="">Select a package…</option>
                                    @foreach ($this->subscriptionPackages as $package)
                                        <option value="{{ $package->id }}">{{ $package->name }} — GMD {{ number_format($package->monthly_price, 2) }}</option>
                                    @endforeach
                                </select>

                                @if ($chosen)
                                    @php $tone = $packageTones[$chosen->id % count($packageTones)]; @endphp
                                    <div class="rounded-xl border border-line p-3 grid grid-cols-2 sm:grid-cols-4 gap-2 text-xs {{ $tone['chip'] }}" data-package-summary>
                                        <div><div class="text-ink-faint">Price</div><div class="font-mono tabular-nums font-semibold {{ $tone['price'] }}">GMD {{ number_format($chosen->monthly_price, 2) }}</div></div>
                                        <div><div class="text-ink-faint">Per visit</div><div class="text-ink">{{ $chosen->clothes_allowance }} items</div></div>
                                        <div><div class="text-ink-faint">Visits</div><div class="text-ink">{{ $chosen->collections_per_month }}</div></div>
                                        <div><div class="text-ink-faint">Clothes max</div><div class="text-ink">{{ $chosen->max_clothes_per_cycle }}</div></div>
                                    </div>
                                @endif
                            @else
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3" role="radiogroup" aria-labelledby="sp_package_label">
                                    @foreach ($this->subscriptionPackages as $package)
                                        @php $tone = $packageTones[$package->id % count($packageTones)]; @endphp
                                        <label wire:key="sp-package-{{ $package->id }}" data-package-card
                                            class="group relative flex flex-col overflow-hidden rounded-2xl border border-line bg-surface shadow-sm cursor-pointer ring-0 transition duration-150 hover:-translate-y-0.5 hover:shadow-md has-[:checked]:ring-2 has-[:checked]:-translate-y-0.5 has-[:checked]:shadow-md has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent {{ $tone['pick'] }}">
                                            <input type="radio" wire:model.live="planPackageId" value="{{ $package->id }}" class="sr-only">
                                            <div class="h-1.5 {{ $tone['band'] }}"></div>
                                            <div class="flex flex-col flex-1 p-4 pt-3">
                                                <div class="flex items-start justify-between gap-2">
                                                    <span class="text-sm font-bold text-ink leading-snug">{{ $package->name }}</span>
                                                    <span class="flex-none w-5 h-5 rounded-full border-2 border-line-strong flex items-center justify-center transition-colors {{ $tone['dot'] }}" aria-hidden="true">
                                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 text-white opacity-0 transition-opacity group-has-[:checked]:opacity-100" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                                                    </span>
                                                </div>
                                                @if ($currentPackageId === $package->id)
                                                    <span class="mt-2 self-start inline-flex items-center gap-1 rounded-full bg-amber-500/10 px-2 py-0.5 text-[11px] font-semibold text-amber-700" data-current-plan-tag>★ Current plan</span>
                                                @endif
                                                <div class="mt-2 flex items-baseline gap-1">
                                                    <span class="font-mono text-xs text-ink-faint">GMD</span>
                                                    <span class="text-2xl font-extrabold tabular-nums {{ $tone['price'] }}">{{ number_format($package->monthly_price, 2) }}</span>
                                                    <span class="text-xs text-ink-faint">/month</span>
                                                </div>
                                                <ul class="mt-3 pt-3 border-t border-line space-y-1.5 text-xs text-ink-muted">
                                                    @foreach ([
                                                        ['repeat', $package->collections_per_month.' '.Str::plural('visit', $package->collections_per_month).' per cycle'],
                                                        ['shirt', 'Up to '.$package->clothes_allowance.' items a visit'],
                                                        ['box', $package->max_clothes_per_cycle.' clothes max a cycle'],
                                                    ] as [$icon, $feature])
                                                        <li class="flex items-center gap-2">
                                                            <span class="w-5 h-5 rounded-md flex items-center justify-center flex-none {{ $tone['chip'] }}"><x-nav-icon :name="$icon" class="w-3 h-3" /></span>
                                                            {{ $feature }}
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            </div>
                                        </label>
                                    @endforeach
                                </div>
                            @endif
                            @error('planPackageId') <p class="text-critical text-xs">{{ $message }}</p> @enderror
                        </section>

                        {{-- 3 · Visits & limits: filled in from the plan, editable --}}
                        <section class="space-y-3 {{ $chosen ? '' : 'opacity-50 pointer-events-none' }}" @if (! $chosen) aria-disabled="true" @endif>
                            <div class="flex items-baseline justify-between gap-2">
                                <div class="text-xs font-bold uppercase tracking-wide text-ink-muted">3 · Visits &amp; limits</div>
                                <span class="text-xs text-ink-faint">{{ $chosen ? 'Filled in from '.$chosen->name.'; change if needed' : 'Pick a plan first' }}</span>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div class="rounded-xl border border-line p-3.5 space-y-2">
                                    <span class="block text-sm font-semibold text-ink" id="sp_collections_label">Visits per cycle</span>
                                    <div class="flex items-center gap-2.5" role="group" aria-labelledby="sp_collections_label">
                                        <button type="button" wire:click="stepPlanVisits(-1)" @disabled(($planCollectionsPerMonth ?? 1) <= 1) aria-label="Fewer visits" class="w-10 h-10 rounded-lg border border-line-strong bg-surface text-lg text-ink disabled:opacity-40">−</button>
                                        <span class="min-w-[2rem] text-center font-mono text-2xl font-extrabold tabular-nums text-ink" aria-live="polite">{{ $planCollectionsPerMonth }}</span>
                                        <button type="button" wire:click="stepPlanVisits(1)" @disabled(($planCollectionsPerMonth ?? 1) >= 4) aria-label="More visits" class="w-10 h-10 rounded-lg border border-line-strong bg-surface text-lg text-ink disabled:opacity-40">+</button>
                                        <span class="text-xs text-ink-faint">max 4</span>
                                    </div>
                                    @if ($chosen && (int) $planCollectionsPerMonth !== (int) $chosen->collections_per_month)
                                        <p class="text-xs text-amber-700 dark:text-amber-300">Plan default is {{ $chosen->collections_per_month }}. The price stays GMD {{ number_format($chosen->monthly_price, 2) }}.</p>
                                    @else
                                        <p class="text-xs text-ink-faint">Each visit uses one from the bundle.</p>
                                    @endif
                                    @error('planCollectionsPerMonth') <p class="text-critical text-xs">{{ $message }}</p> @enderror
                                </div>

                                <div class="rounded-xl border border-line p-3.5 space-y-2">
                                    <label for="sp_max_clothes" class="block text-sm font-semibold text-ink">Max clothes per cycle</label>
                                    <input id="sp_max_clothes" type="number" min="1" wire:model.live.debounce.400ms="planMaxClothesPerCycle" class="w-full h-10 bg-surface border-line-strong rounded-lg shadow-sm text-base font-bold font-mono @error('planMaxClothesPerCycle') border-critical @enderror">
                                    @if ($chosen)
                                        <p class="flex items-center justify-between text-xs text-ink-faint">
                                            <span>Plan default {{ $chosen->max_clothes_per_cycle }}</span>
                                            @if ((int) $planMaxClothesPerCycle !== (int) $chosen->max_clothes_per_cycle)
                                                <button type="button" wire:click="resetPlanMaxClothes" class="font-semibold text-accent-ink hover:underline">Reset</button>
                                            @endif
                                        </p>
                                    @endif
                                    @error('planMaxClothesPerCycle') <p class="text-critical text-xs">{{ $message }}</p> @enderror
                                </div>
                            </div>

                            <div class="space-y-2">
                                <span class="block text-sm font-semibold text-ink" id="sp_type_label">How visits are booked</span>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5" role="group" aria-labelledby="sp_type_label">
                                    @foreach ([
                                        'scheduled' => ['Scheduled', 'Visit dates are planned from today.'],
                                        'non_scheduled' => ['Non-scheduled', 'A bundle of visits used any time. A new cycle starts when the last one is used.'],
                                    ] as $value => [$typeLabel, $typeHelp])
                                        <label class="flex flex-col gap-0.5 min-h-[4.5rem] p-3 rounded-xl border border-line bg-surface cursor-pointer transition-colors hover:border-accent has-[:checked]:border-2 has-[:checked]:border-accent has-[:checked]:bg-accent-soft has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent">
                                            <input type="radio" wire:model.live="planCollectionType" value="{{ $value }}" class="sr-only">
                                            <span class="text-sm font-bold text-ink">{{ $typeLabel }}</span>
                                            <span class="text-xs text-ink-muted">{{ $typeHelp }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                @error('planCollectionType') <p class="text-critical text-xs">{{ $message }}</p> @enderror
                            </div>
                        </section>

                        {{-- 4 · Review --}}
                        @if ($chosen)
                            <section class="space-y-2.5" data-plan-review>
                                <div class="text-xs font-bold uppercase tracking-wide text-ink-muted">4 · Review</div>
                                <div class="rounded-xl border border-line overflow-hidden text-sm">
                                    @foreach ([
                                        'Customer' => $creatingSubscriptionCustomer ? trim($newCustomerName.' · '.$newCustomerPhone, ' ·') : $this->selectedCustomer?->full_name,
                                        'Plan' => $chosen->name.' · GMD '.number_format($chosen->monthly_price, 2).' a cycle',
                                        'Visits' => $planCollectionsPerMonth.' per cycle · '.($planCollectionType === 'non_scheduled' ? 'any time' : 'scheduled'),
                                        'Limits' => 'up to '.$chosen->clothes_allowance.' a visit · '.$planMaxClothesPerCycle.' max a cycle',
                                        'Starts' => 'Today, '.now()->format('l j F Y'),
                                    ] as $reviewKey => $reviewValue)
                                        <div class="flex justify-between gap-3 px-3.5 py-2.5 border-b border-line">
                                            <span class="text-ink-muted">{{ $reviewKey }}</span>
                                            <span class="font-semibold text-ink text-right">{{ $reviewValue }}</span>
                                        </div>
                                    @endforeach
                                    <p class="px-3.5 py-3 bg-accent-soft text-accent-ink text-xs">The fee shows on the first visit. They can pay it then, or the collection can be recorded and it stays on this cycle.</p>
                                </div>
                            </section>
                        @endif

                        @error('plan')
                            <p role="alert" class="rounded-xl border border-critical bg-critical-soft p-3 text-sm text-critical"><strong>Not created.</strong> {{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Create stays disabled until a package is picked (createSubscription() also requires one). --}}
                    <div class="flex-none flex flex-wrap items-center gap-3 px-5 sm:px-6 py-3.5 border-t border-line bg-surface">
                        <div class="flex-1 min-w-[10rem]">
                            <p class="font-mono text-base font-extrabold tabular-nums text-ink">{{ $chosen ? $chosen->name.' · GMD '.number_format($chosen->monthly_price, 2) : 'No plan chosen yet' }}</p>
                            <p class="text-xs text-ink-muted">
                                @if (! $customerReady)
                                    Fix the customer details first.
                                @elseif ($planPackageId === '')
                                    Select a package to continue.
                                @else
                                    Starts today, then records the first visit.
                                @endif
                            </p>
                        </div>
                        <button type="button" wire:click="closeSubscriptionPanel" class="inline-flex items-center justify-center h-11 px-4 rounded-lg border border-line-strong bg-surface text-sm font-medium text-ink-muted hover:bg-surface-2 hover:text-ink transition-colors">
                            Cancel
                        </button>
                        <button
                            type="submit"
                            @disabled($planPackageId === '')
                            wire:loading.attr="disabled"
                            wire:target="createSubscription,renewSubscription"
                            class="inline-flex items-center justify-center gap-1.5 h-11 px-5 rounded-lg bg-accent text-white text-sm font-bold shadow-sm hover:opacity-90 transition-opacity disabled:bg-surface-2 disabled:text-ink-faint disabled:shadow-none disabled:cursor-not-allowed"
                        >
                            <span wire:loading.remove wire:target="createSubscription,renewSubscription">{{ $renewingSubscriptionId ? 'Renew subscription' : 'Create & record first visit' }}</span>
                            <span wire:loading wire:target="createSubscription,renewSubscription">{{ $renewingSubscriptionId ? 'Renewing…' : 'Creating…' }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Success screen after Create Order / Record Collection: an animated
         receipt printer (Processing → Printing → Complete), with View Order,
         Print Receipt and New Order. --}}
    @include('orders._receipt-printer', ['printerOrder' => $this->lastSubmittedOrder])

    @php
        $customer = $this->selectedCustomer;
        $isSub = $this->isSubscriptionMode;
        $blocked = $this->blockedByBalance;
        $ready = $isSub || ! empty($cart);
        $canTakePayments = auth()->user()->can('payments.manage');
        $canManageSubs = auth()->user()->can('subscriptions.manage');
        $transfer = $this::isTransferMethod($paymentMethod);
        $payingNow = $isSub || $paymentTiming === 'pay_now';
        $lockIcon = '<svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 flex-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path stroke-linecap="round" d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>';
        $segment = 'flex items-center justify-center h-11 px-2 rounded-lg border border-line-strong bg-surface text-sm font-semibold text-ink cursor-pointer transition-colors hover:border-accent has-[:checked]:border-accent has-[:checked]:bg-accent has-[:checked]:text-white has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent has-[:focus-visible]:ring-offset-1';
    @endphp

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-5 items-start">

        <div class="xl:col-span-2 space-y-5 min-w-0">

            {{-- Customer --}}
            <section aria-label="Customer" class="bg-surface border border-line rounded-2xl shadow-sm p-5 space-y-4">
                @if ($customer)
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2 min-h-[3rem] p-2 pl-2.5 rounded-xl border border-accent bg-accent-soft">
                        <span class="w-9 h-9 rounded-full bg-accent text-white flex items-center justify-center text-xs font-bold flex-none" aria-hidden="true">
                            {{ Str::upper(collect(preg_split('/\s+/', trim($customer->full_name)))->take(2)->map(fn ($p) => Str::substr($p, 0, 1))->implode('')) }}
                        </span>
                        <span class="font-semibold text-ink">{{ $customer->full_name }}</span>
                        <span class="font-mono text-sm text-ink-muted">{{ $customer->phone }}</span>
                        @if ($customer->customer_type === 'subscription')
                            <span class="text-[11px] font-bold uppercase tracking-wide px-2 py-0.5 rounded-full bg-amber-500/15 text-amber-800 dark:text-amber-300">Subscriber</span>
                        @else
                            <span class="text-[11px] font-bold uppercase tracking-wide px-2 py-0.5 rounded-full bg-surface text-ink-muted">Walk-in</span>
                        @endif
                        @if ($this->availableCredit > 0)
                            <span class="font-mono text-[11px] font-bold px-2 py-0.5 rounded-full bg-success-soft text-success">GMD {{ number_format($this->availableCredit, 2) }} credit</span>
                        @endif
                        <button type="button" wire:click="clearCustomer" class="ml-auto inline-flex items-center gap-1.5 h-9 px-3 rounded-lg border border-line-strong bg-surface text-sm font-semibold text-ink-muted hover:text-critical hover:border-critical transition-colors">
                            <x-nav-icon name="arrow-right" class="w-3.5 h-3.5 rotate-180" />
                            Change
                        </button>
                    </div>

                    @if ($blocked)
                        {{-- Owes money: caught as soon as they're picked, payable right here. --}}
                        {{-- Compact: what's owed, plus every action in one row -- Pay
                             balance, Use subscription (when allowed while owing) and
                             Walk-in (locked until it's settled). --}}
                        @php
                            $offerUseSubscription = $this->needsSubscriptionDecision && $this->subscriptionOrderState === 'open';
                            $lockedButton = 'inline-flex items-center gap-1.5 h-9 px-3 rounded-lg border border-line-strong bg-surface-2 text-sm font-semibold text-ink-faint cursor-not-allowed';
                        @endphp
                        <div role="alert" class="rounded-xl border border-critical bg-critical-soft px-3.5 py-3 space-y-2" data-outstanding-balance>
                            <div class="flex flex-wrap items-baseline gap-x-3 gap-y-0.5">
                                <p class="text-base font-bold text-critical font-mono tabular-nums">Owes GMD {{ number_format($this->outstandingTotal, 2) }}</p>
                                <p class="text-xs text-ink-muted">
                                    @if ($this->canUseSubscriptionWhileOwing)
                                        Walk-in orders and renewals are locked until this is paid.
                                    @else
                                        Settle this before starting a new order or subscription.
                                    @endif
                                </p>
                            </div>
                            @if ($settledAmount)
                                <p class="text-xs font-medium text-success">GMD {{ number_format($settledAmount, 2) }} received so far.</p>
                            @endif
                            <ul class="text-xs divide-y divide-line">
                                @foreach ($this->outstandingItems as $item)
                                    <li class="flex items-center justify-between gap-3 py-1">
                                        <span class="min-w-0 truncate text-ink">
                                            {{ $item['label'] }}
                                            @if ($item['date'] ?? null)<span class="text-ink-faint"> · {{ $item['date']->format('j M Y') }}</span>@endif
                                        </span>
                                        <span class="font-mono tabular-nums font-semibold text-critical flex-none">GMD {{ number_format($item['due'], 2) }}</span>
                                    </li>
                                @endforeach
                            </ul>

                            @if (! $settlingBalance)
                                <div class="flex flex-wrap items-center gap-2 pt-1">
                                    @if ($canTakePayments)
                                        <button type="button" wire:click="openSettleBalance" class="inline-flex items-center gap-1.5 h-9 px-3.5 rounded-lg bg-critical text-white text-sm font-bold hover:opacity-90 transition-opacity">
                                            <x-nav-icon name="wallet" class="w-4 h-4" />
                                            Pay balance
                                        </button>
                                    @else
                                        <span class="text-xs text-ink-muted">Ask a manager to take this payment.</span>
                                    @endif

                                    @if ($offerUseSubscription)
                                        @if ($this->canUseSubscriptionWhileOwing)
                                            <button type="button" wire:click="useExistingSubscription" data-use-subscription-while-owing class="inline-flex items-center gap-1.5 h-9 px-3.5 rounded-lg bg-accent text-white text-sm font-bold hover:opacity-90 transition-opacity">
                                                <x-nav-icon name="repeat" class="w-4 h-4" />
                                                Use subscription
                                            </button>
                                        @else
                                            <span class="{{ $lockedButton }}" title="An unpaid walk-in order must be settled before recording a visit on their subscription." data-walk-in-debt-blocks-subscription>
                                                {!! $lockIcon !!} Use subscription
                                            </span>
                                        @endif
                                    @endif

                                    <span class="{{ $lockedButton }}" title="Settle the balance first">
                                        {!! $lockIcon !!} Walk-in
                                    </span>
                                </div>
                                @if ($offerUseSubscription && $this->owesOnWalkIn)
                                    <p class="text-xs text-ink-muted">An unpaid walk-in order must be settled before recording a visit on their subscription.</p>
                                @endif
                            @else
                                @php
                                    $settleTransfer = $this::isTransferMethod($settleMethod);
                                    $settleCreditOn = \App\Models\Setting::get('payment.store_credit_enabled', 'true') === 'true' && $this->availableCredit > 0;
                                @endphp
                                <div class="rounded-xl border border-line bg-surface p-4 space-y-3" wire:key="settle-form">
                                    <p class="text-xs font-semibold uppercase tracking-wide text-ink-muted">Take payment · oldest debt first</p>

                                    @if ($settleCreditOn)
                                        <div>
                                            <x-input-label for="settle_credit" value="Use store credit (GMD)" />
                                            <input id="settle_credit" type="number" step="0.01" min="0" max="{{ min($this->availableCredit, $this->outstandingTotal) }}" wire:model.live.debounce.400ms="settleCredit" class="mt-1 w-full h-11 bg-surface border-line-strong rounded-lg shadow-sm text-sm font-mono">
                                            <p class="text-xs text-ink-faint mt-1">GMD {{ number_format($this->availableCredit, 2) }} available.</p>
                                        </div>
                                    @endif

                                    <div>
                                        <p class="text-sm font-semibold text-ink mb-1.5">1. Payment method</p>
                                        <div class="grid grid-cols-4 gap-1.5" role="radiogroup" aria-label="Payment method">
                                            @foreach (['cash' => 'Cash', 'wave' => 'Wave', 'aps' => 'APS', 'other' => 'Other'] as $value => $label)
                                                <label class="{{ $segment }}">
                                                    <input type="radio" wire:model.live="settleMethod" value="{{ $value }}" class="sr-only">{{ $label }}
                                                </label>
                                            @endforeach
                                        </div>
                                        @error('settleMethod') <p class="text-critical text-xs mt-1">{{ $message }}</p> @enderror
                                    </div>

                                    @if ($settleMethod === 'other')
                                        <div>
                                            <input type="text" wire:model="settleMethodNote" aria-label="How did they pay?" placeholder="How did they pay? (required)" class="w-full h-11 bg-surface border-line-strong rounded-lg shadow-sm text-sm">
                                            @error('settleMethodNote') <p class="text-critical text-xs mt-1">{{ $message }}</p> @enderror
                                        </div>
                                    @endif

                                    @if ($settleTransfer)
                                        <div class="flex items-center justify-between gap-3 px-3 py-2.5 rounded-lg bg-accent-soft text-accent-ink">
                                            <span>{{ $this::methodLabel($settleMethod) }} payment · full balance</span>
                                            <strong class="font-mono tabular-nums text-lg">GMD {{ number_format($this->settleLeftAfterCredit, 2) }}</strong>
                                        </div>
                                        <label class="flex items-center gap-2.5 px-3 py-2.5 rounded-lg border {{ $settleConfirmed ? 'border-success' : 'border-amber-500' }} bg-surface-2 text-sm cursor-pointer">
                                            <input type="checkbox" wire:model.live="settleConfirmed" class="w-[18px] h-[18px] rounded text-accent focus:ring-accent">
                                            Check this to confirm payment
                                        </label>
                                        @error('settleConfirmed') <p class="text-critical text-xs">{{ $message }}</p> @enderror
                                    @else
                                        <div>
                                            <label for="settle_amount" class="text-sm font-semibold text-ink">2. Amount received (GMD)</label>
                                            <input id="settle_amount" type="number" step="0.01" min="0" wire:model.live.debounce.400ms="settleAmount" placeholder="0.00" class="mt-1.5 w-full h-11 bg-surface border-line-strong rounded-lg shadow-sm text-sm font-mono @error('settleAmount') border-critical @enderror">
                                            @error('settleAmount') <p class="text-critical text-xs mt-1">{{ $message }}</p> @enderror
                                            <p class="text-xs text-ink-faint mt-1">of GMD {{ number_format($this->settleLeftAfterCredit, 2) }} owed. Less is a part payment; the rest stays owed and new orders stay locked.</p>
                                        </div>
                                        @if ($this->settleChange > 0)
                                            <div class="flex items-center justify-between px-3 py-2.5 rounded-lg bg-amber-500/15 text-amber-900 dark:text-amber-200" data-settle-change>
                                                <strong>Change to give</strong>
                                                <strong class="font-mono tabular-nums text-lg">GMD {{ number_format($this->settleChange, 2) }}</strong>
                                            </div>
                                        @endif
                                    @endif

                                    @error('settle')
                                        <p class="rounded-lg border border-critical bg-critical-soft p-3 text-sm text-critical">{{ $message }}</p>
                                    @enderror

                                    <div class="flex flex-wrap gap-2">
                                        <button type="button" wire:click="settleBalance" wire:loading.attr="disabled" wire:target="settleBalance" class="inline-flex items-center justify-center h-11 px-5 rounded-lg bg-success text-white text-sm font-bold hover:opacity-90 transition-opacity disabled:opacity-50">
                                            <span wire:loading.remove wire:target="settleBalance">Record payment</span>
                                            <span wire:loading wire:target="settleBalance">Recording…</span>
                                        </button>
                                        <button type="button" wire:click="closeSettleBalance" class="inline-flex items-center h-11 px-4 rounded-lg border border-line-strong bg-surface text-sm font-semibold text-ink-muted hover:text-ink transition-colors">Cancel</button>
                                    </div>
                                </div>
                            @endif
                        </div>
                    @elseif ($settledAmount)
                        <div role="status" class="rounded-xl border border-success bg-success-soft px-4 py-3 flex items-center gap-2.5" data-balance-settled>
                            <x-nav-icon name="check" class="w-4 h-4 text-success" />
                            <p class="text-sm text-success">
                                <span class="font-semibold">Balance settled</span> · GMD {{ number_format($settledAmount, 2) }} received.
                                @if ($settledChange) Change given: GMD {{ number_format($settledChange, 2) }}. @endif
                                Carry on with the order.
                            </p>
                        </div>
                    @endif

                    {{-- A subscription customer: what they can do today. Anything not
                         allowed shows a lock with the reason instead of a button. --}}
                    {{-- While they owe, the balance card above carries the actions instead. --}}
                    @if ($this->needsSubscriptionDecision && ! $blocked)
                        @php
                            $state = $this->subscriptionOrderState;
                            $activeSub = $this->activeSubscriptionForDecision;
                            $choices = [];

                            if ($state === 'open' && $activeSub) {
                                $cycle = $activeSub->currentCycle();
                                $visitsDone = $cycle ? $cycle->collections()->where('status', 'collected')->count() : 0;
                                $choices[] = [
                                    'title' => ($activeSub->subscriptionPackage?->name ?? 'Subscription').' plan',
                                    'line' => 'Visit '.min($visitsDone + 1, $activeSub->collections_per_month).' of '.$activeSub->collections_per_month.' · '.($cycle && $cycle->balanceDue() > 0 ? 'GMD '.number_format($cycle->balanceDue(), 2).' owed this cycle' : 'cycle paid'),
                                    'body' => 'Up to '.($activeSub->subscriptionPackage?->clothes_allowance ?? '—').' items this visit, '.max(0, $activeSub->max_clothes_per_cycle - ($cycle ? $cycle->clothesCollected() : 0)).' left in the cycle.',
                                    'action' => 'useExistingSubscription', 'label' => 'Use subscription', 'primary' => true,
                                    'lock' => $this->owesOnWalkIn ? 'An unpaid walk-in order must be settled before recording a visit on their subscription.' : null,
                                    'attrs' => $this->canUseSubscriptionWhileOwing ? 'data-use-subscription-while-owing' : ($this->owesOnWalkIn ? 'data-walk-in-debt-blocks-subscription' : ''),
                                ];
                            } elseif ($state === 'exhausted' && $activeSub) {
                                $choices[] = [
                                    'title' => ($activeSub->subscriptionPackage?->name ?? 'Subscription').' plan',
                                    'line' => 'All '.$activeSub->collections_per_month.' '.Str::plural('visit', $activeSub->collections_per_month).' used',
                                    'body' => 'The cycle is finished. Renewing starts a new cycle today.',
                                    'action' => 'openRenewal', 'label' => 'Renew subscription', 'primary' => true,
                                    'lock' => $blocked ? 'Settle the balance first' : (! $canManageSubs ? 'Ask a manager to renew' : null),
                                    'attrs' => '', 'buttonAttrs' => 'data-renew-button',
                                ];
                            } elseif ($state === 'none') {
                                $paused = $this->selectedCustomerHasPausedSubscription;
                                $choices[] = [
                                    'title' => $paused ? 'Subscription paused' : 'No active subscription',
                                    'line' => 'Subscription customer',
                                    'body' => $paused ? 'Their subscription is paused. Resume it from their profile to record a visit.' : 'No active subscription. Set one up today, or ring this visit up as a walk-in.',
                                    'action' => $paused ? null : 'openSubscriptionSetup',
                                    'href' => $paused ? route('customers.show', $customer) : null,
                                    'label' => $paused ? 'Open profile' : 'Set up subscription', 'primary' => ! $paused,
                                    'lock' => $paused ? null : ($blocked ? 'Settle the balance first' : (! $canManageSubs ? 'Ask a manager to set one up' : null)),
                                    'attrs' => 'data-no-subscription-notice',
                                ];
                            } elseif ($state === 'multiple') {
                                $choices[] = [
                                    'title' => 'More than one active subscription',
                                    'line' => 'Needs sorting out',
                                    'body' => 'Open their profile to pick the right one.',
                                    'action' => null, 'href' => route('customers.show', $customer), 'label' => 'Open profile', 'primary' => false, 'lock' => null, 'attrs' => '',
                                ];
                            }

                            $choices[] = [
                                'title' => 'Walk-in order',
                                'line' => 'Pay by package',
                                'body' => 'A separate one-off order. Doesn’t use a visit from the subscription.',
                                'action' => 'startWalkIn', 'label' => 'Start walk-in', 'primary' => false,
                                'lock' => $blocked ? 'Settle the balance first' : null,
                                'attrs' => '',
                            ];
                        @endphp
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            @foreach ($choices as $choice)
                                <div {!! $choice['attrs'] !!} class="flex flex-col gap-2.5 rounded-2xl bg-surface p-4 {{ $choice['primary'] && ! $choice['lock'] ? 'border-2 border-accent' : 'border border-line' }}">
                                    <div>
                                        <p class="font-semibold text-ink">{{ $choice['title'] }}</p>
                                        <p class="text-xs text-ink-muted">{{ $choice['line'] }}</p>
                                    </div>
                                    <p class="text-sm text-ink flex-1">{{ $choice['body'] }}</p>
                                    @if ($choice['lock'])
                                        <p class="flex items-center gap-2 min-h-[2.75rem] px-3 rounded-lg bg-surface-2 text-xs font-semibold text-ink-muted">{!! $lockIcon !!}<span>{{ $choice['lock'] }}</span></p>
                                    @elseif ($choice['href'] ?? null)
                                        <a href="{{ $choice['href'] }}" class="inline-flex items-center justify-center h-11 rounded-lg border border-accent bg-surface text-sm font-bold text-accent-ink hover:bg-accent-soft transition-colors">{{ $choice['label'] }}</a>
                                    @elseif ($choice['action'])
                                        <button type="button" wire:click="{{ $choice['action'] }}" {!! $choice['buttonAttrs'] ?? '' !!} class="inline-flex items-center justify-center h-11 rounded-lg text-sm font-bold transition-opacity {{ $choice['primary'] ? 'bg-accent text-white hover:opacity-90' : 'border border-accent bg-surface text-accent-ink hover:bg-accent-soft' }}">{{ $choice['label'] }}</button>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                @elseif (! $isSub)
                    <div class="flex flex-wrap items-start gap-3">
                        <div class="flex-1 min-w-[16rem] relative">
                            <label for="customer-search" class="sr-only">Search customers</label>
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 absolute left-3.5 top-3.5 text-ink-faint pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5A6.5 6.5 0 114 10.5a6.5 6.5 0 0113 0z" />
                            </svg>
                            <input
                                id="customer-search"
                                type="text"
                                autocomplete="off"
                                wire:model.live.debounce.300ms="customerSearch"
                                placeholder="Search customers by name or phone…"
                                class="w-full h-11 pl-10 bg-surface border-line-strong text-ink placeholder:text-ink-faint focus:border-accent focus:ring-accent rounded-lg shadow-sm text-sm"
                            >
                            @error('customerId') <p class="text-critical text-xs mt-1">{{ $message }}</p> @enderror

                            @if (trim($customerSearch) !== '')
                                <div class="absolute z-20 left-0 right-0 top-12 rounded-xl border border-line-strong bg-surface p-1.5 shadow-lg max-h-80 overflow-y-auto" role="listbox" aria-label="Matching customers">
                                    <p class="px-2.5 pt-1.5 pb-1 text-[11px] font-semibold uppercase tracking-wide text-ink-muted">
                                        {{ $this->customerResults->isEmpty() ? 'No matches' : $this->customerResults->count().' '.Str::plural('match', $this->customerResults->count()) }}
                                    </p>
                                    @foreach ($this->customerResults as $result)
                                        <button type="button" role="option" aria-selected="false" wire:click="selectCustomer({{ $result->id }})" class="w-full min-h-[3.25rem] px-2.5 py-1.5 rounded-lg text-left flex items-center gap-3 hover:bg-surface-2 transition-colors">
                                            <span class="w-9 h-9 rounded-full bg-accent-soft text-accent-ink flex items-center justify-center text-xs font-bold flex-none" aria-hidden="true">
                                                {{ Str::upper(collect(preg_split('/\s+/', trim($result->full_name)))->take(2)->map(fn ($p) => Str::substr($p, 0, 1))->implode('')) }}
                                            </span>
                                            <span class="flex-1 min-w-0">
                                                <span class="block text-sm font-semibold text-ink truncate">{{ $result->full_name }}</span>
                                                <span class="block text-xs font-mono text-ink-muted">{{ $result->phone }}</span>
                                            </span>
                                            @if ($due = $this->resultBalances[$result->id] ?? null)
                                                <span class="flex-none font-mono text-[11px] font-bold px-2 py-0.5 rounded-full bg-critical-soft text-critical">Owes GMD {{ number_format($due, 2) }}</span>
                                            @endif
                                            @if ($result->customer_type === 'subscription')
                                                <span class="flex-none text-[11px] font-bold uppercase tracking-wide px-2 py-0.5 rounded-full bg-amber-500/15 text-amber-800 dark:text-amber-300">Subscriber</span>
                                            @else
                                                <span class="flex-none text-[11px] font-bold uppercase tracking-wide px-2 py-0.5 rounded-full bg-surface-2 text-ink-muted">Walk-in</span>
                                            @endif
                                        </button>
                                    @endforeach
                                    @if ($this->customerResults->isEmpty())
                                        <button type="button" wire:click="addCustomerFromSearch" class="w-full min-h-[3rem] px-2.5 rounded-lg border border-dashed border-line-strong bg-surface-2 text-left text-sm font-semibold text-accent-ink hover:border-accent transition-colors">
                                            + Add “{{ Str::limit(trim($customerSearch), 40) }}” as a new customer
                                        </button>
                                    @endif
                                </div>
                            @endif
                        </div>

                        <button type="button" wire:click="$set('showNewCustomerForm', true)" class="flex-none inline-flex items-center gap-1.5 h-11 px-4 rounded-lg border border-accent bg-accent-soft text-accent-ink text-sm font-semibold whitespace-nowrap hover:bg-accent hover:text-white transition-colors">
                            + New Customer
                        </button>
                    </div>
                    <p class="text-xs text-ink-faint">Old 7-digit numbers and their 9-digit form find the same customer.</p>
                @endif

                <div class="flex flex-wrap gap-2" role="group" aria-label="Filter clothes by category">
                    <button type="button" wire:click="$set('activeCategoryFilter', null)" aria-pressed="{{ $activeCategoryFilter === null ? 'true' : 'false' }}" class="h-9 px-3.5 rounded-full text-sm font-semibold border transition-colors {{ $activeCategoryFilter === null ? 'bg-accent border-accent text-white' : 'bg-surface border-line-strong text-ink hover:border-accent' }}">
                        All
                    </button>
                    @foreach ($this->clothesCategories as $category)
                        <button type="button" wire:click="$set('activeCategoryFilter', {{ $category->id }})" aria-pressed="{{ $activeCategoryFilter === $category->id ? 'true' : 'false' }}" class="h-9 px-3.5 rounded-full text-sm font-semibold border transition-colors {{ $activeCategoryFilter === $category->id ? 'bg-accent border-accent text-white' : 'bg-surface border-line-strong text-ink hover:border-accent' }}">
                            {{ $category->name }}
                        </button>
                    @endforeach
                </div>
            </section>

            {{-- Clothes --}}
            <section aria-label="Clothes" class="bg-surface border border-line rounded-2xl shadow-sm p-5">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <h2 class="text-lg font-bold text-ink">Clothes</h2>
                    @if ($isSub)
                        <span class="text-xs font-semibold px-3 py-1 rounded-full bg-amber-500/15 text-amber-800 dark:text-amber-300">Recording this collection</span>
                    @elseif (count($cart) > 1)
                        <select wire:model.live="activePackageLineIndex" aria-label="Which package new clothes go into" class="h-9 bg-surface border-line-strong text-ink rounded-lg shadow-sm text-xs focus:border-accent focus:ring-accent">
                            @foreach ($cart as $i => $line)
                                <option value="{{ $i }}">Adding to: {{ $line['name'] }} #{{ $i + 1 }}</option>
                            @endforeach
                        </select>
                    @elseif (count($cart) === 1)
                        <span class="text-xs font-semibold px-3 py-1 rounded-full bg-amber-500/15 text-amber-800 dark:text-amber-300">Adding to: {{ $cart[0]['name'] }}</span>
                    @endif
                </div>

                <div class="relative {{ $ready ? '' : 'min-h-[26rem]' }}">
                    @unless ($ready)
                        @php
                            $isSubCustomer = $customer && ! $this->forceWalkIn && $customer->customer_type === 'subscription';
                            $terminalSteps = [
                                ['label' => 'Select or add a customer', 'hint' => $customer ? $customer->full_name : 'Search by name or phone, or add a new one', 'done' => (bool) $customer],
                                ['label' => 'Settle any outstanding balance', 'hint' => ! $customer ? 'Checked as soon as a customer is picked' : ($blocked ? 'GMD '.number_format($this->outstandingTotal, 2).' owed' : 'Nothing owed'), 'done' => $customer && ! $blocked],
                                ['label' => 'Use, renew or set up a subscription — or start a walk-in', 'hint' => 'Subscription customers choose; walk-ins skip this', 'done' => $customer && ! $this->needsSubscriptionDecision],
                                ['label' => 'Walk-ins: pick a package in the cart', 'hint' => 'The package sets the price and how many items it covers', 'done' => false],
                                ['label' => 'Add clothes and check out', 'hint' => 'Tap garments, then pay now or on pickup', 'done' => false],
                            ];
                            $currentTerminalStep = collect($terminalSteps)->search(fn ($step) => ! $step['done']);
                        @endphp
                        <div class="absolute inset-0 z-10 flex items-start justify-center pt-8 px-4 bg-white/70 dark:bg-black/40 backdrop-blur-[2px] rounded-xl">
                            <div class="w-full max-w-lg rounded-2xl border border-line border-t-4 border-t-accent bg-surface shadow-xl p-5 sm:p-6">
                                <p class="text-xs font-semibold uppercase tracking-wide text-ink-muted mb-4">Getting started</p>
                                <ol class="space-y-3.5">
                                    @foreach ($terminalSteps as $i => $step)
                                        @php $isCurrent = $i === $currentTerminalStep; @endphp
                                        <li class="flex items-center gap-3.5" @if ($isCurrent) aria-current="step" @endif>
                                            <span class="w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold font-mono flex-none border {{ $step['done'] ? 'bg-success border-success text-white' : ($isCurrent ? 'bg-amber-400 border-amber-400 text-ink' : 'bg-surface border-line-strong text-ink-faint') }}">
                                                @if ($step['done'])
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                                                    <span class="sr-only">Done:</span>
                                                @else
                                                    {{ $i + 1 }}
                                                @endif
                                            </span>
                                            <span class="min-w-0">
                                                <span class="block text-sm leading-snug {{ $isCurrent ? 'font-bold text-ink' : ($step['done'] ? 'text-success' : 'text-ink-muted') }}">{{ $step['label'] }}</span>
                                                <span class="block text-xs text-ink-faint">{{ $step['hint'] }}</span>
                                            </span>
                                        </li>
                                    @endforeach
                                </ol>
                            </div>
                        </div>
                    @endunless

                    @if ($this->filteredClothingItems->isEmpty())
                        <div class="text-center py-20 text-ink-faint">
                            <p class="text-sm">No clothes in this category yet. Add them under Catalog.</p>
                        </div>
                    @else
                        <div class="grid grid-cols-3 sm:grid-cols-5 lg:grid-cols-6 2xl:grid-cols-8 gap-2.5 max-h-[34rem] overflow-y-auto p-0.5 pr-1 {{ $ready ? '' : 'opacity-40' }}">
                            @foreach ($this->filteredClothingItems as $item)
                                @php
                                    $qtyInCart = $isSub
                                        ? collect($subscriptionClothes)->firstWhere('clothing_item_id', $item->id)['quantity'] ?? 0
                                        : ($activePackageLineIndex !== null
                                            ? collect($cart[$activePackageLineIndex]['clothes'] ?? [])->firstWhere('clothing_item_id', $item->id)['quantity'] ?? 0
                                            : 0);
                                @endphp
                                <button
                                    type="button"
                                    wire:click="addClothingItem({{ $activePackageLineIndex ?? 0 }}, {{ $item->id }})"
                                    @disabled(! $ready)
                                    aria-label="Add one {{ $item->name }}"
                                    class="relative bg-surface border rounded-xl p-2 text-center transition-all duration-150 enabled:hover:-translate-y-0.5 enabled:hover:shadow-md enabled:hover:border-accent disabled:cursor-not-allowed {{ $qtyInCart > 0 ? 'border-accent ring-1 ring-accent' : 'border-line' }}"
                                >
                                    @if ($qtyInCart > 0)
                                        <span class="absolute -top-1.5 -right-1.5 min-w-[1.5rem] h-6 px-1.5 rounded-full bg-accent text-white text-xs font-bold font-mono flex items-center justify-center shadow">{{ $qtyInCart }}</span>
                                    @endif
                                    @if ($itemImageUrl = \App\Support\MediaUrl::temporary($item->image_path))
                                        <img src="{{ $itemImageUrl }}" alt="" class="w-full aspect-square object-cover rounded-lg mb-1.5">
                                    @else
                                        <div class="w-full aspect-square rounded-lg bg-surface-2 flex items-center justify-center mb-1.5 text-ink-faint text-lg font-semibold">
                                            {{ Str::substr($item->name, 0, 1) }}
                                        </div>
                                    @endif
                                    <div class="text-xs font-semibold text-ink truncate leading-tight">{{ $item->name }}</div>
                                    <div class="text-[11px] text-ink-faint truncate leading-tight">{{ $item->category->name ?? '—' }}</div>
                                </button>
                            @endforeach

                            @if ($this->filteredClothingItemsTotalCount > $this->filteredClothingItems->count())
                                <button
                                    type="button"
                                    wire:click="loadMoreClothingItems"
                                    wire:loading.attr="disabled"
                                    wire:target="loadMoreClothingItems"
                                    class="col-span-full mt-1 h-10 rounded-lg border border-dashed border-line-strong text-sm font-semibold text-ink-muted hover:text-ink hover:border-accent hover:bg-accent-soft transition-colors disabled:opacity-60"
                                >
                                    <span wire:loading.remove wire:target="loadMoreClothingItems">Load more ({{ $this->filteredClothingItemsTotalCount - $this->filteredClothingItems->count() }} more)</span>
                                    <span wire:loading wire:target="loadMoreClothingItems">Loading…</span>
                                </button>
                            @endif
                        </div>
                    @endif
                </div>
            </section>
        </div>

        {{-- Cart --}}
        <aside aria-label="Laundry cart" class="bg-surface border border-line border-t-4 border-t-accent rounded-2xl shadow-sm p-5 flex flex-col gap-5 xl:sticky xl:top-4">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-xl font-bold text-ink">{{ $isSub ? 'Visit Cart' : 'Laundry Cart' }}</h2>
                <div class="flex items-center gap-2">
                    <span class="font-mono text-xs font-semibold uppercase tracking-wide px-2.5 py-1 rounded-full bg-accent-soft text-accent-ink">{{ $this->clothesCount }} {{ Str::plural('item', $this->clothesCount) }}</span>
                    {{-- Package mode's single line has its own Remove; Clear Cart is for a
                         visit's list of clothes. --}}
                    @if ($isSub && ! empty($subscriptionClothes))
                        <button type="button" wire:click="clearCart" class="text-xs font-semibold text-critical hover:underline">Clear</button>
                    @endif
                </div>
            </div>

            @if ($isSub)
                @php
                    $plan = $this->collection?->subscription;
                    $visitPct = $this->allowance > 0 ? min(100, $this->clothesCount / $this->allowance * 100) : 0;
                    $cycleUsed = $this->cycleClothesCollectedSoFar + $this->clothesCount;
                    $cyclePct = $this->cycleMaxClothes > 0 ? min(100, $cycleUsed / $this->cycleMaxClothes * 100) : 0;
                @endphp
                <div class="rounded-xl border border-line bg-surface-2 p-3.5 space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <p class="font-semibold text-ink">{{ $plan?->subscriptionPackage?->name }} plan</p>
                            @if ($this->collection && $this->collection->absorbedCollections->isNotEmpty())
                                <p class="text-xs text-accent-ink">Combined visit: covers {{ $this->collection->absorbedCollections->count() + 1 }} slots (cancelled: {{ $this->collection->absorbedCollections->pluck('scheduled_date')->map(fn ($d) => $d?->format('M d') ?? 'anytime')->implode(', ') }})</p>
                            @endif
                        </div>
                        @if ($this->cyclePaymentCompleted)
                            <span class="text-[11px] font-bold uppercase tracking-wide px-2 py-0.5 rounded-full bg-success-soft text-success">Paid</span>
                        @else
                            <span class="font-mono text-[11px] font-bold px-2 py-0.5 rounded-full bg-critical-soft text-critical">GMD {{ number_format($this->cycleBalanceDue, 2) }} owed</span>
                        @endif
                    </div>
                    <div>
                        <div class="flex justify-between text-sm"><span class="text-ink-muted">This visit (allowance)</span><span class="font-mono tabular-nums font-semibold {{ $this->overAllowanceCount > 0 ? 'text-critical' : 'text-ink' }}">{{ $this->clothesCount }} / {{ $this->allowance }}</span></div>
                        <div class="mt-1 h-1.5 rounded-full bg-line overflow-hidden"><div class="h-full {{ $this->overAllowanceCount > 0 ? 'bg-critical' : 'bg-success' }}" style="width: {{ $visitPct }}%"></div></div>
                    </div>
                    <div>
                        <div class="flex justify-between text-sm"><span class="text-ink-muted">This cycle (max clothes)</span><span class="font-mono tabular-nums font-semibold {{ $this->cycleOverageCount > 0 ? 'text-critical' : 'text-ink' }}">{{ $cycleUsed }} / {{ $this->cycleMaxClothes }}</span></div>
                        <div class="mt-1 h-1.5 rounded-full bg-line overflow-hidden"><div class="h-full {{ $this->cycleOverageCount > 0 ? 'bg-critical' : 'bg-success' }}" style="width: {{ $cyclePct }}%"></div></div>
                    </div>
                </div>

                @unless ($this->cyclePaymentCompleted)
                    {{-- Shown, not required: the collection can be recorded without paying it. --}}
                    <div class="flex items-center justify-between gap-3 px-3.5 py-3 rounded-xl border border-critical bg-critical-soft text-critical" data-cycle-outstanding>
                        <strong class="text-sm">Outstanding balance for this cycle</strong>
                        <strong class="font-mono tabular-nums text-lg">GMD {{ number_format($this->cycleBalanceDue, 2) }}</strong>
                    </div>
                @endunless
            @elseif ($customer && $blocked)
                <p class="text-sm text-critical">Settle the outstanding balance to choose a package.</p>
            @elseif ($customer && ! $this->needsSubscriptionDecision)
                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label for="cart-package" class="text-xs font-semibold uppercase tracking-wide text-ink-muted">Package</label>
                        <button type="button" x-data x-on:click="$dispatch('open-services')" class="text-sm font-semibold text-accent-ink hover:underline">See details</button>
                    </div>
                    <select id="cart-package" wire:model="selectedPackageId" wire:change="addPackage" class="w-full h-11 bg-surface border-line-strong text-ink rounded-lg shadow-sm text-sm focus:border-accent focus:ring-accent">
                        <option value="">{{ empty($cart) ? 'Select a package…' : 'Change package…' }}</option>
                        @foreach ($this->packages as $package)
                            <option value="{{ $package->id }}">
                                {{ $package->name }} — GMD {{ number_format($package->base_price, 2) }}@if ($package->clothes_allowed) (up to {{ $package->clothes_allowed }} items)@endif
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="max-h-[18rem] overflow-y-auto pr-1 -mr-1 space-y-2.5">
                @if ($isSub)
                    @forelse ($subscriptionClothes as $ci => $clothesLine)
                        <div class="flex items-center gap-2 border-b border-line pb-2" wire:key="sub-clothes-{{ $ci }}">
                            <span class="flex-1 min-w-0 font-semibold text-ink text-sm truncate">{{ $clothesLine['name'] }}</span>
                            <div class="flex items-center rounded-lg border border-line-strong flex-none">
                                <button type="button" wire:click="decrementSubscriptionClothesLine({{ $ci }})" aria-label="Remove one {{ $clothesLine['name'] }}" class="w-8 h-8 text-ink-muted hover:text-ink">−</button>
                                <input type="number" min="0" aria-label="{{ $clothesLine['name'] }} quantity" wire:change="setSubscriptionClothesQuantity({{ $ci }}, $event.target.value)" value="{{ $clothesLine['quantity'] }}" class="w-11 h-8 text-center font-mono text-sm font-bold bg-transparent border-0 focus:ring-0 p-0">
                                <button type="button" wire:click="incrementSubscriptionClothesLine({{ $ci }})" aria-label="Add one {{ $clothesLine['name'] }}" class="w-8 h-8 text-ink-muted hover:text-ink">+</button>
                            </div>
                            <button type="button" wire:click="removeSubscriptionClothesLine({{ $ci }})" aria-label="Remove all {{ $clothesLine['name'] }}" title="Remove from cart" class="w-8 h-8 rounded-lg flex items-center justify-center text-critical hover:bg-critical-soft transition-colors">
                                <x-nav-icon name="trash" class="w-4 h-4" />
                            </button>
                        </div>
                    @empty
                        <div class="rounded-xl border border-dashed border-line-strong bg-surface-2 py-6 text-center text-sm text-ink-muted">No clothes recorded yet. Tap garments on the left.</div>
                    @endforelse
                @else
                    @forelse ($cart as $index => $line)
                        @php
                            $lineClothesCount = collect($line['clothes'])->sum('quantity');
                            $allowed = $line['clothes_allowed'] ?? null;
                            $over = $allowed !== null && $lineClothesCount > $allowed;
                        @endphp
                        <div class="border border-line rounded-xl p-3 space-y-1.5" wire:key="pkg-{{ $index }}">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold text-ink text-sm">{{ $line['name'] }}</span>
                                <span class="flex items-center gap-1.5">
                                    <span class="font-mono text-sm font-bold tabular-nums text-ink">GMD {{ number_format($line['price'] * $line['quantity'], 2) }}</span>
                                    <button type="button" wire:click="removePackage({{ $index }})" aria-label="Remove {{ $line['name'] }}" title="Remove package" class="w-8 h-8 rounded-lg flex items-center justify-center text-critical hover:bg-critical-soft transition-colors">✕</button>
                                </span>
                            </div>
                            @forelse ($line['clothes'] as $ci => $clothesLine)
                                <div class="flex items-center gap-2 border-t border-line pt-1.5" wire:key="clothes-{{ $index }}-{{ $ci }}">
                                    <span class="flex-1 min-w-0 text-sm text-ink truncate">{{ $clothesLine['name'] }}</span>
                                    <div class="flex items-center rounded-lg border border-line-strong flex-none">
                                        <button type="button" wire:click="decrementClothingItem({{ $index }}, {{ $ci }})" aria-label="Remove one {{ $clothesLine['name'] }}" class="w-8 h-8 text-ink-muted hover:text-ink">−</button>
                                        <input type="number" min="0" aria-label="{{ $clothesLine['name'] }} quantity" wire:change="setClothingItemQuantity({{ $index }}, {{ $ci }}, $event.target.value)" value="{{ $clothesLine['quantity'] }}" class="w-10 h-8 text-center font-mono text-sm font-bold bg-transparent border-0 focus:ring-0 p-0">
                                        <button type="button" wire:click="incrementClothingItem({{ $index }}, {{ $ci }})" aria-label="Add one {{ $clothesLine['name'] }}" class="w-8 h-8 text-ink-muted hover:text-ink">+</button>
                                    </div>
                                    <button type="button" wire:click="removeClothingItem({{ $index }}, {{ $ci }})" aria-label="Remove all {{ $clothesLine['name'] }}" title="Remove from cart" class="w-8 h-8 rounded-lg flex items-center justify-center text-critical hover:bg-critical-soft transition-colors">
                                        <x-nav-icon name="trash" class="w-4 h-4" />
                                    </button>
                                </div>
                            @empty
                                <p class="text-xs text-ink-faint">No clothes added yet. Tap garments on the left.</p>
                            @endforelse
                            @if ($allowed !== null)
                                <div class="h-1.5 rounded-full bg-line overflow-hidden"><div class="h-full {{ $over ? 'bg-critical' : 'bg-success' }}" style="width: {{ $allowed > 0 ? min(100, $lineClothesCount / $allowed * 100) : 0 }}%"></div></div>
                                <p class="font-mono text-xs {{ $over ? 'text-critical font-semibold' : 'text-ink-faint' }}">
                                    {{ $lineClothesCount }} / {{ $allowed }} items
                                    @if ($over) (+{{ $lineClothesCount - $allowed }} over) @endif
                                </p>
                            @endif
                        </div>
                    @empty
                        <div class="rounded-xl border border-dashed border-line-strong bg-surface-2 py-6 px-4 text-center">
                            <p class="font-semibold text-ink text-sm">Cart is empty.</p>
                            <p class="text-sm text-ink-muted">
                                @if (! $customer) Select a customer to start.
                                @elseif ($blocked) Settle the balance to continue.
                                @elseif ($this->needsSubscriptionDecision) Choose how {{ Str::before($customer->full_name, ' ') }} is paying today.
                                @else Pick a package above, then tap garments.
                                @endif
                            </p>
                        </div>
                    @endforelse
                @endif
            </div>
            @error('cart') <p class="text-critical text-sm">{{ $message }}</p> @enderror

            @if ($isSub)
                @if ($this->overAllowanceCount > 0)
                    <p class="text-sm text-ink-muted">{{ $this->overAllowanceCount }} item(s) over the per-visit allowance — not charged on its own; only the cycle's max clothes is.</p>
                @endif
                @if ($this->chargeForCycleOverage && $this->cycleOverageCount > 0)
                    <div>
                        <label for="cycle-overage" class="text-xs font-bold uppercase tracking-wide text-critical">Cycle overage charge</label>
                        <input id="cycle-overage" type="number" step="0.01" min="0" wire:model.live.debounce.400ms="cycleOverageCharge" class="mt-1 w-full h-11 bg-surface border-critical rounded-lg shadow-sm text-sm font-mono">
                        <p class="text-xs text-ink-faint mt-1">for {{ $this->cycleOverageCount }} item(s) over this cycle's max clothes</p>
                        @error('cycleOverageCharge') <p class="text-critical text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                @elseif ($this->cycleOverageCount > 0)
                    <p class="text-sm text-ink-muted">{{ $this->cycleOverageCount }} item(s) over this cycle's max clothes — no charge (off in Settings).</p>
                @endif
            @elseif (! empty($cart))
                <div class="space-y-3 pt-4 border-t border-line">
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-xs font-semibold uppercase tracking-wide text-ink-muted">Subtotal</span>
                        <span class="font-mono tabular-nums font-semibold text-ink">GMD {{ number_format($this->subtotal, 2) }}</span>
                    </div>

                    @if ($this->discountEnabled)
                        <div x-data="{ open: @js($discount > 0 || $discountReason !== '') }">
                            <button type="button" x-show="! open" x-on:click="open = true" class="text-sm font-semibold text-accent-ink hover:underline">+ Add discount</button>
                            <div x-show="open" x-cloak>
                                <span class="text-xs font-semibold uppercase tracking-wide text-ink-muted">Discount</span>
                                <div class="mt-1 flex gap-2">
                                    <input type="number" step="0.01" min="0" aria-label="Discount amount" wire:model.live.debounce.400ms="discount" placeholder="0.00" class="w-28 h-10 bg-surface border-line-strong rounded-lg shadow-sm text-sm font-mono">
                                    <input type="text" aria-label="Discount reason" wire:model="discountReason" placeholder="Reason (required)" class="flex-1 min-w-0 h-10 bg-surface border-line-strong rounded-lg shadow-sm text-sm @error('discountReason') border-critical @enderror">
                                </div>
                                @error('discount') <p class="text-critical text-xs mt-1">{{ $message }}</p> @enderror
                                @error('discountReason') <p class="text-critical text-xs mt-1">{{ $message }}</p> @enderror
                            </div>
                        </div>
                    @endif

                    @if ($this->walkInExtraChargeEnabled)
                        <div x-data="{ open: @js($walkInExtraCharge > 0 || $walkInExtraChargeReason !== '') }">
                            <button type="button" x-show="! open" x-on:click="open = true" class="text-sm font-semibold text-accent-ink hover:underline">+ Add extra charge</button>
                            <div x-show="open" x-cloak>
                                <span class="text-xs font-semibold uppercase tracking-wide text-ink-muted">Extra charge</span>
                                <div class="mt-1 flex gap-2">
                                    <input type="number" step="0.01" min="0" aria-label="Extra charge amount" wire:model.live.debounce.400ms="walkInExtraCharge" placeholder="0.00" class="w-28 h-10 bg-surface border-line-strong rounded-lg shadow-sm text-sm font-mono">
                                    <input type="text" aria-label="Extra charge reason" wire:model="walkInExtraChargeReason" placeholder="Reason (required)" class="flex-1 min-w-0 h-10 bg-surface border-line-strong rounded-lg shadow-sm text-sm @error('walkInExtraChargeReason') border-critical @enderror">
                                </div>
                                @error('walkInExtraChargeReason') <p class="text-critical text-xs mt-1">{{ $message }}</p> @enderror
                            </div>
                        </div>
                    @endif
                </div>
            @endif

            @if ($ready && $this->total > 0 && $this->availableCredit > 0 && \App\Models\Setting::get('payment.store_credit_enabled', 'true') === 'true')
                <label class="flex items-center gap-3 px-3 py-2.5 rounded-xl bg-success-soft cursor-pointer">
                    <input type="checkbox" @checked($useStoreCredit) wire:click="toggleStoreCredit" class="w-[18px] h-[18px] rounded text-success focus:ring-success">
                    <span class="flex-1 text-sm"><strong class="text-ink">Use store credit</strong> <span class="font-mono text-xs text-ink-muted">GMD {{ number_format($this->availableCredit, 2) }} available</span></span>
                    @if ($this->creditToApply > 0)
                        <span class="font-mono text-sm font-bold text-success">− GMD {{ number_format(min($this->creditToApply, $this->total), 2) }}</span>
                    @endif
                </label>
                @error('creditToApply') <p class="text-critical text-xs">{{ $message }}</p> @enderror
            @endif

            @if ($ready && $this->remainingDue > 0)
                <div class="space-y-3">
                    <p class="text-xs font-semibold uppercase tracking-wide text-ink-muted">Payment</p>

                    @if ($isSub)
                        <p class="text-xs text-ink-muted">Paying now is optional. Leave the amount empty to record the collection; the balance stays on this cycle.</p>
                    @else
                        <div class="grid grid-cols-2 gap-1.5" role="radiogroup" aria-label="When they pay">
                            <label class="{{ $segment }}"><input type="radio" wire:model.live="paymentTiming" value="pay_now" class="sr-only">Pay now</label>
                            <label class="{{ $segment }}"><input type="radio" wire:model.live="paymentTiming" value="pay_on_pickup" class="sr-only">Pay on pickup</label>
                        </div>
                    @endif

                    @if ($payingNow)
                        <div>
                            <p class="text-sm font-semibold text-ink mb-1.5">1. Payment method</p>
                            <div class="grid grid-cols-4 gap-1.5" role="radiogroup" aria-label="Payment method">
                                @foreach (['cash' => 'Cash', 'wave' => 'Wave', 'aps' => 'APS', 'other' => 'Other'] as $value => $label)
                                    <label class="{{ $segment }}"><input type="radio" wire:model.live="paymentMethod" value="{{ $value }}" class="sr-only">{{ $label }}</label>
                                @endforeach
                            </div>
                        </div>

                        @if ($paymentMethod === 'other')
                            <div>
                                <input type="text" wire:model="paymentMethodNote" aria-label="Payment details" placeholder="Payment details (required)" class="w-full h-11 bg-surface border-line-strong rounded-lg shadow-sm text-sm @error('paymentMethodNote') border-critical @enderror">
                                @error('paymentMethodNote') <p class="text-critical text-xs mt-1">{{ $message }}</p> @enderror
                            </div>
                        @endif

                        @if ($transfer)
                            <div class="flex items-center justify-between gap-3 px-3 py-2.5 rounded-lg bg-accent-soft text-accent-ink" data-transfer-amount>
                                <span class="text-sm">{{ $this::methodLabel($paymentMethod) }} payment · full amount due</span>
                                <strong class="font-mono tabular-nums text-lg">GMD {{ number_format($this->remainingDue, 2) }}</strong>
                            </div>
                            <label class="flex items-center gap-2.5 px-3 py-2.5 rounded-lg border {{ $paymentConfirmed ? 'border-success' : 'border-amber-500' }} bg-surface-2 text-sm cursor-pointer">
                                <input type="checkbox" wire:model.live="paymentConfirmed" class="w-[18px] h-[18px] rounded text-accent focus:ring-accent">
                                Check this to confirm payment
                            </label>
                            @error('paymentConfirmed') <p class="text-critical text-xs">{{ $message }}</p> @enderror
                        @else
                            <div>
                                <label for="cart-amount" class="text-sm font-semibold text-ink">2. Amount received (GMD)</label>
                                <input id="cart-amount" type="number" step="0.01" min="0" wire:model.live.debounce.400ms="customAmount" placeholder="0.00" class="mt-1.5 w-full h-11 bg-surface border-line-strong rounded-lg shadow-sm text-sm font-mono @error('customAmount') border-critical @enderror">
                                @error('customAmount') <p class="text-critical text-xs mt-1">{{ $message }}</p> @enderror
                                <p class="text-xs text-ink-faint mt-1">
                                    of GMD {{ number_format($this->remainingDue, 2) }} due.
                                    {{ $isSub ? 'Less is a part payment; the rest stays on this cycle.' : 'Less is a part payment; the rest is collected on pickup.' }}
                                </p>
                            </div>
                            @if ($this->changeDue > 0)
                                <div class="flex items-center justify-between px-3 py-2.5 rounded-lg bg-amber-500/15 text-amber-900 dark:text-amber-200" data-change-due>
                                    <strong>Change to give</strong>
                                    <strong class="font-mono tabular-nums text-xl">GMD {{ number_format($this->changeDue, 2) }}</strong>
                                </div>
                            @endif
                        @endif
                    @else
                        <p class="text-sm text-ink-muted">The full GMD {{ number_format($this->remainingDue, 2) }} is due on pickup.</p>
                    @endif
                </div>
            @endif

            <div class="space-y-2">
                <div class="flex items-baseline justify-between">
                    <label for="order-notes" class="text-xs font-semibold uppercase tracking-wide text-ink-muted">Notes</label>
                    <span class="font-mono text-xs text-ink-faint" x-data="{ n: {{ mb_strlen($notes) }} }" x-on:notes-input.window="n = $event.detail" x-text="n + ' / 255'">{{ mb_strlen($notes) }} / 255</span>
                </div>
                <div class="flex flex-wrap gap-1.5" role="group" aria-label="Quick notes">
                    @php $noteParts = collect(explode(',', $notes))->map(fn ($p) => Str::lower(trim($p))); @endphp
                    @foreach ($this::QUICK_NOTES as $quick)
                        @php $on = $noteParts->contains(Str::lower($quick)); @endphp
                        <button type="button" wire:click="toggleQuickNote(@js($quick))" aria-pressed="{{ $on ? 'true' : 'false' }}" class="h-8 px-3 rounded-full border text-xs font-semibold transition-colors {{ $on ? 'border-accent bg-accent-soft text-accent-ink' : 'border-line-strong bg-surface text-ink hover:border-accent' }}">{{ $quick }}</button>
                    @endforeach
                </div>
                <textarea id="order-notes" wire:model="notes" rows="2" maxlength="255" x-on:input="$dispatch('notes-input', $event.target.value.length)" placeholder="e.g. No bleach" class="w-full bg-surface border-line-strong text-ink placeholder:text-ink-faint focus:border-accent focus:ring-accent rounded-lg shadow-sm text-sm"></textarea>
                @error('notes') <p class="text-critical text-xs">{{ $message }}</p> @enderror
            </div>

            <div class="pt-4 border-t border-line space-y-1.5">
                @if ($this->creditToApply > 0)
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-ink-muted">Store credit</span>
                        <span class="font-mono tabular-nums text-success">− GMD {{ number_format(min($this->creditToApply, $this->total), 2) }}</span>
                    </div>
                @endif
                <div class="flex items-end justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wide text-ink-muted pb-1">{{ $this->creditToApply > 0 ? 'Remaining due' : 'Total' }}</span>
                    <span class="font-mono text-3xl font-extrabold tabular-nums text-ink">GMD {{ number_format($this->creditToApply > 0 ? $this->remainingDue : $this->total, 2) }}</span>
                </div>
                @if ($ready && $payingNow && $this->remainingDue > 0 && ($transfer || (float) $customAmount > 0))
                    @php
                        $received = $transfer ? $this->remainingDue : (float) $customAmount;
                        $left = max(0, round($this->remainingDue - $this->amountToCollect, 2));
                    @endphp
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-ink-muted">Received ({{ $this::methodLabel($paymentMethod) }})</span>
                        <span class="font-mono tabular-nums text-ink">GMD {{ number_format($received, 2) }}</span>
                    </div>
                    <div class="flex items-center justify-between text-sm font-bold">
                        @if ($this->changeDue > 0)
                            <span class="text-ink">Change to give</span>
                            <span class="font-mono tabular-nums text-amber-700 dark:text-amber-300">GMD {{ number_format($this->changeDue, 2) }}</span>
                        @elseif ($left > 0)
                            <span class="text-ink">{{ $isSub ? 'Left on this cycle' : 'Due on pickup' }}</span>
                            <span class="font-mono tabular-nums text-critical">GMD {{ number_format($left, 2) }}</span>
                        @else
                            <span class="text-ink">Paid in full</span>
                            <span class="font-mono tabular-nums text-success">GMD 0.00</span>
                        @endif
                    </div>
                @endif
            </div>

            @php
                $submitHint = match (true) {
                    ! $customer => 'Select a customer to get started',
                    ! $ready => 'Finish the steps on the left to continue',
                    $payingNow && $transfer && $this->remainingDue > 0 && ! $paymentConfirmed => 'Check the box to confirm the '.$this::methodLabel($paymentMethod).' payment',
                    $this->clothesCount === 0 => $isSub ? 'Add the clothes collected on this visit' : 'Add clothes, then create the order',
                    default => 'Ready to go',
                };
                $submitLocked = ! $customer || ! $ready;
            @endphp
            <div class="space-y-2">
                {{-- Runs submitOrder through the receipt printer (it shows the
                     Processing stage while the request runs). --}}
                <button type="button" x-on:click="$dispatch('terminal-submit')" @disabled($submitLocked) wire:loading.attr="disabled" wire:target="submitOrder" class="w-full inline-flex items-center justify-center h-[3.25rem] px-5 rounded-xl bg-accent text-white font-bold text-[15px] shadow-sm hover:opacity-90 active:scale-[0.99] transition-all disabled:bg-surface-2 disabled:text-ink-faint disabled:shadow-none disabled:cursor-not-allowed">
                    <span wire:loading.remove wire:target="submitOrder">{{ $isSub ? 'Record Collection' : 'Create Order' }}</span>
                    <span wire:loading wire:target="submitOrder" class="inline-flex items-center gap-2">
                        <svg class="animate-spin w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                        </svg>
                        Saving…
                    </span>
                </button>
                <p class="flex items-center justify-center gap-2 text-xs text-ink-muted text-center">
                    <span class="w-2 h-2 rounded-full {{ $submitHint === 'Ready to go' ? 'bg-success' : 'bg-amber-400' }}" aria-hidden="true"></span>{{ $submitHint }}
                </p>
            </div>
        </aside>
    </div>

    {{-- Services & packages: opened from the page header (and "See details"
         by the package picker). Everything a customer can buy, for
         questions at the counter. --}}
    @php
        $currentPlanId = $isSub
            ? $this->collection?->subscription?->subscription_package_id
            : ($customer && $this->needsSubscriptionDecision ? $this->activeSubscriptionForDecision?->subscription_package_id : null);
        $tones = [
            ['top' => 'border-t-emerald-600', 'text' => 'text-emerald-700 dark:text-emerald-400'],
            ['top' => 'border-t-blue-700', 'text' => 'text-blue-700 dark:text-blue-400'],
            ['top' => 'border-t-violet-600', 'text' => 'text-violet-700 dark:text-violet-400'],
            ['top' => 'border-t-amber-600', 'text' => 'text-amber-700 dark:text-amber-400'],
            ['top' => 'border-t-rose-600', 'text' => 'text-rose-700 dark:text-rose-400'],
            ['top' => 'border-t-teal-600', 'text' => 'text-teal-700 dark:text-teal-400'],
        ];
    @endphp
    <div
        x-data="{ open: false }"
        x-on:open-services.window="open = true"
        x-on:keydown.escape.window="open = false"
        x-show="open"
        x-cloak
        x-transition.opacity
        class="fixed inset-0 z-50 bg-bg overflow-y-auto"
        role="dialog" aria-modal="true" aria-labelledby="services-title"
        data-services-modal
    >
        <div class="sticky top-0 z-10 bg-[#0b1e3f] text-white px-5 sm:px-6 py-3.5 flex flex-wrap items-center gap-3">
            <div class="flex-1 min-w-[14rem]">
                <h2 id="services-title" class="text-xl font-bold">Services &amp; packages</h2>
                <p class="text-sm text-white/80">Everything a customer can buy, for questions at the counter</p>
            </div>
            <button type="button" x-on:click="open = false" class="h-10 px-4 rounded-lg border border-white/40 text-sm font-semibold hover:bg-white/15 transition-colors">Close</button>
        </div>
        <div class="max-w-6xl mx-auto p-5 sm:p-6 space-y-8">
            <section class="space-y-3">
                <h3 class="text-lg font-bold text-ink">Walk-in packages <span class="text-sm font-normal text-ink-muted">· paid per order</span></h3>
                @if ($this->packages->isEmpty())
                    <p class="text-sm text-ink-muted">No active walk-in packages. Add them under Catalog → Packages.</p>
                @else
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        @foreach ($this->packages as $package)
                            @php $tone = $tones[$package->id % count($tones)]; @endphp
                            <div class="bg-surface border border-line border-t-4 {{ $tone['top'] }} rounded-2xl p-4 space-y-1">
                                <p class="text-base font-bold text-ink">{{ $package->name }}</p>
                                <p class="font-mono text-2xl font-extrabold tabular-nums {{ $tone['text'] }}">GMD {{ number_format($package->base_price, 2) }}</p>
                                @if ($package->clothes_allowed)
                                    <p class="text-sm text-ink-muted">Up to {{ $package->clothes_allowed }} items per package</p>
                                @endif
                                @if ($package->description ?? null)
                                    <p class="text-sm text-ink-muted">{{ $package->description }}</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>

            <section class="space-y-3">
                <h3 class="text-lg font-bold text-ink">Subscription plans <span class="text-sm font-normal text-ink-muted">· a bundle of visits per cycle; a renewal always starts today</span></h3>
                @if ($this->subscriptionPackages->isEmpty())
                    <p class="text-sm text-ink-muted">No active subscription plans. Add them under Catalog → Packages.</p>
                @else
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                        @foreach ($this->subscriptionPackages as $plan)
                            @php $tone = $tones[$plan->id % count($tones)]; $isCurrent = $currentPlanId === $plan->id; @endphp
                            <div class="bg-surface border-t-4 {{ $tone['top'] }} rounded-2xl p-4 space-y-1 {{ $isCurrent ? 'border-2 border-accent' : 'border border-line' }}">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-base font-bold text-ink">{{ $plan->name }}</p>
                                    @if ($isCurrent && $customer)
                                        <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-amber-500/15 text-amber-800 dark:text-amber-300">{{ Str::before($customer->full_name, ' ') }}’s plan</span>
                                    @endif
                                </div>
                                <p class="font-mono text-2xl font-extrabold tabular-nums {{ $tone['text'] }}">GMD {{ number_format($plan->monthly_price, 2) }}</p>
                                <p class="text-sm text-ink">{{ $plan->collections_per_month }} {{ Str::plural('visit', $plan->collections_per_month) }} per cycle</p>
                                <p class="text-sm text-ink">Up to {{ $plan->clothes_allowance }} items per visit</p>
                                <p class="text-sm text-ink">{{ $plan->max_clothes_per_cycle }} clothes max per cycle</p>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
            <p class="text-xs text-ink-faint">Prices and limits come from Catalog → Packages.</p>
        </div>
    </div>
</div>
