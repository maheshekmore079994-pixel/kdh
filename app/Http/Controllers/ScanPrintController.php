<?php

namespace App\Http\Controllers;

use App\Models\ScanPrintOrder;
use App\Models\User;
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
            'business' => $this->settings->group('business'),
        ]);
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
            'payment_method' => ['required', Rule::in(['cash', 'upi'])],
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

        if ($data['payment_method'] === 'upi' && ! $this->upiAvailable()) {
            throw ValidationException::withMessages(['payment_method' => 'This print option is not currently available.']);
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

    public function status(string $token): Response
    {
        $order = ScanPrintOrder::query()->where('public_token', $token)->firstOrFail();

        return response()->view('scan-print.status', ['order' => $order, 'upiAvailable' => $this->upiAvailable(), 'upiId' => $this->settings->scanPrintUpiId(), 'business' => $this->settings->group('business')])
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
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
        abort_unless($order->available() && Storage::disk('private')->exists((string) $order->path), 404);

        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $printing = $order->print_status === 'printing' && $order->printing_by === $user->id;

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
                $page = $request->integer('page', $order->first_page);
                abort_unless($page >= $order->first_page && $page <= $order->last_page, 422);
                $process = new Process([
                    (string) config('scan-print.pdftoppm'), '-f', (string) $page, '-l', (string) $page,
                    '-scale-to', '1200', '-png', Storage::disk('private')->path((string) $order->path),
                ]);
                $process->setTimeout(10);

                try {
                    $process->run();
                } catch (Throwable) {
                    abort(422, 'Preview unavailable.');
                }

                abort_unless($process->isSuccessful() && str_starts_with($process->getOutput(), "\x89PNG"), 422, 'Preview unavailable.');

                return response($process->getOutput(), 200, array_replace($headers, ['Content-Type' => 'image/png']));
            }

            return Storage::disk('private')->response((string) $order->path, 'preview', $headers);
        }

        return Storage::disk('private')->download((string) $order->path, 'KDH-print-'.$order->id.'.'.pathinfo((string) $order->path, PATHINFO_EXTENSION), $headers);
    }

    public function action(Request $request, ScanPrintOrder $order, ScanPrintWorkflow $workflow): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['pay', 'start', 'complete', 'fail', 'cancel'])],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);

        if ($data['action'] === 'pay') {
            Gate::authorize('billing');
        }

        $user = $request->user();
        abort_unless($user instanceof User, 403);

        try {
            $workflow->transition($order, $user, (string) $data['action'], isset($data['reference']) ? (string) $data['reference'] : null);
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
