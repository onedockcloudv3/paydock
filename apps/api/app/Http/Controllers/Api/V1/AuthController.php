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
use PDOException;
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

        $registrationStage = 'connection_preflight';

        try {
            // Confirm the connection is healthy before opening the registration
            // transaction. This distinguishes earlier request/session DB work from
            // failures caused by the registration writes themselves.
            DB::select('select 1 as registration_preflight');

            [$user, $business] = DB::transaction(function () use ($data, &$registrationStage): array {
                $registrationStage = 'transaction_preflight';
                try {
                    DB::select('select 1 as transaction_preflight');
                } catch (Throwable $e) {
                    $this->logRegistrationStatementFailure($registrationStage, $e);
                    throw $e;
                }

                $registrationStage = 'business_create';
                try {
                    $business = Business::create([
                        'name' => $data['business_name'],
                        'country_code' => strtoupper($data['country_code']),
                        'currency' => strtoupper($data['currency']),
                        'timezone' => 'Europe/London',
                        'is_active' => true,
                    ]);
                } catch (Throwable $e) {
                    $this->logRegistrationStatementFailure($registrationStage, $e);
                    throw $e;
                }

                // Verify PostgreSQL transaction health immediately after the business
                // insert. If a hidden database hook or deferred operation poisoned the
                // transaction, this checkpoint records it before the users INSERT.
                $registrationStage = 'business_transaction_checkpoint';
                try {
                    DB::select('select 1 as registration_checkpoint');
                } catch (Throwable $e) {
                    $this->logRegistrationStatementFailure($registrationStage, $e);
                    throw $e;
                }

                $registrationStage = 'user_create';
                try {
                    $user = User::create([
                        'business_id' => $business->id,
                        'name' => $data['name'],
                        'email' => strtolower($data['email']),
                        'password' => Hash::make($data['password']),
                        'role' => 'owner',
                        'is_active' => true,
                    ]);
                } catch (Throwable $e) {
                    $this->logRegistrationStatementFailure($registrationStage, $e);
                    throw $e;
                }

                $registrationStage = 'branch_create';
                try {
                    $branch = Branch::create([
                        'business_id' => $business->id,
                        'name' => 'Main branch',
                        'code' => 'MAIN',
                        'country_code' => strtoupper($data['country_code']),
                        'timezone' => 'Europe/London',
                        'is_active' => true,
                    ]);
                } catch (Throwable $e) {
                    $this->logRegistrationStatementFailure($registrationStage, $e);
                    throw $e;
                }

                $registrationStage = 'branch_user_attach';
                try {
                    $user->branches()->attach($branch->id);
                } catch (Throwable $e) {
                    $this->logRegistrationStatementFailure($registrationStage, $e);
                    throw $e;
                }

                return [$user, $business];
            });
        } catch (Throwable $exception) {
            Log::error('Paydock registration transaction failed', [
                'stage' => $registrationStage,
                'class' => get_class($exception),
                'code' => (string) $exception->getCode(),
                'message' => mb_substr($exception->getMessage(), 0, 1200),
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

    private function logRegistrationStatementFailure(string $stage, Throwable $exception): void
    {
        $chain = [];
        for ($current = $exception, $depth = 0; $current !== null && $depth < 5; $current = $current->getPrevious(), $depth++) {
            $info = $current instanceof PDOException ? $current->errorInfo : null;
            $chain[] = [
                'depth' => $depth,
                'class' => get_class($current),
                'sqlstate' => is_array($info) ? ($info[0] ?? null) : (string) $current->getCode(),
                'driver_code' => is_array($info) ? ($info[1] ?? null) : null,
                'driver_message' => is_array($info) ? mb_substr((string) ($info[2] ?? ''), 0, 1200) : null,
                'exception_message' => mb_substr($current->getMessage(), 0, 1200),
            ];
        }

        Log::error('Paydock registration statement failed', [
            'stage' => $stage,
            'exceptions' => $chain,
        ]);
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
