<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Validasi isian form pack buatan pemain (dikirim sebagai JSON oleh halaman manage-pack), lalu menyusun
 * JSON pack-nya. Tidak ada isian yang langsung disimpan apa adanya: semua teks dirapikan, dicek, lalu
 * disusun ulang di build().
 *
 * Error dikembalikan per field dengan key sesuai posisi di form, misal "words.3.word" atau "words.0.hints.1.text",
 * supaya halaman bisa menandai baris yang salah.
 */
class PackSubmission
{
    public const NAME_MAX = 64;
    public const DESCRIPTION_MAX = 320;
    public const TAGS_MAX = 8;
    public const TAG_MAX = 18;
    public const WORDS_MIN = 5;
    public const WORDS_MAX = 200;
    public const WORD_MAX = 48;
    // Layar game membungkus baris tiap 16 kotak, jadi satu kata (dipisah spasi) tidak boleh lebih panjang
    public const WORD_PART_MAX = 16;
    public const WORD_DESC_MAX = 2048;
    public const HINTS_MAX = 5;
    public const HINT_MAX = 200;
    public const HINT_PENALTY_MAX = 1000;
    public const DESC_LINKS_MAX = 24;

    // Tag yang boleh dipakai di deskripsi kata (sama dengan yang dikembalikan WordsList::formatDescription)
    private const DESC_TAGS = ['b', 'strong', 'i', 'em', 'u', 's', 'del', 'br', 'a'];

    /**
     * @return array{errors: array<string, string>, data: ?array}
     */
    public static function validate(array $input, ?array $existing, string $userId): array
    {
        $errors = [];

        // ===== Data pack =====
        $name = self::cleanLine(self::str($input['name'] ?? null));
        if ($name === '') {
            $errors['name'] = 'Nama pack wajib diisi.';
        } elseif (mb_strlen($name) > self::NAME_MAX) {
            $errors['name'] = 'Nama pack maksimal ' . self::NAME_MAX . ' karakter.';
        } elseif (!preg_match('/[\p{L}\p{N}]/u', $name)) {
            $errors['name'] = 'Nama pack harus berisi huruf atau angka.';
        }

        $description = self::cleanText(self::str($input['description'] ?? null));
        if ($description === '') {
            $errors['description'] = 'Deskripsi pack wajib diisi.';
        } elseif (mb_strlen($description) > self::DESCRIPTION_MAX) {
            $errors['description'] = 'Deskripsi pack maksimal ' . self::DESCRIPTION_MAX . ' karakter.';
        }

        $tags = [];
        $rawTags = $input['tags'] ?? [];
        if (!is_array($rawTags)) {
            $errors['tags'] = 'Tag tidak valid.';
            $rawTags = [];
        }
        foreach (array_values($rawTags) as $index => $rawTag) {
            $tag = self::cleanLine(self::str($rawTag));
            if ($tag === '') {
                continue;
            }
            if (mb_strlen($tag) > self::TAG_MAX) {
                $errors["tags.{$index}"] = "Tag \"{$tag}\" terlalu panjang (maksimal " . self::TAG_MAX . ' karakter).';
            } elseif (!preg_match('/^[\p{L}\p{N} _\-]+$/u', $tag)) {
                $errors["tags.{$index}"] = "Tag \"{$tag}\" hanya boleh berisi huruf, angka, spasi, - dan _.";
            } elseif (!in_array(mb_strtolower($tag), array_map('mb_strtolower', $tags), true)) {
                $tags[] = $tag;
            }
        }
        if (count($tags) > self::TAGS_MAX) {
            $errors['tags'] = 'Maksimal ' . self::TAGS_MAX . ' tag.';
        }

        $existingIcon = WordsList::imageUrl(is_string($existing['icon'] ?? null) ? $existing['icon'] : null, 'pack-icons') !== null
            ? $existing['icon'] : null;
        $icon = self::imageChoice($input['icon'] ?? null, $existingIcon, $userId, 'icon', $errors);

        // ===== Kata - kata =====
        $rawWords = $input['words'] ?? null;
        if (!is_array($rawWords) || !array_is_list($rawWords)) {
            $errors['words'] = 'Daftar kata tidak valid.';
            $rawWords = [];
        } elseif (count($rawWords) < self::WORDS_MIN) {
            $errors['words'] = 'Pack harus berisi minimal ' . self::WORDS_MIN . ' kata.';
        } elseif (count($rawWords) > self::WORDS_MAX) {
            $errors['words'] = 'Pack maksimal berisi ' . self::WORDS_MAX . ' kata.';
            $rawWords = array_slice($rawWords, 0, self::WORDS_MAX);
        }

        $existingWords = is_array($existing['words'] ?? null) && !array_is_list($existing['words']) ? $existing['words'] : [];
        $usedIds = [];
        $seenWords = [];
        $words = [];
        foreach ($rawWords as $index => $row) {
            $row = is_array($row) ? $row : [];
            $key = "words.{$index}";

            // Id kata lama dipertahankan (room dan ringkasan game menyimpannya); id lain / ganda diganti id baru
            $id = self::str($row['id'] ?? null);
            if ($id === '' || !isset($existingWords[$id]) || isset($usedIds[$id])) {
                $id = null;
            } else {
                $usedIds[$id] = true;
            }

            $word = strtoupper(self::cleanLine(self::str($row['word'] ?? null)));
            if ($word === '') {
                $errors["{$key}.word"] = 'Kata wajib diisi.';
            } elseif (!preg_match('/^[A-Z0-9 ]+$/', $word)) {
                $errors["{$key}.word"] = 'Kata hanya boleh berisi huruf A-Z, angka 0-9 dan spasi.';
            } elseif (strlen($word) > self::WORD_MAX) {
                $errors["{$key}.word"] = 'Kata maksimal ' . self::WORD_MAX . ' karakter (termasuk spasi).';
            } elseif (max(array_map('strlen', explode(' ', $word))) > self::WORD_PART_MAX) {
                $errors["{$key}.word"] = 'Setiap kata (dipisah spasi) maksimal ' . self::WORD_PART_MAX . ' huruf, supaya muat di layar game.';
            } elseif (isset($seenWords[$word])) {
                $errors["{$key}.word"] = 'Kata ini sudah ada di nomor ' . ($seenWords[$word] + 1) . '.';
            } else {
                $seenWords[$word] = $index;
            }

            $desc = self::cleanText(self::str($row['desc'] ?? null));
            if (mb_strlen($desc) > self::WORD_DESC_MAX) {
                $errors["{$key}.desc"] = 'Deskripsi maksimal ' . self::WORD_DESC_MAX . ' karakter.';
            } elseif ($desc !== '' && ($problem = self::descriptionProblem($desc)) !== null) {
                $errors["{$key}.desc"] = $problem;
            }

            $existingImage = null;
            if ($id !== null && is_string($existingWords[$id]['image'] ?? null) && WordsList::imageUrl($existingWords[$id]['image']) !== null) {
                $existingImage = $existingWords[$id]['image'];
            }
            $image = self::imageChoice($row['image'] ?? null, $existingImage, $userId, "{$key}.image", $errors);

            $hints = [];
            $rawHints = $row['hints'] ?? [];
            if (!is_array($rawHints) || !array_is_list($rawHints)) {
                $errors["{$key}.hints"] = 'Petunjuk tidak valid.';
                $rawHints = [];
            } elseif (count($rawHints) > self::HINTS_MAX) {
                $errors["{$key}.hints"] = 'Maksimal ' . self::HINTS_MAX . ' petunjuk per kata.';
                $rawHints = array_slice($rawHints, 0, self::HINTS_MAX);
            }
            foreach ($rawHints as $hintIndex => $hint) {
                $hint = is_array($hint) ? $hint : ['text' => $hint];
                $hintKey = "{$key}.hints.{$hintIndex}";

                $text = self::cleanLine(self::str($hint['text'] ?? null));
                if ($text === '') {
                    $errors["{$hintKey}.text"] = 'Isi petunjuknya, atau hapus baris petunjuk ini.';
                } elseif (mb_strlen($text) > self::HINT_MAX) {
                    $errors["{$hintKey}.text"] = 'Petunjuk maksimal ' . self::HINT_MAX . ' karakter.';
                } elseif ($word !== '' && self::containsWholeAnswer($text, $word)) {
                    $errors["{$hintKey}.text"] = 'Petunjuk tidak boleh berisi jawabannya secara utuh.';
                }

                $penalty = self::penalty($hint['penalty'] ?? null);
                if ($penalty === false) {
                    $errors["{$hintKey}.penalty"] = 'Harga petunjuk harus angka bulat 0-' . self::HINT_PENALTY_MAX . ', atau kosong (harga bawaan).';
                    $penalty = null;
                }

                $hints[] = ['text' => $text, 'penalty' => $penalty];
            }

            $words[] = [
                'id' => $id,
                'word' => $word,
                'desc' => $desc === '' ? null : $desc,
                'image' => $image,
                'hints' => $hints,
            ];
        }

        if ($errors !== []) {
            return ['errors' => $errors, 'data' => null];
        }

        return ['errors' => [], 'data' => [
            'name' => $name,
            'description' => $description,
            'tags' => $tags,
            'icon' => $icon,
            'words' => $words,
        ]];
    }

    /**
     * Susun JSON pack dari data hasil validate(). Gambar baru dipindah dari tempat sementara ke public/.
     * Hasil: [isi JSON pack, daftar path gambar yang dipakai pack ini].
     */
    public static function build(array $data, string $packId, ?array $existing, string $userId, string $authorName): array
    {
        $now = now('Asia/Jakarta')->toDateTimeString();
        $hexColor = fn ($value) => (is_string($value) && preg_match('/^#[0-9A-Fa-f]{6}$/', $value)) ? strtoupper($value) : null;

        // Warna ikon huruf diacak sekali saat pack dibuat, lalu tidak pernah berubah
        $background = $hexColor($existing['iconBackground'] ?? null)
            ?? WordsList::ICON_BACKGROUNDS[random_int(0, count(WordsList::ICON_BACKGROUNDS) - 1)];
        $color = $hexColor($existing['iconColor'] ?? null)
            ?? (WordsList::isLightColor($background) ? '#212529' : '#FFFFFF');

        $usedImages = [];
        $place = function (?array $choice, string $folder) use ($userId, &$usedImages): ?string {
            $path = match ($choice['action'] ?? 'none') {
                'keep' => $choice['path'],
                'upload' => PackImages::publish($userId, $choice['token'], $folder),
                default => null,
            };
            if ($path !== null) {
                $usedImages[] = $path;
            }
            return $path;
        };

        $icon = $place($data['icon'], UserPacks::iconFolder($packId));

        $words = [];
        foreach ($data['words'] as $row) {
            $id = $row['id'] ?? (string) Str::uuid();
            $entry = [
                'word' => $row['word'],
                // Hint tanpa harga sendiri disimpan sebagai teks biasa (harga bawaan hint_penalty)
                'hints' => array_map(
                    fn ($hint) => $hint['penalty'] === null ? $hint['text'] : ['text' => $hint['text'], 'penalty' => $hint['penalty']],
                    $row['hints']
                ),
            ];
            if ($row['desc'] !== null) {
                $entry['desc'] = $row['desc'];
            }
            $image = $place($row['image'], UserPacks::wordImagesFolder($packId));
            if ($image !== null) {
                $entry['image'] = $image;
            }
            $words[$id] = $entry;
        }

        $pack = [
            'name' => $data['name'],
            'description' => $data['description'],
            'author' => $authorName,
            'authorId' => $userId,
            // Setiap kali disimpan, pack harus diverifikasi ulang oleh admin
            'verified' => false,
            'tags' => $data['tags'],
        ];
        // Pack yang disembunyikan admin tetap tersembunyi walaupun diperbaiki pembuatnya; hanya admin yang bisa
        // menampilkannya lagi (lihat AdminPackController). Alasan dan waktunya ikut disimpan.
        if (($existing['hidden'] ?? false) === true) {
            $pack['hidden'] = true;
            foreach (['hiddenReason', 'hiddenAt'] as $key) {
                if (is_string($existing[$key] ?? null)) {
                    $pack[$key] = $existing[$key];
                }
            }
        }
        if ($icon !== null) {
            $pack['icon'] = $icon;
        }
        $pack += [
            'iconColor' => $color,
            'iconBackground' => $background,
            'createdAt' => is_string($existing['createdAt'] ?? null) ? $existing['createdAt'] : $now,
            'updatedAt' => $now,
            'words' => $words,
        ];

        return [$pack, $usedImages];
    }

    /**
     * Pratinjau deskripsi kata untuk tombol "Pratinjau" di form: dirapikan dan diubah ke HTML persis seperti
     * di ringkasan game over (WordsList::formatDescription), beserta masalahnya kalau ada (sama dengan saat disimpan).
     */
    public static function previewDescription($raw): array
    {
        $desc = self::cleanText(self::str($raw));

        $problem = null;
        if (mb_strlen($desc) > self::WORD_DESC_MAX) {
            $problem = 'Deskripsi maksimal ' . self::WORD_DESC_MAX . ' karakter.';
        } elseif ($desc !== '') {
            $problem = self::descriptionProblem($desc);
        }

        return [
            'html' => WordsList::formatDescription(mb_substr($desc, 0, self::WORD_DESC_MAX)),
            'problem' => $problem,
        ];
    }

    /**
     * Cek deskripsi kata yang pasti bermasalah. Tampilannya sendiri sudah aman (WordsList::formatDescription
     * meng-escape semuanya kecuali beberapa tag), jadi ini untuk menolak isian yang jelas-jelas mencurigakan
     * atau tidak akan tampil seperti yang dimaksud. Link tetap perlu dicek admin saat verifikasi.
     */
    public static function descriptionProblem(string $desc): ?string
    {
        $compact = strtolower(preg_replace('/[\s\x00-\x1F]+/', '', html_entity_decode($desc, ENT_QUOTES | ENT_HTML5)));
        foreach (['javascript:', 'vbscript:', 'data:text', 'data:image', 'data:application'] as $scheme) {
            if (str_contains($compact, $scheme)) {
                return "Deskripsi tidak boleh berisi \"{$scheme}\".";
            }
        }

        $allowed = '<' . implode('>, <', array_diff(self::DESC_TAGS, ['a'])) . "> dan <a href='https://...'>";
        $links = 0;
        preg_match_all('/<\s*(\/?)\s*([a-zA-Z][a-zA-Z0-9]*)([^>]*)>/', $desc, $tags, PREG_SET_ORDER);
        foreach ($tags as [$full, $closing, $tagName, $attributes]) {
            $tagName = strtolower($tagName);
            if (!in_array($tagName, self::DESC_TAGS, true)) {
                return "Tag <{$tagName}> tidak boleh dipakai. Yang boleh: {$allowed}.";
            }
            if ($tagName !== 'a' || $closing === '/') {
                if (trim($attributes, " /") !== '') {
                    return "Tag <{$tagName}> tidak boleh punya atribut.";
                }
                continue;
            }

            if (!preg_match('/^\s+href=(["\'])(https?:\/\/[^\s"\'<>]+)\1\s*$/i', $attributes, $match)) {
                return "Link harus ditulis <a href='https://...'>teks</a>, dengan alamat http/https dan tanpa atribut lain.";
            }
            if (++$links > self::DESC_LINKS_MAX) {
                return 'Maksimal ' . self::DESC_LINKS_MAX . ' link per deskripsi.';
            }
            if (($problem = self::linkProblem($match[2])) !== null) {
                return $problem;
            }
        }

        return null;
    }

    // ===== Bantuan =====

    // Pilihan gambar dari form: {"action": "keep" | "upload" | "none", "token": ...}
    private static function imageChoice($choice, ?string $existingPath, string $userId, string $key, array &$errors): ?array
    {
        $action = is_array($choice) ? self::str($choice['action'] ?? null) : '';

        if ($action === 'keep') {
            // Gambar lama yang sudah tidak ada dianggap kosong saja
            return $existingPath !== null ? ['action' => 'keep', 'path' => $existingPath] : null;
        }
        if ($action === 'upload') {
            if (!PackImages::available()) {
                $errors[$key] = 'Server belum bisa memproses gambar (ekstensi PHP gd belum aktif).';
                return null;
            }
            $token = $choice['token'] ?? null;
            if (PackImages::stagedPath($userId, $token) === null) {
                $errors[$key] = 'Gambar ini sudah kedaluwarsa atau tidak ditemukan. Pilih ulang gambarnya.';
                return null;
            }
            return ['action' => 'upload', 'token' => $token];
        }

        return null;
    }

    private static function linkProblem(string $url): ?string
    {
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        // Bagian setelah "://" sampai "/", "?" atau "#". "@" di situ menyamarkan situs aslinya (https://google.com@situs-lain.com)
        $authority = preg_split('#[/?\#]#', (string) preg_replace('#^https?://#i', '', $url), 2)[0];
        if ($host === '' || str_contains($authority, '@')) {
            return 'Alamat link tidak valid (tidak boleh ada "@" sebelum nama situs).';
        }
        if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false) {
            return 'Link harus memakai nama situs, bukan alamat IP.';
        }
        if (!str_contains($host, '.') || $host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local')) {
            return 'Link harus mengarah ke situs publik.';
        }
        // Nama situs berhuruf asing yang bisa menyerupai situs terkenal (punycode)
        if (str_contains($host, 'xn--')) {
            return 'Link dengan nama situs berhuruf khusus (xn--) tidak diterima.';
        }

        return null;
    }

    // Apakah petunjuk memuat seluruh jawaban sebagai kata utuh (huruf besar / kecil dan tanda baca diabaikan)
    private static function containsWholeAnswer(string $hint, string $word): bool
    {
        $normalized = ' ' . trim(preg_replace('/[^A-Z0-9]+/', ' ', strtoupper(Str::ascii($hint)))) . ' ';

        return str_contains($normalized, ' ' . $word . ' ');
    }

    // null = harga bawaan, int 0..MAX, false = tidak valid
    private static function penalty($value): int|null|false
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_string($value) && preg_match('/^\d{1,4}$/', trim($value))) {
            $value = (int) trim($value);
        }
        if (!is_int($value) || $value < 0 || $value > self::HINT_PENALTY_MAX) {
            return false;
        }

        return $value;
    }

    private static function str($value): string
    {
        return is_string($value) ? $value : ((is_int($value) || is_float($value)) ? (string) $value : '');
    }

    // Satu baris: karakter kontrol dan pembalik arah teks dibuang, spasi dirapikan
    private static function cleanLine(string $value): string
    {
        $value = preg_replace('/[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', ' ', $value) ?? '';

        return trim(preg_replace('/\s+/u', ' ', $value) ?? '');
    }

    // Beberapa baris: seperti cleanLine per baris, paling banyak satu baris kosong berturut-turut
    private static function cleanText(string $value): string
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $value));
        $lines = array_map(fn ($line) => self::cleanLine($line), $lines);
        $text = implode("\n", $lines);

        return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? '');
    }
}
