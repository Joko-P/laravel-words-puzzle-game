<?php

use App\Http\Middleware\CleanupAbandonedRooms;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\LogoutOnPasswordChange;
use App\Http\Middleware\RoomAccess;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'roomAccess' => RoomAccess::class,
            'admin' => EnsureAdmin::class,
        ]);
        // Halaman yang butuh akun (misal manage-pack): tamu diarahkan ke main menu dengan modal "Masuk" terbuka,
        // lalu setelah masuk kembali ke halaman tadi (redirect()->intended() di AuthController)
        $middleware->redirectGuestsTo(fn (Request $request) => route('main-menu', ['login' => $request->is('manage-pack*') ? 'pack' : 1]));
        $middleware->web(append: [
            // Sesi yang password akunnya sudah diganti dikeluarkan dari akun (lihat LogoutOnPasswordChange)
            LogoutOnPasswordChange::class,
            // Hapus room yang sudah lama ditinggalkan, tanpa cron (lihat RoomStore::cleanupIfDue)
            CleanupAbandonedRooms::class,
        ]);
        // Harus jalan sebelum middleware auth, supaya sesi yang dikeluarkan tidak sempat lolos sebagai "sudah masuk"
        $middleware->prependToPriorityList(AuthenticatesRequests::class, LogoutOnPasswordChange::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
