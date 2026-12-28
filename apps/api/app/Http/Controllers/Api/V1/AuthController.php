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
use Illuminate\Support\Facades\Log;
use Illuminate\Database\QueryException;
use Throwable;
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

        $registrationStage = 'business_create';

        try {
            [$user, $business] = DB::transaction(function () use ($data, &$registrationStage): array {
                $registrationStage = 'business_create';
                $business = Business::create([
                'name' => $data['business_name'],
                'country_code' => strtoupper($data['country_code']),
                'currency' => strtoupper($data['currency']),
                'timezone' => 'Europe/London',
                'is_active' => true,
            ]);

                $registrationStage = 'user_create';
                $user = User::create([
                'business_id' => $business->id,
                'name' => $data['name'],
                'email' => strtolower($data['email']),
                'password' => Hash::make($data['password']),
                'role' => 'owner',
                'is_active' => true,
            ]);

                $registrationStage = 'branch_create';
                $branch = Branch::create([
                'business_id' => $business->id,
                'name' => 'Main branch',
                'code' => 'MAIN',
                'country_code' => strtoupper($data['country_code']),
                'timezone' => 'Europe/London',
                'is_active' => true,
            ]);

                $registrationStage = 'branch_user_attach';
                $user->branches()->attach($branch->id);

                return [$user, $business];
            });
        } catch (Throwable $exception) {
            $previous = $exception instanceof QueryException ? $exception->getPrevious() : $exception->getPrevious();
            $errorInfo = $previous instanceof \\PDOException ? $previous->errorInfo : null;
            $driverMessage = is_array($errorInfo) ? (string) ($errorInfo[2] ?? '') : '';
            $driverMessage = preg_replace('/Key \\(.+?\\)=\\(.+?\\) already exists\\./i', 'Key ([redacted])=([redacted]) already exists.', $driverMessage);

            Log::error('Paydock registration database failure', [
                'stage' => $registrationStage,
                'sqlstate' => is_array($errorInfo) ? ($errorInfo[0] ?? null) : (string) $exception->getCode(),
                'driver_code' => is_array($errorInfo) ? ($errorInfo[1] ?? null) : null,
                'driver_message' => $driverMessage,
                'exception_class' => get_class($exception),
            ]);

            throw $exception;
        }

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
