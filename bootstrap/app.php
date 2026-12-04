<?php

use App\Http\Middleware\CleanupAbandonedRooms;
use App\Http\Middleware\RoomAccess;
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
        ]);
        // Hapus room yang sudah lama ditinggalkan, tanpa cron (lihat RoomStore::cleanupIfDue)
        $middleware->web(append: [
            CleanupAbandonedRooms::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
