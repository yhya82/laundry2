{{--
    "Terminal" quick link to the Laundry Terminal: blue outline, square
    corners, fills blue on hover. Only shown to staff who can use the
    Terminal. size="sm" sits beside a page title (Dashboard); size="md"
    matches the height of the page's main buttons (Customers' + New Customer).
    tone="navy": white outline, for the navy top bar.
--}}
@props(['size' => 'sm', 'tone' => 'light'])
@can('terminal.use')
    <a href="{{ route('orders.create') }}" wire:navigate title="Open the Laundry Terminal"
        {{ $attributes->merge(['class' => 'inline-flex items-center justify-center rounded-none border bg-transparent font-semibold transition-colors '
            .($tone === 'navy' ? 'border-white/50 text-white hover:bg-white hover:text-[#0b1e3f] ' : 'border-accent text-accent-ink hover:bg-accent hover:text-white ')
            .($size === 'md' ? 'px-5 py-2.5 text-sm' : 'px-3 py-1 text-xs')]) }}>
        Terminal
    </a>
@endcan
