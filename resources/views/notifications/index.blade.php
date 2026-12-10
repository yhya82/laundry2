<x-app-layout>
    <x-slot name="header">Notifications</x-slot>

    @php
        $kinds = \App\Support\NotificationPresenter::KINDS;
        $tiles = [
            'unread' => ['label' => 'Unread', 'icon' => 'bell', 'tone' => 'bg-[#0b1e3f] text-white'],
            'all' => ['label' => 'All', 'icon' => 'log', 'tone' => 'bg-surface-2 text-ink-muted'],
        ] + $kinds;
        $days = $notifications->getCollection()->groupBy(fn ($n) => $n->created_at->toDateString());
    @endphp

    <div class="max-w-5xl mx-auto flex flex-col gap-4">
        {{-- Full history (read and unread); the bell only shows unread ones. --}}
        <div class="flex justify-end">
            <form method="POST" action="{{ route('notifications.readAll') }}">
                @csrf
                <button type="submit" @disabled($unreadCount === 0) data-read-all class="h-11 px-4 rounded-xl bg-[#0b1e3f] text-white text-sm font-bold inline-flex items-center gap-2 hover:bg-[#13294f] disabled:bg-slate-400 disabled:cursor-not-allowed">
                    <x-nav-icon name="check" class="w-4 h-4" stroke-width="2.4" />
                    Mark all read
                </button>
            </form>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2.5" data-notification-tiles>
            @foreach ($tiles as $key => $t)
                @continue($key === 'other' && $tileCounts['other'] === 0)
                <a href="{{ route('notifications.index', ['tile' => $key]) }}" wire:navigate aria-pressed="{{ $tile === $key ? 'true' : 'false' }}" data-tile="{{ $key }}"
                   class="bg-surface rounded-[14px] px-3.5 py-3 flex items-center gap-2.5 border-2 {{ $tile === $key ? 'border-[#0b1e3f] dark:border-white shadow-md' : 'border-line hover:border-line-strong' }}">
                    <span class="w-9 h-9 rounded-[10px] flex items-center justify-center flex-none {{ $t['tone'] }}">
                        <x-nav-icon :name="$t['icon']" class="w-[18px] h-[18px]" stroke-width="2" />
                    </span>
                    <span class="flex-1 text-sm font-bold text-ink">{{ $t['label'] }}</span>
                    <span class="font-mono text-lg font-bold text-ink">{{ $tileCounts[$key] }}</span>
                </a>
            @endforeach
        </div>

        <div class="bg-surface border border-line rounded-2xl overflow-hidden" data-notification-list>
            @forelse ($days as $date => $rows)
                @php
                    $d = \Illuminate\Support\Carbon::parse($date);
                    $dayLabel = ($d->isToday() ? 'Today · ' : ($d->isYesterday() ? 'Yesterday · ' : '')).$d->format('D j M');
                @endphp
                <div class="px-4 py-2 bg-surface-2 text-xs font-bold uppercase tracking-[.06em] text-ink-muted">{{ $dayLabel }}</div>
                @foreach ($rows as $notification)
                    @php
                        $info = $details[$notification->id];
                        $kind = $kinds[$info['kind']];
                    @endphp
                    <div class="flex items-center gap-3.5 px-4 py-3.5 border-b border-line last:border-0 {{ $notification->is_read ? '' : 'bg-accent-soft/40' }}" @unless ($notification->is_read) data-unread @endunless data-kind="{{ $info['kind'] }}">
                        <span class="w-2 h-2 rounded-full flex-none {{ $notification->is_read ? 'bg-transparent' : 'bg-accent' }}" aria-hidden="true"></span>
                        <span class="w-10 h-10 rounded-[11px] flex items-center justify-center flex-none {{ $kind['tone'] }}">
                            <x-nav-icon :name="$kind['icon']" class="w-[18px] h-[18px]" stroke-width="2" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-[15px] text-ink {{ $notification->is_read ? 'font-medium' : 'font-bold' }}">{{ $notification->title }}</p>
                            <p class="text-[13px] text-ink-muted mt-0.5">{{ $notification->body }}</p>
                        </div>
                        <span class="flex-none font-mono text-xs text-ink-faint" title="{{ $notification->created_at->format('j M Y, H:i') }}">{{ $notification->created_at->format('H:i') }}</span>
                        @if ($info['url'])
                            <a href="{{ $info['url'] }}" wire:navigate class="flex-none h-9 px-3 rounded-[9px] border border-line-strong text-ink text-[13px] font-bold inline-flex items-center hover:bg-surface-2">{{ $info['open'] }}</a>
                        @endif
                        @if ($notification->is_read)
                            <span class="w-9 flex-none" aria-hidden="true"></span>
                        @else
                            <form method="POST" action="{{ route('notifications.read', $notification) }}" class="flex-none">
                                @csrf
                                <button type="submit" aria-label="Mark read" title="Mark read" class="w-9 h-9 rounded-[9px] bg-accent-soft text-accent-ink flex items-center justify-center hover:bg-accent hover:text-white">
                                    <x-nav-icon name="check" class="w-4 h-4" stroke-width="2.4" />
                                </button>
                            </form>
                        @endif
                    </div>
                @endforeach
            @empty
                <div class="flex flex-col items-center gap-2 px-5 py-12 text-center">
                    <span class="w-12 h-12 rounded-full bg-emerald-500/10 text-emerald-600 flex items-center justify-center">
                        <x-nav-icon name="check" class="w-[22px] h-[22px]" stroke-width="2.4" />
                    </span>
                    <p class="text-[15px] font-bold text-ink">{{ $tile === 'unread' ? "You're all caught up" : 'Nothing here yet' }}</p>
                </div>
            @endforelse
        </div>

        <div>{{ $notifications->links() }}</div>
    </div>
</x-app-layout>
