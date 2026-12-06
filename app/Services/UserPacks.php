<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Pack kata buatan pemain (menu "Unggah Pack Kata!", route manage-pack.*).
 *
 * Disimpan di folder pack biasa, storage/app/words-list/<pack id>.json, jadi langsung bisa dipilih di lobby.
 * Bedanya dengan pack yang ditulis manual: ada "authorId" (id akun pembuatnya), dan JSON-nya selalu dibuat
 * ulang oleh server dari isian form yang sudah divalidasi (lihat PackSubmission), bukan file unggahan.
 * Setiap kali disimpan, "verified" kembali false (hanya admin yang nanti bisa memverifikasi).
 *
 * Gambarnya di public/ (harus bisa dibuka browser):
 *   public/images/pack-icons/<pack id>/<acak>.jpg
 *   public/images/words-images/<pack id>/<acak>.jpg
 *
 * Id pack = slug nama + 6 karakter acak (misal "nama-band-90an-k3x9qa"), dibuat sekali dan tidak pernah berubah,
 * karena room dan ringkasan game menyimpan id pack dan id kata.
 * Semua perubahan pack milik satu akun dijalankan di bawah satu lock (withUserLock), supaya batas jumlah pack
 * tidak bisa dilewati dengan dua request bersamaan.
 */
class UserPacks
{
    public const ID_PATTERN = '[a-z0-9]+(?:-[a-z0-9]+)*';
    public const MAX_PACKS_PER_USER = 16;
    // Nama file pack mana pun (termasuk yang ditulis manual), dipakai halaman admin. Lebih longgar dari ID_PATTERN.
    public const FILE_ID_PATTERN = '[A-Za-z0-9][A-Za-z0-9_-]{0,99}';
    // Key lock untuk pack yang ditulis manual (tanpa authorId), lihat withLock()
    public const MANUAL_LOCK = 'manual-packs';

    public static function isValidId($id): bool
    {
        return is_string($id) && strlen($id) <= 60 && preg_match('/^' . self::ID_PATTERN . '$/', $id) === 1;
    }

    public static function isFileId($id): bool
    {
        return is_string($id) && preg_match('/^' . self::FILE_ID_PATTERN . '$/', $id) === 1;
    }

    public static function exists(string $id): bool
    {
        return self::isFileId($id) && is_file(self::file($id));
    }

    // Isi JSON pack (mentah, belum dinormalisasi), atau null kalau tidak ada / rusak
    public static function read(string $id): ?array
    {
        if (!self::isFileId($id)) {
            return null;
        }
        $file = self::file($id);
        if (!is_file($file)) {
            return null;
        }

        $pack = json_decode((string) @file_get_contents($file), true);

        return is_array($pack) ? $pack : null;
    }

    // Pack mentah, hanya kalau dibuat oleh akun ini. Admin tidak punya hak lebih di sini.
    public static function findOwned(string $id, ?string $userId): ?array
    {
        $pack = self::read($id);
        if ($pack === null || $userId === null || ($pack['authorId'] ?? null) !== $userId) {
            return null;
        }

        return $pack;
    }

    // Pack milik akun ini (sudah dinormalisasi oleh WordsList), urut nama
    public static function ownedBy(string $userId): array
    {
        return WordsList::all()->filter(fn ($pack) => $pack['authorId'] === $userId)->all();
    }

    // Dihitung langsung dari file (bukan WordsList), supaya pack yang gagal dimuat tetap terhitung
    public static function countOwnedBy(string $userId): int
    {
        $count = 0;
        foreach (glob(self::folder() . DIRECTORY_SEPARATOR . '*.json') ?: [] as $file) {
            $raw = (string) @file_get_contents($file);
            // Cek cepat dulu sebelum decode
            if (str_contains($raw, $userId)) {
                $pack = json_decode($raw, true);
                if (is_array($pack) && ($pack['authorId'] ?? null) === $userId) {
                    $count++;
                }
            }
        }

        return $count;
    }

    public static function newId(string $name): string
    {
        $slug = trim(Str::limit(Str::slug(Str::ascii($name)), 40, ''), '-');
        if ($slug === '') {
            $slug = 'pack';
        }

        do {
            $id = $slug . '-' . Str::lower(Str::random(6));
        } while (is_file(self::file($id)) || !self::isValidId($id));

        return $id;
    }

    // Tulis JSON pack: ke file sementara dulu lalu rename, supaya tidak pernah setengah tertulis
    public static function write(string $id, array $pack): void
    {
        if (!self::isValidId($id)) {
            throw new RuntimeException('Id pack tidak valid.');
        }

        self::writeJson($id, $pack);
    }

    /**
     * Tulis isi pack apa adanya (array, atau object dari json_decode tanpa assoc supaya {} dan [] tidak tertukar).
     * Dipakai juga oleh halaman admin untuk pack yang ditulis manual.
     */
    public static function writeJson(string $id, array|object $pack): void
    {
        if (!self::isFileId($id)) {
            throw new RuntimeException('Id pack tidak valid.');
        }

        $file = self::file($id);
        $tmp = $file . '.tmp';
        $json = json_encode($pack, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (@file_put_contents($tmp, $json) === false) {
            throw new RuntimeException("Gagal menulis pack {$id}.");
        }

        // Di Windows, rename bisa gagal sebentar kalau file-nya sedang dibaca request lain
        for ($attempt = 0; $attempt < 10; $attempt++) {
            if (@rename($tmp, $file)) {
                WordsList::forget();
                return;
            }
            usleep(20000);
        }

        @unlink($tmp);
        throw new RuntimeException("Gagal menyimpan pack {$id}.");
    }

    // Hapus pack beserta semua gambarnya
    public static function delete(string $id): void
    {
        if (!self::isValidId($id)) {
            return;
        }

        @unlink(self::file($id));
        PackImages::deleteUnused(self::wordImagesFolder($id));
        PackImages::deleteUnused(self::iconFolder($id));
        WordsList::forget();

        Log::info("Pack {$id} dihapus oleh pembuatnya.");
    }

    public static function wordImagesFolder(string $id): string
    {
        return 'images/words-images/' . $id;
    }

    public static function iconFolder(string $id): string
    {
        return 'images/pack-icons/' . $id;
    }

    /**
     * Jalankan $fn sambil memegang lock milik akun ini (membuat, mengubah dan menghapus pack).
     */
    public static function withUserLock(string $userId, callable $fn): mixed
    {
        if (!UserStore::isValidId($userId)) {
            throw new RuntimeException('Akun tidak valid.');
        }

        return self::withLock($userId, $fn);
    }

    /**
     * Lock untuk sebuah pack: pack buatan pemain memakai lock akun pembuatnya (sama dengan form Pack Kataku),
     * pack yang ditulis manual memakai satu lock bersama (MANUAL_LOCK).
     */
    public static function lockKeyFor(?array $rawPack): string
    {
        $authorId = $rawPack['authorId'] ?? null;

        return UserStore::isValidId($authorId) ? $authorId : self::MANUAL_LOCK;
    }

    public static function withLock(string $key, callable $fn): mixed
    {
        if ($key !== self::MANUAL_LOCK && !UserStore::isValidId($key)) {
            throw new RuntimeException('Key lock pack tidak valid.');
        }

        $dir = storage_path('app' . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'pack-locks');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $handle = @fopen($dir . DIRECTORY_SEPARATOR . $key . '.lock', 'c');
        if ($handle === false || !flock($handle, LOCK_EX)) {
            throw new RuntimeException('Gagal mengunci data pack akun ini.');
        }

        try {
            return $fn();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private static function folder(): string
    {
        return storage_path('app' . DIRECTORY_SEPARATOR . 'words-list');
    }

    private static function file(string $id): string
    {
        return self::folder() . DIRECTORY_SEPARATOR . $id . '.json';
    }
}
