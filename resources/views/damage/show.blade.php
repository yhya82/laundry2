<x-app-layout>
    <x-slot name="header">Damage report #{{ $damageRecord->id }} — {{ $damageRecord->order->order_number }}</x-slot>

    <x-breadcrumbs :items="[
        ['label' => 'Customers', 'url' => route('customers.index')],
        ['label' => $damageRecord->order->customer->full_name, 'url' => route('customers.show', $damageRecord->order->customer)],
        ['label' => $damageRecord->order->order_number, 'url' => route('orders.show', $damageRecord->order)],
        ['label' => 'Damage #'.$damageRecord->id, 'url' => null],
    ]" />

    @php
        $status = $damageRecord->status;
        $nice = fn (?string $s) => ucfirst(str_replace('_', ' ', $s ?? 'start'));
        $canManage = auth()->user()->can('damage.manage');

        // The 4-step bar: Reported → Investigating → Approved/Rejected → Resolved.
        $reached = ['pending_review' => 0, 'under_investigation' => 1, 'approved' => 2, 'rejected' => 2, 'resolved' => 3][$status] ?? 0;
        $steps = ['Reported', 'Investigating', $status === 'rejected' ? 'Rejected' : 'Approved', 'Resolved'];

        // The header's one next-step button (only for people who can act).
        $next = match (true) {
            ! $canManage => null,
            $status === 'pending_review' => ['Start investigating', 'under_investigation'],
            $status === 'under_investigation' => ['Approve', 'approved'],
            $status === 'approved' && ! $damageRecord->resolution => ['Record payout', null],
            default => null,
        };
        $dotTones = ['under_investigation' => 'bg-sky-600', 'approved' => 'bg-success', 'rejected' => 'bg-critical', 'resolved' => 'bg-slate-500'];
    @endphp

    <div class="space-y-4">
        @if ($errors->has('status'))
            <div class="rounded-xl bg-critical-soft text-critical px-4 py-2.5 text-sm font-semibold" role="alert">{{ $errors->first('status') }}</div>
        @endif

        {{-- Header --}}
        <div data-damage-header class="bg-surface border border-line rounded-2xl p-5 flex flex-wrap items-center gap-4">
            @if ($damageRecord->photo_path)
                <a href="#damage-photo" class="shrink-0"><img src="{{ route('damage.photo', $damageRecord) }}" alt="Damage photo" class="w-16 h-16 rounded-xl object-cover border border-line"></a>
            @else
                <span class="w-16 h-16 rounded-xl bg-critical-soft text-critical flex items-center justify-center shrink-0">
                    <x-nav-icon name="alert" class="w-7 h-7" />
                </span>
            @endif
            <div class="flex-[1_1_18rem] min-w-0">
                <div class="flex flex-wrap items-center gap-2.5">
                    <h2 class="text-xl font-extrabold text-ink">{{ $damageRecord->itemLabel() }}</h2>
                    <x-status-pill :status="$status" />
                </div>
                <p class="text-sm text-ink-muted mt-1">
                    {{ $damageRecord->damageType->name }} · found at <strong class="text-ink">{{ ucfirst($damageRecord->stage_at_report ?? '—') }}</strong>
                    · reported by {{ $damageRecord->reportedBy?->name ?? 'Unknown' }} on {{ $damageRecord->created_at->format('j M, H:i') }}
                </p>
            </div>
            @if ($next)
                @if ($next[1])
                    <form method="POST" action="{{ route('damage.transition', $damageRecord) }}">
                        @csrf
                        <input type="hidden" name="status" value="{{ $next[1] }}">
                        <button type="submit" data-next-step class="h-11 px-5 rounded-xl text-[15px] font-bold text-white {{ $next[1] === 'approved' ? 'bg-success' : 'bg-[#0b1e3f] dark:bg-accent' }} hover:opacity-90">{{ $next[0] }}</button>
                    </form>
                @else
                    <a href="#payout" data-next-step class="h-11 px-5 rounded-xl text-[15px] font-bold text-white bg-success hover:opacity-90 inline-flex items-center">{{ $next[0] }}</a>
                @endif
            @endif
        </div>

        {{-- Progress --}}
        <ol data-damage-steps aria-label="Progress" class="grid grid-cols-2 md:grid-cols-4 gap-2">
            @foreach ($steps as $i => $label)
                @php
                    $bad = $status === 'rejected' && $i === 2;
                    $done = $i < $reached || ($i === $reached && $status === 'resolved');
                    $current = $i === $reached && ! $done;
                    $tone = match (true) {
                        $bad => 'border-critical bg-critical-soft',
                        $done => 'border-success bg-success-soft',
                        $current => 'border-accent bg-accent-soft',
                        default => 'border-line bg-surface',
                    };
                @endphp
                <li class="rounded-xl border-2 px-3 py-2.5 {{ $tone }}" @if ($current || $bad) aria-current="step" @endif>
                    <span class="block text-[11px] font-bold uppercase tracking-wide {{ $bad ? 'text-critical' : ($done ? 'text-success' : ($current ? 'text-accent-ink' : 'text-ink-muted')) }}">Step {{ $i + 1 }}</span>
                    <span class="block text-sm font-bold {{ $bad ? 'text-critical' : 'text-ink' }}">{{ $label }}</span>
                </li>
            @endforeach
        </ol>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start">
            <div class="lg:col-span-2 space-y-4">
                <section class="bg-surface border border-line rounded-2xl p-5">
                    <h3 class="font-bold text-ink mb-3.5">What happened</h3>
                    <dl class="grid grid-cols-2 md:grid-cols-3 gap-4 text-sm">
                        <div><dt class="text-xs text-ink-muted">Customer</dt><dd class="font-bold mt-0.5"><a href="{{ route('customers.show', $damageRecord->order->customer) }}" class="text-accent-ink hover:underline">{{ $damageRecord->order->customer->full_name }}</a></dd></div>
                        <div><dt class="text-xs text-ink-muted">Order</dt><dd class="font-bold font-mono mt-0.5"><a href="{{ route('orders.show', $damageRecord->order) }}" class="text-accent-ink hover:underline">{{ $damageRecord->order->order_number }}</a></dd></div>
                        <div><dt class="text-xs text-ink-muted">Item</dt><dd class="font-bold text-ink mt-0.5">{{ $damageRecord->itemLabel() }}</dd></div>
                        <div><dt class="text-xs text-ink-muted">Type</dt><dd class="font-bold text-ink mt-0.5">{{ $damageRecord->damageType->name }}</dd></div>
                        <div><dt class="text-xs text-ink-muted">Stage at report</dt><dd class="font-bold text-ink mt-0.5">{{ ucfirst($damageRecord->stage_at_report ?? '—') }}</dd></div>
                        <div><dt class="text-xs text-ink-muted">Reported by</dt><dd class="font-bold text-ink mt-0.5">{{ $damageRecord->reportedBy?->name ?? 'Unknown' }}</dd></div>
                    </dl>

                    @if ($damageRecord->description)
                        <div class="mt-4">
                            <div class="text-xs text-ink-muted">Description</div>
                            <p class="text-sm text-ink mt-0.5 leading-relaxed">{{ $damageRecord->description }}</p>
                        </div>
                    @endif

                    @if ($damageRecord->photo_path)
                        <div id="damage-photo" class="mt-4">
                            <div class="text-xs text-ink-muted mb-1.5">Photo evidence</div>
                            <img src="{{ route('damage.photo', $damageRecord) }}" alt="Damage photo" class="rounded-xl max-h-80 border border-line object-contain bg-surface-2">
                        </div>
                    @endif
                </section>

                <section data-review-history class="bg-surface border border-line rounded-2xl p-5">
                    <h3 class="font-bold text-ink mb-3.5">Review history</h3>
                    <ol class="space-y-3.5">
                        <li class="flex items-start gap-3">
                            <span class="w-3 h-3 rounded-full bg-amber-500 mt-1 shrink-0"></span>
                            <div class="flex-1 min-w-0">
                                <div class="text-sm font-bold text-ink">Reported</div>
                                <div class="text-[13px] text-ink-muted">by {{ $damageRecord->reportedBy?->name ?? 'Unknown' }}</div>
                            </div>
                            <span class="font-mono text-xs text-ink-muted whitespace-nowrap">{{ $damageRecord->created_at->format('M j, Y g:ia') }}</span>
                        </li>
                        @foreach ($damageRecord->statusHistory->sortBy('created_at') as $entry)
                            <li class="flex items-start gap-3">
                                <span class="w-3 h-3 rounded-full mt-1 shrink-0 {{ $dotTones[$entry->to_status] ?? 'bg-slate-400' }}"></span>
                                <div class="flex-1 min-w-0">
                                    <div class="text-sm font-bold text-ink">{{ $nice($entry->from_status) }} → {{ $nice($entry->to_status) }}</div>
                                    <div class="text-[13px] text-ink-muted">by {{ $entry->changedBy?->name ?? 'Unknown' }}</div>
                                </div>
                                <span class="font-mono text-xs text-ink-muted whitespace-nowrap">{{ $entry->created_at->format('M j, Y g:ia') }}</span>
                            </li>
                        @endforeach
                    </ol>
                </section>
            </div>

            <aside class="space-y-4">
                @if ($canManage && in_array($status, ['pending_review', 'under_investigation'], true))
                    <section data-damage-decide class="bg-surface border border-line rounded-2xl p-5 space-y-2.5">
                        <h3 class="font-bold text-ink">Decide</h3>
                        @foreach ([
                            'under_investigation' => ['Move to under investigation', 'border border-line-strong text-ink hover:bg-surface-2'],
                            'approved' => ['Approve', 'bg-success text-white hover:opacity-90'],
                            'rejected' => ['Reject', 'bg-critical-soft text-critical hover:bg-critical hover:text-white'],
                        ] as $target => [$label, $tone])
                            @if ($damageRecord->canTransitionTo($target))
                                <form method="POST" action="{{ route('damage.transition', $damageRecord) }}">
                                    @csrf
                                    <input type="hidden" name="status" value="{{ $target }}">
                                    <button type="submit" class="w-full h-11 rounded-xl text-sm font-bold transition-colors {{ $tone }}">{{ $label }}</button>
                                </form>
                            @endif
                        @endforeach
                    </section>
                @elseif (in_array($status, ['pending_review', 'under_investigation'], true))
                    <section class="bg-surface border border-line rounded-2xl p-5">
                        <h3 class="font-bold text-ink mb-1">Waiting for a manager</h3>
                        <p class="text-sm text-ink-muted">A manager reviews this report and decides the outcome.</p>
                    </section>
                @endif

                @if ($damageRecord->resolution)
                    <section data-damage-resolution class="bg-surface border border-line rounded-2xl p-5">
                        <h3 class="font-bold text-ink mb-3">Resolution</h3>
                        <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                            <dt class="text-ink-muted">Type</dt>
                            <dd class="font-bold text-ink">{{ $nice($damageRecord->resolution->resolution_type) }}</dd>
                            @if ($damageRecord->resolution->amount)
                                <dt class="text-ink-muted">Amount</dt>
                                <dd class="font-mono font-bold tabular-nums text-ink">GMD {{ number_format($damageRecord->resolution->amount, 2) }}</dd>
                            @endif
                            <dt class="text-ink-muted">Resolved by</dt>
                            <dd class="font-bold text-ink">{{ $damageRecord->resolution->resolvedBy?->name ?? 'Unknown' }}</dd>
                            @if ($damageRecord->resolution->notes)
                                <dt class="text-ink-muted">Notes</dt>
                                <dd class="text-ink">{{ $damageRecord->resolution->notes }}</dd>
                            @endif
                        </dl>
                    </section>
                @elseif ($status === 'approved')
                    @can('damage.manage')
                        <section id="payout" data-damage-payout class="bg-surface border-2 border-success rounded-2xl p-5" x-data="{ kind: {{ Js::from(old('resolution_type')) }} }">
                            <h3 class="font-bold text-ink mb-3">Record the payout</h3>
                            <form method="POST" action="{{ route('damage.resolve', $damageRecord) }}" class="space-y-3.5">
                                @csrf
                                <div role="radiogroup" aria-label="How the customer is compensated" class="grid grid-cols-3 gap-2">
                                    @foreach (['cash' => ['Cash', 'Paid from the till'], 'store_credit' => ['Store credit', 'Added to balance'], 'replacement' => ['Replacement', 'New item given']] as $value => [$label, $sub])
                                        <label class="rounded-xl border-2 border-line px-2.5 py-2 cursor-pointer has-[:checked]:border-success has-[:checked]:bg-success-soft has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent">
                                            <input type="radio" name="resolution_type" value="{{ $value }}" x-model="kind" class="sr-only" required @checked(old('resolution_type') === $value)>
                                            <span class="block text-[13px] font-bold text-ink">{{ $label }}</span>
                                            <span class="block text-[11px] text-ink-muted">{{ $sub }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                <x-input-error :messages="$errors->get('resolution_type')" />

                                <div x-show="kind !== 'replacement'">
                                    <label for="amount" class="block text-[13px] font-bold text-ink mb-1">Amount</label>
                                    <div class="flex items-center h-12 rounded-xl border border-line-strong bg-surface px-3 focus-within:border-accent focus-within:ring-1 focus-within:ring-accent">
                                        <span class="font-mono font-bold text-ink-muted mr-2">GMD</span>
                                        <input id="amount" name="amount" type="number" step="0.01" min="0.01" value="{{ old('amount') }}" placeholder="0.00"
                                            class="flex-1 min-w-0 border-0 p-0 bg-transparent font-mono text-xl font-bold text-ink focus:ring-0">
                                    </div>
                                    <p class="text-xs text-ink-muted mt-1">Up to the order total, GMD {{ number_format((float) $damageRecord->order->total_amount, 2) }}.</p>
                                    <x-input-error :messages="$errors->get('amount')" class="mt-1.5" />
                                </div>

                                <div>
                                    <label for="notes" class="block text-[13px] font-bold text-ink mb-1">Notes (optional)</label>
                                    <textarea id="notes" name="notes" rows="2" class="block w-full bg-surface border-line-strong text-ink rounded-xl shadow-sm text-sm focus:border-accent focus:ring-accent">{{ old('notes') }}</textarea>
                                </div>

                                <button type="submit" class="w-full h-11 rounded-xl bg-[#0b1e3f] dark:bg-accent text-white text-sm font-bold hover:opacity-90">Resolve damage</button>
                            </form>
                        </section>
                    @endcan
                @elseif ($status === 'rejected')
                    <section class="rounded-2xl border border-critical/30 bg-critical-soft p-5">
                        <h3 class="font-bold text-critical mb-1">Rejected</h3>
                        <p class="text-sm text-critical">No payout. The report stays on the order for the record.</p>
                    </section>
                @endif
            </aside>
        </div>
    </div>
</x-app-layout>
