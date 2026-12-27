<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\PaydockPermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BusinessController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['business' => $request->user()->business]);
    }

    public function update(Request $request, PaydockPermissions $permissions): JsonResponse
    {
        abort_unless($permissions->allows($request->user(), 'settings.manage'), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'legal_name' => ['nullable', 'string', 'max:190'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'timezone' => ['required', 'timezone'],
            'currency' => ['required', 'string', 'size:3'],
            'country_code' => ['required', 'string', 'size:2'],
        ]);

        $business = $request->user()->business;
        abort_if(! $business, 404);
        $business->update($data);

        return response()->json(['business' => $business->refresh()]);
    }
}
