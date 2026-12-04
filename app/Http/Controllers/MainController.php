<?php

namespace App\Http\Controllers;

use App\Services\Emoji;
use App\Services\RoomCookie;
use App\Services\RoomStore;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MainController extends Controller
{
    public function main_menu_index(Request $request)
    {
        // Data game versi lama (disimpan di session) sudah tidak dipakai, jadi dibuang supaya session tetap kecil
        session()->forget(['gameSessions', 'current_game']);

        return view('game-views.main-menu', [
            'rememberedRoom' => $this->rememberedRoom($request),
        ]);
    }

    /**
     * Room yang diingat cookie browser ini, kalau room-nya masih ada dan token-nya cocok.
     * Kalau room-nya sudah tidak ada (dihapus / dibersihkan), cookie-nya ikut dihapus.
     */
    private function rememberedRoom(Request $request): ?array
    {
        $cookie = RoomCookie::read($request);
        if ($cookie === null) {
            return null;
        }

        $room = RoomStore::read($cookie['code']);
        if ($room === null || !RoomStore::checkOwner($room, $cookie['token'])) {
            RoomCookie::forget();
            return null;
        }

        return [
            'code' => $room['code'],
            'name' => (string) ($room['roomName'] ?? $room['code']),
            'started' => !empty($room['startTime']),
            'finished' => !empty($room['endTime']),
        ];
    }

    public function start_new_game(Request $request)
    {
        $request->merge([
            'roomName' => trim((string) $request->input('roomName')),
        ]);

        // Nama room hanya untuk ditampilkan (selalu di-escape), jadi karakter apa pun boleh.
        // Yang dipakai di URL dan nama folder adalah kode room-nya.
        $validated = $request->validate([
            'roomName' => [
                'required',
                'string',
                'max:40',
            ],
        ], [
            'roomName.required' => 'Nama room wajib diisi.',
            'roomName.max' => 'Nama room maksimal 40 karakter.',
        ]);

        $token = Str::random(40);
        $code = RoomStore::create($validated['roomName'], $token);
        RoomCookie::remember($code, $token);

        return redirect()->route('game.lobby', ['roomCode' => $code]);
    }

    public function continue_game(Request $request)
    {
        $room = $this->rememberedRoom($request);
        if ($room === null) {
            return redirect()->route('main-menu')->withErrors(['error' => 'Room sebelumnya tidak ditemukan atau sudah dihapus.']);
        }

        // Lobby sendiri meneruskan ke game screen / game over kalau game-nya sudah mulai / selesai
        return redirect()->route('game.lobby', ['roomCode' => $room['code']]);
    }

    public function get_random_picture(Request $request)
    {
        $new_picture = Emoji::get_random_profile_pic();
        $new_picture['path'] = asset($new_picture['path']);

        return $new_picture;
    }
}
