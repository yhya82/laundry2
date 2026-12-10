<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDamageRecordRequest;
use App\Http\Requests\StoreDamageResolutionRequest;
use App\Models\DamageRecord;
use App\Models\DamageResolution;
use App\Models\DamageType;
use App\Models\Order;
use App\Models\User;
use App\Services\NotificationDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DamageRecordController extends Controller
{
    public function __construct(protected NotificationDispatcher $notifications) {}

    /** Status filter tiles on the Damages page, in review order. */
    public const STATUSES = ['pending_review', 'under_investigation', 'approved', 'rejected', 'resolved'];

    public const SORTS = ['newest' => 'Newest first', 'oldest' => 'Oldest first', 'customer' => 'Customer A–Z'];

    public function index(Request $request): View
    {
        $status = in_array($request->get('status'), self::STATUSES, true) ? $request->get('status') : null;
        $sort = array_key_exists((string) $request->get('sort'), self::SORTS) ? $request->get('sort') : 'newest';
        $search = trim((string) $request->get('q'));

        $damageRecords = DamageRecord::with(['order.customer', 'damageType', 'reportedBy'])
            ->select('damage_records.*')
            ->when($status, fn ($q) => $q->where('damage_records.status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn ($w) => $w
                    ->where('damage_records.item_description', 'like', $like)
                    ->orWhereHas('order', fn ($o) => $o
                        ->where('order_number', 'like', $like)
                        ->orWhereHas('customer', fn ($c) => $c->where('full_name', 'like', $like))));
            })
            ->when($sort === 'customer', fn ($q) => $q
                ->join('orders', 'orders.id', '=', 'damage_records.order_id')
                ->join('customers', 'customers.id', '=', 'orders.customer_id')
                ->orderBy('customers.full_name'))
            ->when($sort === 'oldest', fn ($q) => $q->oldest('damage_records.created_at'))
            ->when($sort === 'newest', fn ($q) => $q->latest('damage_records.created_at'))
            ->orderByDesc('damage_records.id')
            ->paginate(20)
            ->withQueryString();

        $counts = DamageRecord::selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

        $open = DamageRecord::whereIn('status', ['pending_review', 'under_investigation']);
        $monthResolutions = DamageResolution::where('created_at', '>=', now()->startOfMonth())->get(['resolution_type', 'amount']);

        $summary = [
            'open' => (clone $open)->count(),
            'oldestOpen' => (clone $open)->min('created_at'),
            'approved' => (int) ($counts['approved'] ?? 0),
            'paidOut' => (float) $monthResolutions->whereIn('resolution_type', ['cash', 'store_credit'])->sum('amount'),
            'resolvedThisMonth' => $monthResolutions->count(),
            'replacements' => $monthResolutions->where('resolution_type', 'replacement')->count(),
        ];

        return view('damage.index', compact('damageRecords', 'counts', 'status', 'sort', 'search', 'summary'));
    }

    public function create(Order $order): View
    {
        // Same assignment boundary as every other action on an order.
        abort_unless($order->isAccessibleBy(auth()->user()), 403, 'This order is not assigned to you.');

        $damageTypes = DamageType::orderBy('name')->get();

        return view('damage.create', compact('order', 'damageTypes'));
    }

    public function store(StoreDamageRecordRequest $request, Order $order): RedirectResponse
    {
        abort_unless($order->isAccessibleBy(auth()->user()), 403, 'This order is not assigned to you.');

        $data = $request->validated();

        if ($request->hasFile('photo')) {
            // 'local' (private), not 'public' -- damage photos can be of the
            // customer's own belongings and shouldn't be reachable by anyone
            // who merely obtains the URL. Served back out through photo()
            // below, behind the same damage.view permission as the report
            // itself.
            $data['photo_path'] = $request->file('photo')->store('damage', 'local');
        }

        $data['quantity'] = (int) ($data['quantity'] ?? 1) ?: 1;
        $data['reported_by'] = auth()->id();
        $data['stage_at_report'] = $order->status;

        $damageRecord = $order->damageRecords()->create($data);

        User::role('Admin')->get()->each(
            fn (User $admin) => $this->notifications->toStaff(
                $admin,
                'Damage report submitted',
                "{$damageRecord->damageType->name} reported on order {$order->order_number}."
            )
        );

        return redirect()->route('damage.show', $damageRecord)->with('status', 'Damage report submitted.');
    }

    public function show(DamageRecord $damageRecord): View
    {
        $damageRecord->load(['order.customer', 'damageType', 'reportedBy', 'resolution.resolvedBy', 'statusHistory.changedBy']);

        return view('damage.show', compact('damageRecord'));
    }

    /**
     * Streams the photo from the private disk -- gated by the same
     * damage.view permission as the report page itself (see route), so it
     * can't be reached by URL alone the way a public-disk file could.
     */
    public function photo(DamageRecord $damageRecord): StreamedResponse
    {
        abort_unless($damageRecord->photo_path && Storage::disk('local')->exists($damageRecord->photo_path), 404);

        return Storage::disk('local')->response($damageRecord->photo_path);
    }

    /**
     * A single endpoint for every review-chain move (Under Investigation /
     * Approve / Reject) -- 'resolved' is never an accepted target here, so
     * this can't become the second door into it. The UI only ever renders
     * buttons for canTransitionTo() targets; this re-checks the same rule
     * server-side.
     */
    public function transition(Request $request, DamageRecord $damageRecord): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:under_investigation,approved,rejected'],
        ]);

        if (! $damageRecord->canTransitionTo($validated['status'])) {
            return back()->withErrors(['status' => 'That transition is not allowed from the current status.']);
        }

        $damageRecord->status = $validated['status'];
        $damageRecord->save();

        return back()->with('status', 'Damage report updated.');
    }

    /**
     * The only path to 'resolved' -- trg_damage_records_resolve_guard rejects
     * any direct attempt to set status='resolved' outside of this insert.
     */
    public function resolve(StoreDamageResolutionRequest $request, DamageRecord $damageRecord): RedirectResponse
    {
        if ($damageRecord->status !== 'approved') {
            return back()->withErrors(['status' => 'Only an approved damage report can be resolved.']);
        }

        $validated = $request->validated();

        // A cash or store-credit payout can't be more than the whole order
        // was worth (a replacement has no amount).
        $orderTotal = (float) $damageRecord->order->total_amount;

        if (in_array($validated['resolution_type'], ['cash', 'store_credit'], true) && (float) ($validated['amount'] ?? 0) > $orderTotal) {
            return back()->withInput()->withErrors([
                'amount' => 'The payout can\'t be more than the order total (GMD '.number_format($orderTotal, 2).').',
            ]);
        }

        $resolution = $damageRecord->resolution()->create([
            'resolution_type' => $validated['resolution_type'],
            'amount' => $validated['amount'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'resolved_by' => auth()->id(),
        ]);

        if ($resolution->resolution_type === 'store_credit' && $resolution->amount > 0) {
            $damageRecord->order->customer->creditTransactions()->create([
                'type' => 'credit',
                'amount' => $resolution->amount,
                'reference_type' => 'damage_resolution',
                'reference_id' => $resolution->id,
                'created_by' => auth()->id(),
            ]);
        }

        return redirect()->route('damage.show', $damageRecord)->with('status', 'Resolution recorded.');
    }
}
