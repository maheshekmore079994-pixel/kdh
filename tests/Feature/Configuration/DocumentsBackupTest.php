<?php

namespace Tests\Feature\Configuration;

use App\Livewire\Configuration\Documents;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class DocumentsBackupTest extends TestCase
{
    use RefreshDatabase;

    public function test_backup_screen_marks_recent_backup_as_healthy(): void
    {
        $this->seed(ConfigurationSeeder::class);
        $admin = User::factory()->admin()->create();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-09 10:00:00'));
        Storage::fake('local');

        $folder = (string) config('backup.backup.name');
        $file = $folder.'/kdh-test-backup.zip';

        Storage::disk('local')->put($file, 'test-backup');
        touch(Storage::disk('local')->path($file), CarbonImmutable::now()->subHours(3)->getTimestamp());

        Livewire::actingAs($admin)
            ->test(Documents::class)
            ->assertSee('Latest backup')
            ->assertSee('Healthy')
            ->assertSee('3h old');

        CarbonImmutable::setTestNow();
    }

    public function test_backup_screen_warns_when_no_backup_exists(): void
    {
        $this->seed(ConfigurationSeeder::class);
        $admin = User::factory()->admin()->create();

        Storage::fake('local');

        Livewire::actingAs($admin)
            ->test(Documents::class)
            ->assertSee('No backup found')
            ->assertSee('Needs attention');
    }
}
