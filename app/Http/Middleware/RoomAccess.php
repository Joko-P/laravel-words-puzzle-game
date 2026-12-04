<?php

namespace App\Http\Middleware;

use App\Exceptions\RoomNotFoundException;
use App\Services\RoomCookie;
use App\Services\RoomStore;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Untuk semua route game/{roomCode}/...: room-nya harus ada, dan browser ini harus terdaftar di room itu
 * (token di cookie cocok). Kalau tidak, kembali ke main menu.
 * Data room yang dibaca di sini disimpan di $request->attributes 'room', untuk endpoint yang hanya membaca.
 */
class RoomAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $code = (string) $request->route('roomCode');
        $room = RoomStore::read($code);
        $cookie = RoomCookie::read($request);

        if ($room === null) {
            if ($cookie !== null && $cookie['code'] === $code) {
                RoomCookie::forget();
            }
            return $this->deny($request, RoomNotFoundException::MESSAGE, 404);
        }

        if ($cookie === null || $cookie['code'] !== $code || !RoomStore::checkOwner($room, $cookie['token'])) {
            return $this->deny($request, 'Kamu tidak terdaftar di room ini.', 403);
        }

        $request->attributes->set('room', $room);
        View::share('currentRoom', [
            'code' => $code,
            'name' => (string) ($room['roomName'] ?? $code),
        ]);

        return $next($request);
    }

    private function deny(Request $request, string $message, int $status): Response
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['error' => $message], $status);
        }

        return redirect()->route('main-menu')->withErrors(['error' => $message]);
    }
}
