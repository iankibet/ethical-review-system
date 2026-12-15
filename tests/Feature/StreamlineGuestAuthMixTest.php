<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * Regression: the Streamline controller's middleware list is memoised on the
 * Route, so a guest call followed by an authed call (in one process, e.g. a
 * test or an Octane worker) must NOT leave the gate stuck. Auth is decided
 * per request by StreamlineGate.
 */
class StreamlineGuestAuthMixTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_then_authed_then_guest_calls_are_each_gated_correctly(): void
    {
        // 1. guest stream — no token, must pass
        $this->stream('auth/guest', 'register', null, [
            'name' => 'Pius User',
            'email' => 'pius@example.com',
            'phone' => '+254700000001',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertOk();

        Auth::forgetGuards();

        // 2. protected stream — valid token, must be let through (was the bug)
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->stream('auth/user', 'current', $token)
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);

        Auth::forgetGuards();

        // 3. protected stream — no token, must still be rejected
        $this->stream('auth/user', 'current', null)->assertUnauthorized();

        // 4. guest stream again — still open
        $this->stream('auth/guest', 'login', null, [
            'email' => 'pius@example.com',
            'password' => 'password123',
        ])->assertOk();
    }

    public function test_flat_route_guest_calls_resolve_the_stream_for_the_gate(): void
    {
        // The flat route carries the stream in the path, not the body — the
        // gate must still recognise it as guest.
        $this->postJson('/api/streamline/auth/guest/login', [
            'email' => 'nobody@example.com',
            'password' => 'wrong',
        ])->assertUnprocessable(); // reached the stream (validation), not 401
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function stream(string $stream, string $action, ?string $token, array $data = [])
    {
        return $this->postJson('/api/streamline', [
            'stream' => $stream,
            'action' => $action,
            'params' => [],
            ...$data,
        ], $token ? ['Authorization' => 'Bearer '.$token] : []);
    }
}
