<?php

namespace App\Providers;

use App\Models\Kunjungan\Visit;
use App\Models\User;
use App\Policies\VisitPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('access-kunjungan', fn (User $user): bool => $user->canAccessKunjungan());
        Gate::policy(Visit::class, VisitPolicy::class);
        Gate::define('manage-snp-archive', fn (User $user): bool => $user->canManageSnpArchive());
        Gate::define('view-snp-archive', fn (User $user): bool => $user->canAccessSnpPerekaman());

        Auth::viaRequest('monev-snp', function (Request $request): ?User {
            $token = $request->bearerToken();

            if (! is_string($token) || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
                return null;
            }

            $userId = DB::connection('mysql')->table('monev_snp_tokens')
                ->where('token_hash', hash('sha256', $token))
                ->where('expires_at', '>', now())
                ->value('user_id');

            return $userId === null ? null : User::query()->where('status', 'active')->find($userId);
        });

        Auth::viaRequest('snp-api', function (Request $request): ?User {
            $userId = filter_var(config('sidewas.snp_api.user_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $tokenHash = config('sidewas.snp_api.token_sha256');
            $token = $request->bearerToken();

            if ($userId === false
                || ! is_string($tokenHash) || preg_match('/\A[a-f0-9]{64}\z/', $tokenHash) !== 1
                || ! is_string($token) || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1
                || ! hash_equals($tokenHash, hash('sha256', $token))) {
                return null;
            }

            $user = User::query()->where('status', 'active')->find($userId);

            return $user !== null && ! $user->isSuperAdmin() && $user->canAccessSnpPerekaman() ? $user : null;
        });
    }
}
