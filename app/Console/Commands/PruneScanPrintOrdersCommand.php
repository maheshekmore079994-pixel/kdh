<?php

namespace App\Console\Commands;

use App\Models\ScanPrintOrder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class PruneScanPrintOrdersCommand extends Command
{
    protected $signature = 'scan-print:prune';

    protected $description = 'Remove expired Scan & Print documents from private storage';

    public function handle(): int
    {
        $failed = false;
        ScanPrintOrder::query()->whereNull('purged_at')->where('expires_at', '<=', now())
            ->chunkById(100, function ($orders) use (&$failed): void {
                foreach ($orders as $order) {
                    try {
                        DB::transaction(function () use ($order): void {
                            $locked = ScanPrintOrder::query()->lockForUpdate()->findOrFail($order->id);

                            if ($locked->purged_at !== null || $locked->expires_at->isFuture()) {
                                return;
                            }

                            if ($locked->path !== null && ! Storage::disk('private')->delete($locked->path)) {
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

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
