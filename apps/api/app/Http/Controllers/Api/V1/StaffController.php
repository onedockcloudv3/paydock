<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Notifications\StaffInvitationNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StaffController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(in_array($request->user()->role, ['owner', 'admin'], true), 403);

        return response()->json([
            'staff' => User::query()->where('business_id', $request->user()->business_id)
                ->select(['id', 'name', 'email', 'role', 'is_active', 'created_at'])
                ->with('branches:id,name,code')->orderBy('name')->get(),
            'invitations' => StaffInvitation::query()->where('business_id', $request->user()->business_id)
                ->whereNull('accepted_at')->where('expires_at', '>', now())
                ->select(['id', 'name', 'email', 'role', 'expires_at'])->latest()->get(),
        ]);
    }

    public function invite(Request $request): JsonResponse
    {
        abort_unless(in_array($request->user()->role, ['owner', 'admin'], true), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'role' => ['required', Rule::in(['admin', 'manager', 'cashier', 'staff'])],
            'branch_id' => ['nullable', 'integer'],
        ]);

        $email = strtolower($data['email']);
        abort_if(User::where('email', $email)->exists(), 422, 'An account already exists for this email address.');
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

        return response()->json(['message' => 'Invitation created and email queued for delivery.', 'invitation' => $invitation->only(['id', 'name', 'email', 'role', 'expires_at'])], 201);
    }

    public function accept(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:10', 'confirmed'],
        ]);

        $invitation = StaffInvitation::where('token_hash', hash('sha256', $data['token']))
            ->whereNull('accepted_at')->where('expires_at', '>', now())->firstOrFail();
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
        }
        $invitation->update(['accepted_at' => now()]);

        return response()->json(['message' => 'Invitation accepted. You can now sign in.']);
    }
}
