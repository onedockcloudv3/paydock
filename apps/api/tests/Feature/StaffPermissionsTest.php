<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\RolePermission;
use App\Models\StaffInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private function business(): Business
    {
        return Business::create(['name' => 'Example Retail', 'currency' => 'GBP', 'country_code' => 'GB', 'timezone' => 'Europe/London']);
    }

    public function test_owner_can_customize_a_role_permission_matrix(): void
    {
        $business = $this->business();
        $owner = User::create(['business_id' => $business->id, 'name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'a-strong-password', 'role' => 'owner']);

        $this->actingAs($owner)->putJson('/api/v1/permissions', [
            'role' => 'cashier',
            'permissions' => ['pos.access' => true, 'pos.refund' => true, 'products.manage' => false],
        ])->assertOk()->assertJsonFragment(['pos.refund' => ['label' => 'Process refunds', 'allowed' => true, 'custom' => true]]);

        $this->assertDatabaseHas('role_permissions', [
            'business_id' => $business->id,
            'role' => 'cashier',
            'permission_key' => 'pos.refund',
            'allowed' => true,
        ]);
    }

    public function test_non_owner_cannot_change_role_permissions(): void
    {
        $business = $this->business();
        $admin = User::create(['business_id' => $business->id, 'name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'a-strong-password', 'role' => 'admin']);

        $this->actingAs($admin)->putJson('/api/v1/permissions', [
            'role' => 'cashier',
            'permissions' => ['pos.access' => false],
        ])->assertForbidden();
    }

    public function test_custom_denial_overrides_a_role_default(): void
    {
        $business = $this->business();
        $manager = User::create(['business_id' => $business->id, 'name' => 'Manager', 'email' => 'manager@example.test', 'password' => 'a-strong-password', 'role' => 'manager']);
        RolePermission::create(['business_id' => $business->id, 'role' => 'manager', 'permission_key' => 'staff.view', 'allowed' => false]);

        $this->actingAs($manager)->getJson('/api/v1/staff')->assertForbidden();
    }

    public function test_owner_can_change_staff_role_and_branch_assignment(): void
    {
        $business = $this->business();
        $owner = User::create(['business_id' => $business->id, 'name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'a-strong-password', 'role' => 'owner']);
        $staff = User::create(['business_id' => $business->id, 'name' => 'Team Member', 'email' => 'team@example.test', 'password' => 'a-strong-password', 'role' => 'staff']);
        $branch = Branch::create(['business_id' => $business->id, 'name' => 'City Store', 'code' => 'CITY', 'country_code' => 'GB', 'timezone' => 'Europe/London']);

        $this->actingAs($owner)->patchJson('/api/v1/staff/'.$staff->id, [
            'role' => 'manager',
            'branch_ids' => [$branch->id],
            'is_active' => true,
        ])->assertOk()->assertJsonPath('staff.role', 'manager');

        $this->assertDatabaseHas('branch_user', ['user_id' => $staff->id, 'branch_id' => $branch->id]);
    }

    public function test_staff_cannot_be_modified_across_business_boundaries(): void
    {
        $businessA = $this->business();
        $businessB = Business::create(['name' => 'Other Retail', 'currency' => 'GBP', 'country_code' => 'GB', 'timezone' => 'Europe/London']);
        $owner = User::create(['business_id' => $businessA->id, 'name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'a-strong-password', 'role' => 'owner']);
        $otherStaff = User::create(['business_id' => $businessB->id, 'name' => 'Other Staff', 'email' => 'other@example.test', 'password' => 'a-strong-password', 'role' => 'staff']);

        $this->actingAs($owner)->patchJson('/api/v1/staff/'.$otherStaff->id, ['is_active' => false])->assertNotFound();
    }
    public function test_manager_cannot_invite_an_equal_or_higher_role(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $business = $this->business();
        $manager = User::create(['business_id' => $business->id, 'name' => 'Manager', 'email' => 'manager@example.test', 'password' => 'a-strong-password', 'role' => 'manager']);

        $this->actingAs($manager)->postJson('/api/v1/staff/invitations', [
            'name' => 'Another Manager',
            'email' => 'another-manager@example.test',
            'role' => 'manager',
        ])->assertForbidden();
    }

    public function test_admin_cannot_promote_a_staff_member_to_administrator(): void
    {
        $business = $this->business();
        $admin = User::create(['business_id' => $business->id, 'name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'a-strong-password', 'role' => 'admin']);
        $staff = User::create(['business_id' => $business->id, 'name' => 'Staff', 'email' => 'staff@example.test', 'password' => 'a-strong-password', 'role' => 'staff']);

        $this->actingAs($admin)->patchJson('/api/v1/staff/'.$staff->id, ['role' => 'admin'])->assertForbidden();
    }

    public function test_invitation_acceptance_creates_account_and_assigns_all_branches_when_unrestricted(): void
    {
        $business = $this->business();
        $branch = Branch::create(['business_id' => $business->id, 'name' => 'Main', 'code' => 'MAIN', 'country_code' => 'GB', 'timezone' => 'Europe/London']);
        $owner = User::create(['business_id' => $business->id, 'name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'a-strong-password', 'role' => 'owner']);
        $token = 'a-secure-one-time-invitation-token';
        StaffInvitation::create([
            'business_id' => $business->id,
            'branch_id' => null,
            'invited_by' => $owner->id,
            'name' => 'New Cashier',
            'email' => 'new-cashier@example.test',
            'role' => 'cashier',
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(7),
        ]);

        $this->postJson('/api/v1/invitations/accept', [
            'token' => $token,
            'password' => 'a-new-secure-password',
            'password_confirmation' => 'a-new-secure-password',
        ])->assertOk();

        $newUser = User::where('email', 'new-cashier@example.test')->firstOrFail();
        $this->assertSame('cashier', $newUser->role);
        $this->assertDatabaseHas('branch_user', ['user_id' => $newUser->id, 'branch_id' => $branch->id]);
        $this->assertDatabaseMissing('staff_invitations', ['email' => 'new-cashier@example.test', 'accepted_at' => null]);
    }

}
