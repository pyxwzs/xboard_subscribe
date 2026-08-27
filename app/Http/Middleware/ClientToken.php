<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Auth;

class ClientToken
{
    public function handle($request, Closure $next)
    {
        $token = $request->input('token', $request->route('token'));
        if (empty($token)) {
            throw new ApiException('token is null', 403);
        }
        $user = User::where('token', $token)->first();
        if (!$user) {
            throw new ApiException('token is error', 403);
        }

        Auth::setUser($user);
        return $next($request);
    }
}
