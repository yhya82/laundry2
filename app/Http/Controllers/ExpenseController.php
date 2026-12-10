<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreExpenseRequest;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExpenseController extends Controller
{
    public function index(Request $request): View
    {
        // Quick ranges fill From/To; dates typed in by hand win.
        $range = in_array($request->get('range'), ['month', 'last', 'year'], true) ? $request->get('range') : null;
        [$from, $to] = match ($range) {
            'month' => [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()],
            'last' => [now()->subMonthNoOverflow()->startOfMonth()->toDateString(), now()->subMonthNoOverflow()->endOfMonth()->toDateString()],
            'year' => [now()->startOfYear()->toDateString(), now()->endOfYear()->toDateString()],
            default => [$request->get('from'), $request->get('to')],
        };

        $expenses = Expense::with('category', 'recorder')
            ->when($request->filled('category'), fn ($q) => $q->where('expense_category_id', $request->get('category')))
            ->when($from, fn ($q) => $q->whereDate('expense_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('expense_date', '<=', $to))
            ->orderByDesc('expense_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $categories = ExpenseCategory::orderBy('name')->get();

        // This month, by category -- the tiles and the "where it went" bar.
        $thisMonth = Expense::whereBetween('expense_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
            ->selectRaw('expense_category_id, SUM(amount) AS total, COUNT(*) AS n')
            ->groupBy('expense_category_id')
            ->get()
            ->keyBy('expense_category_id');
        $lastMonthTotal = (float) Expense::whereBetween('expense_date', [
            now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
            now()->subMonthNoOverflow()->endOfMonth()->toDateString(),
        ])->sum('amount');

        return view('expenses.index', compact('expenses', 'categories', 'thisMonth', 'lastMonthTotal', 'range', 'from', 'to'));
    }

    public function store(StoreExpenseRequest $request): RedirectResponse
    {
        Expense::create($request->validated() + ['recorded_by' => auth()->id()]);

        return back()->with('status', 'Expense recorded.');
    }

    public function update(StoreExpenseRequest $request, Expense $expense): RedirectResponse
    {
        $expense->update($request->validated());

        return back()->with('status', 'Expense updated.');
    }

    public function destroy(Expense $expense): RedirectResponse
    {
        $expense->delete();

        return back()->with('status', 'Expense removed.');
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:255', 'unique:expense_categories,name']]);

        ExpenseCategory::create($request->only('name'));

        return back()->with('status', 'Category added.');
    }
}
