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

    // Pilihan jumlah pemain maksimal saat membuat room. Room lama tanpa "maxPlayers" dianggap MAX_PLAYERS_LIMIT.
    public const MAX_PLAYERS_OPTIONS = [2, 4, 6, 8, 12, 16, 20, 24];
    public const MAX_PLAYERS_DEFAULT = 8;
    public const MAX_PLAYERS_LIMIT = 24;

    public static function maxPlayers(array $room): int
    {
        $max = $room['maxPlayers'] ?? null;

        return in_array($max, self::MAX_PLAYERS_OPTIONS, true) ? $max : self::MAX_PLAYERS_LIMIT;
    }

    // Jumlah pemain yang masih ada di room (yang keluar / dikeluarkan di tengah game tidak dihitung)
    public static function activeCount(array $room): int
    {
        return count(array_filter($room['playersList'] ?? [], fn ($player) => empty($player['leftAt'])));
    }

    public static function isFull(array $room): bool
    {
        return self::activeCount($room) >= self::maxPlayers($room);
    }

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

    // $userId: akun yang sedang login (lihat UserStore), null untuk tamu
    public static function make(array $room, string $name, string $profilePicID, string $token, ?string $userId = null): array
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
            'userId' => $userId,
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
     * dan yang belum keluar dari game. Kalau $onlineIds diberikan, pemain yang online didahulukan.
     * Null kalau tidak ada.
     */
    public static function nextHost(array $room, ?string $exceptId, ?array $onlineIds = null): ?string
    {
        $fallback = null;
        foreach ($room['playersList'] ?? [] as $id => $player) {
            if ((string) $id === $exceptId || !empty($player['leftAt'])) {
                continue;
            }
            if ($onlineIds === null || in_array((string) $id, $onlineIds, true)) {
                return (string) $id;
            }
            $fallback ??= (string) $id;
        }

        return $fallback;
    }

    /**
     * Berapa detik tanpa polling sebelum pemain dianggap offline. Selalu lebih lama dari polling tab yang
     * tidak terlihat (5x interval), supaya pemain yang sekadar pindah tab tidak ikut dianggap offline.
     */
    public static function offlineAfterSeconds(): int
    {
        $hiddenPollSeconds = (int) ceil(max(250, (int) config('game.poll_interval_ms')) * 5 / 1000);

        return max(10, (int) config('game.player_offline_after_seconds'), $hiddenPollSeconds + 5);
    }

    /**
     * Id pemain yang masih di room (belum keluar) dan terlihat dalam offlineAfterSeconds() terakhir.
     * $lastSeen = RoomStore::lastSeen().
     */
    public static function onlineIds(array $room, array $lastSeen): array
    {
        $since = time() - self::offlineAfterSeconds();
        $online = [];
        foreach ($room['playersList'] ?? [] as $id => $player) {
            if (empty($player['leftAt']) && isset($lastSeen[(string) $id]) && $lastSeen[(string) $id] >= $since) {
                $online[] = (string) $id;
            }
        }

        return $online;
    }

    // Satu pemain, tanpa hash token, dengan URL avatar untuk browser ini.
    // Isi tas Toko Item (items) dan total belanja (spent) rahasia, yang dikirim hanya jumlah itemnya (itemCount).
    public static function forBrowser(array $player, ?string $hostId): array
    {
        $player['itemCount'] = ShopItems::heldCount($player);
        unset($player['tokenHash'], $player['userId'], $player['items'], $player['spent']);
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
