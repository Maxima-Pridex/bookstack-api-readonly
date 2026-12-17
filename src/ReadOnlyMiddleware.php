<?php

namespace ApiReadOnly;

use BookStack\Api\ApiToken;
use BookStack\Exceptions\ApiAuthException;
use Closure;
use Illuminate\Http\Request;

final class ReadOnlyMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        // Check both the actual HTTP verb and Laravel's effective verb (method overrides).
        $readMethods = ['GET', 'HEAD'];
        if (in_array($request->getRealMethod(), $readMethods, true)
            && in_array($request->getMethod(), $readMethods, true)) {
            return $next($request);
        }

        // Native API authentication precedes this middleware in BookStack 26.12.1.
        // Resolve using the same header normalization and database comparison as its guard.
        // Do not use the presented identifier as the configuration key (DB collation may differ).
        $header = trim((string) $request->headers->get('Authorization', ''));
        if (!str_starts_with($header, 'Token ') || !str_contains($header, ':')) {
            throw new ApiAuthException('A valid API token is required for write operations.', 403);
        }
        $id = explode(':', str_replace('Token ', '', $header), 2)[0];
        $token = ApiToken::query()->where('token_id', '=', $id)->first();
        if ($token === null) {
            throw new ApiAuthException('A valid API token is required for write operations.', 403);
        }
        if (TokenRestrictions::isReadOnly($token)) {
            throw new ApiAuthException('BookStack API Read-only: This API token is read-only.', 403);
        }

        return $next($request);
    }
}
