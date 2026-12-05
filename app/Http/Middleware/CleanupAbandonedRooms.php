<?php

namespace App\Http\Middleware;

use App\Services\PackImages;
use App\Services\RoomStore;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Pembersihan room lama tanpa cron: ikut berjalan saat halaman (GET, bukan AJAX) dibuka.
 * Dijalankan di terminate(), yaitu setelah response dikirim, jadi pengunjungnya tidak ikut menunggu
 * (di php-fpm; di `php artisan serve` request berikutnya yang menunggu sebentar).
 * RoomStore::cleanupIfDue() sendiri membatasi agar paling sering sekali tiap beberapa menit.
 */
class CleanupAbandonedRooms
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (!$request->isMethod('GET') || $request->ajax()) {
            return;
        }

        try {
            RoomStore::cleanupIfDue();
            // Gambar pack yang diunggah tapi tidak pernah disimpan (form ditinggal)
            PackImages::cleanupIfDue();
        } catch (Throwable $e) {
            Log::warning('Pembersihan room gagal: ' . $e->getMessage());
        }
    }
}
