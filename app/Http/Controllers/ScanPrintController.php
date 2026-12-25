<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Models\ScanPrintDraft;
use App\Models\ScanPrintOrder;
use App\Models\User;
use App\Services\Payments\RazorpayGateway;
use App\Services\ScanPrintBatch;
use App\Services\ScanPrintDocument;
use App\Services\ScanPrintPricing;
use App\Services\ScanPrintWorkflow;
use App\Services\SettingsService;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Process\Process;
use Throwable;

class ScanPrintController extends Controller
{
    public function __construct(private readonly SettingsService $settings) {}

    public function customer(Request $request, ScanPrintPricing $pricing): View
    {
        abort_unless($this->settings->scanPrintEnabled(), 404);
        $token = (string) $request->session()->get('scan_print_token', '');

        if ($token === '') {
            $token = (string) Str::uuid();
            $request->session()->put('scan_print_token', $token);
        }

        return view('scan-print.customer', [
            'token' => $token,
            'rates' => $pricing->rates(),
            'existingOrder' => ScanPrintOrder::query()->where('public_token', $token)->exists(),
            'upiAvailable' => $this->upiAvailable(),
            'paymentOptions' => $this->settings->scanPrintPaymentOptions(),
            'testMode' => $this->settings->scanPrintGateway()['mode'] === 'test',
            'business' => $this->settings->group('business'),
        ]);
    }

    public function editor(Request $request, ScanPrintPricing $pricing): View
    {
        abort_unless($this->settings->scanPrintEnabled(), 404);
        $token = (string) $request->session()->get('scan_print_token', '');

        if ($token === '') {
            $token = (string) Str::uuid();
            $request->session()->put('scan_print_token', $token);
        }

        return view('scan-print.editor', [
            'token' => $token,
            'rates' => $pricing->rates(),
            'existingOrder' => ScanPrintOrder::query()->where('public_token', $token)->exists(),
            'upiAvailable' => $this->upiAvailable(),
            'paymentOptions' => $this->settings->scanPrintPaymentOptions(),
            'testMode' => $this->settings->scanPrintGateway()['mode'] === 'test',
            'business' => $this->settings->group('business'),
        ]);
    }

    public function prepare(Request $request, ScanPrintDocument $documents, ScanPrintPricing $pricing): JsonResponse
    {
        abort_unless($this->settings->scanPrintEnabled(), 404);
        $data = $request->validate([
            'token' => ['required', 'uuid'],
            'document' => ['required', 'file', 'mimetypes:application/pdf', 'max:10240'],
            'colour' => ['required', Rule::in(['bw', 'colour'])],
            'copies' => ['required', 'integer', 'min:1', 'max:20'],
            'consent' => ['accepted'],
        ]);
        $token = (string) $data['token'];
        abort_unless(hash_equals((string) $request->session()->get('scan_print_token', ''), $token), 419);
        abort_if(ScanPrintOrder::query()->where('public_token', $token)->exists(), 409, 'Start another order first.');

        $file = $request->file('document');
        abort_unless($file instanceof UploadedFile, 422);
        $pages = $documents->a4PageCount($file);
        $copies = (int) $data['copies'];
        $rate = $pricing->rates()[$data['colour'] === 'bw' ? 'bw' : 'colour'];

        if ($rate === null || $pages * $copies > 500) {
            throw ValidationException::withMessages(['document' => 'Choose an available print type and no more than 500 printed pages.']);
        }

        $digest = hash_file('sha256', $file->getPathname());
        abort_if($digest === false, 422);
        $id = (string) Str::uuid();
        $path = 'scan-print/drafts/'.$id.'.pdf';
        abort_unless(Storage::disk('private')->putFileAs('scan-print/drafts', $file, $id.'.pdf') === $path, 503);

        try {
            ScanPrintDraft::query()->create([
                'id' => $id,
                'order_token' => $token,
                'path' => $path,
                'sha256' => $digest,
                'pages' => $pages,
                'copies' => $copies,
                'colour' => $data['colour'],
                'unit_paise' => $rate,
                'expires_at' => now()->addMinutes(15),
            ]);
        } catch (Throwable $exception) {
            Storage::disk('private')->delete($path);

            throw $exception;
        }

        return response()->json([
            'id' => $id,
            'pages' => $pages,
            'copies' => $copies,
            'amount_paise' => $pages * $copies * $rate,
            'preview_url' => route('scan-print.draft-preview', $id),
        ])->header('Cache-Control', 'no-store');
    }

    public function prepareBatch(Request $request, ScanPrintBatch $batch): JsonResponse
    {
        abort_unless($this->settings->scanPrintEnabled(), 404);
        $data = $request->validate([
            'token' => ['required', 'uuid'],
            'consent' => ['accepted'],
            'parts' => ['required', 'array', 'list', 'min:1', 'max:10'],
            'parts.*' => ['required', 'array:document,colour,copies'],
            'parts.*.document' => ['required', 'file', 'mimetypes:application/pdf', 'max:10240'],
            'parts.*.colour' => ['required', Rule::in(['bw', 'colour'])],
            'parts.*.copies' => ['required', 'integer', 'min:1', 'max:20'],
        ]);
        $token = (string) $data['token'];
        abort_unless(hash_equals((string) $request->session()->get('scan_print_token', ''), $token), 419);
        abort_if(ScanPrintOrder::query()->where('public_token', $token)->exists(), 409, 'Start another order first.');
        $draft = $batch->prepare($token, $data['parts']);

        return response()->json(array_merge($batch->quote($draft), [
            'id' => $draft->id,
            'preview_url' => route('scan-print.draft-preview', $draft),
        ]))->header('Cache-Control', 'no-store');
    }

    public function draftPreview(Request $request, ScanPrintDraft $draft): Response
    {
        abort_unless($this->settings->scanPrintEnabled(), 404);
        abort_unless(hash_equals($draft->order_token, (string) $request->session()->get('scan_print_token', ''))
            && $draft->expires_at->isFuture() && Storage::disk('private')->exists($draft->path), 404);
        $page = $request->integer('page', 1);
        abort_unless($page >= 1 && $page <= $draft->pages, 422);

        $path = $draft->path;
        $colour = $draft->colour;
        if ($colour === 'mixed') {
            $found = false;
            foreach ($draft->parts()->get() as $part) {
                if ($page <= $part->pages) {
                    $path = $part->path;
                    $colour = $part->colour;
                    $found = true;
                    break;
                }
                $page -= $part->pages;
            }
            abort_unless($found && $path !== null && Storage::disk('private')->exists($path), 404);
        }

        $args = [(string) config('scan-print.pdftoppm'), '-f', (string) $page, '-l', (string) $page, '-scale-to', '1200', '-png'];
        if ($colour === 'bw') {
            $args[] = '-gray';
        }
        $args[] = Storage::disk('private')->path($path);
        $process = new Process($args);
        $process->setTimeout(10);

        try {
            $process->run();
        } catch (Throwable) {
            abort(422, 'Preview unavailable.');
        }

        abort_unless($process->isSuccessful() && str_starts_with($process->getOutput(), "\x89PNG"), 422, 'Preview unavailable.');

        return response($process->getOutput(), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function confirmDraft(Request $request, ScanPrintPricing $pricing, ScanPrintBatch $batch): JsonResponse
    {
        abort_unless($this->settings->scanPrintEnabled(), 404);
        $data = $request->validate([
            'token' => ['required', 'uuid'],
            'draft_id' => ['required', 'uuid'],
            'pickup_name' => ['nullable', 'string', 'max:40'],
            'payment_method' => ['required', Rule::in($this->settings->scanPrintPaymentOptions())],
            'approved' => ['accepted'],
        ]);
        $token = (string) $data['token'];
        abort_unless(hash_equals((string) $request->session()->get('scan_print_token', ''), $token), 419);

        try {
            DB::transaction(function () use ($data, $token, $request, $pricing, $batch): void {
                if (ScanPrintOrder::query()->where('public_token', $token)->exists()) {
                    return;
                }

                $draft = ScanPrintDraft::query()->lockForUpdate()->find((string) $data['draft_id']);

                if ($draft === null && ScanPrintOrder::query()->where('public_token', $token)->lockForUpdate()->first() !== null) {
                    return;
                }

                abort_unless($draft !== null && hash_equals($draft->order_token, $token) && $draft->expires_at->isFuture(), 404);
                abort_unless(Storage::disk('private')->exists($draft->path), 404);
                if ($draft->colour === 'mixed') {
                    $batch->confirm($draft, [
                        'public_token' => $token,
                        'guest_reference' => $this->guestReference($request),
                        'pickup_name' => $data['pickup_name'] ?? null,
                        'payment_method' => $data['payment_method'],
                    ]);

                    return;
                }
                $hash = hash_file('sha256', Storage::disk('private')->path($draft->path));
                abort_unless(is_string($hash) && hash_equals($draft->sha256, $hash), 409, 'Prepare the document again.');
                $rate = $pricing->rates()[$draft->colour === 'bw' ? 'bw' : 'colour'];
                abort_unless($rate === $draft->unit_paise, 409, 'The price changed. Prepare the preview again.');

                ScanPrintOrder::query()->create([
                    'public_token' => $token,
                    'guest_reference' => $this->guestReference($request),
                    'pickup_name' => $data['pickup_name'] ?? null,
                    'path' => $draft->path,
                    'mime' => 'application/pdf',
                    'pages' => $draft->pages,
                    'first_page' => 1,
                    'last_page' => $draft->pages,
                    'copies' => $draft->copies,
                    'colour' => $draft->colour,
                    'unit_paise' => $draft->unit_paise,
                    'amount_paise' => $draft->pages * $draft->copies * $draft->unit_paise,
                    'payment_method' => $data['payment_method'],
                    'expires_at' => $draft->created_at->addHours(24),
                ]);
                $draft->delete();
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (! ScanPrintOrder::query()->where('public_token', $token)->exists()) {
                throw $exception;
            }
        }

        return response()->json(['status_url' => route('scan-print.status', $token)])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, ScanPrintDocument $documents, ScanPrintPricing $pricing): RedirectResponse
    {
        abort_unless($this->settings->scanPrintEnabled(), 404);
        $data = $request->validate([
            'token' => ['required', 'uuid'],
            'pickup_name' => ['nullable', 'string', 'max:40'],
            'document' => ['required', 'file', 'mimetypes:application/pdf,image/jpeg,image/png', 'max:10240'],
            'colour' => ['required', Rule::in(['bw', 'colour'])],
            'first_page' => ['nullable', 'integer', 'min:1', 'max:200'],
            'last_page' => ['nullable', 'integer', 'min:1', 'max:200'],
            'copies' => ['required', 'integer', 'min:1', 'max:20'],
            'payment_method' => ['required', Rule::in($this->settings->scanPrintPaymentOptions())],
            'consent' => ['accepted'],
        ]);
        $token = (string) $data['token'];
        abort_unless(hash_equals((string) $request->session()->get('scan_print_token', ''), $token), 419);

        $existing = ScanPrintOrder::query()->where('public_token', $token)->first();

        if ($existing) {
            return redirect()->route('scan-print.status', $token);
        }

        $file = $request->file('document');
        abort_unless($file instanceof UploadedFile, 422);
        $mime = (string) $file->getMimeType();
        $pages = $documents->pageCount($file, $mime);
        $first = (int) ($data['first_page'] ?? 1);
        $last = (int) ($data['last_page'] ?? $pages);
        $copies = (int) $data['copies'];
        $rate = $pricing->rates()[$data['colour'] === 'bw' ? 'bw' : 'colour'];

        if ($first > $last || $last > $pages || ($last - $first + 1) * $copies > 500) {
            throw ValidationException::withMessages(['last_page' => 'Choose a valid page range and no more than 500 printed pages.']);
        }

        if ($rate === null) {
            throw ValidationException::withMessages(['colour' => 'This print type is not currently available. Please ask the operator.']);
        }

        $path = 'scan-print/'.Str::uuid().'.'.match ($mime) {
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            default => abort(422),
        };

        abort_unless(Storage::disk('private')->putFileAs('scan-print', $file, basename($path)) === $path, 503, 'Upload storage unavailable.');

        try {
            ScanPrintOrder::query()->create([
                'public_token' => $token,
                'guest_reference' => $this->guestReference($request),
                'pickup_name' => $data['pickup_name'] ?? null,
                'path' => $path,
                'mime' => $mime,
                'pages' => $pages,
                'first_page' => $first,
                'last_page' => $last,
                'copies' => $copies,
                'colour' => $data['colour'],
                'unit_paise' => $rate,
                'amount_paise' => ($last - $first + 1) * $copies * $rate,
                'payment_method' => $data['payment_method'],
                'expires_at' => now()->addHours(24),
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            Storage::disk('private')->delete($path);

            if (! ScanPrintOrder::query()->where('public_token', $token)->exists()) {
                throw $exception;
            }
        } catch (Throwable $exception) {
            Storage::disk('private')->delete($path);

            throw $exception;
        }

        return redirect()->route('scan-print.status', $token);
    }

    public function status(string $token, ScanPrintWorkflow $workflow, RazorpayGateway $gateway): Response
    {
        $order = ScanPrintOrder::query()->where('public_token', $token)->firstOrFail();
        $business = $this->settings->group('business');
        $checkout = null;
        $checkoutError = null;

        if ($order->payment_method === 'online' && $order->payment_status === 'pending' && $order->available() && $order->print_status !== 'cancelled') {
            try {
                $checkout = [
                    'key' => $gateway->keyId(),
                    'order_id' => $workflow->ensureGatewayOrder($order),
                    'amount' => $order->amount_paise,
                    'name' => ($business['name'] ?? '') ?: config('app.name'),
                    'description' => 'Print order #'.$order->id,
                    'prefill_name' => (string) ($order->pickup_name ?? ''),
                    'test_mode' => $gateway->mode() === 'test',
                    'verify_url' => route('scan-print.payment.verify'),
                    'token' => $order->public_token,
                ];
            } catch (DomainException $e) {
                $checkoutError = $e->getMessage();
            }
        }

        return response()->view('scan-print.status', [
            'order' => $order,
            'upiAvailable' => $this->upiAvailable(),
            'upiId' => $this->settings->scanPrintUpiId(),
            'business' => $business,
            'checkout' => $checkout,
            'checkoutError' => $checkoutError,
        ])->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    /**
     * Razorpay Checkout success handler: verify the signature server-side and record the payment. The token is
     * the customer's private order secret, so only the paying browser can call this for its own order.
     */
    public function verifyPayment(Request $request, ScanPrintWorkflow $workflow, RazorpayGateway $gateway): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'uuid'],
            'razorpay_payment_id' => ['required', 'string', 'max:64', 'regex:/^pay_[A-Za-z0-9]+$/'],
            'razorpay_order_id' => ['required', 'string', 'max:64', 'regex:/^order_[A-Za-z0-9]+$/'],
            'razorpay_signature' => ['required', 'string', 'max:128'],
        ]);

        $order = ScanPrintOrder::query()->where('public_token', (string) $data['token'])->firstOrFail();

        if (! $gateway->verifyCheckoutSignature((string) $data['razorpay_order_id'], (string) $data['razorpay_payment_id'], (string) $data['razorpay_signature'])) {
            throw ValidationException::withMessages(['razorpay_signature' => 'Payment could not be verified. If money was deducted it will show here within a few minutes.']);
        }

        $result = $workflow->confirmOnlinePayment($order, (string) $data['razorpay_payment_id'], (string) $data['razorpay_order_id'], $order->amount_paise, 'checkout');

        return response()->json(['status' => $result, 'status_url' => route('scan-print.status', $order->public_token)])->header('Cache-Control', 'no-store');
    }

    /** "I paid but it still says pending": ask Razorpay directly. */
    public function checkPayment(string $token, ScanPrintWorkflow $workflow): RedirectResponse
    {
        $order = ScanPrintOrder::query()->where('public_token', $token)->firstOrFail();

        try {
            $paid = $workflow->reconcileOnline($order);
        } catch (DomainException $e) {
            return redirect()->route('scan-print.status', $token)->with('scan-print-notice', $e->getMessage());
        }

        return redirect()->route('scan-print.status', $token)->with('scan-print-notice', $paid ? __('Payment received, thank you.') : __('No payment found yet. If money was deducted, it usually shows within a few minutes; otherwise pay again below.'));
    }

    public function newOrder(Request $request): RedirectResponse
    {
        $request->session()->forget('scan_print_token');

        return redirect()->route('scan-print.customer');
    }

    public function qr(ScanPrintPricing $pricing): View
    {
        $qr = (new Writer(new ImageRenderer(new RendererStyle(240), new SvgImageBackEnd)))->writeString(route('scan-print.customer'));

        return view('scan-print.qr', [
            'qr' => $qr,
            'rates' => $pricing->rates(),
            'enabled' => $this->settings->scanPrintEnabled(),
            'business' => $this->settings->group('business'),
        ]);
    }

    public function document(ScanPrintOrder $order, Request $request): Response
    {
        abort_unless($order->available(), 404);

        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $printing = $order->print_status === 'printing' && $order->printing_by === $user->id;

        $path = $order->path;
        $first = $order->first_page;
        $last = $order->last_page;
        $colour = $order->colour;
        $partLabel = '';
        if ($order->colour === 'mixed') {
            $part = $order->parts()->whereKey($request->integer('part'))->firstOrFail();
            $path = $part->path;
            $first = 1;
            $last = $part->pages;
            $colour = $part->colour;
            $printing = $part->print_status === 'printing' && $part->printing_by === $user->id;
            $partLabel = '-'.$part->position;
        }
        abort_unless($path !== null && Storage::disk('private')->exists($path), 404);

        // Preview is a separate read-only action. Printing requires the paid claim.
        if ($request->boolean('print')) {
            abort_unless($printing && $order->payment_status === 'paid', 403);
        }

        $headers = [
            'Content-Type' => (string) $order->mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
            'Referrer-Policy' => 'no-referrer',
        ];

        if (! $request->boolean('print')) {
            if ($order->mime === 'application/pdf') {
                $page = $request->integer('page', $first);
                abort_unless($page >= $first && $page <= $last, 422);
                $args = [
                    (string) config('scan-print.pdftoppm'), '-f', (string) $page, '-l', (string) $page,
                    '-scale-to', '1200', '-png',
                ];
                if ($colour === 'bw') {
                    $args[] = '-gray';
                }
                $args[] = Storage::disk('private')->path($path);
                $process = new Process($args);
                $process->setTimeout(10);

                try {
                    $process->run();
                } catch (Throwable) {
                    abort(422, 'Preview unavailable.');
                }

                abort_unless($process->isSuccessful() && str_starts_with($process->getOutput(), "\x89PNG"), 422, 'Preview unavailable.');

                return response($process->getOutput(), 200, array_replace($headers, ['Content-Type' => 'image/png']));
            }

            return Storage::disk('private')->response($path, 'preview', $headers);
        }

        return Storage::disk('private')->download($path, 'KDH-print-'.$order->id.$partLabel.'.'.pathinfo($path, PATHINFO_EXTENSION), $headers);
    }

    public function action(Request $request, ScanPrintOrder $order, ScanPrintWorkflow $workflow): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['pay', 'start', 'complete', 'fail', 'cancel'])],
            'reference' => ['nullable', 'string', 'max:100'],
            'part' => ['nullable', 'integer', 'min:1'],
        ]);

        if ($data['action'] === 'pay') {
            Gate::authorize('billing');
        }

        $user = $request->user();
        abort_unless($user instanceof User, 403);

        try {
            $workflow->transition($order, $user, (string) $data['action'], isset($data['reference']) ? (string) $data['reference'] : null, isset($data['part']) ? (int) $data['part'] : null);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['reference' => 'That transaction reference is already recorded.']);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'html' => view('scan-print.order', ['order' => $order->fresh()])->render(),
                'message' => 'Order updated.',
            ])->header('Cache-Control', 'no-store');
        }

        return redirect()->route('scan-print.index')->with('scan-print-message', 'Order updated.');
    }

    private function guestReference(Request $request): string
    {
        $reference = $request->session()->get('scan_print_guest_reference');
        $expires = (int) $request->session()->get('scan_print_guest_expires', 0);

        if (! is_string($reference) || $expires <= now()->timestamp) {
            $reference = strtoupper(bin2hex(random_bytes(6)));
            $request->session()->put([
                'scan_print_guest_reference' => $reference,
                'scan_print_guest_expires' => now()->addHours(24)->timestamp,
            ]);
        }

        return $reference;
    }

    private function upiAvailable(): bool
    {
        return $this->settings->scanPrintUpiAvailable();
    }
}
