<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Support\PaydockPermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BranchController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'branches' => Branch::query()->where('business_id', $request->user()->business_id)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, PaydockPermissions $permissions): JsonResponse
    {
        abort_unless($permissions->allows($request->user(), 'branches.manage'), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'alpha_dash', 'max:32', Rule::unique('branches', 'code')->where('business_id', $request->user()->business_id)],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address_line_1' => ['nullable', 'string', 'max:190'],
            'address_line_2' => ['nullable', 'string', 'max:190'],
            'city' => ['nullable', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'country_code' => ['required', 'string', 'size:2'],
            'timezone' => ['required', 'timezone'],
        ]);

        $branch = Branch::create([...$data, 'business_id' => $request->user()->business_id, 'is_active' => true]);
        $request->user()->branches()->attach($branch->id);

        return response()->json(['branch' => $branch], 201);
    }

    public function update(Request $request, Branch $branch, PaydockPermissions $permissions): JsonResponse
    {
        abort_unless($branch->business_id === $request->user()->business_id, 404);
        abort_unless($permissions->allows($request->user(), 'branches.manage'), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'alpha_dash', 'max:32', Rule::unique('branches', 'code')->where('business_id', $request->user()->business_id)->ignore($branch->id)],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address_line_1' => ['nullable', 'string', 'max:190'],
            'address_line_2' => ['nullable', 'string', 'max:190'],
            'city' => ['nullable', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'country_code' => ['required', 'string', 'size:2'],
            'timezone' => ['required', 'timezone'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $branch->update($data);

        return response()->json(['branch' => $branch->refresh()]);
    }
}
