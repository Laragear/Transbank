<?php

namespace Laragear\Transbank\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laragear\Transbank\Http\Requests\WebpayRequest;
use function abort_unless;
use function cache;
use function config;

class ProtectTransaction
{
    /**
     * Handle the incoming Transbank POST Request.
     */
    public function handle(Request $request, Closure $next): mixed
    {
        abort_unless($this->requestComesFromTransbank($request), 404);

        return $next($request);
    }

    /**
     * Check if the request contains a valid token from Transbank.
     */
    protected function requestComesFromTransbank(Request $request): bool
    {
        if (! $token = WebpayRequest::tokenFrom($request)) {
           return false;
        }

        $protect = config('transbank.protect');

        return ! ($protect['enabled'] ?? false)
            || cache()->store($protect['store'] ?? null)->pull(($protect['prefix'] ?? 'transbank|token').'|'.$token);
    }
}
