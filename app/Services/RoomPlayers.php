<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Data pemain di dalam room: membuat entry baru, mencari pemain dari token cookie, aturan nama / avatar,
 * dan versi aman untuk dikirim ke browser (tanpa hash token).
 *
 * Entry pemain: {id, name, profilePicID, score, order, tokenHash, joinedAt, leftAt?}
 * - tokenHash = sha256 dari token di cookie tk_room browser pemain itu. Dihapus saat pemain keluar di tengah game.
 * - profilePicPath tidak disimpan, tapi dibuat ulang tiap kali dikirim (lihat forBrowser), karena URL-nya
 *   tergantung alamat yang dipakai browser masing-masing (localhost di PC host, IP LAN di HP pemain lain).
 */
class RoomPlayers
{
    public const NAME_MAX = 20;

    // Dipakai saat buat room dan gabung room
    public static function validationRules(): array
    {
        return [
            'playerName' => ['required', 'string', 'max:' . self::NAME_MAX, 'regex:/^[\w\- ]+$/'],
            'profilePicID' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    if (!is_string($value) || Emoji::find($value) === null) {
                        $fail('Avatar yang dipilih tidak ditemukan.');
                    }
                },
            ],
        ];
    }

    public static function validationMessages(): array
    {
        return [
            'playerName.required' => 'Nama kamu wajib diisi.',
            'playerName.max' => 'Nama kamu maksimal ' . self::NAME_MAX . ' karakter.',
            'playerName.regex' => 'Nama kamu hanya boleh berisi huruf, angka, spasi, - dan _.',
            'profilePicID.required' => 'Pilih avatar dulu.',
        ];
    }

    // Rapikan nama sebelum divalidasi: buang spasi di awal / akhir dan spasi ganda
    public static function cleanName($name): string
    {
        return trim(preg_replace('/\s+/', ' ', (string) $name));
    }

    public static function make(array $room, string $name, string $profilePicID, string $token): array
    {
        do {
            $id = (string) Str::uuid();
        } while (isset($room['playersList'][$id]));

        return [
            'id' => $id,
            'name' => $name,
            'profilePicID' => $profilePicID,
            'score' => 0,
            'order' => null,
            'tokenHash' => RoomStore::hashToken($token),
            'joinedAt' => now('Asia/Jakarta')->toDateTimeString(),
        ];
    }

    // Id pemain yang token-nya cocok dengan token cookie, atau null
    public static function findByToken(array $room, ?string $token): ?string
    {
        if ($token === null || $token === '') {
            return null;
        }

        $hash = RoomStore::hashToken($token);
        foreach ($room['playersList'] ?? [] as $id => $player) {
            if (!empty($player['tokenHash']) && hash_equals((string) $player['tokenHash'], $hash)) {
                return (string) $id;
            }
        }

        return null;
    }

    // Nama dibandingkan tanpa beda huruf besar / kecil, supaya tidak ada "Budi" dan "budi" di room yang sama
    public static function nameTaken(array $room, string $name): bool
    {
        foreach ($room['playersList'] ?? [] as $player) {
            if (mb_strtolower((string) $player['name']) === mb_strtolower($name)) {
                return true;
            }
        }

        return false;
    }

    public static function takenAvatars(array $room): array
    {
        return array_values(array_map(fn ($player) => (string) ($player['profilePicID'] ?? ''), $room['playersList'] ?? []));
    }

    public static function avatarTaken(array $room, string $profilePicID): bool
    {
        return in_array($profilePicID, self::takenAvatars($room), true);
    }

    /**
     * Host pengganti: pemain yang paling dulu bergabung (urutan playersList), selain $exceptId,
     * dan yang belum keluar dari game. Null kalau tidak ada.
     */
    public static function nextHost(array $room, ?string $exceptId): ?string
    {
        foreach ($room['playersList'] ?? [] as $id => $player) {
            if ((string) $id !== $exceptId && empty($player['leftAt'])) {
                return (string) $id;
            }
        }

        return null;
    }

    // Satu pemain, tanpa hash token, dengan URL avatar untuk browser ini
    public static function forBrowser(array $player, ?string $hostId): array
    {
        unset($player['tokenHash']);
        $player['profilePicPath'] = asset(Emoji::path((string) ($player['profilePicID'] ?? '')) ?? '');
        $player['isHost'] = $hostId !== null && (string) ($player['id'] ?? '') === $hostId;

        return $player;
    }

    // Seluruh playersList (key tetap id pemain) untuk dikirim ke browser
    public static function listForBrowser(array $room): array
    {
        $hostId = isset($room['hostPlayerId']) ? (string) $room['hostPlayerId'] : null;

        return array_map(fn ($player) => self::forBrowser($player, $hostId), $room['playersList'] ?? []);
    }
}
