<?php

namespace App\Services;

use App\Models\ScanPrintDraft;
use App\Models\ScanPrintOrder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ScanPrintBatch
{
    public function __construct(private ScanPrintDocument $documents, private ScanPrintPricing $pricing) {}

    /** @param array<int, array<string, mixed>> $items */
    public function prepare(string $token, array $items): ScanPrintDraft
    {
        $temporary = [];
        try {
            return $this->prepareParts($token, $items, $temporary);
        } finally {
            foreach ($temporary as $path) {
                if (is_file($path)) {
                    @unlink($path);
                }
            }
        }
    }

    /** @param array<int, array<string,mixed>> $items
     * @param array<int,string> $temporary
     */
    private function prepareParts(string $token, array $items, array &$temporary): ScanPrintDraft
    {
        $rates = $this->pricing->rates();
        $parts = [];
        $pages = $impressions = $bytes = 0;

        foreach (array_values($items) as $index => $item) {
            $file = $item['document'];
            abort_unless($file instanceof UploadedFile, 422);
            $regenerated = false;
            if (config('print-agent.prepare_artifacts')) {
                abort_unless(Storage::disk('private')->makeDirectory('scan-print/agent-tmp'), 503);
                $output = tempnam(Storage::disk('private')->path('scan-print/agent-tmp'), 'kdh-print-');
                abort_if($output === false, 503);
                $temporary[] = $output;
                abort_unless(dirname($output) === Storage::disk('private')->path('scan-print/agent-tmp'), 503);
                $file = app(PrintAgentArtifacts::class)->regenerate($file, $output);
                $regenerated = true;
            }
            $colour = (string) $item['colour'];
            $copies = (int) $item['copies'];
            $rate = $rates[$colour === 'bw' ? 'bw' : 'colour'];
            $inspection = $this->documents->inspectA4($file, true);
            $count = $inspection['pages'];
            $pages += $count;
            $impressions += $count * $copies;
            $bytes += (int) $file->getSize();

            if ($rate === null || $pages > 200 || $impressions > 500 || $bytes > 10 * 1024 * 1024) {
                throw ValidationException::withMessages(['parts' => 'Use available print types, at most 200 pages, 500 printed sheets and 10 MB prepared PDF data.']);
            }

            $digest = hash_file('sha256', $file->getPathname());
            abort_if($digest === false, 422);
            $parts[] = [
                'file' => $file,
                'position' => $index + 1,
                'artifact_id' => (string) Str::uuid(),
                'agent_ready' => $regenerated,
                'byte_length' => (int) $file->getSize(),
                'orientation' => $inspection['orientation'],
                'pages' => $count,
                'copies' => $copies,
                'colour' => $colour,
                'unit_paise' => $rate,
                'sha256' => $digest,
            ];
        }

        $paths = [];
        try {
            foreach ($parts as &$part) {
                $id = (string) Str::uuid();
                $path = 'scan-print/drafts/'.$id.'.pdf';
                $paths[] = $path;
                abort_unless(Storage::disk('private')->putFileAs('scan-print/drafts', $part['file'], $id.'.pdf') === $path, 503);
                unset($part['file']);
                $part['path'] = $path;
            }
            unset($part);

            return DB::transaction(function () use ($token, $parts, $pages): ScanPrintDraft {
                $draft = ScanPrintDraft::query()->create([
                    'id' => (string) Str::uuid(),
                    'order_token' => $token,
                    'path' => $parts[0]['path'],
                    'sha256' => $parts[0]['sha256'],
                    'pages' => $pages,
                    'copies' => 1,
                    'colour' => 'mixed',
                    'unit_paise' => 0,
                    'expires_at' => now()->addMinutes(15),
                ]);
                $draft->parts()->createMany($parts);

                return $draft;
            });
        } catch (Throwable $exception) {
            Storage::disk('private')->delete($paths);

            throw $exception;
        }
    }

    /** @return array{pages:int,impressions:int,amount_paise:int,parts:array<int,array{pages:int,copies:int,colour:string,amount_paise:int}>} */
    public function quote(ScanPrintDraft $draft): array
    {
        $parts = [];
        $impressions = $amount = 0;
        foreach ($draft->parts()->get() as $part) {
            $quantity = $part->pages * $part->copies;
            $price = $quantity * $part->unit_paise;
            $parts[] = ['pages' => $part->pages, 'copies' => $part->copies, 'colour' => $part->colour, 'amount_paise' => $price];
            $impressions += $quantity;
            $amount += $price;
        }

        return ['pages' => $draft->pages, 'impressions' => $impressions, 'amount_paise' => $amount, 'parts' => $parts];
    }

    /** @param array<string,mixed> $attributes */
    public function confirm(ScanPrintDraft $draft, array $attributes): void
    {
        $parts = $draft->parts()->lockForUpdate()->get();
        abort_if($parts->isEmpty(), 409);
        $rates = $this->pricing->rates();
        $amount = 0;

        foreach ($parts as $part) {
            abort_unless($part->path !== null && Storage::disk('private')->exists($part->path), 404);
            $hash = hash_file('sha256', Storage::disk('private')->path($part->path));
            abort_unless(Storage::disk('private')->size($part->path) === $part->byte_length && is_string($hash) && hash_equals((string) $part->sha256, $hash), 409, 'Prepare the documents again.');
            abort_unless($rates[$part->colour === 'bw' ? 'bw' : 'colour'] === $part->unit_paise, 409, 'The price changed. Prepare the preview again.');
            $amount += $part->pages * $part->copies * $part->unit_paise;
        }

        $order = ScanPrintOrder::query()->create(array_merge($attributes, [
            'path' => $draft->path,
            'mime' => 'application/pdf',
            'pages' => $draft->pages,
            'first_page' => 1,
            'last_page' => $draft->pages,
            'copies' => 1,
            'colour' => 'mixed',
            'unit_paise' => 0,
            'amount_paise' => $amount,
            'expires_at' => $draft->created_at->addHours(24),
        ]));
        $draft->parts()->update(['scan_print_order_id' => $order->id, 'scan_print_draft_id' => null]);
        $draft->delete();
    }
}
