<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class EnforceIdempotencyKey
{
    public function handle(Request $request, Closure $next): Response
    {
        // Only the JSON body is covered by the signature or idempotency hash.
        abort_unless($request->isJson(), 415, 'JSON body required.');
        abort_if($request->query->count() !== 0, 400, 'Query parameters are not accepted.');

        $key = (string) $request->header('Idempotency-Key', '');
        abort_unless(preg_match('/^[A-Za-z0-9_.:-]{1,128}$/D', $key), 422, 'Invalid Idempotency-Key');
        abort_if(strlen($request->getContent()) > 16384, 413);
        $hash = hash('sha256', $request->getContent());
        $scope = ['merchant_id' => $request->attributes->getString('merchant_id'), 'key' => $key];

        return DB::transaction(function () use ($scope, $hash, $request, $next): Response {
            $table = DB::table('idempotency_keys');
            $new = $table->insertOrIgnore($scope + ['request_hash' => $hash, 'response_status' => 0, 'response_body' => 'null', 'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now()]);
            $row = $table->where($scope)->lockForUpdate()->firstOrFail();
            if (! $new && $row->expires_at > now()->toDateTimeString()) {
                abort_unless(hash_equals($row->request_hash, $hash), 409, 'Idempotency key already bound to a different body');

                return response()->json(json_decode($row->response_body, true, 512, JSON_THROW_ON_ERROR), $row->response_status);
            }
            /** @var Response $response */
            $response = $next($request);
            if (! $response->isSuccessful()) {
                $table->where($scope)->delete();

                return $response;
            }
            $table->where($scope)->update(['request_hash' => $hash, 'response_status' => $response->getStatusCode(), 'response_body' => $response->getContent(), 'expires_at' => now()->addDay(), 'updated_at' => now()]);

            return $response;
        }, 3);
    }
}
