<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class ActiveUser
{
    public function handle(Request $request, Closure $next): mixed
    {
        abort_unless($request->user()?->fresh()?->active, 403, __('Your account is inactive.'));

        return $next($request);
    }
}
