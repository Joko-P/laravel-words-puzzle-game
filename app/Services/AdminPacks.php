<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Data dan aksi halaman admin "Packs": semua file di storage/app/words-list/, termasuk pack yang ditulis manual
 * dan file yang rusak (yang dilewati WordsList), supaya admin bisa memeriksa semuanya.
 *
 * Status sebuah pack (semuanya field di file JSON pack itu sendiri):
 * - "verified": true  → Terverifikasi. Pack buatan pemain kembali false setiap kali disimpan pembuatnya.
 * - "hidden": true    → Disembunyikan (ditolak): tidak bisa dipilih di lobby oleh siapa pun. "hiddenReason" dan "hiddenAt"
 *                       dilihat pembuatnya di Pack Kataku; pembuatnya boleh memperbaiki, tapi hanya admin yang bisa
 *                       menampilkannya lagi.
 * - dihapus           → file JSON dan gambarnya dihapus dari disk, tanpa pesan.
 *
 * Mengubah status menulis ulang file JSON-nya (rapi, 4 spasi). Isinya dibaca sebagai object (json_decode tanpa assoc),
 * jadi struktur pack manual (format lama, {} vs []) tidak berubah; hanya field status yang ditambah / dihapus.
 */
class AdminPacks
{
    /**
     * Semua file pack, urut nama. Tiap item berisi data tampilan (tanpa kalimat) dan status.
     */
    public static function all(): array
    {
        $loaded = WordsList::all();
        $users = [];
        $packs = [];

        foreach (self::fileIds() as $id) {
            $raw = UserPacks::read($id);
            $pack = $loaded[$id] ?? null;
            $authorId = UserStore::isValidId($raw['authorId'] ?? null) ? $raw['authorId'] : null;
            if ($authorId !== null && !array_key_exists($authorId, $users)) {
                $users[$authorId] = UserStore::find($authorId);
            }
            $account = $authorId !== null ? $users[$authorId] : null;

            $rawWords = is_array($raw['words'] ?? null) ? count($raw['words']) : 0;
            $updatedAt = is_string($raw['updatedAt'] ?? null) ? $raw['updatedAt'] : self::fileTime($id);
            $hiddenAt = is_string($raw['hiddenAt'] ?? null) ? $raw['hiddenAt'] : null;

            $packs[$id] = [
                'id' => $id,
                'name' => $pack['name'] ?? (is_string($raw['name'] ?? null) ? mb_substr($raw['name'], 0, 100) : $id),
                'description' => $pack['description'] ?? null,
                'tags' => $pack['tags'] ?? [],
                'icon' => $pack['icon'] ?? null,
                'author' => $pack['author'] ?? (is_string($raw['author'] ?? null) ? $raw['author'] : null),
                'authorId' => $authorId,
                'authorUsername' => $account['username'] ?? null,
                'authorMissing' => $authorId !== null && $account === null,
                'manual' => $authorId === null,
                'verified' => ($raw['verified'] ?? false) === true,
                'hidden' => ($raw['hidden'] ?? false) === true,
                'hiddenReason' => is_string($raw['hiddenReason'] ?? null) ? $raw['hiddenReason'] : null,
                'hiddenAt' => $hiddenAt,
                // Pembuatnya sudah mengubah pack setelah disembunyikan (perlu diperiksa lagi)
                'editedSinceHidden' => ($raw['hidden'] ?? false) === true && $hiddenAt !== null && is_string($raw['updatedAt'] ?? null) && $raw['updatedAt'] > $hiddenAt,
                'createdAt' => is_string($raw['createdAt'] ?? null) ? $raw['createdAt'] : null,
                'updatedAt' => $updatedAt,
                'wordCount' => $pack !== null ? count($pack['words']) : 0,
                'skippedWords' => $pack !== null ? max(0, $rawWords - count($pack['words'])) : $rawWords,
                // Kenapa pack ini tidak bisa dimuat game (null = baik-baik saja)
                'broken' => $pack !== null ? null : self::brokenReason($raw),
            ];
        }

        uasort($packs, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return $packs;
    }

    /**
     * Satu pack beserta semua kalimatnya untuk diperiksa admin: teks, deskripsi (HTML yang sama dengan ringkasan
     * game over, plus daftar link-nya), gambar, petunjuk dan harganya. Null kalau file-nya tidak ada.
     */
    public static function find(string $id): ?array
    {
        $all = self::all();
        $info = $all[$id] ?? null;
        if ($info === null) {
            return null;
        }

        $pack = WordsList::all()[$id] ?? null;
        $words = [];
        foreach ($pack['words'] ?? [] as $wordId => $entry) {
            $descHtml = WordsList::formatDescription($entry['desc'] ?? null);
            $links = [];
            if ($descHtml !== null && preg_match_all('#<a href="([^"]*)"#', $descHtml, $matches)) {
                // Sudah di-escape oleh formatDescription; dikembalikan ke teks biasa untuk ditampilkan lewat {{ }}
                $links = array_map(fn ($href) => html_entity_decode($href, ENT_QUOTES | ENT_HTML5), $matches[1]);
            }

            $hints = [];
            foreach ($entry['hints'] as $index => $text) {
                $hints[] = ['text' => $text, 'penalty' => $entry['hintPenalties'][$index] ?? null];
            }

            $words[] = [
                'id' => (string) $wordId,
                'word' => $entry['word'],
                'descHtml' => $descHtml,
                'links' => $links,
                'imageUrl' => WordsList::imageUrl($entry['image'] ?? null),
                'imagePath' => is_string($entry['image'] ?? null) ? $entry['image'] : null,
                'hints' => $hints,
            ];
        }

        return $info + ['words' => $words];
    }

    public static function exists(string $id): bool
    {
        return in_array($id, self::fileIds(), true);
    }

    /**
     * Ubah field status pack di bawah lock-nya (lock akun pembuat untuk pack pemain, supaya tidak bertabrakan
     * dengan pembuatnya yang sedang menyimpan). $fn menerima object pack dan mengubahnya langsung.
     * Hasilnya nama pack, atau null kalau file-nya tidak ada / rusak.
     */
    public static function update(string $id, callable $fn): ?string
    {
        if (!self::exists($id)) {
            return null;
        }

        return UserPacks::withLock(UserPacks::lockKeyFor(UserPacks::read($id)), function () use ($id, $fn) {
            $file = storage_path('app' . DIRECTORY_SEPARATOR . 'words-list' . DIRECTORY_SEPARATOR . $id . '.json');
            $pack = json_decode((string) @file_get_contents($file));
            if (!is_object($pack)) {
                return null;
            }

            $fn($pack);
            UserPacks::writeJson($id, $pack);

            return is_string($pack->name ?? null) ? $pack->name : $id;
        });
    }

    public static function verify(string $id): ?string
    {
        return self::update($id, function (object $pack) {
            $pack->verified = true;
            // Pack yang disetujui otomatis ditampilkan lagi
            unset($pack->hidden, $pack->hiddenReason, $pack->hiddenAt);
        });
    }

    public static function unverify(string $id): ?string
    {
        return self::update($id, function (object $pack) {
            $pack->verified = false;
        });
    }

    public static function hide(string $id, string $reason): ?string
    {
        return self::update($id, function (object $pack) use ($reason) {
            $pack->verified = false;
            $pack->hidden = true;
            $pack->hiddenReason = $reason;
            $pack->hiddenAt = now('Asia/Jakarta')->toDateTimeString();
        });
    }

    public static function unhide(string $id): ?string
    {
        return self::update($id, function (object $pack) {
            unset($pack->hidden, $pack->hiddenReason, $pack->hiddenAt);
        });
    }

    /**
     * Hapus pack dari disk: file JSON-nya, folder gambarnya (images/words-images/<id>/ dan images/pack-icons/<id>/),
     * dan ikon manual images/pack-icons/<id>.<ext>. Gambar di folder lain tidak dihapus (bisa dipakai pack lain).
     * Hasilnya nama pack, atau null kalau tidak ada.
     */
    public static function delete(string $id): ?string
    {
        if (!self::exists($id)) {
            return null;
        }

        return UserPacks::withLock(UserPacks::lockKeyFor(UserPacks::read($id)), function () use ($id) {
            $raw = UserPacks::read($id);
            $name = is_string($raw['name'] ?? null) ? $raw['name'] : $id;

            $file = storage_path('app' . DIRECTORY_SEPARATOR . 'words-list' . DIRECTORY_SEPARATOR . $id . '.json');
            if (!@unlink($file) && is_file($file)) {
                throw new RuntimeException("Gagal menghapus pack {$id}.");
            }

            PackImages::deleteUnused(UserPacks::wordImagesFolder($id));
            PackImages::deleteUnused(UserPacks::iconFolder($id));
            foreach (glob(public_path('images' . DIRECTORY_SEPARATOR . 'pack-icons') . DIRECTORY_SEPARATOR . $id . '.*') ?: [] as $icon) {
                if (is_file($icon) && preg_match('/\.(jpe?g|jfif|png|webp|gif|svg)$/i', $icon)) {
                    @unlink($icon);
                }
            }
            WordsList::forget();

            Log::info("Pack {$id} dihapus oleh admin.");

            return $name;
        });
    }

    // Id semua file .json di folder pack (nama file tanpa .json), persis seperti di disk
    private static function fileIds(): array
    {
        $ids = [];
        foreach (glob(storage_path('app' . DIRECTORY_SEPARATOR . 'words-list') . DIRECTORY_SEPARATOR . '*.json') ?: [] as $file) {
            $id = pathinfo($file, PATHINFO_FILENAME);
            if (UserPacks::isFileId($id)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    private static function fileTime(string $id): ?string
    {
        $time = @filemtime(storage_path('app' . DIRECTORY_SEPARATOR . 'words-list' . DIRECTORY_SEPARATOR . $id . '.json'));

        return $time ? date('Y-m-d H:i:s', $time) : null;
    }

    private static function brokenReason(?array $raw): string
    {
        if ($raw === null) {
            return 'Bukan JSON yang valid.';
        }
        if (empty($raw['words']) || !is_array($raw['words'])) {
            return '"words" tidak ada atau kosong.';
        }

        return 'Tidak ada kalimat yang valid (hanya A-Z, 0-9 dan spasi, tiap kata maksimal 16 huruf).';
    }
}
