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
 *   - half: id pemain yang memakai Half Point padanya, atau null;
 *   - block: id pemain yang memblok giliran berikutnya (Block / Targeted Block), atau null.
 *
 * buff dan half dipakai habis saat giliran pemain itu "selesai": tebak huruf, tebak kalimat, atau waktu habis.
 * Giliran yang dilewati (offline atau diblok) tidak dihitung, jadi efeknya menunggu giliran berikutnya.
 * block dipakai habis saat giliran sampai ke pemain itu (GameController::consumeBlocksAtTurnStart).
 */
class ItemEffects
{
    // Item yang efeknya sudah ada di kode. Item lain di config/shop.php diabaikan.
    public const SUPPORTED = ['reverse', 'block', 'shuffle', 'targeted_block', 'safety_net', 'double_point', 'double_point_kw', 'half_point', 'steal', 'reveal'];

    // Hasil efek pada satu tebakan (untuk notifikasi dan ringkasan game over)
    public const RESULT_DOUBLE = 'double';                 // poin x2
    public const RESULT_HALVED = 'halved';                 // poin x0.5
    public const RESULT_SAVED = 'saved';                   // pengurangan poin dibatalkan (Safety Net)
    public const RESULT_FAILED = 'failed';                 // roda Double Point KW berhenti di x1
    public const RESULT_DOUBLE_PENALTY = 'double_penalty'; // Double Point KW saat salah: pengurangan x2
    public const RESULT_NONE = 'none';                     // hangus tanpa pengaruh

    // Data toko kosong untuk semua pemain, saat game dimulai
    public static function initPlayers(array &$room): void
    {
        foreach (array_keys($room['playersList'] ?? []) as $id) {
            $room['playersList'][$id]['items'] = [];
            $room['playersList'][$id]['spent'] = 0;
            $room['playersList'][$id]['effects'] = ['buff' => null, 'half' => null, 'block' => null];
        }
    }

    public static function effects(array $player): array
    {
        $effects = is_array($player['effects'] ?? null) ? $player['effects'] : [];

        return [
            'buff' => is_string($effects['buff'] ?? null) ? $effects['buff'] : null,
            'half' => is_string($effects['half'] ?? null) ? $effects['half'] : null,
            'block' => is_string($effects['block'] ?? null) ? $effects['block'] : null,
        ];
    }

    // Pasang blok pada $targetId (Block / Targeted Block). Error kalau pemain itu sudah punya blok yang menunggu.
    public static function placeBlock(array &$room, string $playerId, string $targetId): ?string
    {
        $target = $room['playersList'][$targetId] ?? null;
        if ($target === null || !empty($target['leftAt'])) {
            return 'Pilih pemain yang masih ada di game.';
        }
        if ($targetId === $playerId) {
            return 'Tidak bisa memblok diri sendiri.';
        }
        $targetEffects = self::effects($target);
        if ($targetEffects['block'] !== null) {
            return "{$target['name']} sudah akan diblok.";
        }
        $targetEffects['block'] = $playerId;
        $room['playersList'][$targetId]['effects'] = $targetEffects;

        return null;
    }

    // Blok pada $playerId dipakai habis (gilirannya baru saja dilewati). Mengembalikan id pemain yang memblok, atau null.
    public static function takeBlock(array &$room, string $playerId): ?string
    {
        $effects = self::effects($room['playersList'][$playerId] ?? []);
        if ($effects['block'] === null) {
            return null;
        }
        $by = $effects['block'];
        $effects['block'] = null;
        $room['playersList'][$playerId]['effects'] = $effects;

        return $by;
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

        if ($key === 'targeted_block') {
            return $targetId !== null ? self::placeBlock($room, $playerId, $targetId) : 'Pilih pemain yang mau diblok.';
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
                } else {
                    // Tebakan benar: roda KW (config shop.kw_wheel) menentukan pengalinya. Semua layar melihat
                    // rodanya berputar ke bagian ini (jeda kw_spin, atau di popup ronde selesai).
                    $spin = ShopItems::spinKwWheel();
                    $factor *= $spin['factor'];
                    $result = $spin['factor'] > 1 ? self::RESULT_DOUBLE
                        : ($spin['factor'] < 1 ? self::RESULT_HALVED : self::RESULT_FAILED);
                    $modifiers[] = ['item' => $buff, 'result' => $result, 'slice' => $spin['slice'], 'sliceLabel' => $spin['label'], 'factor' => $spin['factor']];
                    $buff = null; // sudah dicatat di atas
                }
            } elseif ($buff === 'safety_net' && !$correct) {
                $factor = 0.0;
                $result = self::RESULT_SAVED;
            }

            if ($buff !== null) {
                $modifiers[] = ['item' => $buff, 'result' => $result];
            }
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

    // Pemain keluar / dikeluarkan di tengah game: item dan semua efek padanya dibuang (efek yang dia pasang ke pemain lain tetap)
    public static function clearPlayer(array &$room, string $playerId): void
    {
        if (!isset($room['playersList'][$playerId])) {
            return;
        }
        $room['playersList'][$playerId]['items'] = [];
        if (array_key_exists('effects', $room['playersList'][$playerId])) {
            $room['playersList'][$playerId]['effects'] = ['buff' => null, 'half' => null, 'block' => null];
        }
    }

    // Giliran selesai: buff dan half hangus. Blok tetap menunggu (dipakai saat giliran berikutnya sampai ke pemain ini).
    private static function clearEffects(array &$room, string $playerId): void
    {
        if (isset($room['playersList'][$playerId]) && array_key_exists('effects', $room['playersList'][$playerId])) {
            $block = self::effects($room['playersList'][$playerId])['block'];
            $room['playersList'][$playerId]['effects'] = ['buff' => null, 'half' => null, 'block' => $block];
        }
    }
}
