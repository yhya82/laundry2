<x-app-layout>
    <x-slot name="header">Notifications</x-slot>

    {{-- Full history (read and unread); the bell only shows unread ones. --}}
    <div class="flex items-center justify-between mb-4">
        <p class="text-sm text-ink-muted">
            @if ($unreadCount > 0)
                <span class="font-semibold text-ink">{{ $unreadCount }}</span> unread
            @else
                You're all caught up.
            @endif
        </p>
        @if ($unreadCount > 0)
            <form method="POST" action="{{ route('notifications.readAll') }}">
                @csrf
                <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-accent-soft px-3 py-1.5 text-xs font-semibold text-accent-ink hover:bg-accent hover:text-white transition-colors">
                    <x-nav-icon name="check" class="w-3.5 h-3.5" />
                    Mark all read
                </button>
            </form>
        @endif
    </div>

    <div class="bg-surface border border-line rounded-2xl shadow-sm overflow-hidden">
        @forelse ($notifications as $notification)
            <div class="flex items-start gap-3 px-5 py-4 border-b border-line last:border-0 {{ $notification->is_read ? '' : 'bg-accent-soft' }}" @unless ($notification->is_read) data-unread @endunless>
                <span class="mt-1.5 w-2 h-2 rounded-full flex-none {{ $notification->is_read ? 'bg-transparent' : 'bg-accent' }}" aria-hidden="true"></span>
                <div class="min-w-0 flex-1">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-sm {{ $notification->is_read ? 'text-ink-muted' : 'font-semibold text-ink' }}">{{ $notification->title }}</p>
                        <span class="flex-none text-xs text-ink-faint" title="{{ $notification->created_at->format('j M Y, H:i') }}">{{ $notification->created_at->diffForHumans() }}</span>
                    </div>
                    <p class="text-sm text-ink-muted mt-0.5">{{ $notification->body }}</p>
                </div>
                @unless ($notification->is_read)
                    <form method="POST" action="{{ route('notifications.read', $notification) }}" class="flex-none">
                        @csrf
                        <button type="submit" class="text-xs font-semibold text-accent-ink hover:underline">Mark read</button>
                    </form>
                @endunless
            </div>
        @empty
            <div class="flex flex-col items-center gap-2 px-5 py-12 text-center">
                <span class="w-10 h-10 rounded-full bg-surface-2 text-ink-faint flex items-center justify-center">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2a2 2 0 01-.6 1.4L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" /></svg>
                </span>
                <p class="text-sm text-ink-faint">No notifications yet.</p>
            </div>
        @endforelse
    </div>

    <div class="mt-4">{{ $notifications->links() }}</div>
</x-app-layout>
