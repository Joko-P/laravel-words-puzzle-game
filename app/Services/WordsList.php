<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * Format words list (storage/app/words-list/*.json):
 *
 * {
 *     "name": "Nama Pack",
 *     "description": "Opsional, teks biasa (tanpa HTML), tampil di lobby",
 *     "author": "Opsional, nama pembuat pack",
 *     "authorId": "Hanya pack buatan pemain: id akun pembuatnya (nama yang tampil diambil dari akunnya)",
 *     "verified": true,
 *     "tags": ["opsional", "untuk pencarian"],
 *     "icon": "Opsional, misal images/pack-icons/<pack id>.png (di folder public/)",
 *     "iconColor": "#FFFFFF",
 *     "iconBackground": "#198754",
 *     "words": {
 *         "<id unik, misal UUID>": {
 *             "word": "KALIMAT",
 *             "hints": ["hint 1", {"text": "hint 2 dengan harga sendiri", "penalty": 15}],
 *             "desc": "Opsional, boleh pakai <b>tebal</b>, <i>miring</i>, <u>garis bawah</u>, <s>coret</s>, <a href='https://...'>link</a>",
 *             "image": "Opsional, misal images/words-images/<pack id>/<word id>.jpg (di folder public/)"
 *         }
 *     }
 * }
 *
 * Semua field selain "name" dan "words" opsional. Tanpa "icon", ikon pack berupa huruf pertama namanya
 * dengan warna iconColor di atas iconBackground (kalau tidak diisi, warnanya dipilih dari id pack).
 * Hint boleh berupa teks biasa (harganya hint_penalty di config/game.php), atau {"text", "penalty"} untuk harga sendiri.
 *
 * Format lama ("words": ["KALIMAT", ...]) masih bisa dibaca; id-nya dibuat otomatis dan hints-nya kosong.
 * Semua pack dinormalisasi ke bentuk: [id => ['id' => ..., 'word' => ..., 'hints' => [...], 'hintPenalties' => [...]]].
 */
class WordsList
{
    protected static string $folder = 'app/words-list';

    // Warna latar ikon huruf kalau pack tidak mengisi iconBackground (dipilih dari id pack, jadi selalu sama).
    // Pack buatan pemain mendapat salah satunya secara acak saat pertama kali disimpan (lihat UserPacks).
    public const ICON_BACKGROUNDS = ['#0D6EFD', '#6610F2', '#6F42C1', '#D63384', '#DC3545', '#FD7E14', '#198754', '#20C997', '#0DCAF0', '#495057', '#FFC107'];

    // Batas panjang data pack yang tampil di lobby. Nama dan deskripsi memakai batas form "Unggah Pack Kata!"
    // (PackSubmission), supaya pack buatan pemain tidak terpotong saat dimuat.
    private const NAME_MAX = PackSubmission::NAME_MAX;
    private const DESCRIPTION_MAX = PackSubmission::DESCRIPTION_MAX;
    private const AUTHOR_MAX = 40;
    private const TAG_MAX = 20;
    private const TAGS_MAX = 8;
    private const HINT_PENALTY_MAX = 1000;
    // Alasan admin menyembunyikan pack (lihat "hidden" di normalizePackMeta)
    public const HIDDEN_REASON_MAX = 500;

    // Hasil all() untuk request ini, karena semua file pack dibaca dan diparse setiap kali
    private static ?object $cache = null;

    // Nama tampilan pembuat pack per id akun, untuk request ini
    private static array $authorNames = [];

    // Lupakan cache (setelah pack dibuat / diubah / dihapus di request yang sama)
    public static function forget(): void
    {
        self::$cache = null;
    }

    public static function all(): object
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $path = storage_path(self::$folder);
        $lists = [];
        foreach (File::files($path) as $file) {
            if (strtolower($file->getExtension()) !== 'json') {
                continue;
            }

            $id = pathinfo($file, PATHINFO_FILENAME);
            $words_set = json_decode(File::get($file), true);

            // Pack yang rusak (JSON tidak valid, tidak ada "words", atau "words" kosong) dilewati
            // supaya lobby tidak error 500. Nama file-nya dicatat di log (storage/logs).
            if (!is_array($words_set) || empty($words_set['words']) || !is_array($words_set['words'])) {
                Log::warning("Words list '{$file->getFilename()}' dilewati: JSON tidak valid, atau \"words\" tidak ada / kosong.", [
                    'json_error' => json_last_error_msg(),
                ]);
                continue;
            }

            $words = self::normalizeWords($words_set['words'], $file->getFilename());
            if (empty($words)) {
                Log::warning("Words list '{$file->getFilename()}' dilewati: tidak ada kalimat yang valid.");
                continue;
            }

            $lists[$id] = self::normalizePackMeta($words_set, (string) $id) + ['words' => $words];
        }

        // Urut nama (A-Z), supaya daftar pack di lobby selalu sama urutannya
        uasort($lists, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return self::$cache = collect($lists);
    }

    /**
     * Data pack untuk ditampilkan di lobby, TANPA kalimat-kalimatnya (jawaban tidak boleh sampai ke browser).
     * $ids null = semua pack; kalau diisi, hanya pack itu (urut sesuai $ids, id yang tidak ada dilewati).
     */
    public static function summaries(?array $ids = null): array
    {
        $packs = self::all();
        $ids ??= $packs->keys()->all();

        $result = [];
        foreach ($ids as $id) {
            $pack = $packs[(string) $id] ?? null;
            if ($pack === null) {
                continue;
            }

            $result[] = [
                'id' => (string) $id,
                'name' => $pack['name'],
                'description' => $pack['description'],
                // authorId sengaja tidak ikut (id akun tidak dikirim ke browser)
                'author' => $pack['author'],
                'verified' => $pack['verified'],
                'tags' => $pack['tags'],
                'wordCount' => count($pack['words']),
                'icon' => $pack['icon'],
            ];
        }

        return $result;
    }

    /**
     * Jumlah kalimat berbeda dari beberapa pack sekaligus (kalimat yang sama di dua pack dihitung sekali),
     * sama seperti saat game dimulai. Dipakai untuk batas jumlah ronde.
     */
    public static function uniqueWordCount(array $ids): int
    {
        $packs = self::all();
        $words = [];
        foreach ($ids as $id) {
            foreach ($packs[(string) $id]['words'] ?? [] as $entry) {
                $words[$entry['word']] = true;
            }
        }

        return count($words);
    }

    /**
     * Apakah pack ini tidak boleh dipilih pemain ini sebagai host.
     * - Pack yang disembunyikan admin ("hidden") tidak bisa dipilih siapa pun, termasuk pembuatnya.
     * - Dengan game.hide_unverified_packs (config/game.php), pack yang belum diverifikasi hanya terlihat oleh pembuatnya.
     */
    public static function isHiddenFrom(array $pack, ?string $userId): bool
    {
        if ($pack['hidden'] ?? false) {
            return true;
        }
        if (!config('game.hide_unverified_packs') || $pack['verified']) {
            return false;
        }

        return $userId === null || $pack['authorId'] !== $userId;
    }

    // Id pack yang boleh dipilih pemain ini sebagai host
    public static function visibleIds(?string $userId): array
    {
        return self::all()->reject(fn ($pack) => self::isHiddenFrom($pack, $userId))->keys()->map(fn ($id) => (string) $id)->all();
    }

    public static function find(string $id): array
    {
        $lists = self::all();
        $word = $lists[$id] ?? [];

        return $word;
    }

    /**
     * Ubah satu entry kalimat (format baru maupun string format lama) ke bentuk standar.
     * Juga dipakai untuk data game yang sudah tersimpan di session sebelum format ini ada.
     */
    public static function normalizeEntry($entry, ?string $id = null): ?array
    {
        if (is_string($entry)) {
            $entry = ['word' => $entry];
        }

        if (!is_array($entry) || !isset($entry['word']) || !is_string($entry['word'])) {
            return null;
        }

        $word = strtoupper(preg_replace('/\s+/', ' ', trim($entry['word'])));

        // Dicek setelah dinormalisasi (huruf besar, spasi dirapikan), supaya berlaku untuk format lama
        // maupun baru. Karakter lain tidak bisa ditebak lewat tombol, jadi ronde-nya tidak bisa selesai.
        if ($word === '' || !preg_match('/^[A-Z0-9 ]+$/', $word)) {
            return null;
        }

        // Hint berupa teks, atau {"text": ..., "penalty": N} kalau harganya beda dari hint_penalty.
        // hintPenalties sejajar dengan hints: null = pakai harga default.
        $hints = [];
        $hintPenalties = [];
        foreach ((array) ($entry['hints'] ?? []) as $hint) {
            $penalty = null;
            if (is_array($hint)) {
                $rawPenalty = $hint['penalty'] ?? null;
                if (is_int($rawPenalty) && $rawPenalty >= 0 && $rawPenalty <= self::HINT_PENALTY_MAX) {
                    $penalty = $rawPenalty;
                }
                $hint = $hint['text'] ?? '';
            }
            $hint = is_string($hint) ? trim($hint) : '';
            if ($hint === '') {
                continue;
            }
            $hints[] = $hint;
            $hintPenalties[] = $penalty;
        }

        // "desc" dan "image" opsional, hanya dipakai untuk ringkasan di game over screen
        $optionalText = fn ($value) => (is_string($value) && trim($value) !== '') ? trim($value) : null;

        return [
            'id' => (string) ($id ?? $entry['id'] ?? 'legacy-' . md5($word)),
            'word' => $word,
            'hints' => $hints,
            'hintPenalties' => $hintPenalties,
            'desc' => $optionalText($entry['desc'] ?? null),
            'image' => $optionalText($entry['image'] ?? null),
        ];
    }

    /**
     * Ubah "desc" dari pack menjadi HTML yang aman untuk ditampilkan.
     * Semua teks di-escape dulu, lalu hanya tag ini yang dikembalikan:
     *   <b> <strong> <i> <em> <u> <s> <del> <br>, dan
     *   <a href='https://...'>teks</a> (petik satu atau dua, hanya http/https, dibuka di tab baru).
     * Tag lain (misal <script>, onclick, javascript:) tetap tampil sebagai teks biasa. Enter jadi baris baru.
     */
    public static function formatDescription(?string $desc): ?string
    {
        if (!is_string($desc) || trim($desc) === '') {
            return null;
        }

        $html = e(trim($desc));
        $html = preg_replace('#&lt;(/?)(b|strong|i|em|u|s|del)&gt;#i', '<$1$2>', $html);
        $html = preg_replace('#&lt;br\s*/?&gt;#i', '<br>', $html);
        $html = preg_replace_callback(
            '#&lt;a\s+href=(?:&quot;|&\#039;)(https?://[^\s<>]*?)(?:&quot;|&\#039;)\s*&gt;(.*?)&lt;/a&gt;#is',
            fn ($m) => '<a href="' . $m[1] . '" target="_blank" rel="noopener noreferrer">' . $m[2] . '</a>',
            $html
        );

        return nl2br($html, false);
    }

    /**
     * URL gambar untuk "image" di pack, misal "images/words-images/kartun-pack/ben_ten.jpg".
     * Hanya file gambar yang benar-benar ada di public/images/words-images/ yang diterima,
     * selain itu (path aneh, "../", file tidak ada) diabaikan saja.
     */
    public static function imageUrl(?string $image, string $folder = 'words-images'): ?string
    {
        if (!is_string($image)) {
            return null;
        }

        $image = ltrim(str_replace('\\', '/', trim($image)), '/');
        // .jfif sebenarnya file JPEG biasa (sering didapat dari "Save image as" di browser)
        if (!preg_match('#^images/' . preg_quote($folder, '#') . '/[A-Za-z0-9_\-/]+\.(jpe?g|jfif|png|webp|gif|svg)$#i', $image)
            || str_contains($image, '..')) {
            return null;
        }
        if (!is_file(public_path($image))) {
            return null;
        }

        return asset($image);
    }

    /**
     * Cari desc & image sebuah kalimat untuk ringkasan game over.
     * $packs adalah hasil all() (dimuat sekali saja). Kalau packId tidak ada (game lama), dicari dari teks kalimatnya.
     */
    public static function wordInfo(object $packs, ?string $packId, ?string $wordId, string $word): array
    {
        $entry = null;
        if ($packId !== null && $wordId !== null) {
            $entry = $packs[$packId]['words'][$wordId] ?? null;
        }
        if ($entry === null) {
            foreach ($packs as $pack) {
                $entry = collect($pack['words'])->firstWhere('word', $word);
                if ($entry !== null) {
                    break;
                }
            }
        }

        return [
            'descHtml' => self::formatDescription($entry['desc'] ?? null),
            'imageUrl' => self::imageUrl($entry['image'] ?? null),
        ];
    }

    /**
     * Data pack selain kalimatnya, sudah dirapikan. Semua teks di sini tampil di lobby lewat .text() (bukan HTML),
     * dan warna / path ikon dicek ketat karena dipakai di atribut style dan src.
     */
    private static function normalizePackMeta(array $pack, string $id): array
    {
        $text = function ($value, int $max): ?string {
            if (!is_string($value)) {
                return null;
            }
            // Baris baru boleh (deskripsi), spasi lain dirapikan
            $value = trim(preg_replace("/[^\S\n]+/u", ' ', str_replace("\r", '', $value)));
            return $value === '' ? null : mb_substr($value, 0, $max);
        };

        $name = $text($pack['name'] ?? null, self::NAME_MAX) ?? $id;

        // Pack buatan pemain: nama pembuatnya diambil dari akunnya (bisa berubah), "author" hanya cadangan
        $authorId = UserStore::isValidId($pack['authorId'] ?? null) ? $pack['authorId'] : null;
        $author = ($authorId !== null ? self::authorName($authorId) : null) ?? $text($pack['author'] ?? null, self::AUTHOR_MAX);

        $tags = [];
        foreach ((array) ($pack['tags'] ?? []) as $tag) {
            $tag = $text($tag, self::TAG_MAX);
            if ($tag !== null && !in_array(mb_strtolower($tag), array_map('mb_strtolower', $tags), true)) {
                $tags[] = $tag;
            }
        }

        return [
            'name' => $name,
            'description' => $text($pack['description'] ?? null, self::DESCRIPTION_MAX),
            'author' => $author !== null ? mb_substr($author, 0, self::AUTHOR_MAX) : null,
            'authorId' => $authorId,
            'updatedAt' => $text($pack['updatedAt'] ?? null, 30),
            // Hanya true yang benar-benar boolean ("true" sebagai teks tidak dihitung)
            'verified' => ($pack['verified'] ?? false) === true,
            // Disembunyikan admin (ditolak): tidak bisa dipilih siapa pun di lobby. Pembuatnya melihat alasannya
            // di Pack Kataku dan boleh memperbaikinya; hanya admin yang bisa menampilkannya lagi.
            'hidden' => ($pack['hidden'] ?? false) === true,
            'hiddenReason' => $text($pack['hiddenReason'] ?? null, self::HIDDEN_REASON_MAX),
            'hiddenAt' => $text($pack['hiddenAt'] ?? null, 30),
            'tags' => array_slice($tags, 0, self::TAGS_MAX),
            'icon' => self::packIcon($pack, $id, $name),
        ];
    }

    /**
     * Ikon pack: gambar dari "icon" (harus ada di public/images/pack-icons/), atau ikon huruf seperti foto profil
     * default akun Google: huruf pertama nama pack dengan warna teks dan latar.
     */
    private static function packIcon(array $pack, string $id, string $name): array
    {
        $hexColor = fn ($value) => (is_string($value) && preg_match('/^#[0-9A-Fa-f]{6}$/', $value)) ? strtoupper($value) : null;

        $background = $hexColor($pack['iconBackground'] ?? null)
            ?? self::ICON_BACKGROUNDS[crc32($id) % count(self::ICON_BACKGROUNDS)];
        // Tanpa iconColor, pilih hitam atau putih, mana yang lebih terbaca di atas latarnya
        $color = $hexColor($pack['iconColor'] ?? null) ?? (self::isLightColor($background) ? '#212529' : '#FFFFFF');

        $letter = preg_match('/[\p{L}\p{N}]/u', $name, $match) ? mb_strtoupper($match[0]) : '?';

        return [
            'url' => self::imageUrl(is_string($pack['icon'] ?? null) ? $pack['icon'] : null, 'pack-icons'),
            'letter' => $letter,
            'color' => $color,
            'background' => $background,
        ];
    }

    private static function authorName(string $userId): ?string
    {
        if (!array_key_exists($userId, self::$authorNames)) {
            $user = UserStore::find($userId);
            self::$authorNames[$userId] = is_string($user['displayName'] ?? null) ? $user['displayName'] : null;
        }

        return self::$authorNames[$userId];
    }

    // Kecerahan warna (rumus luminance sRGB sederhana), untuk memilih teks hitam / putih
    public static function isLightColor(string $hex): bool
    {
        [$r, $g, $b] = array_map('hexdec', str_split(substr($hex, 1), 2));

        return (0.299 * $r + 0.587 * $g + 0.114 * $b) > 160;
    }

    private static function normalizeWords(array $words, string $filename): array
    {
        $isLegacyList = array_is_list($words);
        $normalized = [];

        foreach ($words as $key => $entry) {
            $normalizedEntry = self::normalizeEntry($entry, $isLegacyList ? null : (string) $key);

            if ($normalizedEntry === null) {
                Log::warning("Words list '{$filename}': entry '{$key}' dilewati karena \"word\" tidak ada / kosong, atau berisi karakter selain A-Z, 0-9 dan spasi.");
                continue;
            }

            if (isset($normalized[$normalizedEntry['id']])) {
                Log::warning("Words list '{$filename}': id '{$normalizedEntry['id']}' dipakai lebih dari sekali, yang berikutnya dilewati.");
                continue;
            }

            $normalized[$normalizedEntry['id']] = $normalizedEntry;
        }

        return $normalized;
    }
}
