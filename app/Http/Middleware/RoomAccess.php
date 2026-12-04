<?php

namespace App\Http\Middleware;

use App\Exceptions\RoomNotFoundException;
use App\Services\RoomCookie;
use App\Services\RoomPlayers;
use App\Services\RoomStore;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Untuk semua route game/{roomCode}/...: room-nya harus ada, dan browser ini harus jadi salah satu pemainnya
 * (token di cookie cocok dengan tokenHash salah satu pemain). Kalau tidak, kembali ke main menu.
 * Hasilnya disimpan di $request->attributes: 'room' (data room, untuk endpoint yang hanya membaca) dan 'playerId'.
 */
class RoomAccess
{
    public const NOT_A_PLAYER = 'Kamu tidak terdaftar di room ini.';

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

        $playerId = ($cookie !== null && $cookie['code'] === $code) ? RoomPlayers::findByToken($room, $cookie['token']) : null;
        if ($playerId === null) {
            if ($cookie !== null && $cookie['code'] === $code) {
                // Misal sudah dikeluarkan host, atau room lama dari sebelum fase 2
                RoomCookie::forget();
            }
            return $this->deny($request, self::NOT_A_PLAYER, 403);
        }

        $request->attributes->set('room', $room);
        $request->attributes->set('playerId', $playerId);
        View::share('currentRoom', [
            'code' => $code,
            'name' => (string) ($room['roomName'] ?? $code),
            'playerId' => $playerId,
            'isHost' => (string) ($room['hostPlayerId'] ?? '') === $playerId,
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
