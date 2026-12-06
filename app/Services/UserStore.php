<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Akun pemain, disimpan sebagai file JSON (tanpa database), sama seperti room:
 *
 *   storage/app/private/users/<id>.json          ← data akun (boleh diedit manual, misal "role": "admin")
 *   storage/app/private/users/locks/<id>.lock    ← hanya untuk flock()
 *   storage/app/private/users/usernames/<key>    ← isinya id akun; key = username huruf kecil
 *
 * Id akun acak dan tidak pernah berubah (dipakai di room dan pack); username dipilih pemain sendiri.
 * Username tidak membedakan huruf besar / kecil: "Joko_P" dan "joko_p" sama. Keunikannya dijamin oleh file
 * usernames/<key> yang dibuat dengan mode 'x' (gagal kalau file-nya sudah ada), jadi dua pendaftaran
 * bersamaan dengan username yang sama tidak mungkin dua-duanya berhasil.
 *
 * Jangan membaca / menulis file akun langsung; pakai find(), findByUsername(), create() dan mutate().
 */
class UserStore
{
    public const ID_PATTERN = 'u_[a-z0-9]{10}';
    public const USERNAME_PATTERN = '[A-Za-z0-9_]{3,20}';
    public const PASSWORD_MIN = 8;
    public const PASSWORD_MAX = 72; // batas bcrypt

    // Username yang tidak boleh dipakai pemain (dibandingkan dalam huruf kecil)
    public const RESERVED_USERNAMES = [
        'admin', 'administrator', 'root', 'system', 'sistem', 'host', 'moderator', 'mod', 'support',
        'tebak', 'tebakkalimat', 'tebak_kalimat', 'anonim', 'anonymous', 'guest', 'tamu', 'null', 'undefined',
    ];

    private const ID_ALPHABET = 'abcdefghijklmnopqrstuvwxyz0123456789';

    public static function isValidId($id): bool
    {
        return is_string($id) && preg_match('/^' . self::ID_PATTERN . '$/', $id) === 1;
    }

    public static function isValidUsername($username): bool
    {
        return is_string($username) && preg_match('/^' . self::USERNAME_PATTERN . '$/', $username) === 1;
    }

    // Key untuk mencari username: huruf kecil semua
    public static function usernameKey(string $username): string
    {
        return strtolower($username);
    }

    public static function isReserved(string $username): bool
    {
        return in_array(self::usernameKey($username), self::RESERVED_USERNAMES, true);
    }

    public static function usernameTaken(string $username): bool
    {
        return self::isReserved($username) || self::idForUsername($username) !== null;
    }

    public static function find($id): ?array
    {
        if (!self::isValidId($id)) {
            return null;
        }

        $lock = self::lock($id, LOCK_SH);
        try {
            return self::readUser($id);
        } finally {
            self::unlock($lock);
        }
    }

    public static function findByUsername(string $username): ?array
    {
        $id = self::idForUsername($username);
        $user = $id !== null ? self::find($id) : null;

        // Username di file akun harus tetap sama (misal file akun diedit manual dan username-nya diganti)
        if ($user !== null && self::usernameKey((string) ($user['username'] ?? '')) !== self::usernameKey($username)) {
            return null;
        }

        return $user;
    }

    /**
     * Buat akun baru. Null kalau username-nya sudah dipakai (termasuk yang baru saja didaftarkan orang lain).
     * File akun ditulis dulu, baru username-nya di-klaim, jadi tidak pernah ada username yang menunjuk ke akun
     * yang tidak ada. Kalau klaimnya kalah, file akunnya dihapus lagi.
     */
    public static function create(string $username, string $displayName, string $passwordHash): ?array
    {
        if (!self::isValidUsername($username) || self::isReserved($username)) {
            return null;
        }

        self::ensureFolders();
        $id = self::newId();
        $now = now('Asia/Jakarta')->toDateTimeString();
        $user = [
            'schema' => 1,
            'id' => $id,
            'username' => $username,
            'displayName' => $displayName,
            'role' => 'user',
            'passwordHash' => $passwordHash,
            'rememberToken' => null,
            'createdAt' => $now,
            'updatedAt' => $now,
            'lastLoginAt' => null,
        ];

        $lock = self::lock($id, LOCK_EX);
        try {
            self::writeUser($id, $user);
        } finally {
            self::unlock($lock);
        }

        $claim = @fopen(self::usernameFile($username), 'x');
        if ($claim === false) {
            self::deleteUserFiles($id);
            return null;
        }
        fwrite($claim, $id);
        fclose($claim);

        return $user;
    }

    /**
     * Ubah data akun di bawah exclusive lock, seperti RoomStore::mutate(). Ditulis hanya kalau ada yang berubah.
     * Null kalau akunnya tidak ada; selain itu hasil callback-nya.
     */
    public static function mutate($id, callable $fn): mixed
    {
        if (!self::isValidId($id)) {
            return null;
        }

        $lock = self::lock($id, LOCK_EX);
        try {
            $user = self::readUser($id);
            if ($user === null) {
                return null;
            }

            $before = $user;
            $result = $fn($user);

            if ($user !== $before) {
                // id dan username tidak boleh diubah lewat sini (username perlu klaim ulang)
                $user['id'] = $before['id'];
                $user['username'] = $before['username'];
                $user['updatedAt'] = now('Asia/Jakarta')->toDateTimeString();
                self::writeUser($id, $user);
            }

            return $result;
        } finally {
            self::unlock($lock);
        }
    }

    public static function isAdmin(array $user): bool
    {
        return ($user['role'] ?? 'user') === 'admin';
    }

    /**
     * Ganti password akun. rememberToken ikut dikosongkan, jadi "ingat saya" di semua perangkat tidak berlaku lagi,
     * dan sesi lain keluar sendiri di request berikutnya (lihat LogoutOnPasswordChange).
     * Hasilnya data akun yang baru, atau null kalau akunnya tidak ada.
     */
    public static function setPassword($id, string $passwordHash): ?array
    {
        return self::mutate($id, function (array &$user) use ($passwordHash) {
            $user['passwordHash'] = $passwordHash;
            $user['rememberToken'] = null;
            $user['passwordChangedAt'] = now('Asia/Jakarta')->toDateTimeString();
            return $user;
        });
    }

    /**
     * Semua akun (untuk halaman admin), urut nama tampilan. File akun yang rusak dilewati.
     */
    public static function all(): array
    {
        $users = [];
        foreach (glob(self::root() . DIRECTORY_SEPARATOR . '*.json') ?: [] as $file) {
            $user = self::find(pathinfo($file, PATHINFO_FILENAME));
            if ($user !== null) {
                $users[$user['id']] = $user;
            }
        }
        uasort($users, fn ($a, $b) => strcasecmp((string) ($a['displayName'] ?? ''), (string) ($b['displayName'] ?? '')));

        return $users;
    }

    // ===== Saran username dari nama tampilan =====

    /**
     * Saran username dari nama tampilan, misal "Budi Rahmadi" → budi_r, budi_rahmadi, budi_2291, ...
     * Hanya yang belum dipakai. $shuffle = true untuk tombol "Acak" (urutan dan angka acak baru).
     */
    public static function suggestUsernames(string $displayName, int $count = 5, bool $shuffle = false): array
    {
        // Huruf beraksen jadi huruf biasa ("José" → "jose"), selain huruf dan angka jadi pemisah
        $parts = array_values(array_filter(preg_split('/[^a-z0-9]+/', strtolower(\Illuminate\Support\Str::ascii($displayName)))));
        $parts = array_map(fn ($part) => substr($part, 0, 12), $parts);
        $first = $parts[0] ?? 'pemain';
        $last = count($parts) > 1 ? $parts[count($parts) - 1] : null;

        $digits = fn (int $length) => (string) random_int(10 ** ($length - 1), 10 ** $length - 1);

        $fixed = [];
        if ($last !== null) {
            $fixed[] = "{$first}_{$last[0]}";
            $fixed[] = "{$first}_{$last}";
            $fixed[] = "{$first}{$last}";
            $fixed[] = "{$first[0]}_{$last}";
            $fixed[] = "{$last}_{$first[0]}";
        } else {
            $fixed[] = $first;
        }

        $random = [];
        for ($i = 0; $i < 3; $i++) {
            $random[] = "{$first}_" . $digits(4);
            $random[] = "{$first}_" . $digits(2);
            if ($last !== null) {
                $random[] = "{$first}_{$last[0]}_" . $digits(4);
                $random[] = "{$last}_" . $digits(4);
            }
        }
        shuffle($random);

        // Tanpa "Acak": pola tetap dulu (lebih mudah diingat), baru yang pakai angka
        $candidates = array_merge($fixed, $random);
        if ($shuffle) {
            shuffle($candidates);
        }

        $result = [];
        foreach ($candidates as $candidate) {
            $candidate = substr($candidate, 0, 20);
            if (count($result) >= $count) {
                break;
            }
            if (!self::isValidUsername($candidate) || in_array($candidate, $result, true) || self::usernameTaken($candidate)) {
                continue;
            }
            $result[] = $candidate;
        }

        return $result;
    }

    // ===== File =====

    private static function root(): string
    {
        return storage_path('app' . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'users');
    }

    private static function userFile(string $id): string
    {
        return self::root() . DIRECTORY_SEPARATOR . $id . '.json';
    }

    private static function usernameFile(string $username): string
    {
        return self::root() . DIRECTORY_SEPARATOR . 'usernames' . DIRECTORY_SEPARATOR . self::usernameKey($username);
    }

    private static function ensureFolders(): void
    {
        foreach ([self::root(), self::root() . DIRECTORY_SEPARATOR . 'usernames', self::root() . DIRECTORY_SEPARATOR . 'locks'] as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
        }
    }

    private static function idForUsername(string $username): ?string
    {
        if (!self::isValidUsername($username)) {
            return null;
        }

        $file = self::usernameFile($username);
        $id = is_file($file) ? trim((string) @file_get_contents($file)) : '';

        return self::isValidId($id) ? $id : null;
    }

    private static function newId(): string
    {
        do {
            $id = 'u_';
            for ($i = 0; $i < 10; $i++) {
                $id .= self::ID_ALPHABET[random_int(0, strlen(self::ID_ALPHABET) - 1)];
            }
        } while (is_file(self::userFile($id)));

        return $id;
    }

    private static function lock(string $id, int $mode)
    {
        self::ensureFolders();
        // Pakai @, karena Laravel mengubah warning PHP menjadi exception
        $handle = @fopen(self::root() . DIRECTORY_SEPARATOR . 'locks' . DIRECTORY_SEPARATOR . $id . '.lock', 'c');
        if ($handle === false) {
            throw new RuntimeException("Gagal membuka lock akun {$id}.");
        }
        if (!flock($handle, $mode)) {
            fclose($handle);
            throw new RuntimeException("Gagal mengunci akun {$id}.");
        }

        return $handle;
    }

    private static function unlock($handle): void
    {
        if (is_resource($handle)) {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    // Hanya dipanggil selagi memegang lock
    private static function readUser(string $id): ?array
    {
        $file = self::userFile($id);
        if (!is_file($file)) {
            return null;
        }

        $raw = @file_get_contents($file);
        $user = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($user) || ($user['id'] ?? null) !== $id) {
            Log::warning("File akun {$id} tidak bisa dibaca, bukan JSON yang valid, atau id-nya tidak cocok.");
            return null;
        }

        return $user;
    }

    // Hanya dipanggil selagi memegang exclusive lock. Tulis ke file sementara lalu rename (lihat RoomStore::writeState)
    private static function writeUser(string $id, array $user): void
    {
        $file = self::userFile($id);
        $tmp = $file . '.tmp';

        $json = json_encode($user, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (@file_put_contents($tmp, $json) === false) {
            throw new RuntimeException("Gagal menulis file akun {$id}.");
        }

        for ($attempt = 0; $attempt < 10; $attempt++) {
            if (@rename($tmp, $file)) {
                return;
            }
            usleep(20000);
        }

        @unlink($tmp);
        throw new RuntimeException("Gagal menyimpan file akun {$id}.");
    }

    private static function deleteUserFiles(string $id): void
    {
        @unlink(self::userFile($id));
        @unlink(self::root() . DIRECTORY_SEPARATOR . 'locks' . DIRECTORY_SEPARATOR . $id . '.lock');
    }
}
