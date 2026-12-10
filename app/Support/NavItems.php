<?php

namespace App\Support;

use App\Models\Collection;
use App\Models\DamageRecord;
use App\Models\Order;
use App\Models\User;

class NavItems
{
    /** Sidebar group headings, in order (Admin holds adminOnly()). */
    public const GROUPS = ['Work', 'Shop', 'Money'];

    /**
     * Sidebar structure per Master Document §3.1. Each item's `permission` is
     * checked against the current user via spatie's Gate integration — items
     * the user lacks permission for are simply not rendered, not hidden by a
     * role-name check.
     *
     * @return list<array{label: string, route: ?string, permission: ?string, icon: string, group: string, children?: list<array{label: string, route: string, permission: ?string}>}>
     */
    public static function all(): array
    {
        return [
            ['label' => 'Dashboard', 'route' => 'dashboard', 'permission' => null, 'icon' => 'chart', 'group' => 'Work'],
            ['label' => 'Orders', 'route' => 'orders.index', 'permission' => 'orders.view', 'icon' => 'clipboard', 'group' => 'Work'],
            ['label' => 'Customers', 'route' => 'customers.index', 'permission' => 'customers.view', 'icon' => 'people', 'group' => 'Work'],
            ['label' => 'Collections', 'route' => 'collections.index', 'permission' => 'collections.view', 'icon' => 'truck', 'group' => 'Work'],
            ['label' => 'Subscriptions', 'route' => 'subscriptions.index', 'permission' => 'subscriptions.view', 'icon' => 'repeat', 'group' => 'Work'],
            [
                'label' => 'Clothes', 'route' => null, 'permission' => 'catalog.view', 'icon' => 'shirt', 'group' => 'Shop',
                'children' => [
                    ['label' => 'Categories', 'route' => 'catalog.categories', 'permission' => 'catalog.view'],
                    ['label' => 'Packages', 'route' => 'catalog.packages', 'permission' => 'catalog.view'],
                ],
            ],
            ['label' => 'Machines', 'route' => 'catalog.machines', 'permission' => 'catalog.view', 'icon' => 'washer', 'group' => 'Shop'],
            ['label' => 'Payments', 'route' => 'payments.index', 'permission' => 'payments.view', 'icon' => 'wallet', 'group' => 'Money'],
            ['label' => 'Expenses', 'route' => 'expenses.index', 'permission' => 'expenses.view', 'icon' => 'receipt', 'group' => 'Money'],
            ['label' => 'Damage', 'route' => 'damage.index', 'permission' => 'damage.view', 'icon' => 'alert', 'group' => 'Money'],
            ['label' => 'Reports', 'route' => 'reports.index', 'permission' => 'reports.view', 'icon' => 'analytics', 'group' => 'Money'],
        ];
    }

    /**
     * @return list<array{label: string, route: string, permission: string, icon: string}>
     */
    public static function adminOnly(): array
    {
        return [
            ['label' => 'Users & Roles', 'route' => 'users.index', 'permission' => 'users.manage', 'icon' => 'users'],
            ['label' => 'Audit Log', 'route' => 'audit.index', 'permission' => 'audit.view', 'icon' => 'log'],
            ['label' => 'Settings', 'route' => 'settings.index', 'permission' => 'settings.manage', 'icon' => 'gear'],
        ];
    }

    /**
     * Sidebar counts of work waiting: orders ready to collect, collections
     * due today, damage reports to review. Only for pages the user can open,
     * and only when there is something waiting.
     *
     * @return array<string, array{count: int, label: string}>
     */
    public static function badges(User $user): array
    {
        $counts = [
            'Orders' => fn () => [Order::where('status', 'completed')->count(), 'ready'],
            'Collections' => fn () => [Collection::where('status', 'scheduled')->whereDate('scheduled_date', today())->count(), 'today'],
            'Damage' => fn () => [DamageRecord::where('status', 'pending_review')->count(), 'to review'],
        ];
        $permissions = ['Orders' => 'orders.view', 'Collections' => 'collections.view', 'Damage' => 'damage.view'];

        $badges = [];
        foreach ($counts as $label => $count) {
            if (! $user->can($permissions[$label])) {
                continue;
            }
            [$n, $word] = $count();
            if ($n > 0) {
                $badges[$label] = ['count' => $n, 'label' => $word];
            }
        }

        return $badges;
    }
}
