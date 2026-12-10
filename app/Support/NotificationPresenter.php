<?php

namespace App\Support;

use App\Models\DamageRecord;
use App\Models\Notification;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Staff notifications only store a title and a body, so the kind (for the
 * coloured icon and the filter tiles) comes from the title, and the
 * "Open" link from the order number in the body. Links are only given
 * when the user may open the page they lead to.
 */
class NotificationPresenter
{
    /** Filter tiles and icon colours, in tile order. */
    public const KINDS = [
        'orders' => ['label' => 'Orders', 'icon' => 'clipboard', 'tone' => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300'],
        'damage' => ['label' => 'Damage', 'icon' => 'alert', 'tone' => 'bg-red-50 text-red-700 dark:bg-red-500/15 dark:text-red-300'],
        'security' => ['label' => 'Security', 'icon' => 'lock', 'tone' => 'bg-orange-50 text-orange-700 dark:bg-orange-500/15 dark:text-orange-300'],
        'other' => ['label' => 'Other', 'icon' => 'bell', 'tone' => 'bg-blue-50 text-blue-700 dark:bg-blue-500/15 dark:text-blue-300'],
    ];

    public static function kind(string $title): string
    {
        return match (true) {
            str_starts_with($title, 'Order') => 'orders',
            str_starts_with($title, 'Damage') => 'damage',
            str_starts_with($title, 'Account locked') => 'security',
            default => 'other',
        };
    }

    /**
     * Kind, link and link label for each notification, keyed by its id.
     *
     * @param  Collection<int, Notification>  $notifications
     * @return array<int, array{kind: string, url: ?string, open: ?string}>
     */
    public static function details(Collection $notifications, ?User $user): array
    {
        $numbers = $notifications
            ->map(fn (Notification $n) => self::orderNumber((string) $n->body))
            ->filter()
            ->unique()
            ->values();

        $orders = $numbers->isEmpty()
            ? collect()
            : Order::whereIn('order_number', $numbers)->pluck('id', 'order_number');

        // Damage reports point at the newest report on that order.
        $damage = $numbers->isEmpty() || ! $user?->can('damage.view')
            ? collect()
            : DamageRecord::whereIn('order_id', $orders->values())->orderBy('id')->pluck('id', 'order_id');

        $out = [];
        foreach ($notifications as $n) {
            $kind = self::kind((string) $n->title);
            $orderId = $orders->get((string) self::orderNumber((string) $n->body));
            [$url, $open] = match (true) {
                $kind === 'damage' && $user?->can('damage.view') => $orderId && $damage->has($orderId)
                    ? [route('damage.show', $damage->get($orderId)), 'Review']
                    : [route('damage.index'), 'Review'],
                $kind === 'security' && $user?->hasRole('Admin') && $user->can('settings.manage') => [route('settings.index', ['tab' => 'security']), 'Security'],
                $orderId !== null && $user?->can('orders.view') => [route('orders.show', $orderId), 'Open order'],
                default => [null, null],
            };
            $out[$n->id] = ['kind' => $kind, 'url' => $url, 'open' => $open];
        }

        return $out;
    }

    public static function orderNumber(string $body): ?string
    {
        return preg_match('/ORD-\d{8}-\d{4}/', $body, $m) ? $m[0] : null;
    }
}
