<?php

namespace Tests\Feature;

use Tests\TestCase;

class StatusEndpointTest extends TestCase
{
    public function test_status_endpoint_returns_product_identity(): void
    {
        $this->getJson('/api/v1/status')
            ->assertOk()
            ->assertJsonPath('product', 'Paydock')
            ->assertJsonPath('publisher', 'DOS — Digital Origin Studios')
            ->assertJsonPath('status', 'operational');
    }
}
