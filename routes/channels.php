<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Live-update channels
|--------------------------------------------------------------------------
| Every channel is PRIVATE: the browser must be signed in, and the rule
| below decides who may listen. Before, they were public -- anyone who
| could reach the websocket server could watch payments and other people's
| notifications without signing in.
|
| Each rule matches the permission of the page that listens.
*/

// Your own notifications only.
Broadcast::channel('notifications.{userId}', fn (User $user, int $userId) => $user->id === $userId);

// Live takings on the dashboard, and payment status on the Payments page.
Broadcast::channel('dashboard', fn (User $user) => $user->can('payments.view'));
Broadcast::channel('payments', fn (User $user) => $user->can('payments.view'));

Broadcast::channel('orders', fn (User $user) => $user->can('orders.view'));
Broadcast::channel('collections', fn (User $user) => $user->can('collections.view'));
Broadcast::channel('subscriptions', fn (User $user) => $user->can('subscriptions.view'));
