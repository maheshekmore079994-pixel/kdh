<article data-order-id="{{ $order->id }}" class="rounded-xl border border-zinc-300 p-4 space-y-3">
    <div class="flex flex-wrap justify-between gap-2">
        <h2 class="font-semibold">Order #{{ $order->id }} · ₹{{ number_format($order->amount_paise / 100, 2) }}</h2>
        <p>{{ ucfirst($order->payment_status) }} ({{ strtoupper($order->payment_method) }}) · {{ ucfirst($order->print_status) }} @if($order->dispatch_mode === 'agent') · Automatic printer @endif</p>
    </div>
    <p class="text-sm">{{ $order->created_at->timezone('Asia/Kolkata')->format('d M, h:i A') }}
        @if ($order->available() && $order->guest_reference) · Guest <span data-guest-reference>{{ $order->guest_reference }}</span>@endif
        @if ($order->available() && $order->pickup_name) · Pickup: {{ $order->pickup_name }}@endif
    </p>
    @if ($order->colour === 'mixed')
        @php($parts = $order->parts)
        <p>{{ $parts->count() }} print parts · {{ $parts->sum(fn ($part) => $part->pages * $part->copies) }} sheets · Attempts: {{ $order->print_attempts }}</p>
        @php($next = $parts->first(fn ($part) => $part->print_status !== 'completed'))
        @foreach ($parts as $part)
            <div data-print-part class="rounded-lg border border-zinc-400 p-3 space-y-2">
                <p class="font-medium">Document {{ $part->position }} · {{ $part->pages }} pages × {{ $part->copies }} copies · {{ $part->colour === 'bw' ? 'Black & white' : 'Colour' }} · {{ $order->dispatch_mode === 'agent' && $part->print_status === 'completed' ? 'Printer reported printed / resolved' : ucfirst($part->print_status) }}</p>
                @if ($order->available() && $part->path !== null)
                    <div data-part-preview class="flex flex-wrap items-center gap-2">
                        @if ($part->pages > 1)<label>Page <input data-preview-page type="number" class="w-20 rounded border p-1" min="1" max="{{ $part->pages }}" value="1"></label>@endif
                        <button type="button" data-preview-url="{{ route('scan-print.document', ['order' => $order, 'part' => $part->id]) }}" data-first-page="1" class="underline">Preview print page</button>
                    </div>
                    @if ($order->payment_status === 'paid' && $order->dispatch_mode === 'manual' && $next?->id === $part->id && in_array($part->print_status, ['queued', 'failed'], true))
                        <form method="POST" action="{{ route('scan-print.action', $order) }}">@csrf<input type="hidden" name="part" value="{{ $part->id }}"><button name="action" value="start" class="rounded bg-blue-700 px-3 py-2 text-white">{{ $part->print_status === 'failed' ? 'Retry this part (no new charge)' : 'Print this part manually' }}</button></form>
                    @endif
                    @if ($order->dispatch_mode === 'agent' && $next?->id === $part->id && $part->print_status === 'failed')
                        <p class="text-sm font-medium">Printer exception. Inspect the printer queue and physical sheets before resolving. Never retry if the previous attempt may still print.</p>
                        <form method="POST" action="{{ route('scan-print.action', $order) }}" class="flex flex-wrap gap-2">@csrf
                            <input type="hidden" name="part" value="{{ $part->id }}">
                            <button name="action" value="resolve-retry" class="rounded border px-3 py-2" onclick="return confirm('I checked the printer and physical output; this part needs a new attempt.')">Authorize retry</button>
                            <button name="action" value="resolve-complete" class="rounded border px-3 py-2" onclick="return confirm('I checked the physical output; this part is complete.')">Resolve as printed</button>
                        </form>
                    @endif
                    @if ($part->print_status === 'printing' && $part->printing_by === auth()->id())
                        <a class="inline-block rounded bg-blue-700 px-3 py-2 text-white" href="{{ route('scan-print.document', ['order' => $order, 'part' => $part->id, 'print' => 1]) }}">Open print file</a>
                        <p class="text-sm">A4 {{ $part->orientation }}, single-sided, {{ $part->copies }} copies, {{ $part->colour === 'bw' ? 'black & white' : 'colour' }}. Check physical output before completing.</p>
                        <form method="POST" action="{{ route('scan-print.action', $order) }}" class="flex gap-2">@csrf<input type="hidden" name="part" value="{{ $part->id }}"><button name="action" value="complete" class="rounded bg-green-700 px-3 py-2 text-white">Completed</button><button name="action" value="fail" class="rounded border px-3 py-2">Failed / retry needed</button></form>
                    @elseif ($part->print_status === 'printing')
                        <p>{{ $order->dispatch_mode === 'agent' ? 'Assigned to the shop print agent.' : 'Printing is assigned to another operator.' }}</p>
                    @endif
                @endif
            </div>
        @endforeach
        @unless ($order->available())<p>Documents expired or deleted.</p>@endunless
    @else
    <p>Pages {{ $order->first_page }}–{{ $order->last_page }} of {{ $order->pages }} · {{ $order->copies }} copies · {{ $order->colour === 'bw' ? 'Black & white' : 'Colour' }} · Attempts: {{ $order->print_attempts }}</p>
    @if ($order->available())
        <div class="flex flex-wrap items-center gap-2">
            @if ($order->last_page > $order->first_page)
                <label>Page <input data-preview-page type="number" class="w-20 rounded border p-1" min="{{ $order->first_page }}" max="{{ $order->last_page }}" value="{{ $order->first_page }}"></label>
            @endif
            <button type="button" data-preview-url="{{ route('scan-print.document', $order) }}" data-first-page="{{ $order->first_page }}" class="underline">Preview print page</button>
        </div>
    @else
        <p>Document expired or deleted.</p>
    @endif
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
    @if ($order->colour !== 'mixed' && $order->available() && $order->payment_status === 'paid' && in_array($order->print_status, ['queued', 'failed'], true))
        <form method="POST" action="{{ route('scan-print.action', $order) }}">@csrf<button name="action" value="start" class="rounded bg-blue-700 px-3 py-2 text-white">{{ $order->print_status === 'failed' ? 'Retry print (no new charge)' : 'Print manually' }}</button></form>
    @endif
    @if ($order->colour !== 'mixed' && $order->print_status === 'printing' && $order->printing_by === auth()->id())
        @if ($order->available())
            <a class="inline-block rounded bg-blue-700 px-3 py-2 text-white" href="{{ route('scan-print.document', ['order' => $order, 'print' => 1]) }}">Open print file</a>
            <p class="text-sm">Open the downloaded file locally and print A4, single-sided, pages {{ $order->first_page }}–{{ $order->last_page }}, {{ $order->copies }} copies, {{ $order->colour === 'bw' ? 'black & white' : 'colour' }}. Check physical output before completing.</p>
        @endif
        <form method="POST" action="{{ route('scan-print.action', $order) }}" class="flex gap-2">@csrf
            <button name="action" value="complete" class="rounded bg-green-700 px-3 py-2 text-white">Completed</button>
            <button name="action" value="fail" class="rounded border px-3 py-2">Failed / retry needed</button>
        </form>
    @elseif ($order->colour !== 'mixed' && $order->print_status === 'printing')
        <p>Printing is assigned to another operator.</p>
    @endif
    @if ($order->payment_status === 'pending' && in_array($order->print_status, ['queued', 'failed'], true))
        <form method="POST" action="{{ route('scan-print.action', $order) }}">@csrf<button name="action" value="cancel" class="text-red-600 underline">Cancel unpaid order</button></form>
    @endif
    <p role="status" aria-live="polite" data-card-message class="text-sm"></p>
</article>
