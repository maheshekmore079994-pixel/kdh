<?php

namespace Tests\Feature;

use App\Enums\JobStatus;
use App\Enums\Permission;
use App\Models\Customer;
use App\Models\ScanPrintOrder;
use App\Models\User;
use App\Services\AttentionService;
use App\Services\InvoiceService;
use App\Services\JobService;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AttentionQueueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConfigurationSeeder::class);
    }

    public function test_queue_surfaces_overdue_and_ready_jobs_with_whatsapp_link(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $customer = Customer::factory()->create(['name' => 'Test Customer', 'mobile' => '9999912345']);

        $jobs = app(JobService::class);
        $overdue = $jobs->create(['customer_id' => $customer->id, 'title' => 'Late lamination', 'quantity' => 1, 'unit_price' => '20', 'expected_at' => now()->subDay()->toDateTimeString()]);
        $ready = $jobs->create(['customer_id' => $customer->id, 'title' => 'Passport photos', 'quantity' => 1, 'unit_price' => '60']);
        $jobs->changeStatus($ready, JobStatus::Processing);
        $jobs->changeStatus($ready, JobStatus::Completed);

        $queue = app(AttentionService::class)->queue($admin);
        $kinds = $queue->pluck('kind')->all();

        $this->assertSame('job_overdue', $kinds[0], 'Overdue work ranks first');
        $this->assertContains('job_ready', $kinds);

        $readyItem = $queue->firstWhere('kind', 'job_ready');
        $this->assertStringStartsWith('https://wa.me/919999912345?text=', $readyItem['whatsapp']);
        $this->assertStringContainsString($ready->job_number, urldecode($readyItem['whatsapp']));
        $this->assertStringContainsString($overdue->job_number, $queue[0]['title']);

        $counts = app(AttentionService::class)->counts();
        $this->assertSame(1, $counts['overdue_jobs']);
        $this->assertSame(1, $counts['ready_jobs']);
        $this->assertSame(1, $counts['open_jobs']);
    }

    public function test_queue_respects_permissions(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $customer = Customer::factory()->create();
        app(JobService::class)->create(['customer_id' => $customer->id, 'title' => 'Old job', 'quantity' => 1, 'unit_price' => '10', 'expected_at' => now()->subDay()->toDateTimeString()]);
        app(InvoiceService::class)->create(['customer_id' => $customer->id], [['type' => 'service', 'description' => 'Credit sale', 'quantity' => 1, 'unit_price' => '150']]);
        ScanPrintOrder::query()->create([
            'public_token' => (string) Str::uuid(), 'path' => 'scan-print/x.pdf', 'mime' => 'application/pdf',
            'pages' => 2, 'first_page' => 1, 'last_page' => 2, 'copies' => 1, 'colour' => 'bw', 'unit_paise' => 500, 'amount_paise' => 1000,
            'payment_method' => 'upi', 'payment_status' => 'pending', 'print_status' => 'queued', 'expires_at' => now()->addHours(2),
        ]);

        $billingOnly = User::factory()->operator([Permission::Billing])->create();
        $jobsOnly = User::factory()->operator([Permission::Jobs])->create();

        $service = app(AttentionService::class);
        $this->assertSame(['invoice_due'], $service->queue($billingOnly)->pluck('kind')->unique()->values()->all());
        $this->assertEqualsCanonicalizing(['job_overdue', 'scan_print_collect'], $service->queue($jobsOnly)->pluck('kind')->unique()->values()->all());
        $this->assertEqualsCanonicalizing(['job_overdue', 'scan_print_collect', 'invoice_due'], $service->queue($admin)->pluck('kind')->unique()->values()->all());

        $this->assertSame(1, $service->counts()['scan_print_unpaid']);
        $this->assertSame(0, $service->counts()['scan_print_to_print']);
    }

    public function test_dashboard_renders_queue_and_all_clear_state(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertSee('All clear')->assertSee('Needs attention');

        $customer = Customer::factory()->create(['name' => 'Queue Customer']);
        app(JobService::class)->create(['customer_id' => $customer->id, 'title' => 'Late lamination', 'quantity' => 1, 'unit_price' => '20', 'expected_at' => now()->subDay()->toDateTimeString()]);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertSee('Late lamination')->assertSee('Overdue')->assertDontSee('All clear');
    }

    public function test_app_root_redirects_to_dashboard(): void
    {
        $this->actingAs(User::factory()->create())->get('/app')->assertRedirect(route('dashboard'));
    }
}
