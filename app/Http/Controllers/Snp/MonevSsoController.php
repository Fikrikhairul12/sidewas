<?php

namespace App\Http\Controllers\Snp;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class MonevSsoController extends Controller
{
    public function authorizeLogin(Request $request): RedirectResponse
    {
        $callback = config('services.monev_sbd.sso_callback');
        abort_unless($callback && config('services.monev_sbd.sso_secret'), 404);
        abort_unless($request->user()->canManageMonevSnpToken(), 403);

        $state = $request->query('state');
        abort_unless(is_string($state) && preg_match('/\A[A-Za-z0-9]{64}\z/', $state), 400);

        $code = Str::random(64);
        Cache::store('file')->put($this->key($code), [
            'user_id' => $request->user()->getKey(),
            'state' => $state,
        ], now()->addMinute());

        return redirect()->away($callback.'?'.http_build_query(['code' => $code, 'state' => $state]))
            ->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function exchange(Request $request): JsonResponse
    {
        $secret = config('services.monev_sbd.sso_secret');
        abort_unless($secret && config('services.monev_sbd.sso_callback'), 404);
        abort_unless(hash_equals($secret, (string) $request->bearerToken()), 401);

        $input = $request->validate([
            'code' => ['required', 'string', 'regex:/\A[A-Za-z0-9]{64}\z/'],
            'state' => ['required', 'string', 'regex:/\A[A-Za-z0-9]{64}\z/'],
        ]);

        $key = $this->key($input['code']);
        $cache = Cache::store('file');
        $store = $cache->getStore();
        if (! ($store instanceof LockProvider)) {
            abort(503, 'Penyimpanan kode SSO belum tersedia.');
        }

        $grant = $store->lock($key.':lock', 10)->get(function () use ($cache, $key, $input): ?array {
            $grant = $cache->get($key);
            if (! is_array($grant) || ! hash_equals($grant['state'], $input['state'])) {
                return null;
            }

            return $cache->forget($key) ? $grant : null;
        });

        abort_unless(is_array($grant), 400, 'Kode masuk sudah kedaluwarsa atau telah digunakan.');
        $user = User::find($grant['user_id']);
        abort_unless($user?->canManageMonevSnpToken(), 403);

        return response()->json(['id' => $user->getKey(), 'email' => $user->email])
            ->header('Cache-Control', 'no-store');
    }

    private function key(string $code): string
    {
        return 'monev-sso:'.hash('sha256', $code);
    }
}
