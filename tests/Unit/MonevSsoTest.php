<?php

namespace Tests\Unit;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

class MonevSsoTest extends TestCase
{
    public function test_authorizing_creates_a_short_lived_grant_and_exchange_rejects_invalid_credentials(): void
    {
        config([
            'services.monev_sbd.sso_callback' => 'http://localhost:8000/auth/sidewas/callback',
            'services.monev_sbd.sso_secret' => 'test-sso-secret',
            'cache.stores.file' => ['driver' => 'array'],
        ]);
        $user = new class extends User
        {
            public function canManageMonevSnpToken(): bool
            {
                return true;
            }
        };
        $user->forceFill(['id' => 24, 'email_verified_at' => now()]);
        $state = Str::random(64);

        $location = $this->actingAs($user)->get(route('workspace.monev.authorize', ['state' => $state]))
            ->assertRedirectContains('/auth/sidewas/callback?')->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $key = 'monev-sso:'.hash('sha256', $query['code']);

        $this->assertSame($state, $query['state']);
        $this->assertSame(24, Cache::store('file')->get($key)['user_id']);
        $this->postJson('/api/v1/monev/sso/exchange', $query)->assertUnauthorized();
        $this->withToken('test-sso-secret')->postJson('/api/v1/monev/sso/exchange', [
            'code' => $query['code'],
            'state' => Str::random(64),
        ])->assertBadRequest();
        $this->assertTrue(Cache::store('file')->has($key));

        $this->travel(61)->seconds();
        $this->withToken('test-sso-secret')->postJson('/api/v1/monev/sso/exchange', $query)->assertBadRequest();
    }
}
