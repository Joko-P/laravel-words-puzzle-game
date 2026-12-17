<?php

namespace App\Services;

/**
 * Katalog Toko dari config/shop.php: item, harga, dan data untuk browser.
 * Efek item di dalam game ada di ItemEffects.
 */
class ShopItems
{
    public const USE_ANY = 'any';
    public const USE_OWN_TURN = 'own_turn';
    public const TARGET_SELF = 'self';
    public const TARGET_OTHER = 'other';

    // Item yang memakai slot "buff" pemain (hanya 1 yang boleh aktif sekaligus)
    public const BUFF_ITEMS = ['safety_net', 'double_point', 'double_point_kw'];

    // Item urutan giliran: hanya saat giliran sendiri, dan maksimal 1 per giliran (Targeted Block tidak termasuk)
    public const TURN_ITEMS = ['reverse', 'block', 'shuffle'];

    /**
     * Semua item yang valid, key => data yang sudah dirapikan. Item dengan key yang efeknya belum ada di kode,
     * atau dengan data yang tidak lengkap, dilewati.
     */
    public static function all(): array
    {
        $groups = self::groups();
        $items = [];

        foreach ((array) config('shop.items', []) as $key => $item) {
            if (!is_string($key) || !in_array($key, ItemEffects::SUPPORTED, true) || !is_array($item)) {
                continue;
            }

            $group = (string) ($item['group'] ?? '');
            $items[$key] = [
                'key' => $key,
                'name' => (string) ($item['name'] ?? $key),
                'description' => (string) ($item['description'] ?? ''),
                'group' => isset($groups[$group]) ? $group : array_key_first($groups),
                'icon' => (string) ($item['icon'] ?? ''),
                'price' => $item['price'] ?? 0,
                'use' => ($item['use'] ?? self::USE_ANY) === self::USE_OWN_TURN ? self::USE_OWN_TURN : self::USE_ANY,
                'target' => ($item['target'] ?? self::TARGET_SELF) === self::TARGET_OTHER ? self::TARGET_OTHER : self::TARGET_SELF,
            ];
        }

        return $items;
    }

    public static function find(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    public static function name(string $key): string
    {
        return self::find($key)['name'] ?? $key;
    }

    // [key => judul], urutan kelompok di toko
    public static function groups(): array
    {
        $groups = array_filter((array) config('shop.groups', []), fn ($label, $key) => is_string($key) && is_string($label), ARRAY_FILTER_USE_BOTH);

        return $groups ?: ['bonus' => 'Item'];
    }

    /**
     * Harga item untuk pemain ini (dihitung server, browser hanya menampilkan perkiraan):
     * angka tetap, atau persentase dari skor pembeli (dibulatkan ke atas) dengan harga minimal.
     */
    public static function price(array $item, array $player): int
    {
        $price = $item['price'];
        if (is_array($price)) {
            $percent = max(0, (float) ($price['percent'] ?? 0));
            $min = max(0, (int) ($price['min'] ?? 0));
            $score = max(0, (int) ($player['score'] ?? 0));

            return max($min, (int) ceil($score * $percent / 100));
        }

        return max(0, (int) $price);
    }

    // Jumlah item yang sedang dipegang pemain
    public static function heldCount(array $player): int
    {
        return (int) array_sum(array_map('intval', (array) ($player['items'] ?? [])));
    }

    public static function maxItemsOptions(): array
    {
        $options = array_values(array_filter(array_map('intval', (array) config('shop.max_items_options', [])), fn ($n) => $n > 0));

        return $options ?: [3];
    }

    public static function defaultMaxItems(): int
    {
        $default = (int) config('shop.max_items_default', 3);
        $options = self::maxItemsOptions();

        return in_array($default, $options, true) ? $default : $options[0];
    }

    // Maks item yang boleh dipegang di room ini
    public static function maxItems(array $room): int
    {
        $max = (int) ($room['maxItems'] ?? 0);

        return $max > 0 ? $max : self::defaultMaxItems();
    }

    // Toko aktif di game yang sedang berjalan. Room yang dimulai sebelum ada toko tidak punya shopEnabled = tanpa toko.
    public static function enabledIn(array $room): bool
    {
        return ($room['shopEnabled'] ?? false) === true;
    }

    // Pengaturan Reveal: ['percent' => persen huruf yang dibuka, 'max' => maksimal huruf]
    public static function revealSettings(): array
    {
        $settings = (array) config('shop.reveal_settings', []);

        return [
            'percent' => max(1, (int) ($settings['percent'] ?? 20)),
            'max' => max(1, (int) ($settings['max'] ?? 4)),
        ];
    }

    // Jumlah huruf yang dibuka Reveal untuk kalimat dengan $letterCount huruf/angka
    public static function revealAmount(int $letterCount): int
    {
        $settings = self::revealSettings();

        return min($settings['max'], max(1, (int) ceil($letterCount * $settings['percent'] / 100)));
    }

    /**
     * Bagian-bagian roda Steal yang valid, urut seperti di config:
     * [['label', 'points' => int|null, 'percent' => float|null, 'weight' => int], ...]
     */
    public static function stealWheel(): array
    {
        $slices = [];
        foreach ((array) config('shop.steal_wheel', []) as $slice) {
            if (!is_array($slice) || (int) ($slice['weight'] ?? 0) <= 0) {
                continue;
            }
            $percent = isset($slice['percent']) ? max(0, (float) $slice['percent']) : null;
            $slices[] = [
                'label' => (string) ($slice['label'] ?? ''),
                'points' => $percent === null ? max(0, (int) ($slice['points'] ?? 0)) : null,
                'percent' => $percent,
                'weight' => (int) $slice['weight'],
            ];
        }

        return $slices ?: [['label' => '0', 'points' => 0, 'percent' => null, 'weight' => 1]];
    }

    /**
     * Putar roda Steal (di server). Mengembalikan ['slice' => index, 'label' => ..., 'amount' => poin menurut roda]
     * untuk target dengan skor $targetScore. Belum dibatasi skor target (itu urusan pemanggil).
     */
    public static function spinStealWheel(int $targetScore): array
    {
        $slices = self::stealWheel();
        $index = self::pickWeighted($slices);

        $slice = $slices[$index];
        $amount = $slice['percent'] !== null
            ? (int) ceil(max(0, $targetScore) * $slice['percent'] / 100)
            : (int) $slice['points'];

        return ['slice' => $index, 'label' => $slice['label'], 'amount' => $amount];
    }

    /**
     * Bagian-bagian roda "Double Point" (KW) yang valid, urut seperti di config:
     * [['label', 'factor' => float, 'weight' => int], ...]
     */
    public static function kwWheel(): array
    {
        $slices = [];
        foreach ((array) config('shop.kw_wheel', []) as $slice) {
            if (!is_array($slice) || (int) ($slice['weight'] ?? 0) <= 0 || (float) ($slice['factor'] ?? 0) <= 0) {
                continue;
            }
            $slices[] = [
                'label' => (string) ($slice['label'] ?? ''),
                'factor' => (float) $slice['factor'],
                'weight' => (int) $slice['weight'],
            ];
        }

        return $slices ?: [
            ['label' => '×2', 'factor' => 2.0, 'weight' => 1],
            ['label' => '×1', 'factor' => 1.0, 'weight' => 1],
        ];
    }

    // Putar roda "Double Point" (KW) di server: ['slice' => index, 'label' => ..., 'factor' => pengali poin]
    public static function spinKwWheel(): array
    {
        $slices = self::kwWheel();
        $index = self::pickWeighted($slices);

        return ['slice' => $index, 'label' => $slices[$index]['label'], 'factor' => $slices[$index]['factor']];
    }

    // Index bagian roda yang terpilih, dengan peluang sesuai weight masing-masing
    private static function pickWeighted(array $slices): int
    {
        $roll = random_int(1, array_sum(array_column($slices, 'weight')));
        foreach ($slices as $i => $slice) {
            $roll -= $slice['weight'];
            if ($roll <= 0) {
                return $i;
            }
        }

        return 0;
    }

    /**
     * Katalog untuk browser (tanpa apa pun yang rahasia). price: angka tetap, atau {percent, min} supaya browser bisa
     * menghitung perkiraannya sendiri dari skor terbaru.
     */
    public static function catalogForBrowser(): array
    {
        $groups = self::groups();
        $items = array_values(array_map(fn ($item) => [
            'key' => $item['key'],
            'name' => $item['name'],
            'description' => $item['description'],
            'group' => $item['group'],
            'icon' => $item['icon'] !== '' ? asset($item['icon']) : null,
            'price' => is_array($item['price'])
                ? ['percent' => (float) ($item['price']['percent'] ?? 0), 'min' => (int) ($item['price']['min'] ?? 0)]
                : max(0, (int) $item['price']),
            'use' => $item['use'],
            'target' => $item['target'],
        ], self::all()));

        // Urutkan sesuai urutan kelompok di config
        $groupOrder = array_flip(array_keys($groups));
        usort($items, fn ($a, $b) => ($groupOrder[$a['group']] ?? 99) <=> ($groupOrder[$b['group']] ?? 99));

        return [
            'groups' => array_map(fn ($key, $label) => ['key' => $key, 'label' => $label], array_keys($groups), $groups),
            'items' => $items,
            'reveal' => self::revealSettings(),
            // Hanya untuk menggambar roda; hasil putaran selalu dari server
            'stealWheel' => array_map(fn ($slice) => ['label' => $slice['label'], 'weight' => $slice['weight']], self::stealWheel()),
            'kwWheel' => array_map(fn ($slice) => ['label' => $slice['label'], 'weight' => $slice['weight'], 'factor' => $slice['factor']], self::kwWheel()),
        ];
    }
}
