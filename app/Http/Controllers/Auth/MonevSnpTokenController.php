<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class MonevSnpTokenController extends Controller
{
    public function store(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->status === 'active'
            && ($user->canCreateSnpKompilasi() || $user->canAccessSnpPerekaman() || $user->canAccessSnpReview()), 403);

        $token = bin2hex(random_bytes(32));
        $expiresAt = now()->addDays(90);

        DB::connection('mysql')->table('monev_snp_tokens')->upsert([[
            'user_id' => $user->getKey(),
            'token_hash' => hash('sha256', $token),
            'expires_at' => $expiresAt,
        ]], ['user_id'], ['token_hash', 'expires_at']);

        return response()->view('profile.monev-snp-token', ['token' => $token, 'expiresAt' => $expiresAt])
            ->header('Cache-Control', 'private, no-store');
    }

    public function destroy(Request $request): RedirectResponse
    {
        DB::connection('mysql')->table('monev_snp_tokens')->where('user_id', $request->user()->getAuthIdentifier())->delete();

        return to_route('profile.edit')->with('status', 'monev-snp-token-revoked');
    }
}
