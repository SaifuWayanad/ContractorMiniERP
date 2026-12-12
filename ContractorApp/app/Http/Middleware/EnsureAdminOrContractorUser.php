<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Allows both internal admin users and contractor portal users through.
 * Used for shared routes such as reports that an admin may also view.
 */
class EnsureAdminOrContractorUser
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless(
            $user?->isAdmin() === true || $user?->isContractorUser() === true,
            Response::HTTP_FORBIDDEN,
            'Access denied.'
        );

        return $next($request);
    }
}
