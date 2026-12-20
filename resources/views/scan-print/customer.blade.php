<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Scan & Print · Khadavli Digital Hub</title>
    @vite(['resources/css/app.css'])
</head>
<body class="bg-zinc-100 text-zinc-900 min-h-screen">
<main class="mx-auto max-w-lg p-5 sm:p-8">
    <img src="{{ asset('images/brand/kdh-master-emblem.webp') }}" class="h-16 w-16 object-contain" alt="Khadavli Digital Hub">
    <h1 class="mt-4 text-3xl font-bold">Scan & Print</h1>
    <p class="mt-2 text-zinc-600">Upload your file and collect your print at Khadavli Digital Hub.</p>
    @if ($existingOrder)
        <div class="mt-4 rounded-lg bg-white p-4">
            <a class="font-semibold underline" href="{{ route('scan-print.status', $token) }}">View your current order</a>
            <p class="text-sm">To send another document, start a new order below.</p>
        </div>
    @endif
    @unless($existingOrder)
        <a href="{{ route('scan-print.editor') }}" class="mt-5 block rounded-xl bg-blue-700 px-4 py-4 text-center font-semibold text-white">Multiple files · Edit &amp; preview</a>
        <p class="mt-2 text-sm text-zinc-600">Or use the basic single-file form below.</p>
    @endunless
    @if ($errors->any())
        <ul role="alert" class="mt-4 rounded-lg bg-red-50 p-4 text-red-800">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @endif
    @if ($rates['bw'] === null && $rates['colour'] === null)
        <p role="status" class="mt-6 rounded-lg bg-white p-4">Online printing is currently unavailable. Please contact the shop operator.</p>
    @else
    <form method="POST" enctype="multipart/form-data" action="{{ route('scan-print.store') }}" class="mt-6 grid gap-5 rounded-xl bg-white p-5 shadow-sm">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <label class="grid gap-2 font-medium">Pickup name (optional)
            <input type="text" name="pickup_name" maxlength="40" autocomplete="off" value="{{ old('pickup_name') }}" placeholder="First name or nickname" class="rounded-lg border p-2">
        </label>
        <label class="grid gap-2 font-medium">Document (PDF, JPG or PNG, up to 10 MB)
            <input required type="file" name="document" accept=".pdf,.jpg,.jpeg,.png" class="w-full rounded-lg border p-2">
        </label>
        <label class="grid gap-2 font-medium">Print type
            <select name="colour" required class="rounded-lg border p-3">
                @if ($rates['bw'] !== null)<option value="bw" @selected(old('colour') === 'bw')>Black & white — ₹{{ number_format($rates['bw'] / 100, 2) }}/page</option>@endif
                @if ($rates['colour'] !== null)<option value="colour" @selected(old('colour') === 'colour')>Colour — ₹{{ number_format($rates['colour'] / 100, 2) }}/page</option>@endif
            </select>
        </label>
        <div>
            <p class="font-medium">Page range (optional)</p>
            <p class="text-sm text-zinc-600">Leave both blank for all pages. Images count as one page.</p>
            <div class="mt-2 grid grid-cols-2 gap-3">
                <label>From <input type="number" name="first_page" min="1" max="200" value="{{ old('first_page') }}" class="w-full rounded-lg border p-2" placeholder="1"></label>
                <label>To <input type="number" name="last_page" min="1" max="200" value="{{ old('last_page') }}" class="w-full rounded-lg border p-2" placeholder="Last page"></label>
            </div>
        </div>
        <label class="grid gap-2 font-medium">Copies
            <input type="number" name="copies" min="1" max="20" required value="{{ old('copies', 1) }}" class="rounded-lg border p-2">
        </label>
        <label class="grid gap-2 font-medium">Payment
            <select name="payment_method" class="rounded-lg border p-3">
                <option value="cash">Cash at shop</option>
                @if (preg_match('/^[a-zA-Z0-9._-]+@[a-zA-Z0-9.-]+$/D', (string) config('scan-print.upi_id')))
                    <option value="upi" @selected(old('payment_method') === 'upi')>UPI (PhonePe or other UPI app)</option>
                @endif
            </select>
        </label>
        <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="consent" value="1" required class="mt-1"> I agree that KDH may access this file to print it. The uploaded file, optional pickup name and temporary browser reference expire after 24 hours. We use your session to group orders from this browser; no account is required. Avoid uploading documents you do not have permission to print.</label>
        <button class="rounded-lg bg-blue-700 px-4 py-3 font-semibold text-white">Submit & calculate total</button>
        <p class="text-xs text-zinc-600">A4, single-sided printing. Final total is calculated by KDH after validating the file. Payment is verified by an operator.</p>
    </form>
    @endif
    <form action="{{ route('scan-print.new') }}" method="POST" class="mt-4">@csrf<button class="text-sm underline">Start a new order instead</button></form>
</main>
</body>
</html>
