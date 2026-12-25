<?php

namespace App\Console\Commands;

use App\Models\ScanPrintDraft;
use App\Models\ScanPrintOrder;
use App\Models\ScanPrintPart;
use App\Services\PrintAgent\PrintAgentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class PruneScanPrintOrdersCommand extends Command
{
    protected $signature = 'scan-print:prune';

    protected $description = 'Remove expired Scan & Print documents from private storage and release stale print-agent claims';

    public function handle(PrintAgentService $agent): int
    {
        $failed = false;
        // Claims that never reached begin cannot have printed anything: hand the document back to the queue.
        try {
            $agent->releaseStale();
        } catch (Throwable) {
            $failed = true;
            $this->error('Could not release stale print-agent claims.');
        }
        ScanPrintOrder::query()->whereNull('purged_at')->where('expires_at', '<=', now())
            ->chunkById(100, function ($orders) use (&$failed): void {
                foreach ($orders as $order) {
                    try {
                        DB::transaction(function () use ($order): void {
                            $locked = ScanPrintOrder::query()->lockForUpdate()->findOrFail($order->id);

                            if ($locked->purged_at !== null || $locked->expires_at->isFuture()) {
                                return;
                            }

                            foreach ($locked->parts()->get() as $part) {
                                if ($part->path !== null && Storage::disk('private')->exists($part->path) && ! Storage::disk('private')->delete($part->path)) {
                                    throw new \RuntimeException('Could not remove expired print part.');
                                }
                            }
                            $locked->parts()->update(['path' => null, 'sha256' => null]);

                            if ($locked->path !== null && Storage::disk('private')->exists($locked->path) && ! Storage::disk('private')->delete($locked->path)) {
                                throw new \RuntimeException('Could not remove expired print document.');
                            }

                            $locked->update(['path' => null, 'mime' => null, 'guest_reference' => null, 'pickup_name' => null, 'purged_at' => now()]);
                        });
                    } catch (Throwable) {
                        $failed = true;
                        $this->error('Could not purge print order '.$order->id);
                    }
                }
            });

        ScanPrintDraft::query()->where('expires_at', '<=', now())->chunkById(100, function ($drafts) use (&$failed): void {
            foreach ($drafts as $draft) {
                try {
                    DB::transaction(function () use ($draft): void {
                        $locked = ScanPrintDraft::query()->lockForUpdate()->find($draft->id);

                        if ($locked === null || $locked->expires_at->isFuture()) {
                            return;
                        }

                        foreach ($locked->parts()->get() as $part) {
                            if ($part->path !== null && Storage::disk('private')->exists($part->path) && ! Storage::disk('private')->delete($part->path)) {
                                throw new \RuntimeException('Could not remove expired draft part.');
                            }
                        }

                        if (Storage::disk('private')->exists($locked->path) && ! Storage::disk('private')->delete($locked->path)) {
                            throw new \RuntimeException('Could not remove draft.');
                        }

                        $locked->delete();
                    });
                } catch (Throwable) {
                    $failed = true;
                    $this->error('Could not purge expired print draft.');
                }
            }
        });

        // Recover files left by an interrupted prepare request, without touching live orders.
        try {
            $disk = Storage::disk('private');
            foreach ($disk->files('scan-print/drafts') as $path) {
                if ($disk->lastModified($path) <= now()->subHours(24)->timestamp
                    && ! ScanPrintDraft::query()->where('path', $path)->exists()
                    && ! ScanPrintOrder::query()->where('path', $path)->exists()
                    && ! ScanPrintPart::query()->where('path', $path)->exists()
                    && ! $disk->delete($path)) {
                    $failed = true;
                }
            }
        } catch (Throwable) {
            $failed = true;
            $this->error('Could not sweep orphan print drafts.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
