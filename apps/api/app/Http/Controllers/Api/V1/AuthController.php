<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'string', 'min:10', 'confirmed'],
            'business_name' => ['required', 'string', 'max:160'],
            'country_code' => ['required', 'string', 'size:2'],
            'currency' => ['required', 'string', 'size:3'],
        ]);

        [$user, $business] = DB::transaction(function () use ($data): array {
            $business = Business::create([
                'name' => $data['business_name'],
                'country_code' => strtoupper($data['country_code']),
                'currency' => strtoupper($data['currency']),
                'timezone' => 'Europe/London',
                'is_active' => true,
            ]);

            $user = User::create([
                'business_id' => $business->id,
                'name' => $data['name'],
                'email' => strtolower($data['email']),
                'password' => Hash::make($data['password']),
                'role' => 'owner',
                'is_active' => true,
            ]);

            $branch = Branch::create([
                'business_id' => $business->id,
                'name' => 'Main branch',
                'code' => 'MAIN',
                'country_code' => strtoupper($data['country_code']),
                'timezone' => 'Europe/London',
                'is_active' => true,
            ]);

            $user->branches()->attach($branch->id);

            return [$user, $business];
        });

        Auth::login($user);
        $request->session()->regenerate();

        return response()->json([
            'user' => $user->load('business', 'branches'),
            'business' => $business,
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt(['email' => strtolower($credentials['email']), 'password' => $credentials['password'], 'is_active' => true], $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => ['The supplied credentials are incorrect or the account is inactive.']]);
        }

        $request->session()->regenerate();

        return response()->json(['user' => $request->user()->load('business', 'branches')]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Signed out successfully.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $request->user()->load('business', 'branches')]);
    }
}
