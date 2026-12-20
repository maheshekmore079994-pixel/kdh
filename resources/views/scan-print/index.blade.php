<x-layouts::app :title="__('Scan & Print')">
    <div class="mx-auto max-w-6xl space-y-4 p-4" data-scan-print-orders>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-bold">Scan & Print orders</h1>
            <div class="flex flex-wrap gap-3">
                <a href="{{ route('scan-print.qr') }}" class="rounded border px-3 py-2">Shop QR &amp; rates</a>
                <a href="{{ request()->fullUrl() }}" class="rounded border px-3 py-2">Refresh orders</a>
            </div>
        </div>
        <p class="text-sm text-zinc-500">Manual printing is currently enabled. Confirm only payments actually received.</p>
        <p role="status" data-order-message>{{ session('scan-print-message') }}</p>
        @if ($errors->any())<ul role="alert" class="rounded-lg bg-red-50 p-3 text-red-800">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
        @forelse ($orders as $order)
            @include('scan-print.order', ['order' => $order])
        @empty
            <p>No incoming print orders.</p>
        @endforelse
        {{ $orders->links() }}
        <dialog data-order-preview class="m-auto max-h-[90dvh] w-[min(94vw,48rem)] overflow-auto rounded-xl border border-zinc-400 bg-white p-4 text-zinc-900 backdrop:bg-black/60" aria-labelledby="scan-print-preview-title">
            <div class="flex items-center justify-between gap-3">
                <h2 id="scan-print-preview-title" class="font-semibold" data-preview-title>Print preview</h2>
                <form method="dialog"><button class="rounded border px-3 py-2" autofocus>Close</button></form>
            </div>
            <p data-preview-message role="status" class="mt-2 text-sm"></p>
            <img data-preview-image hidden alt="Selected document page" class="mx-auto mt-3 max-h-[72dvh] max-w-full object-contain">
        </dialog>
    </div>
    <script src="{{ asset('js/scan-print-operator.js') }}" defer></script>
</x-layouts::app>
