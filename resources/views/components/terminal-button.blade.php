{{--
    "Terminal" quick link to the Laundry Terminal: blue outline, square
    corners, fills blue on hover. Only shown to staff who can use the
    Terminal. size="sm" sits beside a page title (Dashboard); size="md"
    matches the height of the page's main buttons (Customers' + New Customer).
--}}
@props(['size' => 'sm'])
@can('terminal.use')
    <a href="{{ route('orders.create') }}" title="Open the Laundry Terminal"
        {{ $attributes->merge(['class' => 'inline-flex items-center justify-center rounded-none border border-accent bg-transparent font-semibold text-accent-ink hover:bg-accent hover:text-white transition-colors '
            .($size === 'md' ? 'px-5 py-2.5 text-sm' : 'px-3 py-1 text-xs')]) }}>
        Terminal
    </a>
@endcan
