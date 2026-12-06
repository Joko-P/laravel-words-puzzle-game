<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Halaman admin (/admin/...): hanya akun dengan "role": "admin" di file akunnya (lihat UserStore).
 * Dipakai setelah middleware auth, jadi tamu sudah diminta masuk lebih dulu.
 */
class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->user()?->isAdmin()) {
            if ($request->expectsJson()) {
                return response()->json(['error' => 'Halaman ini hanya untuk admin.'], 403);
            }
            return redirect()->route('main-menu')->withErrors(['error' => 'Halaman ini hanya untuk admin.']);
        }

        return $next($request);
    }
}
