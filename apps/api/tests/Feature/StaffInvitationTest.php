<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class StaffInvitationTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_invite_a_staff_member_to_their_business(): void
    {
        Notification::fake();
        $business = Business::create(['name' => 'Example Shop', 'currency' => 'GBP', 'country_code' => 'GB', 'timezone' => 'Europe/London']);
        $owner = User::create(['business_id' => $business->id, 'name' => 'Shop Owner', 'email' => 'owner@example.test', 'password' => 'a-strong-password', 'role' => 'owner']);

        $this->actingAs($owner)->postJson('/api/v1/staff/invitations', [
            'name' => 'New Cashier',
            'email' => 'cashier@example.test',
            'role' => 'cashier',
        ])->assertCreated()->assertJsonPath('invitation.email', 'cashier@example.test');

        $this->assertDatabaseHas('staff_invitations', ['business_id' => $business->id, 'email' => 'cashier@example.test', 'role' => 'cashier']);
    }

    public function test_staff_cannot_invite_other_users(): void
    {
        $business = Business::create(['name' => 'Example Shop', 'currency' => 'GBP', 'country_code' => 'GB', 'timezone' => 'Europe/London']);
        $staff = User::create(['business_id' => $business->id, 'name' => 'Cashier', 'email' => 'cashier@example.test', 'password' => 'a-strong-password', 'role' => 'cashier']);

        $this->actingAs($staff)->postJson('/api/v1/staff/invitations', [
            'name' => 'Another Staff',
            'email' => 'another@example.test',
            'role' => 'staff',
        ])->assertForbidden();
    }
}
