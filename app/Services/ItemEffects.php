<?php

namespace App\Services;

/**
 * Efek item Toko di dalam room. Semua fungsi mengubah $room langsung, jadi harus dipanggil di dalam
 * RoomStore::mutate() (biasanya dari GameController).
 *
 * Data per pemain (diisi saat game dimulai, lihat initPlayers):
 * - items: [key item => jumlah] = item yang sedang dipegang (rahasia, tidak pernah dikirim ke browser pemain lain);
 * - spent: total poin yang sudah dibelanjakan;
 * - effects: efek yang sedang menunggu giliran pemain itu:
 *   - buff: safety_net | double_point | double_point_kw | null (hanya 1 sekaligus);
 *   - half: id pemain yang memakai Half Point padanya, atau null.
 *
 * Efek dipakai habis saat giliran pemain itu "selesai": tebak huruf, tebak kalimat, atau waktu habis.
 * Giliran yang dilewati (offline) tidak dihitung, jadi efeknya menunggu giliran berikutnya.
 */
class ItemEffects
{
    // Item yang efeknya sudah ada di kode. Item lain di config/shop.php diabaikan.
    public const SUPPORTED = ['safety_net', 'double_point', 'double_point_kw', 'half_point'];

    // Hasil efek pada satu tebakan (untuk notifikasi dan ringkasan game over)
    public const RESULT_DOUBLE = 'double';                 // poin x2
    public const RESULT_HALVED = 'halved';                 // poin x0.5
    public const RESULT_SAVED = 'saved';                   // pengurangan poin dibatalkan (Safety Net)
    public const RESULT_FAILED = 'failed';                 // Double Point KW tidak jalan (poin x1)
    public const RESULT_DOUBLE_PENALTY = 'double_penalty'; // Double Point KW saat salah: pengurangan x2
    public const RESULT_NONE = 'none';                     // hangus tanpa pengaruh

    // Data toko kosong untuk semua pemain, saat game dimulai
    public static function initPlayers(array &$room): void
    {
        foreach (array_keys($room['playersList'] ?? []) as $id) {
            $room['playersList'][$id]['items'] = [];
            $room['playersList'][$id]['spent'] = 0;
            $room['playersList'][$id]['effects'] = ['buff' => null, 'half' => null];
        }
    }

    public static function effects(array $player): array
    {
        $effects = is_array($player['effects'] ?? null) ? $player['effects'] : [];

        return [
            'buff' => is_string($effects['buff'] ?? null) ? $effects['buff'] : null,
            'half' => is_string($effects['half'] ?? null) ? $effects['half'] : null,
        ];
    }

    /**
     * Terapkan item yang dipakai $playerId. Mengembalikan pesan error kalau item tidak bisa dipakai sekarang
     * (item tidak berkurang), atau null kalau berhasil. Kepemilikan item dan aturan umum dicek pemanggil.
     */
    public static function apply(array &$room, string $playerId, string $key, ?string $targetId): ?string
    {
        $player = $room['playersList'][$playerId];
        $effects = self::effects($player);

        if (in_array($key, ShopItems::BUFF_ITEMS, true)) {
            if ($effects['buff'] !== null) {
                return 'Masih ada ' . ShopItems::name($effects['buff']) . ' yang aktif. Tunggu sampai giliranmu selesai.';
            }
            $effects['buff'] = $key;
            $room['playersList'][$playerId]['effects'] = $effects;

            return null;
        }

        if ($key === 'half_point') {
            $target = $targetId !== null ? ($room['playersList'][$targetId] ?? null) : null;
            if ($target === null || !empty($target['leftAt'])) {
                return 'Pilih pemain yang masih ada di game.';
            }
            if ($targetId === $playerId) {
                return 'Half Point tidak bisa dipakai ke diri sendiri.';
            }
            $targetEffects = self::effects($target);
            if ($targetEffects['half'] !== null) {
                return "{$target['name']} sudah terkena Half Point.";
            }
            $targetEffects['half'] = $playerId;
            $room['playersList'][$targetId]['effects'] = $targetEffects;

            return null;
        }

        return 'Item ini belum bisa dipakai.';
    }

    /**
     * Poin akhir tebakan (huruf / kalimat) $playerId setelah efek item, dan habiskan efeknya.
     * $base > 0 = tebakan benar, $base < 0 = salah. Faktor dikalikan (Double + Half = x1).
     * Mengembalikan ['points' => poin akhir, 'base' => $base, 'modifiers' => [['item' => key, 'result' => ...], ...]].
     */
    public static function applyGuessPoints(array &$room, string $playerId, int $base): array
    {
        $effects = self::effects($room['playersList'][$playerId] ?? []);
        $factor = 1.0;
        $modifiers = [];
        $correct = $base > 0;

        if ($effects['buff'] !== null) {
            $buff = $effects['buff'];
            $result = self::RESULT_NONE;

            if ($buff === 'double_point' && $correct) {
                $factor *= 2;
                $result = self::RESULT_DOUBLE;
            } elseif ($buff === 'double_point_kw') {
                if (!$correct) {
                    $factor *= 2;
                    $result = self::RESULT_DOUBLE_PENALTY;
                } elseif (random_int(0, 1) === 1) {
                    $factor *= 2;
                    $result = self::RESULT_DOUBLE;
                } else {
                    $result = self::RESULT_FAILED;
                }
            } elseif ($buff === 'safety_net' && !$correct) {
                $factor = 0.0;
                $result = self::RESULT_SAVED;
            }

            $modifiers[] = ['item' => $buff, 'result' => $result];
        }

        if ($effects['half'] !== null) {
            if ($correct) {
                $factor *= 0.5;
            }
            $modifiers[] = ['item' => 'half_point', 'result' => $correct ? self::RESULT_HALVED : self::RESULT_NONE, 'byPlayerId' => $effects['half']];
        }

        self::clearEffects($room, $playerId);

        return [
            'points' => (int) round($base * $factor),
            'base' => $base,
            'modifiers' => $modifiers,
        ];
    }

    /**
     * Giliran $playerId selesai tanpa tebakan (waktu habis): efeknya hangus tanpa pengaruh.
     * Mengembalikan daftar efek yang hangus (format sama dengan modifiers di applyGuessPoints).
     */
    public static function consumeTurnEffects(array &$room, string $playerId): array
    {
        $effects = self::effects($room['playersList'][$playerId] ?? []);
        $consumed = [];
        if ($effects['buff'] !== null) {
            $consumed[] = ['item' => $effects['buff'], 'result' => self::RESULT_NONE];
        }
        if ($effects['half'] !== null) {
            $consumed[] = ['item' => 'half_point', 'result' => self::RESULT_NONE, 'byPlayerId' => $effects['half']];
        }

        self::clearEffects($room, $playerId);

        return $consumed;
    }

    // Pemain keluar / dikeluarkan di tengah game: item dan efek padanya dibuang (efek yang dia pasang ke pemain lain tetap)
    public static function clearPlayer(array &$room, string $playerId): void
    {
        if (!isset($room['playersList'][$playerId])) {
            return;
        }
        $room['playersList'][$playerId]['items'] = [];
        self::clearEffects($room, $playerId);
    }

    private static function clearEffects(array &$room, string $playerId): void
    {
        if (isset($room['playersList'][$playerId]) && array_key_exists('effects', $room['playersList'][$playerId])) {
            $room['playersList'][$playerId]['effects'] = ['buff' => null, 'half' => null];
        }
    }
}
