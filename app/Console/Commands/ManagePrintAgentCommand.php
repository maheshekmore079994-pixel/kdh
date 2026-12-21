<?php

namespace App\Console\Commands;

use App\Models\ScanPrintOrder;
use App\Services\PrintAgentProtocol;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ManagePrintAgentCommand extends Command
{
    protected $signature = 'print-agent:manage {action : pair, enable, pause, revoke, status, recover, manual} {id? : Device, attempt or order ID} {--confirmed : Confirmed physical printer and queue inspection}';

    protected $description = 'Administer the single shop print agent; never silently retry a print attempt';

    public function handle(PrintAgentProtocol $protocol): int
    {
        $action = (string) $this->argument('action');
        $id = (string) $this->argument('id');

        if ($action === 'pair') {
            if (! config('print-agent.api_enabled')) {
                $this->error('API disabled.');

                return self::FAILURE;
            }
            if (DB::table('print_agent_devices')->where('shop_slot', 1)->exists()) {
                $this->error('Pause or revoke the existing device before replacing it.');

                return self::FAILURE;
            }
            $code = bin2hex(random_bytes(24));
            $deviceId = (string) Str::uuid();
            DB::table('print_agent_devices')->insert([
                'id' => $deviceId, 'shop_slot' => 1, 'pairing_hash' => hash('sha256', $code),
                'pairing_expires_at' => now()->addMinutes(10), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->line('Device: '.$deviceId);
            $this->line('One-time pairing code (expires in 10 minutes; keep private): '.$code);

            return self::SUCCESS;
        }

        if ($action === 'status') {
            $rows = DB::table('print_agent_devices')->select('id', 'automatic_enabled', 'local_state', 'heartbeat_at', 'revoked_at')->get();
            foreach ($rows as $row) {
                $this->line(json_encode($row, JSON_THROW_ON_ERROR));
            }

            return self::SUCCESS;
        }

        if ($action === 'manual') {
            if (! $this->option('confirmed')) {
                $this->error('Inspect the printer and queue, then use --confirmed.');

                return self::FAILURE;
            }

            return DB::transaction(function () use ($id): int {
                $order = ScanPrintOrder::query()->lockForUpdate()->find((int) $id);
                if ($order === null || $order->dispatch_mode !== 'agent' || $order->print_status !== 'queued' || $order->parts()->whereNotIn('print_status', ['queued', 'completed'])->exists()) {
                    $this->error('Resolve active/uncertain attempts first.');

                    return self::FAILURE;
                }
                $order->update(['dispatch_mode' => 'manual']);
                $this->info('Order switched to manual; completed parts remain completed.');

                return self::SUCCESS;
            });
        }

        if ($action === 'recover') {
            if (! $this->option('confirmed')) {
                $this->error('Verify the agent has stopped and inspect physical output and spooler before using --confirmed.');

                return self::FAILURE;
            }

            return DB::transaction(function () use ($id, $protocol): int {
                $attempt = DB::table('print_agent_attempts')->where('id', $id)->first();
                if ($attempt === null) {
                    return self::FAILURE;
                }
                $device = DB::table('print_agent_devices')->where('id', $attempt->device_id)->lockForUpdate()->first();
                $attempt = DB::table('print_agent_attempts')->where('id', $id)->first();
                if ($device === null || $attempt === null || $device->automatic_enabled || ! in_array($attempt->state, PrintAgentProtocol::ACTIVE, true)
                    || ($attempt->start_before !== null && Carbon::parse($attempt->start_before)->isFuture())) {
                    $this->error('Pause/revoke the device and wait for the authorization deadline first.');

                    return self::FAILURE;
                }
                [$order, $part] = $protocol->lockArtifact($attempt);
                if ($part->print_status !== 'printing' || $order->dispatch_mode !== 'agent') {
                    return self::FAILURE;
                }
                $state = $attempt->state === 'claimed' ? 'failed_before_submission' : 'ambiguous';
                DB::table('print_agent_attempts')->where('id', $id)->update(['state' => $state, 'reason' => 'operator_recovery', 'updated_at' => now()]);
                $protocol->record($id, $state, 'operator_recovery');
                $part->update(['print_status' => 'failed']);
                $order->update(['print_status' => 'failed']);
                $this->info('Attempt held for operator resolution; no retry issued.');

                return self::SUCCESS;
            });
        }

        return DB::transaction(function () use ($action, $id): int {
            $device = DB::table('print_agent_devices')->where('id', $id)->lockForUpdate()->first();
            if ($device === null || $device->revoked_at !== null || ! in_array($action, ['enable', 'pause', 'revoke'], true)) {
                $this->error('Invalid device/action.');

                return self::FAILURE;
            }
            if ($action === 'enable' && (! $this->option('confirmed') || ! config('print-agent.api_enabled') || ! config('print-agent.prepare_artifacts') || ! config('print-agent.auto_release') || $device->token_hash === null)) {
                $this->error('Enable all staging gates, enroll device, verify real hardware, then use --confirmed.');

                return self::FAILURE;
            }
            $changes = ['automatic_enabled' => $action === 'enable', 'updated_at' => now()];
            if ($action === 'revoke') {
                $changes += ['revoked_at' => now(), 'shop_slot' => null, 'pairing_hash' => null, 'pairing_expires_at' => null];
            }
            DB::table('print_agent_devices')->where('id', $id)->update($changes);
            $this->info('Device settings updated; existing uncertain attempts remain held.');

            return self::SUCCESS;
        });
    }
}
