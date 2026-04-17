<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;

/**
 * Resolves the active tenant for the request, either from the authenticated user's
 * tenant_id or from an X-Tenant-Id header (only honoured for unauthenticated public
 * endpoints). Sets the TenantContext singleton so every tenant-aware model's global
 * scope filters by that tenant for the rest of the request.
 */
class ResolveTenant
{
    public function handle(Request $request, Closure $next)
    {
        $ctx = app(TenantContext::class);

        $user = $request->user();
        if ($user && !empty($user->tenant_id)) {
            $ctx->setId((int) $user->tenant_id);
        } else {
            $hdr = $request->header('X-Tenant-Id');
            if ($hdr && ctype_digit((string) $hdr)) {
                $ctx->setId((int) $hdr);
            } else {
                $ctx->setId(1); // default tenant
            }
        }

        try {
            return $next($request);
        } finally {
            $ctx->clear();
        }
    }
}
