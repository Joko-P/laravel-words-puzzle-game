<?php

namespace App\Services;

use App\Exceptions\RoomNotFoundException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Penyimpanan room (game) sebagai file JSON, supaya semua browser bisa membaca game yang sama tanpa database.
 *
 *   storage/app/private/rooms/<KODE>/state.json  ← seluruh data room
 *   storage/app/private/rooms/<KODE>/.lock       ← hanya untuk flock()
 *   storage/app/private/rooms/.last-cleanup      ← kapan terakhir room lama dibersihkan
 *
 * Aturan: jangan pernah membaca / menulis state.json langsung. Baca lewat read(), ubah lewat mutate().
 * Keduanya mengunci .lock dulu (shared untuk baca, exclusive untuk ubah), jadi dua request yang datang
 * bersamaan tidak bisa saling menimpa, dan pembaca tidak pernah melihat file yang setengah ditulis.
 */
class RoomStore
{
    // Tanpa 0/O dan 1/I, supaya kode mudah dibaca dan diketik
    public const CODE_CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    public const CODE_PATTERN = '[A-HJ-NP-Z2-9]{6}';
    public const SCHEMA = 1;

    public static function baseDir(): string
    {
        return storage_path('app' . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'rooms');
    }

    public static function isValidCode($code): bool
    {
        return is_string($code) && preg_match('/^' . self::CODE_PATTERN . '$/', $code) === 1;
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    // Cek token pemilik room (dari cookie) dengan hash yang disimpan di room
    public static function checkOwner(array $room, ?string $token): bool
    {
        if ($token === null || $token === '' || empty($room['ownerTokenHash'])) {
            return false;
        }

        return hash_equals((string) $room['ownerTokenHash'], self::hashToken($token));
    }

    /**
     * Buat room baru dan kembalikan kodenya. mkdir() gagal kalau foldernya sudah ada,
     * jadi dua room tidak mungkin mendapat kode yang sama walaupun dibuat bersamaan.
     */
    public static function create(string $roomName, string $ownerToken): string
    {
        $base = self::baseDir();
        if (!is_dir($base)) {
            @mkdir($base, 0775, true);
        }

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $code = self::generateCode();
            if (!@mkdir(self::roomDir($code), 0775)) {
                continue; // kode sudah dipakai, coba lagi
            }

            $now = now('Asia/Jakarta')->toDateTimeString();
            $state = [
                'schema' => self::SCHEMA,
                'code' => $code,
                'roomName' => $roomName,
                'version' => 1,
                'ownerTokenHash' => self::hashToken($ownerToken),
                'sessionCreatedAt' => $now,
                'updatedAt' => $now,
                'startTime' => null,
                'endTime' => null,
                'playersList' => [],
                'loadedWordsList' => [],
                'roundsData' => [],
                'roundsAmount' => 1,
                'currentRound' => 1,
            ];

            $lock = self::lock($code, LOCK_EX);
            try {
                self::writeState($code, $state);
            } finally {
                self::unlock($lock);
            }

            return $code;
        }

        throw new RuntimeException('Gagal membuat kode room yang unik.');
    }

    /**
     * Baca room (dengan shared lock). Null kalau kodenya tidak valid, room-nya tidak ada, atau file-nya rusak.
     */
    public static function read($code): ?array
    {
        if (!self::isValidCode($code)) {
            return null;
        }

        $lock = self::lock($code, LOCK_SH);
        if ($lock === null) {
            return null;
        }

        try {
            return self::readState($code);
        } finally {
            self::unlock($lock);
        }
    }

    /**
     * Ubah room dengan exclusive lock: baca, jalankan $fn(array &$room), lalu tulis kalau ada yang berubah
     * (version naik 1). Mengembalikan hasil $fn, jadi response JSON bisa dibuat langsung di dalam callback.
     * Melempar RoomNotFoundException kalau room-nya tidak ada (misal baru saja dihapus).
     */
    public static function mutate($code, callable $fn): mixed
    {
        if (!self::isValidCode($code)) {
            throw new RoomNotFoundException();
        }

        $lock = self::lock($code, LOCK_EX);
        if ($lock === null) {
            throw new RoomNotFoundException();
        }

        try {
            $room = self::readState($code);
            if ($room === null) {
                throw new RoomNotFoundException();
            }

            $before = $room;
            $result = $fn($room);

            if ($room !== $before) {
                $room['version'] = (int) ($before['version'] ?? 0) + 1;
                $room['updatedAt'] = now('Asia/Jakarta')->toDateTimeString();
                self::writeState($code, $room);
            }

            return $result;
        } finally {
            self::unlock($lock);
        }
    }

    public static function delete($code): void
    {
        if (!self::isValidCode($code)) {
            return;
        }

        $dir = self::roomDir($code);
        if (!is_dir($dir)) {
            return;
        }

        // Hapus state.json selagi memegang lock, supaya request yang sedang menunggu lock langsung melihat room-nya sudah tidak ada
        $lock = self::lock($code, LOCK_EX);
        try {
            @unlink($dir . DIRECTORY_SEPARATOR . 'state.json');
            @unlink($dir . DIRECTORY_SEPARATOR . 'state.json.tmp');
        } finally {
            self::unlock($lock);
        }

        // Kalau gagal (misal .lock masih dibuka request lain di Windows), folder sisa akan dihapus pembersihan berikutnya
        File::deleteDirectory($dir);
    }

    /**
     * Hapus room yang tidak berubah selama game.room_idle_hours jam. Dipanggil setelah halaman dikirim
     * (lihat CleanupAbandonedRooms), paling sering sekali tiap game.room_cleanup_every_minutes menit.
     */
    public static function cleanupIfDue(): void
    {
        $base = self::baseDir();
        if (!is_dir($base)) {
            return;
        }

        $stamp = $base . DIRECTORY_SEPARATOR . '.last-cleanup';
        $everySeconds = max(1, (int) config('game.room_cleanup_every_minutes')) * 60;
        clearstatcache();
        if (is_file($stamp) && time() - (int) filemtime($stamp) < $everySeconds) {
            return;
        }
        @touch($stamp);

        $maxIdleSeconds = (float) config('game.room_idle_hours') * 3600;
        if ($maxIdleSeconds <= 0) {
            return;
        }

        foreach (glob($base . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [] as $dir) {
            $code = basename($dir);
            if (!self::isValidCode($code)) {
                continue;
            }

            $stateFile = $dir . DIRECTORY_SEPARATOR . 'state.json';
            $lastChange = is_file($stateFile) ? @filemtime($stateFile) : @filemtime($dir);
            if ($lastChange !== false && time() - $lastChange > $maxIdleSeconds) {
                self::delete($code);
                Log::info("Room {$code} dihapus karena tidak dipakai lebih dari " . config('game.room_idle_hours') . ' jam.');
            }
        }
    }

    private static function generateCode(): string
    {
        $code = '';
        $max = strlen(self::CODE_CHARS) - 1;
        for ($i = 0; $i < 6; $i++) {
            $code .= self::CODE_CHARS[random_int(0, $max)];
        }

        return $code;
    }

    private static function roomDir(string $code): string
    {
        return self::baseDir() . DIRECTORY_SEPARATOR . $code;
    }

    /** @return resource|null */
    private static function lock(string $code, int $mode)
    {
        $dir = self::roomDir($code);
        if (!is_dir($dir)) {
            return null;
        }

        // Pakai @, karena Laravel mengubah warning PHP menjadi exception (misal folder baru saja dihapus)
        $handle = @fopen($dir . DIRECTORY_SEPARATOR . '.lock', 'c');
        if ($handle === false) {
            return null;
        }

        if (!flock($handle, $mode)) {
            fclose($handle);
            return null;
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
    private static function readState(string $code): ?array
    {
        $file = self::roomDir($code) . DIRECTORY_SEPARATOR . 'state.json';
        if (!is_file($file)) {
            return null;
        }

        $raw = @file_get_contents($file);
        $room = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($room)) {
            Log::warning("File room {$code} tidak bisa dibaca atau isinya bukan JSON yang valid.");
            return null;
        }

        return $room;
    }

    /**
     * Hanya dipanggil selagi memegang exclusive lock. Tulis ke file sementara lalu rename, jadi state.json
     * selalu berisi versi lama atau versi baru yang utuh, tidak pernah setengah tertulis.
     */
    private static function writeState(string $code, array $room): void
    {
        $dir = self::roomDir($code);
        $file = $dir . DIRECTORY_SEPARATOR . 'state.json';
        $tmp = $file . '.tmp';

        $json = json_encode($room, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (@file_put_contents($tmp, $json) === false) {
            throw new RuntimeException("Gagal menulis file room {$code}.");
        }

        // Di Windows, rename bisa gagal sesaat kalau file sedang dibuka program lain (misal antivirus), jadi coba beberapa kali
        for ($attempt = 0; $attempt < 10; $attempt++) {
            if (@rename($tmp, $file)) {
                return;
            }
            usleep(20000);
        }

        @unlink($tmp);
        throw new RuntimeException("Gagal menyimpan file room {$code}.");
    }
}
