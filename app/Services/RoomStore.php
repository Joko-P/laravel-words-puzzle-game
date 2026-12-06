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
 *   storage/app/private/rooms/<KODE>/presence/<id pemain>  ← waktu terakhir pemain itu online (mtime-nya saja)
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
    // 2 = tiap pemain punya token sendiri (fase 2). Room schema 1 (ownerTokenHash) tidak bisa dibuka lagi.
    public const SCHEMA = 2;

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

    /**
     * Buat room baru dan kembalikan kodenya. mkdir() gagal kalau foldernya sudah ada,
     * jadi dua room tidak mungkin mendapat kode yang sama walaupun dibuat bersamaan.
     * $makeHost(array $room) membuat entry pemain host (lihat RoomPlayers::make), yang langsung jadi pemain pertama.
     * $maxPlayers: jumlah pemain maksimal (lihat RoomPlayers::MAX_PLAYERS_OPTIONS).
     */
    public static function create(string $roomName, callable $makeHost, int $maxPlayers = RoomPlayers::MAX_PLAYERS_LIMIT): string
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
                'maxPlayers' => $maxPlayers,
                'version' => 1,
                'hostPlayerId' => null,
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

            $host = $makeHost($state);
            $state['playersList'][$host['id']] = $host;
            $state['hostPlayerId'] = $host['id'];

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

    /**
     * Catat bahwa pemain ini masih online: rooms/<KODE>/presence/<id pemain> di-touch tiap kali browser-nya
     * memuat sesuatu dari room (lihat RoomAccess). Terpisah dari state.json dan tanpa lock, supaya polling
     * yang tidak mengubah apa-apa tetap tidak menulis ulang room.
     */
    public static function touchPresence($code, string $playerId): void
    {
        if (!self::isValidCode($code) || !self::isValidPlayerId($playerId)) {
            return;
        }

        $roomDir = self::roomDir($code);
        if (!is_file($roomDir . DIRECTORY_SEPARATOR . 'state.json')) {
            return; // room baru saja dihapus, jangan buat foldernya lagi
        }

        $dir = $roomDir . DIRECTORY_SEPARATOR . 'presence';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775);
        }
        @touch($dir . DIRECTORY_SEPARATOR . $playerId);
    }

    /**
     * Kapan terakhir tiap pemain terlihat online: [id pemain => detik epoch]. Pemain yang belum pernah tercatat
     * tidak ada di daftar (dianggap offline).
     */
    public static function lastSeen($code): array
    {
        if (!self::isValidCode($code)) {
            return [];
        }

        clearstatcache();
        $seen = [];
        foreach (glob(self::roomDir($code) . DIRECTORY_SEPARATOR . 'presence' . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            $id = basename($file);
            $time = @filemtime($file);
            if ($time !== false && self::isValidPlayerId($id)) {
                $seen[$id] = $time;
            }
        }

        return $seen;
    }

    // Id pemain = UUID (lihat RoomPlayers::make), dicek dulu karena dipakai sebagai nama file
    private static function isValidPlayerId(string $id): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id) === 1;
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
