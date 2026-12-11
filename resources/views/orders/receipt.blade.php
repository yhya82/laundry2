<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Receipt {{ $order->receipt?->receipt_number ?? $order->order_number }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            background: #e9edf3;
            font-family: Figtree, ui-sans-serif, system-ui, sans-serif;
        }
        @include('orders._receipt-styles')
        .rcpt-bar {
            position: sticky; top: 0; z-index: 10;
            display: flex; align-items: center; gap: 12px;
            background: #0b1e3f; color: #fff;
            padding: 10px 16px;
        }
        .rcpt-bar a.back {
            display: inline-flex; align-items: center; gap: 6px;
            height: 36px; padding: 0 12px; border-radius: 10px;
            background: rgba(255,255,255,.1); color: #fff;
            font-size: 14px; font-weight: 700; text-decoration: none;
        }
        .rcpt-bar a.back:hover { background: rgba(255,255,255,.18); }
        .rcpt-bar .title { flex: 1; min-width: 0; font-size: 15px; font-weight: 800; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .rcpt-bar .title span { font-family: 'JetBrains Mono', 'Courier New', monospace; }
        .rcpt-bar .chip {
            font-size: 12px; font-weight: 700; padding: 4px 10px; border-radius: 999px;
            background: rgba(255,255,255,.14); color: #fff; white-space: nowrap;
        }
        .rcpt-bar button.print {
            display: inline-flex; align-items: center; gap: 8px;
            height: 38px; padding: 0 16px; border: 0; border-radius: 10px;
            background: #fff; color: #0b1e3f; font: inherit; font-size: 14px; font-weight: 800; cursor: pointer;
        }
        .rcpt-page { display: flex; justify-content: center; padding: 32px 16px 48px; }
        .rcpt-paper {
            position: relative; width: 100%; max-width: 360px;
            background: #fff; padding: 24px 22px 32px;
            box-shadow: 0 12px 30px rgba(15,23,42,.12);
        }
        .rcpt-paper::after {
            content: ''; position: absolute; left: 0; right: 0; bottom: -10px; height: 10px;
            background: linear-gradient(-45deg, transparent 7px, #fff 0) 0 0 / 14px 10px repeat-x,
                        linear-gradient(45deg, transparent 7px, #fff 0) 0 0 / 14px 10px repeat-x;
        }
        @media (max-width: 480px) { .rcpt-bar .chip { display: none; } }
        @media print {
            body { background: #fff; min-height: 0; }
            .no-print { display: none !important; }
            .rcpt-page { padding: 0; display: block; }
            .rcpt-paper { max-width: 100%; box-shadow: none; padding: 0; }
            .rcpt-paper::after { display: none; }
        }
    </style>
</head>
<body>
    @php $reprints = (int) ($order->receipt?->reprint_count ?? 0); @endphp
    <header class="rcpt-bar no-print" data-receipt-toolbar>
        <a class="back" href="{{ route('orders.show', $order) }}">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>
            Back to order
        </a>
        <div class="title">Receipt <span>{{ $order->receipt?->receipt_number ?? $order->order_number }}</span></div>
        @if ($reprints > 0)
            <span class="chip">Printed {{ $reprints }}&times;</span>
        @endif
        <button type="button" class="print" onclick="window.print()">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M7 9V3h10v6M7 17H5a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-2M7 14h10v7H7z"/></svg>
            Print
        </button>
    </header>

    <main class="rcpt-page">
        <div class="rcpt-paper">
            {{-- Shared with the Terminal's receipt printer -- see orders/_receipt-body. --}}
            @include('orders._receipt-body', ['order' => $order])
        </div>
    </main>

    {{-- Count a reprint only when it's actually printed (the Print button OR
         Ctrl+P both fire "afterprint"), not every time the page is opened. --}}
    <script>
        window.addEventListener('afterprint', function () {
            fetch(@json(route('orders.receipt.printed', $order)), {
                method: 'POST',
                keepalive: true,
                headers: { 'X-CSRF-TOKEN': @json(csrf_token()), 'Accept': 'application/json' },
            });
        });
    </script>
</body>
</html>
