<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_business_owner_and_main_branch(): void
    {
        $response = $this->withHeader('Origin', 'http://localhost:5173')->postJson('/api/v1/register', [
            'name' => 'Alex Example',
            'email' => 'alex@example.test',
            'password' => 'a-strong-password-123',
            'password_confirmation' => 'a-strong-password-123',
            'business_name' => 'Example Retail',
            'country_code' => 'GB',
            'currency' => 'GBP',
        ]);

        $response->assertCreated()->assertJsonPath('user.role', 'owner');
        $this->assertDatabaseHas('businesses', ['name' => 'Example Retail']);
        $this->assertDatabaseHas('branches', ['name' => 'Main branch', 'code' => 'MAIN']);
        $this->assertAuthenticated();
    }

    public function test_branch_listing_is_scoped_to_authenticated_business(): void
    {
        $businessA = Business::create(['name' => 'A', 'currency' => 'GBP', 'country_code' => 'GB', 'timezone' => 'Europe/London']);
        $businessB = Business::create(['name' => 'B', 'currency' => 'GBP', 'country_code' => 'GB', 'timezone' => 'Europe/London']);
        $user = User::create(['business_id' => $businessA->id, 'name' => 'Owner A', 'email' => 'a@example.test', 'password' => 'password', 'role' => 'owner']);
        Branch::create(['business_id' => $businessA->id, 'name' => 'A Branch', 'code' => 'A1', 'country_code' => 'GB', 'timezone' => 'Europe/London']);
        Branch::create(['business_id' => $businessB->id, 'name' => 'B Branch', 'code' => 'B1', 'country_code' => 'GB', 'timezone' => 'Europe/London']);

        $this->actingAs($user)->getJson('/api/v1/branches')
            ->assertOk()
            ->assertJsonCount(1, 'branches')
            ->assertJsonPath('branches.0.name', 'A Branch');
    }
}
