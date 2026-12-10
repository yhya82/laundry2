<?php

namespace App\Http\Controllers;

use App\Models\DamageRecord;
use App\Models\Expense;
use App\Models\Payment;
use App\Support\Csv;
use App\Support\DateInput;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request): View
    {
        [$from, $to] = $this->range($request);

        $revenue = Payment::netOfRefunds()
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw('DATE(payments.created_at) as day, SUM('.Payment::NET_AMOUNT.') as total, COUNT(*) as count')
            ->groupBy('day')
            ->orderBy('day')
            ->get();

        $damageByStatus = DamageRecord::whereBetween('created_at', [$from, $to])
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');

        $expensesByCategory = Expense::with('category')
            ->whereBetween('expense_date', [$from, $to])
            ->get()
            ->groupBy('category.name')
            ->map(fn ($group) => $group->sum('amount'));

        return view('reports.index', [
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            // Only highlighted when the range came from a period shortcut --
            // an explicit custom from/to (via the date inputs) means none of
            // the quick-filter tabs apply anymore.
            'activePeriod' => $request->filled('from') || $request->filled('to') ? null : $request->get('period', 'month'),
            'revenue' => $revenue,
            'revenueTotal' => $revenue->sum('total'),
            'paymentCount' => (int) $revenue->sum('count'),
            'damageByStatus' => $damageByStatus,
            'expensesByCategory' => $expensesByCategory,
            'expensesTotal' => $expensesByCategory->sum(),
            'rangeNotice' => $this->rangeNotice,
        ]);
    }

    public function exportRevenue(Request $request): StreamedResponse
    {
        [$from, $to] = $this->range($request);

        // Net of refunds, like the Reports page: "Net" is what the payment
        // really brought in (Amount minus Refunded).
        $payments = Payment::netOfRefunds()
            ->with('order.customer', 'subscription.customer')
            ->select('payments.*')
            ->selectRaw('COALESCE(payment_refunds.refunded, 0) as refunded_total')
            ->whereBetween('payments.created_at', [$from, $to])
            ->orderBy('payments.created_at')
            ->get();

        return $this->csv('revenue', ['Date', 'Customer', 'Order', 'Method', 'Amount', 'Refunded', 'Net', 'Credit Applied', 'Status'], $payments->map(fn ($p) => [
            $p->created_at->format('Y-m-d H:i'),
            $p->order?->customer?->full_name ?? $p->subscription?->customer?->full_name ?? '—',
            $p->order?->order_number ?? '—',
            $p->method,
            number_format($p->amount, 2),
            number_format((float) $p->refunded_total, 2),
            number_format($p->amount - (float) $p->refunded_total, 2),
            number_format($p->credit_applied, 2),
            $p->status,
        ]));
    }

    public function exportDamage(Request $request): StreamedResponse
    {
        [$from, $to] = $this->range($request);

        $records = DamageRecord::with('order.customer', 'damageType', 'resolution')
            ->whereBetween('created_at', [$from, $to])
            ->orderBy('created_at')
            ->get();

        return $this->csv('damage', ['Date', 'Order', 'Customer', 'Type', 'Item', 'Status', 'Resolution', 'Amount'], $records->map(fn ($d) => [
            $d->created_at->format('Y-m-d H:i'),
            $d->order->order_number,
            $d->order->customer->full_name,
            $d->damageType->name,
            $d->itemLabel(),
            $d->status,
            $d->resolution?->resolution_type ?? '—',
            $d->resolution?->amount ? number_format($d->resolution->amount, 2) : '—',
        ]));
    }

    public function exportExpenses(Request $request): StreamedResponse
    {
        [$from, $to] = $this->range($request);

        $expenses = Expense::with('category', 'recorder')
            ->whereBetween('expense_date', [$from, $to])
            ->orderBy('expense_date')
            ->get();

        return $this->csv('expenses', ['Date', 'Category', 'Description', 'Amount', 'Recorded By'], $expenses->map(fn ($e) => [
            $e->expense_date->format('Y-m-d'),
            $e->category->name,
            $e->description,
            number_format($e->amount, 2),
            $e->recorder->name ?? '—',
        ]));
    }

    /**
     * An explicit from/to (the manual date inputs) always wins. Otherwise a
     * period shortcut -- all/day/month/year, defaulting to month -- decides
     * the range. "All" is just "since the business could plausibly have any
     * data" rather than a genuinely unbounded query.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    /** Set by range() when a typed date couldn't be used; shown on the page. */
    private ?string $rangeNotice = null;

    private function range(Request $request): array
    {
        if ($request->filled('from') || $request->filled('to')) {
            // Only real YYYY-MM-DD dates between 2000 and next year are used;
            // anything else (typos, tampered links) falls back to the default
            // instead of crashing the page.
            $from = $this->date($request->get('from')) ?? now()->subDays(30);
            $to = $this->date($request->get('to')) ?? now();

            if (($request->filled('from') && ! $this->date($request->get('from'))) || ($request->filled('to') && ! $this->date($request->get('to')))) {
                $this->rangeNotice = 'A date in the filter wasn\'t a valid date, so the default was used instead.';
            }

            // Typed the wrong way round: just swap them.
            if ($from->gt($to)) {
                [$from, $to] = [$to, $from];
            }

            return [$from->copy()->startOfDay(), $to->copy()->endOfDay()];
        }

        return match ($request->get('period', 'month')) {
            'all' => [Carbon::createFromDate(2000, 1, 1)->startOfDay(), now()->endOfDay()],
            'day' => [now()->startOfDay(), now()->endOfDay()],
            'year' => [now()->startOfYear(), now()->endOfYear()],
            default => [now()->startOfMonth(), now()->endOfMonth()],
        };
    }

    private function date(mixed $value): ?Carbon
    {
        return DateInput::parse($value);
    }

    private function csv(string $name, array $header, $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            // Csv::writeRow neutralises cells that spreadsheets would run as formulas.
            Csv::writeRow($out, $header);
            foreach ($rows as $row) {
                Csv::writeRow($out, $row);
            }
            fclose($out);
        }, $name.'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }
}
