<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\DamageRecord;
use App\Models\Expense;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Subscription;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = auth()->user();

        // 'collection' isn't a STAGE_SEQUENCE key (it's only the value
        // 'completed' maps to), so it's added on separately here -- the
        // Laundry Queue card shows it as the pipeline's final stage,
        // alongside the processing stages STAGE_SEQUENCE's keys cover.
        $queueCounts = $user->can('orders.view')
            ? Order::query()
                ->whereIn('status', [...array_keys(Order::STAGE_SEQUENCE), 'collection'])
                ->selectRaw('status, count(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status')
            : collect();

        $todayRevenue = $user->can('payments.view')
            ? Payment::netOfRefunds()->whereDate('created_at', today())->sum(DB::raw(Payment::NET_AMOUNT))
            : null;

        $monthRevenue = $user->can('payments.view')
            ? Payment::netOfRefunds()->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])->sum(DB::raw(Payment::NET_AMOUNT))
            : null;

        $yearRevenue = $user->can('payments.view')
            ? Payment::netOfRefunds()->whereBetween('created_at', [now()->startOfYear(), now()->endOfYear()])->sum(DB::raw(Payment::NET_AMOUNT))
            : null;

        $activeSubs = $user->can('subscriptions.view')
            ? Subscription::where('status', 'active')->count()
            : null;

        // 'completed' means processing is done, not that the order is fully
        // resolved -- still needs a pickup/collection action -- but it reads
        // as contradictory sitting under "Pending Orders" once processing
        // has actually finished, so it's excluded here (see dashboard.blade.php's
        // matching pendingStages, which the live counter uses).
        $pendingOrders = $user->can('orders.view')
            ? Order::whereIn('status', array_diff(array_keys(Order::STAGE_SEQUENCE), ['completed']))->count()
            : null;

        $monthExpenses = $user->can('expenses.view')
            ? Expense::whereBetween('expense_date', [now()->startOfMonth(), now()->endOfMonth()])->sum('amount')
            : null;

        $damageSnapshot = $user->can('damage.view') ? [
            'pending' => DamageRecord::where('status', 'pending_review')->count(),
            'resolved30d' => DamageRecord::where('status', 'resolved')->where('updated_at', '>=', now()->subDays(30))->count(),
        ] : null;

        $totalCustomers = $user->can('customers.view') ? Customer::count() : null;

        $walkInCustomers = $user->can('customers.view') ? Customer::where('customer_type', 'walk_in')->count() : null;

        $subscriptionCustomers = $user->can('customers.view') ? Customer::where('customer_type', 'subscription')->count() : null;

        $newCustomersThisMonth = $user->can('customers.view')
            ? Customer::whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])->count()
            : null;

        // Subscription customers who have a running (active) plan right now.
        $subscribersOnActivePlan = $user->can('customers.view')
            ? Customer::where('customer_type', 'subscription')
                ->whereHas('subscriptions', fn ($q) => $q->where('status', 'active'))
                ->count()
            : null;

        // The Revenue tile and the chart share one filter (Day first):
        // Day = last 7 days, Month = Jan-Dec of this year, Year = one point
        // per year. The tile shows each series' LAST point (today / this
        // month / this year), which the chart highlights. The old "all"
        // filter is covered by Year.
        $revenueTrendPeriod = match ($request->get('period')) {
            'month' => 'month',
            'year', 'all' => 'year',
            default => 'day',
        };

        $revenueSeriesByPeriod = $user->can('payments.view')
            ? collect(['day', 'month', 'year'])->mapWithKeys(fn ($period) => [$period => $this->revenueTrendSeries($period)])
            : null;

        $revenueTrendSeries = $revenueSeriesByPeriod?->get($revenueTrendPeriod);

        return view('dashboard', compact(
            'queueCounts',
            'todayRevenue',
            'monthRevenue',
            'yearRevenue',
            'activeSubs',
            'pendingOrders',
            'monthExpenses',
            'damageSnapshot',
            'totalCustomers',
            'walkInCustomers',
            'subscriptionCustomers',
            'newCustomersThisMonth',
            'subscribersOnActivePlan',
            'revenueTrendSeries',
            'revenueTrendPeriod',
            'revenueSeriesByPeriod',
        ));
    }

    /**
     * Each bucket's revenue split in two: money for orders (payments.order_id
     * set) and subscription fees (the rest) -- the chart's two lines.
     */
    private const SPLIT_SQL = 'SUM(CASE WHEN payments.order_id IS NOT NULL THEN '.Payment::NET_AMOUNT.' ELSE 0 END) as orders_total, '
        .'SUM(CASE WHEN payments.order_id IS NULL THEN '.Payment::NET_AMOUNT.' ELSE 0 END) as subscriptions_total';

    /**
     * Day = the last 7 days (Mon, Tue…, ending today), Month = Jan-Dec of
     * this year, Year = every year from the first payment to this one.
     * The last point is always "now" (today / this month / this year).
     * Each point carries the total plus its split into orders and
     * subscription fees.
     *
     * @return Collection<int, array{label: string, total: float, orders: float, subscriptions: float}>
     */
    private function revenueTrendSeries(string $period): Collection
    {
        // Net of refunds (see Payment::scopeNetOfRefunds).
        $paid = Payment::netOfRefunds();

        $buckets = fn ($query, string $bucketSql) => $query
            ->selectRaw($bucketSql.' as bucket, SUM('.Payment::NET_AMOUNT.') as total, '.self::SPLIT_SQL)
            ->groupBy('bucket')
            ->orderBy('bucket')
            ->get()
            ->keyBy(fn ($row) => (string) $row->bucket);

        $point = fn (string $label, $row) => [
            'label' => $label,
            'total' => (float) ($row->total ?? 0),
            'orders' => (float) ($row->orders_total ?? 0),
            'subscriptions' => (float) ($row->subscriptions_total ?? 0),
        ];

        return match ($period) {
            'month' => (function () use ($paid, $buckets, $point) {
                $monthly = $buckets((clone $paid)->whereBetween('created_at', [now()->startOfYear(), now()->endOfYear()]), 'MONTH(created_at)');

                return collect(range(1, now()->month))->map(fn ($month) => $point(Carbon::create()->month($month)->format('M'), $monthly[(string) $month] ?? null));
            })(),

            'year' => (function () use ($paid, $buckets, $point) {
                $yearly = $buckets(clone $paid, 'YEAR(created_at)');
                $first = min((int) ($yearly->keys()->first() ?? now()->year), now()->year);

                return collect(range($first, now()->year))->map(fn ($year) => $point((string) $year, $yearly[(string) $year] ?? null));
            })(),

            default => (function () use ($paid, $buckets, $point) {
                $start = today()->subDays(6);
                $daily = $buckets((clone $paid)->whereBetween('created_at', [$start, now()->endOfDay()]), 'DATE(created_at)');

                return collect(range(0, 6))->map(function ($offset) use ($start, $daily, $point) {
                    $day = $start->copy()->addDays($offset);

                    return $point($day->format('D'), $daily[$day->toDateString()] ?? null);
                });
            })(),
        };
    }
}
