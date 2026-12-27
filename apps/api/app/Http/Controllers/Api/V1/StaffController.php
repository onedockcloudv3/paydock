<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Notifications\StaffInvitationNotification;
use App\Support\PaydockPermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StaffController extends Controller
{
    public function index(Request $request, PaydockPermissions $permissions): JsonResponse
    {
        abort_unless($permissions->allows($request->user(), 'staff.view'), 403);

        return response()->json([
            'staff' => User::query()->where('business_id', $request->user()->business_id)
                ->select(['id', 'name', 'email', 'role', 'is_active', 'created_at'])
                ->with('branches:id,name,code')->orderBy('name')->get(),
            'invitations' => StaffInvitation::query()->where('business_id', $request->user()->business_id)
                ->whereNull('accepted_at')->where('expires_at', '>', now())
                ->select(['id', 'name', 'email', 'role', 'branch_id', 'expires_at'])->latest()->get(),
        ]);
    }

    public function invite(Request $request, PaydockPermissions $permissions): JsonResponse
    {
        abort_unless($permissions->allows($request->user(), 'staff.invite'), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'role' => ['required', Rule::in(['admin', 'manager', 'cashier', 'staff'])],
            'branch_id' => ['nullable', 'integer'],
        ]);

        $rank = ['staff' => 1, 'cashier' => 2, 'manager' => 3, 'admin' => 4, 'owner' => 5];
        abort_if(($rank[$data['role']] ?? 5) >= ($rank[$request->user()->role] ?? 0), 403, 'You cannot invite someone with an equal or higher access level.');

        $email = strtolower($data['email']);
        abort_if(User::where('email', $email)->exists(), 422, 'An account already exists for this email address.');
        abort_if(StaffInvitation::where('business_id', $request->user()->business_id)->where('email', $email)->whereNull('accepted_at')->where('expires_at', '>', now())->exists(), 422, 'An active invitation already exists for this email address.');

        $branch = null;
        if (! empty($data['branch_id'])) {
            $branch = Branch::where('business_id', $request->user()->business_id)->findOrFail($data['branch_id']);
        }

        $plainToken = Str::random(64);
        $invitation = StaffInvitation::create([
            'business_id' => $request->user()->business_id,
            'branch_id' => $branch?->id,
            'invited_by' => $request->user()->id,
            'name' => $data['name'],
            'email' => $email,
            'role' => $data['role'],
            'token_hash' => hash('sha256', $plainToken),
            'expires_at' => now()->addDays(7),
        ]);

        $url = rtrim(config('app.frontend_url', env('FRONTEND_URL', 'http://localhost:5173')), '/').'/accept-invitation?token='.urlencode($plainToken);
        Notification::route('mail', $email)->notify(new StaffInvitationNotification($request->user()->business->name, $url, $data['role']));

        return response()->json(['message' => 'Invitation created and email sent.', 'invitation' => $invitation->only(['id', 'name', 'email', 'role', 'expires_at'])], 201);
    }

    public function update(Request $request, User $staff, PaydockPermissions $permissions): JsonResponse
    {
        abort_unless($permissions->allows($request->user(), 'staff.manage'), 403);
        abort_unless($staff->business_id === $request->user()->business_id, 404);
        abort_if($staff->role === 'owner', 403, 'The business owner account cannot be modified here.');
        abort_if($staff->id === $request->user()->id, 403, 'You cannot change your own staff access.');

        $rank = ['staff' => 1, 'cashier' => 2, 'manager' => 3, 'admin' => 4, 'owner' => 5];
        abort_if(($rank[$staff->role] ?? 5) >= ($rank[$request->user()->role] ?? 0), 403, 'You cannot modify an equal or higher access level.');

        $data = $request->validate([
            'role' => ['sometimes', 'required', Rule::in(['admin', 'manager', 'cashier', 'staff'])],
            'is_active' => ['sometimes', 'boolean'],
            'branch_ids' => ['sometimes', 'array'],
            'branch_ids.*' => ['integer', 'distinct'],
        ]);

        if (isset($data['role'])) {
            abort_if(($rank[$data['role']] ?? 5) >= ($rank[$request->user()->role] ?? 0), 403, 'You cannot assign an equal or higher access level.');
        }

        if (array_key_exists('branch_ids', $data)) {
            $validCount = Branch::where('business_id', $request->user()->business_id)
                ->whereIn('id', $data['branch_ids'])->count();
            abort_if($validCount !== count($data['branch_ids']), 422, 'One or more selected branches do not belong to this business.');
        }

        DB::transaction(function () use ($staff, $data): void {
            $staff->update(array_intersect_key($data, array_flip(['role', 'is_active'])));
            if (array_key_exists('branch_ids', $data)) {
                $staff->branches()->sync($data['branch_ids']);
            }
        });

        return response()->json([
            'message' => 'Staff access updated.',
            'staff' => $staff->fresh()->load('branches:id,name,code')->only(['id', 'name', 'email', 'role', 'is_active', 'branches']),
        ]);
    }

    public function revokeInvitation(Request $request, StaffInvitation $invitation, PaydockPermissions $permissions): JsonResponse
    {
        abort_unless($permissions->allows($request->user(), 'staff.manage'), 403);
        abort_unless($invitation->business_id === $request->user()->business_id, 404);
        abort_if($invitation->accepted_at, 409, 'This invitation has already been accepted.');
        $rank = ['staff' => 1, 'cashier' => 2, 'manager' => 3, 'admin' => 4, 'owner' => 5];
        abort_if(($rank[$invitation->role] ?? 5) >= ($rank[$request->user()->role] ?? 0), 403, 'You cannot revoke an invitation for an equal or higher access level.');
        $invitation->delete();

        return response()->json(['message' => 'Invitation revoked.']);
    }

    public function accept(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:10', 'confirmed'],
        ]);

        $user = DB::transaction(function () use ($data): User {
            $invitation = StaffInvitation::where('token_hash', hash('sha256', $data['token']))
                ->whereNull('accepted_at')->where('expires_at', '>', now())->lockForUpdate()->firstOrFail();

            abort_if(User::where('email', $invitation->email)->exists(), 409, 'An account already exists for this email address.');

            $user = User::create([
                'business_id' => $invitation->business_id,
                'name' => $invitation->name,
                'email' => $invitation->email,
                'password' => $data['password'],
                'role' => $invitation->role,
                'is_active' => true,
            ]);
            if ($invitation->branch_id) {
                $user->branches()->attach($invitation->branch_id);
            } else {
                $branchIds = Branch::where('business_id', $invitation->business_id)->where('is_active', true)->pluck('id');
                $user->branches()->sync($branchIds);
            }
            $invitation->update(['accepted_at' => now()]);

            return $user;
        });

        return response()->json(['message' => 'Invitation accepted. You can now sign in.', 'email' => $user->email]);
    }
}
