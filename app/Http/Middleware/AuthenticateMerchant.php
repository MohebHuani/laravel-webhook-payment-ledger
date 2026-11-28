<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateMerchant
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        if (! $token || strlen($token) > 256) {
            abort(401);
        }
        $merchant = DB::table('merchant_credentials')->where('token_hash', hash('sha256', $token))->whereNull('revoked_at')->where('expires_at', '>', now())->value('merchant_id');
        if (! is_string($merchant)) {
            abort(401);
        }
        $request->attributes->set('merchant_id', $merchant);

        return $next($request);
    }
}
