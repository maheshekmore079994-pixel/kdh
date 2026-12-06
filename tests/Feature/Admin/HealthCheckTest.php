<?php

namespace Tests\Feature\Admin;

use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_health_endpoint_is_available_without_authentication(): void
    {
        $this->get('/up')->assertOk();
    }
}
