@props(['customer', 'packages', 'open' => null, 'subscription' => null])

@php
    // $subscription set => this instance edits an existing subscription
    // instead of creating a new one. Start date isn't editable, and there's
    // no End date field at all: a scheduled subscription's end_date comes
    // from its schedule (last collection date), a non-scheduled one has none.
    $editing = $subscription !== null;
    $panelName = $editing ? 'edit-subscription-'.$subscription->id : 'new-subscription';
    $isOpen = $open ?? ($editing
        ? (old('_editing_subscription_id') == $subscription?->id && $errors->any())
        : (old('customer_id') == $customer->id && $errors->any()));
@endphp

<x-subscription-dialog
    :panel-name="$panelName"
    :title="$editing ? 'Edit subscription' : 'New subscription'"
    :customer="$customer"
    :packages="$packages"
    :action="$editing ? route('subscriptions.update', $subscription) : route('subscriptions.store')"
    :method="$editing ? 'PUT' : 'POST'"
    :open="$isOpen"
    :chip="$editing ? 'Before first pickup' : 'Starts today'"
    :start-label="$editing ? 'Started' : 'Starts'"
    :starts-on="$editing ? $subscription->currentCycle()?->starts_on : now()"
    :current-package-id="$subscription?->subscription_package_id"
    :package-id="$subscription?->subscription_package_id"
    :collections-per-month="$subscription?->collections_per_month"
    :max-clothes="$subscription?->max_clothes_per_cycle"
    :collection-type="$subscription?->collection_type ?? 'scheduled'"
    :submit-label="$editing ? 'Save changes' : 'Create subscription'"
    :submit-icon="$editing ? 'check' : 'plus'"
    :paid-note="$editing"
>
    @if ($editing)
        <input type="hidden" name="_editing_subscription_id" value="{{ $subscription->id }}">
    @else
        <input type="hidden" name="customer_id" value="{{ $customer->id }}">
        <input type="hidden" name="return_to_profile" value="1">
    @endif
</x-subscription-dialog>
