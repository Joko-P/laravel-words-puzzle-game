<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * Cookie yang mengingat room tempat browser ini bergabung: {"code": "K7QP2M", "token": "..."}.
 * Isinya dienkripsi Laravel (EncryptCookies). Room hanya menyimpan hash dari token-nya, di entry pemainnya (tokenHash).
 * Satu browser = satu pemain di satu room. Data game-nya sendiri ada di RoomStore, bukan di session.
 */
class RoomCookie
{
    public const NAME = 'tk_room';
    private const MINUTES = 60 * 24 * 7; // 7 hari

    /** @return array{code: string, token: string}|null */
    public static function read(Request $request): ?array
    {
        $raw = $request->cookie(self::NAME);
        $data = is_string($raw) ? json_decode($raw, true) : null;

        if (!is_array($data) || !RoomStore::isValidCode($data['code'] ?? null) || !is_string($data['token'] ?? null)) {
            return null;
        }

        return ['code' => $data['code'], 'token' => $data['token']];
    }

    public static function remember(string $code, string $token): void
    {
        Cookie::queue(self::NAME, json_encode(['code' => $code, 'token' => $token]), self::MINUTES);
    }

    public static function forget(): void
    {
        Cookie::queue(Cookie::forget(self::NAME));
    }
}
