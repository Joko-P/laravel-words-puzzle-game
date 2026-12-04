<?php

namespace App\Http\Controllers;

use App\Exceptions\RoomNotFoundException;
use App\Services\MainService;
use App\Services\RoomCookie;
use App\Services\RoomPlayers;
use App\Services\RoomStore;
use App\Services\WordsList;
use Illuminate\Http\Request;

/**
 * Semua data game ada di file room (RoomStore), bukan di session.
 * - Endpoint yang hanya membaca memakai roomSnapshot() (dibaca middleware RoomAccess di awal request).
 * - Endpoint yang mengubah data membungkus seluruh isinya dengan RoomStore::mutate(), termasuk membuat response-nya,
 *   supaya dua request yang datang bersamaan (klik cepat, atau klik bersamaan dengan timeout) tidak saling menimpa.
 * - Helper private menerima array &$room dan mengubahnya langsung; mutate() yang menyimpan hasilnya.
 */
class GameController extends Controller
{
    protected $mainService;

    public function __construct(MainService $mainService)
    {
        $this->mainService = $mainService;
    }

    private function roomCode(Request $request): string
    {
        return (string) $request->route('roomCode');
    }

    // Data room yang dibaca middleware RoomAccess di awal request, untuk endpoint yang hanya membaca
    private function roomSnapshot(Request $request): array
    {
        $room = $request->attributes->get('room') ?? RoomStore::read($this->roomCode($request));
        if (!is_array($room)) {
            throw new RoomNotFoundException();
        }

        return $room;
    }

    private function gameAlreadyStarted(array $room): bool
    {
        return !empty($room['startTime']);
    }

    // Id pemain browser ini (dari cookie, dicek middleware RoomAccess)
    private function playerId(Request $request): string
    {
        return (string) $request->attributes->get('playerId');
    }

    // Pakai data room yang terbaru (misal yang di dalam mutate), karena host bisa berganti
    private function isHost(Request $request, array $room): bool
    {
        return (string) ($room['hostPlayerId'] ?? '') === $this->playerId($request);
    }

    private function hostOnlyResponse()
    {
        return response()->json(['error' => 'Hanya host yang bisa melakukan ini.'], 403);
    }

    private function playersLockedResponse()
    {
        return response()->json(['error' => 'Game sudah dimulai, daftar pemain tidak bisa diubah.'], 422);
    }

    private function gameNotReadyResponse()
    {
        return response()->json(['error' => 'Game belum dimulai atau data ronde tidak ditemukan.'], 409);
    }

    public function lobby_index(Request $request)
    {
        $room = $this->roomSnapshot($request);

        if ($room['endTime']) {
            // Kalau game sudah finish / selesai
            return redirect()->route('game.game-over-screen', ['roomCode' => $room['code']]);
        } else if ($room['startTime']) {
            // Game yang lagi jalan
            return redirect()->route('game.game-screen', ['roomCode' => $room['code']]);
        }

        $isHost = $this->isHost($request, $room);

        return view('game-views.lobby', [
            'isHost' => $isHost,
            // Pilihan pack hanya ditampilkan ke host
            'words_list' => $isHost ? WordsList::all_list() : [],
            // Link undangan: membuka main menu dengan form "Gabung Room" yang kodenya sudah terisi
            'inviteUrl' => route('main-menu', ['join' => $room['code']]),
            'pollIntervalMs' => max(250, (int) config('game.poll_interval_ms')),
        ]);
    }

    public function get_words_list()
    {
        $lists = WordsList::all();
        return $lists;
    }

    /**
     * Dipanggil berulang (polling) oleh lobby. Kalau ?since= sama dengan version room, cukup balas unchanged,
     * supaya tiap polling tetap kecil. Daftar pemain urut sesuai urutan bergabung, tanpa hash token.
     */
    public function lobby_state(Request $request)
    {
        $room = $this->roomSnapshot($request);
        $version = (int) ($room['version'] ?? 0);

        if ((string) $request->query('since', '') === (string) $version) {
            return response()->json(['version' => $version, 'unchanged' => true]);
        }

        $players = array_values(RoomPlayers::listForBrowser($room));
        foreach ($players as $index => $player) {
            $players[$index]['isYou'] = $player['id'] === $this->playerId($request);
        }

        return response()->json([
            'version' => $version,
            'unchanged' => false,
            'started' => $this->gameAlreadyStarted($room),
            'hostPlayerId' => $room['hostPlayerId'] ?? null,
            'youAreHost' => $this->isHost($request, $room),
            'players' => $players,
        ]);
    }

    // Host mengeluarkan pemain lain dari lobby (sebelum game dimulai)
    public function kick_player(Request $request)
    {
        $player_id = (string) $request->input('player_id');

        return RoomStore::mutate($this->roomCode($request), function (array &$room) use ($request, $player_id) {
            if (!$this->isHost($request, $room)) {
                return $this->hostOnlyResponse();
            }
            if ($this->gameAlreadyStarted($room)) {
                return $this->playersLockedResponse();
            }
            if ($player_id === $this->playerId($request)) {
                return response()->json(['error' => 'Host tidak bisa mengeluarkan diri sendiri. Pakai "Keluar Room".'], 422);
            }

            // Pemain yang sudah tidak ada (misal tombol × diklik dua kali, atau dia sudah keluar sendiri) cukup diabaikan
            if ($player_id !== '' && isset($room['playersList'][$player_id])) {
                unset($room['playersList'][$player_id]);
            }

            return response()->json(['success' => true], 200);
        });
    }

    public function start_game(Request $request)
    {
        $code = $this->roomCode($request);

        if (!$this->isHost($request, $this->roomSnapshot($request))) {
            return redirect()->route('game.lobby', ['roomCode' => $code])->withErrors('Hanya host yang bisa memulai game.');
        }

        if ($this->gameAlreadyStarted($this->roomSnapshot($request))) {
            // Misal form lobby di-submit ulang dari halaman cache (tombol Back browser)
            return redirect()->route('game.game-screen', ['roomCode' => $code])
                ->withErrors('Game sudah dimulai!');
        }

        $validated = $request->validate([
            'wordsList' => [
                'required',
                'array',
                'min:1',
            ],
            'wordsList.*' => [
                'required',
                'string',
                function ($attribute, $value, $fail) use ($request) {
                    $word = WordsList::find($value);
                    if (empty($word)) {
                        $fail("Words List tidak ditemukan!");
                    }
                },
            ],
            'jumlahRonde' => [
                'required',
                'integer',
                'min:1',
                'max:16',
            ],
            // Batas waktu per giliran dalam detik, 0 = tanpa batas waktu
            'batasWaktu' => [
                'nullable',
                'integer',
                'min:0',
                'max:600',
            ],
            // Checkbox "Acak Urutan Tiap Ronde": kalau tidak dicentang, field-nya tidak terkirim sama sekali
            'acakUrutan' => [
                'nullable',
                'boolean',
            ],
        ], [
            'batasWaktu.integer' => 'Batas waktu harus berupa angka bulat (detik).',
            'batasWaktu.min' => 'Batas waktu minimal 0 detik (0 = tanpa batas waktu).',
            'batasWaktu.max' => 'Batas waktu maksimal 600 detik.',
        ]);

        $shuffled_words = $this->words_shuffler($validated['wordsList']); // Shuffle words list

        return RoomStore::mutate($code, function (array &$room) use ($request, $code, $validated, $shuffled_words) {
            // Dicek lagi di dalam lock, karena host bisa saja baru berganti
            if (!$this->isHost($request, $room)) {
                return redirect()->route('game.lobby', ['roomCode' => $code])->withErrors('Hanya host yang bisa memulai game.');
            }
            if ($this->gameAlreadyStarted($room)) {
                return redirect()->route('game.game-screen', ['roomCode' => $code])->withErrors('Game sudah dimulai!');
            }

            $players_count = count($room['playersList']);
            if ($players_count < 2) { return redirect()->back()->withErrors('Minimal jumlah pemain adalah 2!'); }

            if (empty($shuffled_words)) { return redirect()->back()->withErrors('Words List yang dipilih tidak berisi kalimat apapun!'); }
            $roundsAmount = min((int) $validated['jumlahRonde'], count($shuffled_words)); // Prevent more rounds than words list

            $room['roundsAmount'] = $roundsAmount;
            $room['loadedWordsList'] = $shuffled_words;
            $room['playersList'] = $this->shuffle_player_order($room['playersList']); // Shuffle players order
            $room['turnTimeLimit'] = (int) ($validated['batasWaktu'] ?? 0);
            $room['shuffleEachRound'] = (bool) ($validated['acakUrutan'] ?? false);
            $room['startTime'] = now('Asia/Jakarta')->toDateTimeString();

            return redirect()->route('game.game-screen', ['roomCode' => $code]);
        });
    }

    private function words_shuffler(array $filenames): array
    {
        // Key pakai teks kalimat, supaya kalimat yang sama dari beberapa pack hanya muncul sekali
        $merged_words = [];

        foreach ($filenames as $id) {
            $words = WordsList::find($id)['words'] ?? [];
            foreach ($words as $entry) {
                if (!isset($merged_words[$entry['word']])) {
                    // packId disimpan supaya desc / image bisa dicari lagi di game over screen.
                    // desc dan image sendiri tidak disimpan di room, supaya file room tidak membengkak.
                    $merged_words[$entry['word']] = [
                        'id' => $entry['id'],
                        'packId' => $id,
                        'word' => $entry['word'],
                        'hints' => $entry['hints'],
                    ];
                }
            }
        }

        $shuffled_words = array_values($merged_words);
        shuffle($shuffled_words);
        return $shuffled_words;
    }

    /**
     * Data ronde baru dari satu entry di loadedWordsList.
     * Entry bisa berupa string (format lama) atau ['id', 'word', 'hints'].
     */
    private function new_round_data(int $roundNumber, $wordEntry, int $playerTurn): array
    {
        $entry = WordsList::normalizeEntry($wordEntry) ?? ['id' => null, 'word' => '', 'hints' => []];

        return [
            'roundNumber' => $roundNumber,
            'packId' => is_array($wordEntry) ? ($wordEntry['packId'] ?? null) : null,
            'wordId' => $entry['id'],
            'currentWord' => $entry['word'],
            'hints' => $entry['hints'],
            'hintsRevealed' => 0,
            'hintLog' => [], // [['turn' => N, 'playerId' => ..., 'penalty' => ...], ...]
            'availableLetters' => $this->mainService->returnAllLettersAsArray(),
            'guessedLetters' => [],
            'currentPlayerTurn' => $playerTurn,
            'turnCount' => 1,
            // null = jam giliran berhenti. Baru mulai saat ronde ini tampil di layar (lihat startTurnClockIfPaused),
            // jadi waktu selama popup "Kalimat Berhasil Ditebak" masih terbuka tidak ikut terhitung
            'turnStartedAt' => null,
            'timeoutLog' => [], // [['turn' => N, 'playerId' => ..., 'penalty' => ...], ...]
            'turnLog' => [], // semua aksi di ronde ini, untuk ringkasan di game over screen (lihat appendTurnLog)
            'isAnswered' => false,
            'roundWinner' => null,
        ];
    }

    /**
     * Catat 1 aksi di turnLog ronde, untuk ringkasan di game over screen.
     * $type: 'letter' | 'sentence' | 'hint' | 'timeout'. $correct null kalau tidak relevan (hint / timeout).
     */
    private function appendTurnLog(array &$room, int $roundNumber, string $type, string $playerId, int $turn, ?string $value, ?bool $correct, int $points): void
    {
        $room['roundsData'][$roundNumber]['turnLog'][] = [
            'turn' => $turn,
            'playerId' => $playerId,
            'type' => $type,
            'value' => $value,
            'correct' => $correct,
            'points' => $points,
        ];
    }

    /**
     * Acak urutan pemain (order 0, 1, 2, ...). Kalau $avoidFirstId diisi, pemain itu tidak boleh dapat
     * urutan pertama lagi (dipakai saat urutan diacak tiap ronde, supaya tidak ada yang jalan duluan terus).
     */
    private function shuffle_player_order(array $playersList, ?string $avoidFirstId = null): array
    {
        $playersIds = array_keys($playersList);
        shuffle($playersIds);

        $lastIndex = count($playersIds) - 1;
        if ($avoidFirstId !== null && $lastIndex > 0 && $playersIds[0] === $avoidFirstId) {
            // Tukar dengan posisi acak lain, jadi pemain lainnya tetap punya peluang yang sama untuk jalan duluan
            $swapIndex = random_int(1, $lastIndex);
            [$playersIds[0], $playersIds[$swapIndex]] = [$playersIds[$swapIndex], $playersIds[0]];
        }

        foreach ($playersIds as $index => $id) {
            $playersList[$id]['order'] = $index;
        }

        return $playersList;
    }

    public function game_screen(Request $request)
    {
        if (!$this->gameAlreadyStarted($this->roomSnapshot($request))) {
            return redirect()->route('game.lobby', ['roomCode' => $this->roomCode($request)]);
        }

        return view('game-views.game-screen');
    }

    public function game_screen_data(Request $request)
    {
        return RoomStore::mutate($this->roomCode($request), function (array &$room) {
            if (!$this->gameAlreadyStarted($room)) {
                return $this->gameNotReadyResponse();
            }

            // Waktu giliran yang sudah habis juga diproses di sini, misal setelah halaman ditutup lalu dibuka lagi
            $timeout = $this->applyTurnTimeoutIfExpired($room);
            $this->make_new_rounds($room);
            // Layar sedang menampilkan giliran ini, jadi jam yang berhenti mulai jalan sekarang. Ini terjadi setelah
            // popup ronde ditutup dengan cara apa pun (OK, klik di luar, Esc) atau halaman di-reload.
            // Kalau barusan ada timeout, jamnya tetap berhenti sampai pemberitahuan "Waktumu habis!" tertutup.
            if (!$timeout) {
                $this->startTurnClockIfPaused($room);
            }

            // Salinan untuk browser: tanpa hash token pemain, daftar kalimat berikutnya, dan hint yang belum dibuka
            $roomForBrowser = $room;
            $roomForBrowser['playersList'] = RoomPlayers::listForBrowser($room);
            unset($roomForBrowser['loadedWordsList']);
            foreach ($roomForBrowser['roundsData'] as $roundNumber => $round) {
                unset($roomForBrowser['roundsData'][$roundNumber]['hints']);
            }

            $gameOver = $room['endTime'];
            $currentTurn = $this->getCurrentTurnNumber($room);
            $scoreBoard = $this->getScoreLeaderboard($roomForBrowser);
            $playersTurn = $this->getPlayerTurnsOrder($roomForBrowser);
            $hintsData = $this->getHintsData($room);
            $timerData = $this->getTimerData($room);

            return response()->json([
                'game_over' => $gameOver ? true : false,
                'game_session_data' => $roomForBrowser,
                'current_turn' => $currentTurn,
                'leaderboard' => $scoreBoard,
                'players_turn' => $playersTurn,
                'hints' => $hintsData,
                'timer' => $timerData,
                'timeout' => $timeout, // diisi kalau barusan ada giliran yang waktunya habis
            ]);
        });
    }

    private function getHintsData($room): array
    {
        $latestRound = end($room['roundsData']);
        $hints = $latestRound['hints'] ?? [];
        $revealed = min((int) ($latestRound['hintsRevealed'] ?? 0), count($hints));
        $unlocksAfterTurn = $this->mainService->hintUnlocksAfterTurn();
        $locked = $this->hintsLocked($latestRound);
        $usedThisTurn = $this->hintUsedThisTurn($latestRound);

        return [
            'revealed' => array_slice($hints, 0, $revealed),
            'total' => count($hints),
            'penalty' => $this->mainService->hintPenalty(),
            'unlocks_after_turn' => $unlocksAfterTurn,
            'locked' => $locked,
            'used_this_turn' => $usedThisTurn,
            'can_reveal' => !$latestRound['isAnswered'] && !$locked && !$usedThisTurn && $revealed < count($hints),
        ];
    }

    // Hint terkunci selama giliran 1 sampai N di ronde ini (turnCount = giliran yang sedang berjalan)
    private function hintsLocked(array $round): bool
    {
        return (int) ($round['turnCount'] ?? 1) <= $this->mainService->hintUnlocksAfterTurn();
    }

    // Maksimal 1 hint per giliran: cek apakah hint terakhir dibuka di giliran yang sedang berjalan
    private function hintUsedThisTurn(array $round): bool
    {
        $hintLog = $round['hintLog'] ?? []; // ronde lama (sebelum ada hintLog) dianggap belum pernah buka hint
        $lastHint = end($hintLog);

        return $lastHint !== false && (int) $lastHint['turn'] === (int) ($round['turnCount'] ?? 1);
    }

    // Batas waktu per giliran (detik) yang diatur di lobby, 0 = tanpa batas waktu
    private function turnTimeLimit(array $room): int
    {
        return max(0, (int) ($room['turnTimeLimit'] ?? 0));
    }

    private function getTimerData($room): array
    {
        $limit = $this->turnTimeLimit($room);
        $latestRound = end($room['roundsData']);
        $running = $limit > 0
            && empty($room['endTime'])
            && !$latestRound['isAnswered']
            && isset($latestRound['turnStartedAt']);

        $elapsedMs = $running ? now()->getTimestampMs() - (int) $latestRound['turnStartedAt'] : 0;

        return [
            'limit_seconds' => $limit,
            'running' => $running,
            // Sisa waktu dihitung server, supaya jam komputer yang beda tidak berpengaruh
            'remaining_ms' => $running ? max(0, $limit * 1000 - $elapsedMs) : 0,
            'penalty' => $this->mainService->turnTimeoutPenalty(),
        ];
    }

    /**
     * Kalau waktu giliran sudah habis: kurangi skor pemain yang sedang giliran, catat di timeoutLog,
     * lalu pindahkan giliran dengan jam yang berhenti dulu (turnStartedAt = null). Jam giliran berikutnya
     * baru mulai setelah pemberitahuan "Waktumu habis!" tertutup dan layar memuat data lagi.
     * Paling banyak 1 giliran per panggilan, dan tidak melakukan apa-apa kalau waktunya belum habis
     * atau jamnya sedang berhenti, jadi aman dipanggil berulang.
     * Mengembalikan info timeout, atau null kalau tidak ada yang berubah.
     */
    private function applyTurnTimeoutIfExpired(array &$room): ?array
    {
        $limit = $this->turnTimeLimit($room);
        if ($limit <= 0 || empty($room['startTime']) || !empty($room['endTime']) || empty($room['roundsData'])) {
            return null;
        }

        $round = end($room['roundsData']);
        if ($round['isAnswered'] || !isset($round['turnStartedAt'])) {
            return null;
        }
        if (now()->getTimestampMs() - (int) $round['turnStartedAt'] < $limit * 1000) {
            return null;
        }

        $playersList = collect(array_values($room['playersList']));
        $currentPlayerTurn = (int) $round['currentPlayerTurn'];
        $currentPlayer = $playersList->first(fn ($player) => $player['order'] !== null && (int) $player['order'] === $currentPlayerTurn);
        if (empty($currentPlayer)) {
            return null;
        }

        $nextPlayerTurn = (($playersList->count() - 1) <= $currentPlayerTurn) ? 0 : ($currentPlayerTurn + 1);
        $penalty = $this->mainService->turnTimeoutPenalty();
        $roundNumber = (int) $round['roundNumber'];

        $room['playersList'][$currentPlayer['id']]['score'] = $currentPlayer['score'] - $penalty;
        $room['roundsData'][$roundNumber]['currentPlayerTurn'] = $nextPlayerTurn;
        $room['roundsData'][$roundNumber]['turnCount'] = (int) $round['turnCount'] + 1;
        $room['roundsData'][$roundNumber]['turnStartedAt'] = null; // berhenti dulu selama pemberitahuan waktu habis tampil
        $room['roundsData'][$roundNumber]['timeoutLog'][] = [
            'turn' => (int) $round['turnCount'],
            'playerId' => $currentPlayer['id'],
            'penalty' => $penalty,
        ];
        $this->appendTurnLog($room, $roundNumber, 'timeout', $currentPlayer['id'], (int) $round['turnCount'], null, null, -$penalty);

        return [
            'player_name' => $currentPlayer['name'],
            'penalty' => $penalty,
        ];
    }

    // Jalankan jam giliran yang sedang berhenti (turnStartedAt = null): ronde baru, atau giliran setelah timeout
    private function startTurnClockIfPaused(array &$room): void
    {
        if (empty($room['startTime']) || !empty($room['endTime']) || empty($room['roundsData'])) {
            return;
        }

        $round = end($room['roundsData']);
        if ($round['isAnswered'] || isset($round['turnStartedAt'])) {
            return;
        }

        $room['roundsData'][(int) $round['roundNumber']]['turnStartedAt'] = now()->getTimestampMs();
    }

    // Dipanggil oleh timer di game screen saat waktunya habis. Server tetap mengecek sendiri apakah benar sudah habis.
    public function turn_timeout(Request $request)
    {
        return RoomStore::mutate($this->roomCode($request), function (array &$room) {
            if (!$this->gameAlreadyStarted($room)) {
                return $this->gameNotReadyResponse();
            }

            $timeout = $this->applyTurnTimeoutIfExpired($room);
            if ($timeout) {
                return response()->json(['state' => 'timeout'] + $timeout, 200);
            }

            return response()->json(['state' => 'running'], 200);
        });
    }

    public function show_hint(Request $request)
    {
        return RoomStore::mutate($this->roomCode($request), function (array &$room) {
            if ($timeout = $this->applyTurnTimeoutIfExpired($room)) {
                return response()->json(['state' => 'timeout'] + $timeout, 200);
            }

            if (!$this->gameAlreadyStarted($room) || empty($room['roundsData'])) {
                return $this->gameNotReadyResponse();
            }

            $currentRound = end($room['roundsData']);
            $currentRoundNum = (int) $currentRound['roundNumber'];
            if ($currentRound['isAnswered'] || !empty($room['endTime'])) {
                return response()->json(['error' => 'Ronde ini sudah selesai.'], 409);
            }

            if ($this->hintsLocked($currentRound)) {
                return response()->json([
                    'error' => 'Hint baru bisa dibuka setelah giliran ke-' . $this->mainService->hintUnlocksAfterTurn() . '.',
                ], 422);
            }

            if ($this->hintUsedThisTurn($currentRound)) {
                return response()->json(['error' => 'Hint sudah dibuka di giliran ini. Maksimal 1 hint per giliran.'], 422);
            }

            $hints = $currentRound['hints'] ?? [];
            $revealed = (int) ($currentRound['hintsRevealed'] ?? 0);
            if ($revealed >= count($hints)) {
                return response()->json(['error' => 'Tidak ada hint lagi untuk kalimat ini.'], 422);
            }

            $playersList = collect(array_values($room['playersList']));
            $currentPlayer = $playersList->firstWhere('order', $currentRound['currentPlayerTurn']);
            if (empty($currentPlayer)) {
                return $this->gameNotReadyResponse();
            }

            // Hint tidak menghabiskan giliran, hanya mengurangi skor pemain yang sedang giliran
            $penalty = $this->mainService->hintPenalty();
            $room['roundsData'][$currentRoundNum]['hintsRevealed'] = $revealed + 1;
            $room['roundsData'][$currentRoundNum]['hintLog'][] = [
                'turn' => (int) ($currentRound['turnCount'] ?? 1),
                'playerId' => $currentPlayer['id'],
                'penalty' => $penalty,
            ];
            $room['playersList'][$currentPlayer['id']]['score'] = $currentPlayer['score'] - $penalty;
            $this->appendTurnLog($room, $currentRoundNum, 'hint', $currentPlayer['id'], (int) ($currentRound['turnCount'] ?? 1), $hints[$revealed], null, -$penalty);

            return response()->json([
                'state' => 'hint_revealed',
                'hint' => $hints[$revealed],
                'hint_number' => $revealed + 1,
                'hints_total' => count($hints),
                'penalty' => $penalty,
                'player_name' => $currentPlayer['name'],
            ], 200);
        });
    }

    private function getCurrentTurnNumber($room)
    {
        $currentTurn = '1';
        $roundsData = $room['roundsData'] ?? [];

        if (!empty($roundsData)) {
            $latestRound = end($roundsData);
            if (!empty($latestRound)) {
                $latestTurn = (int)($latestRound['turnCount']);
                $currentTurn = $latestTurn;
            }
        }

        return $currentTurn;
    }

    private function getScoreLeaderboard($room)
    {
        // Skor tertinggi dulu; kalau skornya sama, urut nama (A-Z). Bukan pakai order, karena order bisa berubah tiap ronde.
        $playersData = array_values(collect($room['playersList'])->values()->sort(function ($a, $b) {
            return [$b['score'], strtolower($a['name'])] <=> [$a['score'], strtolower($b['name'])];
        })->toArray());

        return $playersData;
    }

    private function getPlayerTurnsOrder($room)
    {
        $latestRound = end($room['roundsData']);
        $currentPlayerTurn = $latestRound['currentPlayerTurn'];

        $playersData = array_values(collect(collect($room['playersList'])->values())->sortBy('order')->toArray());
        foreach ($playersData as $index => $player) {
            $playersData[$index]['currentlyPlay'] = false;
            // Strict, karena null == 0 bernilai true di PHP
            if ($player['order'] !== null && (int) $player['order'] === (int) $currentPlayerTurn) {
                $playersData[$index]['currentlyPlay'] = true;
            }
        }

        return $playersData;
    }

    /**
     * Buat ronde berikutnya kalau ronde sekarang sudah terjawab (atau ronde pertama kalau belum ada).
     * Mengembalikan true kalau barusan urutan pemain diacak untuk ronde baru (pengaturan "Acak Urutan Tiap Ronde"),
     * supaya layar bisa menampilkan pemberitahuannya.
     */
    private function make_new_rounds(array &$room): bool
    {
        $roundsAmount = $room['roundsAmount'];

        if (empty($room['roundsData'])) {
            // No rounds started, initialize first round and first turn
            $room['roundsData'][1] = $this->new_round_data(1, $room['loadedWordsList'][0], 0);
        } else {
            // Round has started
            $currentRound = end($room['roundsData']);
            $currentRoundNumber = (int)($currentRound['roundNumber']);
            $noWordsLeft = !isset($room['loadedWordsList'][$currentRoundNumber]);
            if (($currentRoundNumber >= $roundsAmount || $noWordsLeft) && $currentRound['isAnswered']) {
                // Final round is answered, game ended (endTime cukup diisi sekali)
                if (empty($room['endTime'])) {
                    $room['endTime'] = now('Asia/Jakarta')->toDateTimeString();
                }
            } else if ($currentRound['isAnswered']) {
                // Current round already answered, make new one next.
                $shuffleEachRound = (bool) ($room['shuffleEachRound'] ?? false);

                if ($shuffleEachRound) {
                    // Urutan diacak ulang dan ronde baru selalu mulai dari order 0. Karena semua ronde di mode ini
                    // mulai dari order 0, pemain dengan order 0 sekarang = pemain pertama ronde sebelumnya.
                    // Log giliran menyimpan playerId (bukan order), jadi ronde lama tidak terpengaruh.
                    $previousFirst = collect($room['playersList'])->first(fn ($player) => $player['order'] !== null && (int) $player['order'] === 0);
                    $room['playersList'] = $this->shuffle_player_order($room['playersList'], $previousFirst['id'] ?? null);
                    $nextPlayerTurn = 0;
                } else {
                    $currentPlayerTurn = (int)($currentRound['currentPlayerTurn']);
                    $nextPlayerTurn = (((count($room['playersList']) - 1) == $currentPlayerTurn) ? 0 : ($currentPlayerTurn + 1));
                }

                $room['roundsData'][$currentRoundNumber + 1] = $this->new_round_data(
                    $currentRoundNumber + 1,
                    $room['loadedWordsList'][$currentRoundNumber],
                    $nextPlayerTurn
                );
                $room['currentRound'] = $currentRoundNumber + 1;

                return $shuffleEachRound;
            }
        }

        return false;
    }

    public function guess_the_sentence(Request $request)
    {
        $sentence = $request->input('sentence', null);
        $sentence = is_string($sentence) ? $sentence : '';
        // Versi yang rapi (spasi tetap ada) untuk ditampilkan di ringkasan game over
        $sentenceForLog = strtoupper(preg_replace('/\s+/', ' ', trim($sentence)));
        $sentence = trim(strtoupper(str_replace(' ','',$sentence)));

        return RoomStore::mutate($this->roomCode($request), function (array &$room) use ($sentence, $sentenceForLog) {
            // Tebakan yang masuk setelah waktu giliran habis ditolak, giliran langsung dipindah
            if ($timeout = $this->applyTurnTimeoutIfExpired($room)) {
                return response()->json(['state' => 'timeout'] + $timeout, 200);
            }

            // Cek string kosong secara eksplisit: "0" bernilai false di PHP, jadi `if ($sentence)` akan melewatinya
            if ($sentence !== '') {
                if (!$this->gameAlreadyStarted($room) || empty($room['roundsData'])) {
                    return $this->gameNotReadyResponse();
                }
                $currentRound = end($room['roundsData']);
                $currentRoundNum = (int) $currentRound['roundNumber'];

                $guessedLetters = $currentRound['guessedLetters'];
                $currentPlayerTurn = $currentRound['currentPlayerTurn'];
                $isAnswered = $currentRound['isAnswered'];
                $playersList = collect(array_values($room['playersList']));
                $playersCount = count($playersList);
                $nextPlayerTurn = ((($playersCount - 1) == $currentPlayerTurn) ? 0 : ($currentPlayerTurn + 1));
                $currentPlayer = $playersList->firstWhere('order', $currentPlayerTurn);
                if (empty($currentPlayer)) {
                    return $this->gameNotReadyResponse();
                }
                $currentPlayerScore = $currentPlayer['score'];
                $turnCount = $currentRound['turnCount'];
                $currentWord = trim(strtoupper(str_replace(' ','',$currentRound['currentWord'])));

                $remainingLetters = $currentWord;
                foreach ($guessedLetters as $letter) {
                    $remainingLetters = str_replace($letter, '', $remainingLetters);
                }
                $remainingLettersCount = strlen($remainingLetters);

                if (!$isAnswered) {
                    if ($sentence === $currentWord) {
                        $score = 100 + ($remainingLettersCount * 20);
                    } else {
                        $score = $remainingLettersCount * -20;
                    }

                    $room['playersList'][$currentPlayer['id']]['score'] = $currentPlayerScore + $score;
                    $this->appendTurnLog($room, $currentRoundNum, 'sentence', $currentPlayer['id'], (int) $turnCount, $sentenceForLog, $sentence === $currentWord, (int) $score);

                    if ($sentence === $currentWord) {
                        $room['roundsData'][$currentRoundNum]['isAnswered'] = true;
                        $room['roundsData'][$currentRoundNum]['roundWinner'] = $currentPlayer['id'];

                        $orderShuffled = $this->make_new_rounds($room);

                        return response()->json([
                            'state' => 'next_round',
                            'sentence' => '"' . trim(strtoupper($currentRound['currentWord'])) . '"',
                            'order_shuffled' => $orderShuffled, // false di ronde terakhir, karena tidak ada ronde baru
                        ], 200);
                    } else {
                        $room['roundsData'][$currentRoundNum]['currentPlayerTurn'] = $nextPlayerTurn;
                        $room['roundsData'][$currentRoundNum]['turnCount'] = $turnCount + 1;
                        $room['roundsData'][$currentRoundNum]['turnStartedAt'] = now()->getTimestampMs();
                    }
                }
            }

            return response()->json([
                'state' => 'next_turn',
                'sentence' => $sentence
            ], 200);
        });
    }

    public function guess_the_leter(Request $request)
    {
        $letter = $request->input('letter', null);
        $letter = is_string($letter) ? trim(strtoupper($letter)) : '';

        return RoomStore::mutate($this->roomCode($request), function (array &$room) use ($letter) {
            // Tebakan yang masuk setelah waktu giliran habis ditolak, giliran langsung dipindah
            if ($timeout = $this->applyTurnTimeoutIfExpired($room)) {
                return response()->json(['state' => 'timeout'] + $timeout, 200);
            }

            // Cek string kosong secara eksplisit: tombol "0" mengirim "0", yang bernilai false di PHP
            if ($letter !== '') {
                if (!$this->gameAlreadyStarted($room) || empty($room['roundsData'])) {
                    return $this->gameNotReadyResponse();
                }
                $currentRound = end($room['roundsData']);
                $currentRoundNum = (int) $currentRound['roundNumber'];

                $availableLetters = $currentRound['availableLetters'];
                $guessedLetters = $currentRound['guessedLetters'];
                $currentPlayerTurn = $currentRound['currentPlayerTurn'];
                $isAnswered = $currentRound['isAnswered'];
                $playersList = collect(array_values($room['playersList']));
                $playersCount = count($playersList);
                $nextPlayerTurn = ((($playersCount - 1) == $currentPlayerTurn) ? 0 : ($currentPlayerTurn + 1));
                $currentPlayer = $playersList->firstWhere('order', $currentPlayerTurn);
                if (empty($currentPlayer)) {
                    return $this->gameNotReadyResponse();
                }
                $currentPlayerScore = $currentPlayer['score'];
                $turnCount = $currentRound['turnCount'];

                // Perbandingan strict (true / ===), karena sekarang ada angka: jangan sampai "0" dibandingkan secara longgar
                if (in_array($letter, $availableLetters, true) && !in_array($letter, $guessedLetters, true) && !$isAnswered) {
                    // Kalau huruf belum ketebak, cek
                    $currentWord = str_replace(' ','',trim(strtoupper($currentRound['currentWord'])));
                    $uniqueLetters = [];
                    $occurrences = 0;
                    foreach (str_split($currentWord) as $char) {
                        if (!in_array($char, $uniqueLetters, true)) { $uniqueLetters[] = $char; }
                        if ($char === $letter) { $occurrences++;}
                    }

                    if ($occurrences > 0) {
                        $score = 25 + (round(100/$occurrences));
                    } else {
                        $score = -25;
                    }

                    // Scoring and letter control
                    $key = array_search($letter, $availableLetters, true);
                    if ($key !== false) {
                        $guessedLetters[] = $letter;
                        unset($availableLetters[$key]);

                        $allRevealed = empty(array_diff($uniqueLetters, $guessedLetters));

                        $room['roundsData'][$currentRoundNum]['availableLetters'] = $availableLetters;
                        $room['roundsData'][$currentRoundNum]['guessedLetters'] = $guessedLetters;
                        $room['playersList'][$currentPlayer['id']]['score'] = $currentPlayerScore + $score;
                        $this->appendTurnLog($room, $currentRoundNum, 'letter', $currentPlayer['id'], (int) $turnCount, $letter, $occurrences > 0, (int) $score);

                        if ($allRevealed) {
                            $room['roundsData'][$currentRoundNum]['isAnswered'] = true;
                            $room['roundsData'][$currentRoundNum]['roundWinner'] = $currentPlayer['id'];

                            $orderShuffled = $this->make_new_rounds($room);

                            return response()->json([
                                'state' => 'next_round',
                                'sentence' => '"' . trim(strtoupper($currentRound['currentWord'])) . '"',
                                'order_shuffled' => $orderShuffled, // false di ronde terakhir, karena tidak ada ronde baru
                            ], 200);
                        } else {
                            $room['roundsData'][$currentRoundNum]['currentPlayerTurn'] = $nextPlayerTurn;
                            $room['roundsData'][$currentRoundNum]['turnCount'] = $turnCount + 1;
                            $room['roundsData'][$currentRoundNum]['turnStartedAt'] = now()->getTimestampMs();
                        }
                    }
                }
            }

            return response()->json([
                'state' => 'next_turn',
                'sentence' => null,
            ], 200);
        });
    }

    public function game_over_screen(Request $request)
    {
        $room = $this->roomSnapshot($request);
        $scoreBoard = $this->getScoreLeaderboard(['playersList' => RoomPlayers::listForBrowser($room)]);

        return view('game-views.game-over-screen', [
            'leaderBoard' => $scoreBoard,
            'summary' => $this->buildGameSummary($room),
        ]);
    }

    // Untuk modal "Detail Room" di header. Hanya field yang ditampilkan, jadi jawaban dan hash token tidak ikut terkirim.
    public function room_details(Request $request)
    {
        $room = $this->roomSnapshot($request);

        return response()->json([
            'code' => $room['code'],
            'roomName' => $room['roomName'] ?? $room['code'],
            'sessionCreatedAt' => $room['sessionCreatedAt'] ?? null,
            'startTime' => $room['startTime'] ?? null,
            'endTime' => $room['endTime'] ?? null,
            'playersList' => RoomPlayers::listForBrowser($room),
            'youAreHost' => $this->isHost($request, $room),
        ]);
    }

    // Hanya host. Pemain lain ikut kembali ke main menu saat layar mereka memuat data berikutnya (room tidak ditemukan).
    public function delete_room(Request $request)
    {
        if (!$this->isHost($request, $this->roomSnapshot($request))) {
            return $this->hostOnlyResponse();
        }

        RoomStore::delete($this->roomCode($request));
        RoomCookie::forget();

        return response()->json(['success' => 'Room berhasil dihapus.']);
    }

    /**
     * Keluar dari room. Browser ini melupakan room-nya (cookie dihapus), lalu:
     * - di lobby: pemainnya dihapus dari daftar;
     * - di tengah game: pemainnya tetap di daftar (skor dan urutan giliran masih dipakai), tapi tokenHash-nya
     *   dihapus dan diberi leftAt, jadi tidak bisa kembali. Gilirannya belum dilewati otomatis (fase 4);
     * - setelah game selesai: room tidak diubah, supaya ringkasannya tetap utuh.
     * Kalau host yang keluar, host pindah ke pemain yang paling dulu bergabung. Kalau tidak ada pemain lagi, room dihapus.
     */
    public function leave_room(Request $request)
    {
        $code = $this->roomCode($request);
        $playerId = $this->playerId($request);

        $deleteRoom = RoomStore::mutate($code, function (array &$room) use ($playerId) {
            if (!isset($room['playersList'][$playerId]) || !empty($room['endTime'])) {
                return false;
            }

            if ($this->gameAlreadyStarted($room)) {
                unset($room['playersList'][$playerId]['tokenHash']);
                $room['playersList'][$playerId]['leftAt'] = now('Asia/Jakarta')->toDateTimeString();
            } else {
                unset($room['playersList'][$playerId]);
            }

            if ((string) ($room['hostPlayerId'] ?? '') === $playerId) {
                $room['hostPlayerId'] = RoomPlayers::nextHost($room, $playerId);
            }

            // Tidak ada pemain yang tersisa
            return RoomPlayers::nextHost($room, null) === null;
        });

        // Dihapus di luar mutate(), karena delete() juga mengambil lock room yang sama
        if ($deleteRoom) {
            RoomStore::delete($code);
        }
        RoomCookie::forget();

        $message = 'Kamu sudah keluar dari room.';
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => $message]);
        }

        return redirect()->route('main-menu')->with('success', $message);
    }

    /**
     * Ringkasan per ronde untuk game over screen: kalimat, pemenang, desc/image dari pack (kalau ada),
     * dan semua aksi dari turnLog. Game lama (sebelum ada turnLog) hanya punya daftar huruf yang ditebak.
     */
    private function buildGameSummary(array $room): array
    {
        $players = $room['playersList'] ?? [];
        $playerName = fn ($id) => $players[$id]['name'] ?? '(pemain tidak ditemukan)';
        $packs = WordsList::all(); // dimuat sekali untuk semua ronde

        $summary = [];
        foreach ($room['roundsData'] ?? [] as $round) {
            $word = (string) ($round['currentWord'] ?? '');
            $info = WordsList::wordInfo($packs, $round['packId'] ?? null, $round['wordId'] ?? null, $word);

            $events = array_map(fn ($event) => [
                'turn' => (int) ($event['turn'] ?? 0),
                'player' => $playerName($event['playerId'] ?? null),
                'type' => $event['type'] ?? '',
                'value' => $event['value'] ?? null,
                'correct' => $event['correct'] ?? null,
                'points' => (int) ($event['points'] ?? 0),
            ], $round['turnLog'] ?? []);

            $summary[] = [
                'number' => (int) ($round['roundNumber'] ?? 0),
                'word' => $word,
                'answered' => (bool) ($round['isAnswered'] ?? false),
                'winner' => !empty($round['roundWinner']) ? $playerName($round['roundWinner']) : null,
                'hasTurnLog' => array_key_exists('turnLog', $round),
                'events' => $events,
                'guessedLetters' => $round['guessedLetters'] ?? [],
                'descHtml' => $info['descHtml'],
                'imageUrl' => $info['imageUrl'],
            ];
        }

        return $summary;
    }
}
