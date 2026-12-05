<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Gambar untuk pack buatan pemain (ikon pack dan gambar tiap kata).
 *
 * Alurnya dua langkah, supaya form pack tidak terkena batas PHP (max_file_uploads, post_max_size,
 * max_input_vars) dan gambar tidak hilang kalau ada error validasi:
 *
 * 1. stage(): setiap gambar diunggah sendiri-sendiri begitu dipilih. Server mengecek, memperkecil (sisi
 *    terpanjang maks 512 px), mengubahnya ke JPG (latar putih untuk gambar transparan, metadata seperti
 *    lokasi GPS ikut terbuang), lalu menyimpannya sementara di:
 *       storage/app/private/pack-uploads/<id akun>/<token>.jpg
 *    Browser hanya menerima token-nya.
 * 2. publish(): saat pack disimpan, token yang dipakai dipindah ke public/images/... dengan nama acak baru.
 *
 * Gambar sementara yang tidak pernah dipakai (form ditinggal, gambar diganti berkali-kali) dihapus otomatis:
 * setelah STAGED_TTL_HOURS jam (cleanupIfDue(), tanpa cron), dan tiap akun paling banyak menyimpan
 * STAGED_MAX_PER_USER gambar sementara (yang paling lama dihapus duluan).
 *
 * Butuh ekstensi PHP gd (dan exif untuk memutar foto HP sesuai orientasinya). Tanpa gd, unggah gambar dimatikan.
 */
class PackImages
{
    public const MAX_SIDE = 512;
    private const JPEG_QUALITY = 82;

    // Batas file yang diterima (batas PHP upload_max_filesize / post_max_size tetap berlaku, lihat maxUploadBytes())
    private const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;
    // Batas ukuran gambar asli, supaya gambar raksasa tidak menghabiskan memori saat dibuka (16 MP ≈ 64 MB)
    private const MAX_SOURCE_PIXELS = 16_000_000;

    public const STAGED_MAX_PER_USER = 300;
    private const STAGED_TTL_HOURS = 24;
    private const CLEANUP_EVERY_MINUTES = 30;

    public const TOKEN_PATTERN = '[A-Za-z0-9]{32}';

    public static function available(): bool
    {
        return extension_loaded('gd') && function_exists('imagecreatetruecolor') && function_exists('imagejpeg');
    }

    // Ukuran file terbesar yang benar-benar bisa sampai ke server (batas kita, atau batas php.ini kalau lebih kecil)
    public static function maxUploadBytes(): int
    {
        $limits = [self::MAX_UPLOAD_BYTES];
        foreach (['upload_max_filesize', 'post_max_size'] as $key) {
            $bytes = self::iniBytes((string) ini_get($key));
            if ($bytes > 0) {
                // post_max_size juga menampung data form lain, jadi sisakan sedikit
                $limits[] = $key === 'post_max_size' ? max(0, $bytes - 64 * 1024) : $bytes;
            }
        }

        return min($limits);
    }

    /**
     * Proses satu gambar unggahan dan simpan sementara. Hasil: ['token' => ..., 'preview' => data URL JPG]
     * atau ['error' => pesan untuk pemain].
     */
    public static function stage(string $userId, ?UploadedFile $file): array
    {
        if (!self::available()) {
            return ['error' => 'Server belum bisa memproses gambar (ekstensi PHP gd belum aktif).'];
        }
        if (!UserStore::isValidId($userId)) {
            return ['error' => 'Akun tidak valid.'];
        }
        if ($file === null) {
            return ['error' => 'Tidak ada gambar yang diunggah.'];
        }
        if (!$file->isValid()) {
            return ['error' => in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? 'Gambar terlalu besar. Maksimal ' . self::formatBytes(self::maxUploadBytes()) . '.'
                : 'Gambar gagal diunggah, coba lagi.'];
        }
        if ($file->getSize() > self::maxUploadBytes()) {
            return ['error' => 'Gambar terlalu besar. Maksimal ' . self::formatBytes(self::maxUploadBytes()) . '.'];
        }

        $jpeg = self::toJpeg($file->getRealPath());
        if (is_string($jpeg) && str_starts_with($jpeg, 'error:')) {
            return ['error' => substr($jpeg, 6)];
        }

        $dir = self::userDir($userId);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        self::pruneUser($userId, self::STAGED_MAX_PER_USER - 1);

        $token = Str::random(32);
        if (@file_put_contents($dir . DIRECTORY_SEPARATOR . $token . '.jpg', $jpeg) === false) {
            return ['error' => 'Gambar gagal disimpan di server, coba lagi.'];
        }

        return ['token' => $token, 'preview' => 'data:image/jpeg;base64,' . base64_encode($jpeg)];
    }

    // Hapus satu gambar sementara milik akun ini (misal gambarnya diganti sebelum pack disimpan)
    public static function discard(string $userId, $token): void
    {
        $path = self::stagedPath($userId, $token);
        if ($path !== null) {
            @unlink($path);
        }
    }

    // Path gambar sementara, hanya kalau token-nya valid, milik akun ini, dan file-nya masih ada
    public static function stagedPath(string $userId, $token): ?string
    {
        if (!UserStore::isValidId($userId) || !is_string($token) || !preg_match('/^' . self::TOKEN_PATTERN . '$/', $token)) {
            return null;
        }
        $path = self::userDir($userId) . DIRECTORY_SEPARATOR . $token . '.jpg';

        return is_file($path) ? $path : null;
    }

    /**
     * Pindahkan gambar sementara ke folder publik, misal "images/words-images/<pack id>", dengan nama acak baru
     * (supaya browser tidak menampilkan gambar lama dari cache). Mengembalikan path relatif dari public/.
     */
    public static function publish(string $userId, string $token, string $publicFolder): string
    {
        $source = self::stagedPath($userId, $token);
        if ($source === null) {
            throw new RuntimeException('Gambar sementara tidak ditemukan.');
        }

        $dir = public_path($publicFolder);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $relative = $publicFolder . '/' . Str::lower(Str::random(16)) . '.jpg';
        $target = public_path($relative);
        if (!@rename($source, $target)) {
            if (!@copy($source, $target)) {
                throw new RuntimeException('Gambar gagal dipindahkan.');
            }
            @unlink($source);
        }

        return $relative;
    }

    /**
     * Hapus file di folder publik pack (misal "images/words-images/<pack id>") yang tidak dipakai lagi.
     * $keep berisi path relatif dari public/. $keep kosong = hapus foldernya sekalian.
     */
    public static function deleteUnused(string $publicFolder, array $keep = []): void
    {
        $dir = public_path($publicFolder);
        if (!is_dir($dir)) {
            return;
        }

        $keepNames = array_map(fn ($path) => basename($path), array_filter($keep, fn ($path) => str_starts_with($path, $publicFolder . '/')));
        foreach (scandir($dir) ?: [] as $name) {
            if ($name === '.' || $name === '..' || in_array($name, $keepNames, true)) {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $name;
            if (is_file($path)) {
                @unlink($path);
            }
        }
        if ($keepNames === []) {
            @rmdir($dir);
        }
    }

    /**
     * Hapus gambar sementara yang sudah lama (form yang ditinggal). Tanpa cron: dipanggil oleh middleware
     * CleanupAbandonedRooms setelah halaman dikirim, dan paling sering sekali tiap CLEANUP_EVERY_MINUTES menit.
     */
    public static function cleanupIfDue(): void
    {
        $root = self::root();
        if (!is_dir($root)) {
            return;
        }

        $stamp = $root . DIRECTORY_SEPARATOR . '.last-cleanup';
        if (is_file($stamp) && filemtime($stamp) > time() - self::CLEANUP_EVERY_MINUTES * 60) {
            return;
        }
        @touch($stamp);

        $expiredBefore = time() - self::STAGED_TTL_HOURS * 3600;
        foreach (scandir($root) ?: [] as $userId) {
            $dir = $root . DIRECTORY_SEPARATOR . $userId;
            if (!UserStore::isValidId($userId) || !is_dir($dir)) {
                continue;
            }
            foreach (glob($dir . DIRECTORY_SEPARATOR . '*.jpg') ?: [] as $file) {
                if (@filemtime($file) < $expiredBefore) {
                    @unlink($file);
                }
            }
            @rmdir($dir); // hanya berhasil kalau sudah kosong
        }
    }

    public static function formatBytes(int $bytes): string
    {
        return $bytes >= 1024 * 1024
            ? rtrim(rtrim(number_format($bytes / 1024 / 1024, 1, ',', ''), '0'), ',') . ' MB'
            : (int) ceil($bytes / 1024) . ' KB';
    }

    // ===== Pemrosesan gambar =====

    // Isi file JPG hasil proses, atau "error:<pesan>"
    private static function toJpeg(string $path): string
    {
        $info = @getimagesize($path);
        if ($info === false) {
            return 'error:File ini bukan gambar.';
        }

        [$width, $height, $type] = $info;
        $loaders = [
            IMAGETYPE_JPEG => 'imagecreatefromjpeg',
            IMAGETYPE_PNG => 'imagecreatefrompng',
            IMAGETYPE_GIF => 'imagecreatefromgif',
            IMAGETYPE_WEBP => 'imagecreatefromwebp',
        ];
        $loader = $loaders[$type] ?? null;
        if ($loader === null || !function_exists($loader)) {
            return 'error:Jenis gambar ini tidak didukung. Pakai JPG, PNG, WEBP atau GIF.';
        }
        if ($width < 1 || $height < 1 || $width * $height > self::MAX_SOURCE_PIXELS) {
            return 'error:Resolusi gambar terlalu besar (maksimal 16 megapiksel).';
        }

        self::ensureMemory();
        $source = @$loader($path);
        if ($source === false) {
            return 'error:Gambar rusak atau tidak bisa dibaca.';
        }

        // Foto HP sering disimpan miring dengan catatan orientasi di EXIF; putar supaya tegak
        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data($path);
            $rotation = match ((int) ($exif['Orientation'] ?? 1)) {
                3 => 180,
                6 => -90,
                8 => 90,
                default => 0,
            };
            if ($rotation !== 0) {
                $rotated = imagerotate($source, $rotation, 0);
                if ($rotated !== false) {
                    $source = $rotated;
                    [$width, $height] = [imagesx($source), imagesy($source)];
                }
            }
        }

        $scale = min(1, self::MAX_SIDE / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        // Latar putih, supaya bagian transparan (PNG / GIF / WEBP) tidak jadi hitam di JPG
        $target = imagecreatetruecolor($newWidth, $newHeight);
        imagefilledrectangle($target, 0, 0, $newWidth, $newHeight, imagecolorallocate($target, 255, 255, 255));
        imagealphablending($target, true);
        imagecopyresampled($target, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        imageinterlace($target, true);

        ob_start();
        imagejpeg($target, null, self::JPEG_QUALITY);

        return (string) ob_get_clean();
    }

    private static function ensureMemory(): void
    {
        $current = self::iniBytes((string) ini_get('memory_limit'));
        if ($current > 0 && $current < 256 * 1024 * 1024) {
            @ini_set('memory_limit', '256M');
        }
    }

    // "2M" → 2097152. -1 / kosong → 0 (tanpa batas)
    private static function iniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return 0;
        }
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => $number,
        };
    }

    // ===== File sementara =====

    private static function root(): string
    {
        return storage_path('app' . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'pack-uploads');
    }

    private static function userDir(string $userId): string
    {
        return self::root() . DIRECTORY_SEPARATOR . $userId;
    }

    // Buang gambar sementara akun ini yang sudah kedaluwarsa, lalu yang paling lama kalau masih lebih dari $max
    private static function pruneUser(string $userId, int $max): void
    {
        $files = glob(self::userDir($userId) . DIRECTORY_SEPARATOR . '*.jpg') ?: [];
        $expiredBefore = time() - self::STAGED_TTL_HOURS * 3600;

        $times = [];
        foreach ($files as $file) {
            $time = (int) @filemtime($file);
            if ($time < $expiredBefore) {
                @unlink($file);
                continue;
            }
            $times[$file] = $time;
        }

        asort($times);
        $excess = count($times) - $max;
        foreach (array_keys($times) as $file) {
            if ($excess-- <= 0) {
                break;
            }
            @unlink($file);
        }
    }
}
