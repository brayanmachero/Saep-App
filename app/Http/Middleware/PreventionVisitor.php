<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

class PreventionVisitor
{
    public function handle($request, Closure $next)
    {
        $id = $request->cookie('prevention_visitor');
        if (! is_string($id) || ! Str::isUuid($id)) {
            $id = (string) Str::uuid();
            Cookie::queue(cookie('prevention_visitor', $id, 60 * 24 * 365, '/prevencion', null, $request->isSecure(), true, false, 'lax'));
        }
        $request->attributes->set('prevention_visitor_hash', hash_hmac('sha256', $id, config('app.key')));
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
