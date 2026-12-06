<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keluarkan sesi lama setelah password akun diganti (oleh pemiliknya di Pengaturan, atau oleh admin).
 *
 * Session menyimpan sidik jari hash password saat itu. Kalau password di file akun sudah berubah, sesi ini
 * dikeluarkan dari akun dengan diam-diam dan request tetap jalan sebagai tamu. Jadi pemain yang sedang main
 * di room tidak terlempar dari halamannya; halaman yang butuh akun lalu meminta masuk lagi (middleware auth).
 * Mirip AuthenticateSession bawaan Laravel, tapi yang itu melempar ke halaman login di semua halaman.
 *
 * "Ingat saya" di perangkat lain sudah mati sendiri, karena rememberToken akun ikut diganti (lihat UserStore).
 * Didaftarkan di grup web dan diletakkan sebelum middleware auth (bootstrap/app.php).
 */
class LogoutOnPasswordChange
{
    private const SESSION_KEY = 'account_password_mac';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession() && ($user = Auth::user()) !== null) {
            $stored = $request->session()->get(self::SESSION_KEY);
            $current = self::mac($user);

            if (!is_string($stored)) {
                $request->session()->put(self::SESSION_KEY, $current);
            } elseif (!hash_equals($stored, $current)) {
                // Hanya perangkat ini yang keluar (logout() biasa juga mengganti rememberToken)
                Auth::guard()->logoutCurrentDevice();
                $request->session()->forget(self::SESSION_KEY);
                $request->session()->migrate(true);
            }
        }

        return $next($request);
    }

    /**
     * Simpan sidik jari password yang baru di sesi ini, setelah pemiliknya sendiri mengganti password,
     * supaya perangkat yang dipakai untuk mengganti tetap masuk.
     */
    public static function remember(Request $request, Authenticatable $user): void
    {
        $request->session()->put(self::SESSION_KEY, self::mac($user));
    }

    private static function mac(Authenticatable $user): string
    {
        return hash_hmac('sha256', (string) $user->getAuthPassword(), (string) config('app.key'));
    }
}
