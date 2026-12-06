<?php

namespace App\Http\Controllers;

use App\Exceptions\RoomNotFoundException;
use App\Services\Emoji;
use App\Services\RoomCookie;
use App\Services\RoomPlayers;
use App\Services\RoomStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class MainController extends Controller
{
    public function main_menu_index(Request $request)
    {
        // Data game versi lama (disimpan di session) sudah tidak dipakai, jadi dibuang supaya session tetap kecil
        session()->forget(['gameSessions', 'current_game', 'emojiDeck']);

        // Link undangan dari lobby: /?join=KODE langsung membuka form "Gabung Room" dengan kode terisi
        $joinCode = strtoupper((string) $request->query('join', ''));

        return view('game-views.main-menu', [
            'rememberedRoom' => $this->rememberedRoom($request),
            'emojis' => Emoji::all(),
            'defaultPic' => Arr::random(Emoji::all()),
            'joinCode' => RoomStore::isValidCode($joinCode) ? $joinCode : null,
            // Akun yang sedang login (null = tamu). Nama tampilannya mengisi "Nama Kamu" di form buat / gabung room.
            'account' => Auth::user(),
        ]);
    }

    /**
     * Room yang diingat cookie browser ini, kalau room-nya masih ada dan browser ini masih jadi pemain di sana.
     * Kalau tidak (room dihapus / dibersihkan, atau sudah dikeluarkan), cookie-nya ikut dihapus.
     */
    private function rememberedRoom(Request $request): ?array
    {
        $cookie = RoomCookie::read($request);
        if ($cookie === null) {
            return null;
        }

        $room = RoomStore::read($cookie['code']);
        $playerId = $room !== null ? RoomPlayers::findByToken($room, $cookie['token']) : null;
        if ($playerId === null) {
            RoomCookie::forget();
            return null;
        }

        return [
            'code' => $room['code'],
            'name' => (string) ($room['roomName'] ?? $room['code']),
            'playerName' => (string) ($room['playersList'][$playerId]['name'] ?? ''),
            'isHost' => (string) ($room['hostPlayerId'] ?? '') === $playerId,
            'started' => !empty($room['startTime']),
            'finished' => !empty($room['endTime']),
        ];
    }

    /**
     * Satu browser hanya boleh ada di satu room. Kalau browser ini masih tergabung di room yang game-nya
     * belum selesai, tolak dulu (harus "Keluar Room"). Room yang game-nya sudah selesai boleh langsung ditinggal.
     */
    private function mustLeaveFirst(Request $request, ?string $targetCode = null)
    {
        $remembered = $this->rememberedRoom($request);
        if ($remembered === null) {
            return null;
        }

        if ($targetCode !== null && $remembered['code'] === $targetCode) {
            // Gabung ke room yang sudah diikuti: cukup kembali ke sana
            return redirect()->route('game.lobby', ['roomCode' => $remembered['code']]);
        }

        if ($remembered['finished']) {
            return null;
        }

        return redirect()->route('main-menu')->withInput()->withErrors([
            'error' => "Kamu masih tergabung di room {$remembered['name']} ({$remembered['code']}). Keluar dulu dari room itu sebelum membuat atau bergabung ke room lain.",
        ]);
    }

    public function start_new_game(Request $request)
    {
        $request->merge([
            'roomName' => trim((string) $request->input('roomName')),
            'playerName' => RoomPlayers::cleanName($request->input('playerName')),
        ]);

        if ($blocked = $this->mustLeaveFirst($request)) {
            return $blocked;
        }

        // Nama room hanya untuk ditampilkan (selalu di-escape), jadi karakter apa pun boleh.
        // Yang dipakai di URL dan nama folder adalah kode room-nya.
        $validated = $request->validate([
            'roomName' => ['required', 'string', 'max:40'],
            'maxPlayers' => ['required', 'integer', Rule::in(RoomPlayers::MAX_PLAYERS_OPTIONS)],
        ] + RoomPlayers::validationRules(), [
            'roomName.required' => 'Nama room wajib diisi.',
            'roomName.max' => 'Nama room maksimal 40 karakter.',
            'maxPlayers.*' => 'Pilih jumlah pemain maksimal dari pilihan yang ada.',
        ] + RoomPlayers::validationMessages());

        // Yang membuat room otomatis jadi pemain pertama sekaligus host
        $token = Str::random(40);
        $code = RoomStore::create(
            $validated['roomName'],
            fn (array $room) => RoomPlayers::make($room, $validated['playerName'], $validated['profilePicID'], $token, Auth::id()),
            (int) $validated['maxPlayers']
        );
        RoomCookie::remember($code, $token);

        return redirect()->route('game.lobby', ['roomCode' => $code]);
    }

    public function join_room(Request $request)
    {
        $request->merge([
            // Kode boleh diketik huruf kecil atau dengan spasi / strip
            'roomCode' => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $request->input('roomCode'))),
            'playerName' => RoomPlayers::cleanName($request->input('playerName')),
        ]);

        $validated = $request->validate([
            'roomCode' => ['required', 'regex:/^' . RoomStore::CODE_PATTERN . '$/'],
        ] + RoomPlayers::validationRules(), [
            'roomCode.required' => 'Kode room wajib diisi.',
            'roomCode.regex' => 'Kode room harus 6 karakter (huruf dan angka, tanpa 0, O, 1 dan I).',
        ] + RoomPlayers::validationMessages());
        $code = $validated['roomCode'];

        if ($blocked = $this->mustLeaveFirst($request, $code)) {
            return $blocked;
        }

        $token = Str::random(40);
        try {
            $error = RoomStore::mutate($code, function (array &$room) use ($validated, $token) {
                if (!empty($room['startTime'])) {
                    return 'Game di room ini sudah dimulai, jadi tidak bisa bergabung lagi.';
                }
                if (RoomPlayers::isFull($room)) {
                    return 'Room ini sudah penuh (' . RoomPlayers::maxPlayers($room) . ' pemain).';
                }
                if (RoomPlayers::nameTaken($room, $validated['playerName'])) {
                    return "Nama \"{$validated['playerName']}\" sudah dipakai pemain lain di room ini.";
                }
                if (RoomPlayers::avatarTaken($room, $validated['profilePicID'])) {
                    return 'Avatar ini sudah dipakai pemain lain di room ini. Pilih avatar lain.';
                }

                $player = RoomPlayers::make($room, $validated['playerName'], $validated['profilePicID'], $token, Auth::id());
                $room['playersList'][$player['id']] = $player;

                return null;
            });
        } catch (RoomNotFoundException) {
            $error = "Room dengan kode {$code} tidak ditemukan.";
        }

        if ($error !== null) {
            return redirect()->route('main-menu')->withInput()->withErrors(['error' => $error]);
        }

        RoomCookie::remember($code, $token);

        return redirect()->route('game.lobby', ['roomCode' => $code]);
    }

    /**
     * Info singkat room untuk form "Gabung Room": nama, status, jumlah pemain (dan batasnya), dan avatar yang sudah dipakai
     * (supaya pilihan itu bisa dinonaktifkan). Tidak berisi data game apa pun.
     */
    public function room_preview(Request $request, string $roomCode)
    {
        $room = RoomStore::read($roomCode);
        if ($room === null) {
            return response()->json(['error' => "Room dengan kode {$roomCode} tidak ditemukan."], 404);
        }

        return response()->json([
            'code' => $room['code'],
            'roomName' => (string) ($room['roomName'] ?? $room['code']),
            'status' => !empty($room['endTime']) ? 'finished' : (!empty($room['startTime']) ? 'playing' : 'lobby'),
            'playerCount' => RoomPlayers::activeCount($room),
            'maxPlayers' => RoomPlayers::maxPlayers($room),
            'full' => RoomPlayers::isFull($room),
            'takenAvatars' => RoomPlayers::takenAvatars($room),
        ]);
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
}
