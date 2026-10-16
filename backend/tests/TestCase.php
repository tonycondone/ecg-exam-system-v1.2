<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

abstract class TestCase extends BaseTestCase
{
    /**
     * Sign in the way a real user does with two-factor authentication on:
     * password step -> (first-time authenticator setup) -> current TOTP code.
     * Returns the response of the final, session/token-creating step.
     */
    protected function signInWithTwoFactor(string $email, string $password, array $headers = []): TestResponse
    {
        $challenge = $this->withHeaders($headers)
            ->postJson('/api/v1/login', ['email' => $email, 'password' => $password])
            ->assertOk()
            ->assertJsonPath('data.two_factor_required', true)
            ->json('data');

        if ($challenge['setup_required']) {
            $this->withHeaders($headers)
                ->postJson('/api/v1/login/two-factor/setup', ['challenge_token' => $challenge['challenge_token']])
                ->assertOk();
        }

        return $this->withHeaders($headers)->postJson('/api/v1/login/two-factor', [
            'challenge_token' => $challenge['challenge_token'],
            'code' => $this->currentTwoFactorCode(User::where('email', $email)->firstOrFail()),
        ]);
    }

    protected function currentTwoFactorCode(User $user): string
    {
        return app(Google2FA::class)->getCurrentOtp($user->fresh()->two_factor_secret);
    }
}
