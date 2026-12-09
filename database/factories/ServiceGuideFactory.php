<?php

namespace Database\Factories;

use App\Enums\ServiceGuideStatus;
use App\Models\Service;
use App\Models\ServiceGuide;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ServiceGuide> */
class ServiceGuideFactory extends Factory
{
    public function definition(): array
    {
        $title = 'Test guide '.rtrim(fake()->unique()->sentence(2), '.');

        return [
            'service_id' => null,
            'verified_by' => null,
            'title' => $title,
            'slug' => Str::slug($title),
            'aliases' => ['test alias'],
            'search_keywords' => ['test keyword'],
            'category' => 'Citizen service',
            'state_scope' => 'All India',
            'summary' => 'A concise test service guide.',
            'eligibility' => ['Eligible applicant'],
            'documents_required' => ['Identity proof'],
            'customer_details_required' => ['Mobile number'],
            'process_steps' => ['Open the official portal', 'Submit the application'],
            'official_links' => [['label' => 'Official portal', 'url' => 'https://example.gov.in/service']],
            'official_fee' => null,
            'notes' => null,
            'source_urls' => ['https://example.gov.in/service'],
            'last_verified_at' => null,
            'verification_status' => ServiceGuideStatus::Draft,
            'is_active' => false,
        ];
    }

    public function linked(): static
    {
        return $this->state(fn () => ['service_id' => Service::factory()]);
    }

    public function verified(): static
    {
        return $this->state(fn () => [
            'verified_by' => User::factory()->admin(),
            'last_verified_at' => now(),
            'verification_status' => ServiceGuideStatus::Verified,
        ]);
    }

    public function published(): static
    {
        return $this->verified()->state(fn () => ['is_active' => true]);
    }
}
