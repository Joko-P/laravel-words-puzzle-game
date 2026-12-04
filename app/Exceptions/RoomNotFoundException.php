<?php

namespace App\Exceptions;

use Illuminate\Http\Request;
use RuntimeException;

/**
 * Dilempar RoomStore::mutate() kalau room-nya tidak ada, misal baru saja dihapus saat request sedang berjalan.
 * Laravel memanggil render() otomatis: JSON 404 untuk AJAX, redirect ke main menu untuk halaman biasa.
 */
class RoomNotFoundException extends RuntimeException
{
    public const MESSAGE = 'Room tidak ditemukan atau sudah dihapus.';

    public function __construct()
    {
        parent::__construct(self::MESSAGE);
    }

    public function render(Request $request)
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['error' => self::MESSAGE], 404);
        }

        return redirect()->route('main-menu')->withErrors(['error' => self::MESSAGE]);
    }
}
