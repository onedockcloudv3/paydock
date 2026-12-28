<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_request_sends_a_link_to_the_web_app(): void
    {
        config(['app.frontend_url' => 'https://app.example.test']);
        Notification::fake();
        $user = User::create(['name' => 'Alex', 'email' => 'alex@example.test', 'password' => 'a-strong-password-123']);

        $this->postJson('/api/v1/password/forgot', ['email' => $user->email])->assertOk();

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
            return str_starts_with($notification->toMail($user)->actionUrl, 'https://app.example.test/?reset_token=');
        });
    }
}
