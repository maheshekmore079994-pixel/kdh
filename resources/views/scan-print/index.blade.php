<x-layouts::app :title="__('Scan & Print')">
    <div class="mx-auto max-w-6xl space-y-6 p-4">
        <h1 class="text-2xl font-bold">Scan & Print orders</h1>
        <div class="flex flex-wrap items-center gap-5 rounded-xl border border-zinc-300 p-4">
            <div class="bg-white p-2">{!! $qr !!}</div>
            <div><h2 class="font-semibold">Shop upload QR</h2>
                <a class="break-all underline" href="{{ route('scan-print.customer') }}" target="_blank" rel="noopener">{{ route('scan-print.customer') }}</a>
                <p class="text-sm">Print this QR for customers. @unless(config('scan-print.enabled')) Uploads are disabled until configured. @endunless</p>
            </div>
        </div>
        <div class="rounded-xl border border-zinc-300 p-4">
            <h2 class="font-semibold">Service master rates · A4 per page</h2>
            <p>Black & white: {{ $rates['bw'] === null ? 'Unavailable' : '₹'.number_format($rates['bw'] / 100, 2) }}</p>
            <p>Colour: {{ $rates['colour'] === null ? 'Unavailable' : '₹'.number_format($rates['colour'] / 100, 2) }}</p>
            @if ($rates['bw'] === null || $rates['colour'] === null)
                <p class="text-sm">Ask an administrator to set the corresponding active printing service to unit page with a valid price in the service catalogue.</p>
            @endif
        </div>
        @if (session('scan-print-message'))<p role="status">{{ session('scan-print-message') }}</p>@endif
        @if ($errors->any())<ul role="alert" class="rounded-lg bg-red-50 p-3 text-red-800">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
        <p><a href="{{ route('scan-print.index') }}" class="underline">Refresh orders</a></p>
        @forelse ($orders as $order)
            <article class="rounded-xl border border-zinc-300 p-4 space-y-3">
                <div class="flex flex-wrap justify-between gap-2">
                    <h2 class="font-semibold">Order #{{ $order->id }} · ₹{{ number_format($order->amount_paise / 100, 2) }}</h2>
                    <p>{{ ucfirst($order->payment_status) }} ({{ strtoupper($order->payment_method) }}) · {{ ucfirst($order->print_status) }}</p>
                </div>
                <p>Pages {{ $order->first_page }}–{{ $order->last_page }} of {{ $order->pages }} · {{ $order->copies }} copies · {{ $order->colour === 'bw' ? 'Black & white' : 'Colour' }} · Attempts: {{ $order->print_attempts }}</p>
                @if ($order->available())
                    <details>
                        <summary class="cursor-pointer underline">Preview selected page</summary>
                        <a class="underline" target="_blank" rel="noopener" href="{{ route('scan-print.document', $order) }}">Open page {{ $order->first_page }} preview</a>
                        @if ($order->last_page > $order->first_page)
                            <form action="{{ route('scan-print.document', $order) }}" method="GET" target="_blank" class="mt-2 flex gap-2">
                                <input aria-label="Page number" class="w-24 rounded border p-1" name="page" type="number" min="{{ $order->first_page }}" max="{{ $order->last_page }}" value="{{ $order->first_page }}">
                                <button class="underline">Preview page</button>
                            </form>
                        @endif
                    </details>
                @else
                    <p>Document expired or deleted.</p>
                @endif
                @if ($order->available() && $order->print_status === 'queued' && $order->payment_status === 'pending')
                    @can('billing')
                        <form method="POST" action="{{ route('scan-print.action', $order) }}" class="flex flex-wrap items-center gap-2">
                            @csrf
                            <input type="hidden" name="action" value="pay">
                            @if ($order->payment_method === 'upi')
                                <label>Verified UPI reference <input class="rounded border p-2" name="reference" required minlength="6" maxlength="100"></label>
                            @endif
                            <button class="rounded bg-green-700 px-3 py-2 text-white">Confirm received ₹{{ number_format($order->amount_paise / 100, 2) }}</button>
                        </form>
                    @endcan
                @endif
                @if ($order->available() && $order->payment_status === 'paid' && in_array($order->print_status, ['queued', 'failed'], true))
                    <form method="POST" action="{{ route('scan-print.action', $order) }}">@csrf<button name="action" value="start" class="rounded bg-blue-700 px-3 py-2 text-white">{{ $order->print_status === 'failed' ? 'Retry print (no new charge)' : 'Claim print job' }}</button></form>
                @endif
                @if ($order->print_status === 'printing' && $order->printing_by === auth()->id())
                    @if ($order->available())
                        <a class="inline-block rounded bg-blue-700 px-3 py-2 text-white" href="{{ route('scan-print.document', ['order' => $order, 'print' => 1]) }}">Open print file</a>
                        <p class="text-sm">Open the downloaded file locally and print A4, single-sided, pages {{ $order->first_page }}–{{ $order->last_page }}, {{ $order->copies }} copies, {{ $order->colour === 'bw' ? 'black & white' : 'colour' }}. Check physical output before completing.</p>
                    @endif
                    <form method="POST" action="{{ route('scan-print.action', $order) }}" class="flex gap-2">@csrf
                        <button name="action" value="complete" class="rounded bg-green-700 px-3 py-2 text-white">Completed</button>
                        <button name="action" value="fail" class="rounded border px-3 py-2">Failed / retry needed</button>
                    </form>
                @elseif ($order->print_status === 'printing')
                    <p>Another operator has claimed this job.</p>
                @endif
                @if ($order->payment_status === 'pending' && in_array($order->print_status, ['queued', 'failed'], true))
                    <form method="POST" action="{{ route('scan-print.action', $order) }}">@csrf<button name="action" value="cancel" class="text-red-600 underline">Cancel unpaid order</button></form>
                @endif
            </article>
        @empty
            <p>No incoming print orders.</p>
        @endforelse
        {{ $orders->links() }}
    </div>
</x-layouts::app>
