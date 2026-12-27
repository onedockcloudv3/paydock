<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\RolePermission;
use App\Support\PaydockPermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PermissionController extends Controller
{
    public function mine(Request $request, PaydockPermissions $permissions): JsonResponse
    {
        $effective = [];
        foreach (array_keys(PaydockPermissions::DEFINITIONS) as $key) {
            $effective[$key] = $permissions->allows($request->user(), $key);
        }

        return response()->json(['permissions' => $effective]);
    }

    public function show(Request $request, PaydockPermissions $permissions): JsonResponse
    {
        abort_unless(in_array($request->user()->role, ['owner', 'admin'], true), 403);

        return response()->json([
            'roles' => ['admin', 'manager', 'cashier', 'staff'],
            'definitions' => PaydockPermissions::DEFINITIONS,
            'matrix' => $permissions->matrix($request->user()->business_id),
            'editable' => $request->user()->role === 'owner',
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        abort_unless($request->user()->role === 'owner', 403);

        $data = $request->validate([
            'role' => ['required', Rule::in(['admin', 'manager', 'cashier', 'staff'])],
            'permissions' => ['required', 'array'],
            'permissions.*' => ['required', 'boolean'],
        ]);

        $allowedKeys = array_keys(PaydockPermissions::DEFINITIONS);
        $unknown = array_diff(array_keys($data['permissions']), $allowedKeys);
        abort_if($unknown, 422, 'One or more permission keys are not recognised.');

        DB::transaction(function () use ($request, $data): void {
            foreach ($data['permissions'] as $key => $allowed) {
                RolePermission::updateOrCreate(
                    [
                        'business_id' => $request->user()->business_id,
                        'role' => $data['role'],
                        'permission_key' => $key,
                    ],
                    ['allowed' => $allowed],
                );
            }
        });

        return response()->json([
            'message' => 'Role permissions updated.',
            'matrix' => app(PaydockPermissions::class)->matrix($request->user()->business_id),
        ]);
    }
}
