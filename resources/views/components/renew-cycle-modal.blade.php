@props(['subscription', 'packages', 'name' => null, 'redirectToTerminal' => false])

@php
    // A renewal always starts today -- the server ignores any other date
    // (see SubscriptionController::renew()), so the start is display only.
    //
    // The name is overridable so a second trigger for the same subscription
    // (e.g. the Terminal's subscription-order-choice-modal) can open its own
    // instance without colliding with another renew-cycle-modal already
    // listening for the default event name elsewhere on the same page.
    $panelName = $name ?? "renew-cycle-{$subscription->id}";
@endphp

<x-subscription-dialog
    :panel-name="$panelName"
    title="Renew subscription"
    :customer="$subscription->customer"
    :packages="$packages"
    :action="route('subscriptions.renew', $subscription)"
    :open="old('renew_subscription_id') == $subscription->id && $errors->any()"
    chip="New cycle from today"
    start-label="Starts"
    :starts-on="now()"
    :current-package-id="$subscription->subscription_package_id"
    :package-id="$subscription->subscription_package_id"
    :collections-per-month="$subscription->collections_per_month"
    :max-clothes="$subscription->max_clothes_per_cycle"
    :collection-type="$subscription->collection_type"
    submit-label="Renew"
    submit-icon="renew"
>
    <input type="hidden" name="renew_subscription_id" value="{{ $subscription->id }}">
    @if ($redirectToTerminal)
        <input type="hidden" name="redirect_customer_id" value="{{ $subscription->customer_id }}">
    @endif
</x-subscription-dialog>
