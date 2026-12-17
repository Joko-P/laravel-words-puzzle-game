<?php

namespace App\Http\Controllers;

use App\Exceptions\RoomNotFoundException;
use App\Services\ItemEffects;
use App\Services\MainService;
use App\Services\RoomCookie;
use App\Services\RoomPlayers;
use App\Services\RoomStore;
use App\Services\ShopItems;
use App\Services\WordsList;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Semua data game ada di file room (RoomStore), bukan di session.
 * - Endpoint yang hanya membaca memakai roomSnapshot() (dibaca middleware RoomAccess di awal request).
 * - Endpoint yang mengubah data membungkus seluruh isinya dengan RoomStore::mutate(), termasuk membuat response-nya,
 *   supaya dua request yang datang bersamaan (klik cepat, atau klik bersamaan dengan timeout) tidak saling menimpa.
 * - Helper private menerima array &$room dan mengubahnya langsung; mutate() yang menyimpan hasilnya.
 */
class GameController extends Controller
{
    // Jeda yang diatur server (lihat startBreak), dalam milidetik
    private const START_BREAK_MS = 3000;   // "Bersiap!" saat game dimulai, supaya semua layar sempat pindah dari lobby
    private const ROUND_BREAK_MS = 4000;   // popup kalimat yang benar setelah ronde selesai
    private const TIMEOUT_BREAK_MS = 2500; // pemberitahuan waktu giliran habis
    private const END_BREAK_MS = 3000;     // host mengakhiri game, sebelum semua layar pindah ke hasil akhir
    private const STEAL_BREAK_MS = 6500;   // roda Steal berputar (sekitar 4 detik) lalu hasilnya
    private const KW_BREAK_MS = 5500;      // roda "Double Point" (KW) berputar setelah tebakan benar, lalu hasilnya
    private const EVENTS_KEPT = 30;        // event terakhir yang disimpan di room (lihat addEvent)
    private const TURN_TIME_LIMIT_MAX = 300; // batas waktu giliran terlama yang bisa dipilih host (detik)

    protected $mainService;

    // Cache RoomStore::lastSeen() untuk request ini (lihat lastSeen())
    private ?array $lastSeenCache = null;

    // Giliran yang barusan dilewati karena diblok (consumeBlocksAtTurnStart). Ikut ke event berikutnya (addEvent), lalu dikosongkan.
    private array $pendingBlocked = [];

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
            // Semua pack (tanpa kalimatnya) hanya untuk host, untuk modal "Pilih Pack". Dengan game.hide_unverified_packs,
            // pack yang belum diverifikasi hanya muncul untuk pembuatnya (akun yang sedang masuk di browser host).
            'allPacks' => $isHost ? WordsList::summaries(WordsList::visibleIds(Auth::id())) : [],
            // Pengaturan yang tersimpan di room, supaya host baru (setelah pergantian host) melanjutkan pilihan yang sama
            'lobbySettings' => $this->lobbySettings($room),
            // Link undangan: membuka main menu dengan form "Gabung Room" yang kodenya sudah terisi
            'inviteUrl' => route('main-menu', ['join' => $room['code']]),
            'pollIntervalMs' => max(250, (int) config('game.poll_interval_ms')),
            'maxPlayers' => RoomPlayers::maxPlayers($room),
            'maxItemsOptions' => ShopItems::maxItemsOptions(),
        ]);
    }

    /**
     * Pengaturan lobby yang dipilih host (pack, jumlah ronde, timer, acak urutan). Disimpan di room supaya semua
     * pemain bisa melihatnya lewat polling. Saat game dimulai, yang dipakai tetap isi form host (lihat start_game).
     */
    private function lobbySettings(array $room): array
    {
        $saved = is_array($room['lobbySettings'] ?? null) ? $room['lobbySettings'] : [];

        return [
            'packs' => array_values(array_filter((array) ($saved['packs'] ?? []), 'is_string')),
            'rounds' => isset($saved['rounds']) ? (int) $saved['rounds'] : null,
            'turnTimeLimit' => min(self::TURN_TIME_LIMIT_MAX, max(0, (int) ($saved['turnTimeLimit'] ?? 0))),
            'shuffleEachRound' => (bool) ($saved['shuffleEachRound'] ?? false),
            // Toko: di lobby bawaannya aktif (beda dengan game yang sudah berjalan tanpa shopEnabled, lihat ShopItems::enabledIn)
            'shopEnabled' => (bool) ($saved['shopEnabled'] ?? true),
            'maxItems' => in_array((int) ($saved['maxItems'] ?? 0), ShopItems::maxItemsOptions(), true) ? (int) $saved['maxItems'] : ShopItems::defaultMaxItems(),
            // Boleh belanja saat giliran sendiri: di lobby bawaannya boleh
            'shopBuyOwnTurn' => (bool) ($saved['shopBuyOwnTurn'] ?? true),
        ];
    }

    // Pengaturan lobby untuk browser: pack-nya berupa data tampilan (nama, deskripsi, ikon), tanpa kalimat
    private function lobbySettingsForBrowser(array $room): array
    {
        $settings = $this->lobbySettings($room);
        // Pack yang baru saja disembunyikan admin tidak ditampilkan lagi (Start juga menolaknya)
        $all = WordsList::all();
        $settings['packs'] = array_values(array_filter($settings['packs'], fn ($id) => !($all[$id]['hidden'] ?? false)));
        $packs = WordsList::summaries($settings['packs']);

        return [
            'packs' => $packs,
            'availableWords' => WordsList::uniqueWordCount(array_column($packs, 'id')),
        ] + $settings;
    }

    /**
     * Host mengubah pengaturan lobby. Pack yang tidak ada (misal file-nya baru dihapus) atau disembunyikan dari host ini
     * (game.hide_unverified_packs) dibuang diam-diam.
     */
    public function update_lobby_settings(Request $request)
    {
        // Validator manual, karena error validasi di luar api/* dirender sebagai redirect (lihat bootstrap/app.php)
        $validator = Validator::make($request->all(), [
            'packs' => ['nullable', 'array', 'max:100'],
            'packs.*' => ['string', 'max:100'],
            'rounds' => ['nullable', 'integer', 'min:1', 'max:16'],
            'turnTimeLimit' => ['nullable', 'integer', 'min:0', 'max:' . self::TURN_TIME_LIMIT_MAX],
            'shuffleEachRound' => ['nullable', 'boolean'],
            'shopEnabled' => ['nullable', 'boolean'],
            'shopBuyOwnTurn' => ['nullable', 'boolean'],
            'maxItems' => ['nullable', 'integer', Rule::in(ShopItems::maxItemsOptions())],
        ]);
        if ($validator->fails()) {
            return response()->json(['error' => $validator->errors()->first()], 422);
        }
        $validated = $validator->validated();

        $existing = WordsList::all();
        $packs = array_values(array_unique(array_filter(
            (array) ($validated['packs'] ?? []),
            fn ($id) => isset($existing[$id]) && !WordsList::isHiddenFrom($existing[$id], Auth::id())
        )));

        return RoomStore::mutate($this->roomCode($request), function (array &$room) use ($request, $validated, $packs) {
            if (!$this->isHost($request, $room)) {
                return $this->hostOnlyResponse();
            }
            if ($this->gameAlreadyStarted($room)) {
                return response()->json(['error' => 'Game sudah dimulai!'], 409);
            }

            $room['lobbySettings'] = [
                'packs' => $packs,
                'rounds' => isset($validated['rounds']) ? (int) $validated['rounds'] : null,
                'turnTimeLimit' => (int) ($validated['turnTimeLimit'] ?? 0),
                'shuffleEachRound' => (bool) ($validated['shuffleEachRound'] ?? false),
                'shopEnabled' => (bool) ($validated['shopEnabled'] ?? true),
                'maxItems' => isset($validated['maxItems']) ? (int) $validated['maxItems'] : ShopItems::defaultMaxItems(),
                'shopBuyOwnTurn' => (bool) ($validated['shopBuyOwnTurn'] ?? true),
            ];

            return response()->json(['success' => true, 'settings' => $this->lobbySettingsForBrowser($room)], 200);
        });
    }

    /**
     * Dipanggil berulang (polling) oleh lobby. Kalau ?since= sama dengan version room, cukup balas unchanged,
     * supaya tiap polling tetap kecil. Daftar pemain urut sesuai urutan bergabung, tanpa hash token.
     */
    public function lobby_state(Request $request)
    {
        $room = $this->roomSnapshot($request);
        if ($this->hostNeedsHandover($room)) {
            // Host offline: pindahkan ke pemain lain yang online, supaya game tetap bisa dimulai
            $room = RoomStore::mutate($this->roomCode($request), function (array &$fresh) {
                $this->handOverHostIfOffline($fresh);
                return $fresh;
            });
            // version di $room masih yang lama, jadi polling berikutnya otomatis memuat data lengkap lagi
        }
        $version = (int) ($room['version'] ?? 0);
        $online = $this->onlineIds($room);

        if ((string) $request->query('since', '') === (string) $version) {
            // Status online tidak mengubah version room, jadi selalu ikut dikirim
            return response()->json(['version' => $version, 'unchanged' => true, 'online' => $online]);
        }

        $players = array_values(RoomPlayers::listForBrowser($room));
        foreach ($players as $index => $player) {
            $players[$index]['isYou'] = $player['id'] === $this->playerId($request);
            $players[$index]['online'] = in_array($player['id'], $online, true);
        }

        return response()->json([
            'version' => $version,
            'unchanged' => false,
            'started' => $this->gameAlreadyStarted($room),
            'hostPlayerId' => $room['hostPlayerId'] ?? null,
            'youAreHost' => $this->isHost($request, $room),
            'players' => $players,
            'settings' => $this->lobbySettingsForBrowser($room),
        ]);
    }

    /**
     * Host mengeluarkan pemain lain. Di lobby pemainnya dihapus dari daftar; di tengah game dia diperlakukan
     * seperti keluar sendiri (lihat removeFromGame). Setelah game selesai tidak bisa lagi.
     */
    public function kick_player(Request $request)
    {
        $player_id = (string) $request->input('player_id');

        return RoomStore::mutate($this->roomCode($request), function (array &$room) use ($request, $player_id) {
            if (!$this->isHost($request, $room)) {
                return $this->hostOnlyResponse();
            }
            if (!empty($room['endTime'])) {
                return response()->json(['error' => 'Game sudah selesai.'], 409);
            }
            if ($player_id === $this->playerId($request)) {
                return response()->json(['error' => 'Host tidak bisa mengeluarkan diri sendiri. Pakai "Keluar Room".'], 422);
            }

            // Pemain yang sudah tidak ada / sudah keluar (misal tombolnya diklik dua kali) cukup diabaikan
            if ($player_id === '' || !isset($room['playersList'][$player_id]) || !empty($room['playersList'][$player_id]['leftAt'])) {
                return response()->json(['success' => true], 200);
            }

            if ($this->gameAlreadyStarted($room)) {
                $this->removeFromGame($room, $player_id, 'kicked');
            } else {
                $room['kickedTokenHashes'][] = $room['playersList'][$player_id]['tokenHash'];
                unset($room['playersList'][$player_id]);
            }

            return response()->json(['success' => true], 200);
        });
    }

    /**
     * Host mengakhiri game sekarang juga: semua layar melihat jeda singkat (beserta jawaban ronde yang sedang
     * berjalan), lalu pindah ke hasil akhir dengan skor saat ini. Ronde yang sedang berjalan tercatat "tidak terjawab".
     */
    public function end_game(Request $request)
    {
        return RoomStore::mutate($this->roomCode($request), function (array &$room) use ($request) {
            if (!$this->isHost($request, $room)) {
                return $this->hostOnlyResponse();
            }
            if (!$this->gameAlreadyStarted($room) || empty($room['roundsData'])) {
                return $this->gameNotReadyResponse();
            }
            if (!empty($room['endTime'])) {
                return response()->json(['error' => 'Game sudah selesai.'], 409);
            }

            $round = end($room['roundsData']);
            $host = $room['playersList'][$this->playerId($request)];
            $room['endTime'] = now('Asia/Jakarta')->toDateTimeString();
            $this->startBreak($room, 'game_ended', self::END_BREAK_MS, [
                'playerId' => $host['id'],
                'playerName' => $host['name'],
                'roundNumber' => (int) $round['roundNumber'],
                // Jawaban ronde yang belum selesai, supaya tidak penasaran (ronde yang sudah terjawab tidak perlu)
                'answer' => $round['isAnswered'] ? null : trim(strtoupper((string) $round['currentWord'])),
            ]);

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
                    if (empty($word) || WordsList::isHiddenFrom($word, Auth::id())) {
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
                'max:' . self::TURN_TIME_LIMIT_MAX,
            ],
            // Checkbox "Acak Urutan Tiap Ronde": kalau tidak dicentang, field-nya tidak terkirim sama sekali
            'acakUrutan' => [
                'nullable',
                'boolean',
            ],
            // Toko: form mengirim hidden input "0" sebelum checkbox-nya, jadi tidak dicentang = "0"
            'tokoItem' => [
                'nullable',
                'boolean',
            ],
            'maksItem' => [
                'nullable',
                'integer',
                Rule::in(ShopItems::maxItemsOptions()),
            ],
            // "Belanja saat giliran sendiri": juga dengan hidden input "0" sebelum checkbox-nya
            'beliSaatGiliran' => [
                'nullable',
                'boolean',
            ],
        ], [
            'maksItem.in' => 'Pilih jumlah maksimal item dari pilihan yang ada.',
            'batasWaktu.integer' => 'Batas waktu harus berupa angka bulat (detik).',
            'batasWaktu.min' => 'Batas waktu minimal 0 detik (0 = tanpa batas waktu).',
            'batasWaktu.max' => 'Batas waktu maksimal ' . self::TURN_TIME_LIMIT_MAX . ' detik.',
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
            $room['shopEnabled'] = (bool) ($validated['tokoItem'] ?? true);
            $room['maxItems'] = isset($validated['maksItem']) ? (int) $validated['maksItem'] : ShopItems::defaultMaxItems();
            $room['shopBuyOwnTurn'] = (bool) ($validated['beliSaatGiliran'] ?? true);
            ItemEffects::initPlayers($room);
            $room['lobbySettings'] = [
                'packs' => array_values($validated['wordsList']),
                'rounds' => $roundsAmount,
                'turnTimeLimit' => $room['turnTimeLimit'],
                'shuffleEachRound' => $room['shuffleEachRound'],
                'shopEnabled' => $room['shopEnabled'],
                'maxItems' => $room['maxItems'],
                'shopBuyOwnTurn' => $room['shopBuyOwnTurn'],
            ];
            $room['startTime'] = now('Asia/Jakarta')->toDateTimeString();

            // Ronde 1 langsung dibuat, dengan jeda "Bersiap!" sampai semua layar pindah dari lobby (polling)
            $this->make_new_rounds($room);
            $first = $this->currentTurnPlayer($room);
            $this->startBreak($room, 'game_start', self::START_BREAK_MS, [
                'roundNumber' => 1,
                'nextPlayerId' => $first['id'] ?? null,
                'nextPlayerName' => $first['name'] ?? null,
            ]);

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
                        'hintPenalties' => $entry['hintPenalties'],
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
            // Harga tiap hint dari pack-nya (null = hint_penalty), sejajar dengan hints. Room lama tidak punya ini.
            'hintPenalties' => is_array($wordEntry) ? array_values((array) ($wordEntry['hintPenalties'] ?? [])) : [],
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
     * $type: 'letter' | 'sentence' | 'hint' | 'timeout' | 'left' | 'kicked' | 'skipped' | 'blocked' | 'item' | 'steal'.
     * $correct null kalau tidak relevan (hint / timeout). $extra: data tambahan, misal efek item
     * (basePoints, modifiers, consumed) atau targetId untuk item.
     */
    private function appendTurnLog(array &$room, int $roundNumber, string $type, string $playerId, int $turn, ?string $value, ?bool $correct, int $points, array $extra = []): void
    {
        $room['roundsData'][$roundNumber]['turnLog'][] = [
            'turn' => $turn,
            'playerId' => $playerId,
            'type' => $type,
            'value' => $value,
            'correct' => $correct,
            'points' => $points,
        ] + $extra;
    }

    /**
     * Satu-satunya tempat skor pemain berubah. Kode baru yang menambah / mengurangi poin harus lewat sini
     * (dan poin tebakan lewat ItemEffects::applyGuessPoints dulu), supaya efek item tidak terlewat.
     */
    private function addScore(array &$room, string $playerId, int $delta): void
    {
        if (isset($room['playersList'][$playerId])) {
            $room['playersList'][$playerId]['score'] = (int) $room['playersList'][$playerId]['score'] + $delta;
        }
    }

    // Data efek item untuk turnLog (hanya kalau ada efek, supaya log tebakan biasa tetap ringkas)
    private function modifierLogData(array $result): array
    {
        return empty($result['modifiers']) ? [] : ['basePoints' => $result['base'], 'modifiers' => $result['modifiers']];
    }

    /**
     * Acak urutan pemain (order 0, 1, 2, ...). Urutan pertama selalu pemain yang belum keluar (leftAt), karena
     * ronde baru mulai dari order 0. $avoidFirstIds: pemain yang sebaiknya tidak dapat urutan pertama, dari yang
     * paling penting (dipakai saat urutan diacak tiap ronde: pemenang ronde sebelumnya, lalu pemain pertama ronde
     * sebelumnya). Kalau tidak ada pilihan lain, aturan yang paling belakang dilepas dulu.
     */
    private function shuffle_player_order(array $playersList, array $avoidFirstIds = []): array
    {
        $playersIds = array_keys($playersList);
        shuffle($playersIds);

        $active = array_values(array_filter($playersIds, fn ($id) => empty($playersList[$id]['leftAt'])));
        $avoid = array_values(array_filter($avoidFirstIds, 'is_string'));
        $candidates = [];
        // Coba hindari semua dulu; kalau tidak ada calon, lepas aturan yang paling belakang, dan seterusnya
        for ($keep = count($avoid); $keep >= 0 && empty($candidates); $keep--) {
            $avoidNow = array_slice($avoid, 0, $keep);
            $candidates = array_values(array_filter($active, fn ($id) => !in_array($id, $avoidNow, true)));
        }

        if (!empty($candidates)) {
            // Calon acak dipindah ke urutan pertama (tukar posisi), pemain lain tetap teracak
            $first = $candidates[array_rand($candidates)];
            $index = array_search($first, $playersIds, true);
            [$playersIds[0], $playersIds[$index]] = [$playersIds[$index], $playersIds[0]];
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

        return view('game-views.game-screen', [
            'pollIntervalMs' => max(250, (int) config('game.poll_interval_ms')),
            // Katalog Toko (nama, deskripsi, harga, ikon), sama untuk semua pemain
            'shopCatalog' => ShopItems::catalogForBrowser(),
        ]);
    }

    /**
     * Dipanggil berulang (polling) oleh game screen semua pemain.
     * - ?since=<version>: kalau room tidak berubah dan tidak ada yang perlu diproses (misal waktu giliran habis),
     *   cukup balas unchanged tanpa mengunci room secara exclusive.
     * - ?event=<id>: event (aksi pemain lain) setelah id itu ikut dikirim, supaya tiap layar menampilkannya sekali.
     * Waktu giliran yang habis diproses di sini, oleh polling siapa pun, jadi tetap jalan walaupun layar
     * pemain yang sedang giliran tertutup.
     */
    public function game_screen_data(Request $request)
    {
        $snapshot = $this->roomSnapshot($request);
        $since = $request->query('since');
        $sinceEvent = $request->query('event');
        $sinceEvent = is_numeric($sinceEvent) ? (int) $sinceEvent : null;

        if ($since !== null && (string) $since === (string) ($snapshot['version'] ?? '') && !$this->needsUpdate($snapshot)) {
            // Status online tidak mengubah version room, jadi selalu ikut dikirim
            return response()->json(['version' => (int) $snapshot['version'], 'unchanged' => true, 'online' => $this->onlineIds($snapshot)]);
        }

        return RoomStore::mutate($this->roomCode($request), function (array &$room) use ($request, $sinceEvent) {
            if (!$this->gameAlreadyStarted($room)) {
                return $this->gameNotReadyResponse();
            }

            $before = $room;
            $this->applyTurnTimeoutIfExpired($room);
            $this->handOverHostIfOffline($room);
            $this->skipOfflinePlayers($room);
            $this->make_new_rounds($room);
            // Hanya untuk room yang dimulai sebelum ada jeda dari server (jam giliran null tanpa jeda)
            $this->startTurnClockIfPaused($room);

            // mutate() menaikkan version setelah callback ini selesai, jadi version yang dikirim dihitung di sini
            $version = (int) ($room['version'] ?? 0) + ($room !== $before ? 1 : 0);

            return response()->json($this->screenState($request, $room, $version, $sinceEvent));
        });
    }

    // Apakah polling harus lewat mutate() walaupun version-nya sama (ada yang perlu diproses server)
    private function needsUpdate(array $room): bool
    {
        if (!$this->gameAlreadyStarted($room) || !empty($room['endTime'])) {
            return false;
        }
        if (empty($room['roundsData'])) {
            return true;
        }

        $round = end($room['roundsData']);

        return $this->timeoutDue($room)
            || (!$round['isAnswered'] && !isset($round['turnStartedAt']))
            || $this->hostNeedsHandover($room)
            || $this->currentPlayerOffline($room);
    }

    /**
     * Data game screen untuk browser ini. Tidak berisi jawaban ronde yang sedang berjalan (diganti maskedWord),
     * daftar kalimat berikutnya, hint yang belum dibuka, maupun hash token pemain.
     */
    private function screenState(Request $request, array $room, int $version, ?int $sinceEvent): array
    {
        $roomForBrowser = $room;
        $roomForBrowser['playersList'] = RoomPlayers::listForBrowser($room);
        unset(
            $roomForBrowser['loadedWordsList'],
            $roomForBrowser['events'],
            $roomForBrowser['eventSeq'],
            $roomForBrowser['break'],
            $roomForBrowser['kickedTokenHashes']
        );
        foreach ($roomForBrowser['roundsData'] as $roundNumber => $round) {
            unset($roomForBrowser['roundsData'][$roundNumber]['hints']);
            if (empty($round['isAnswered'])) {
                $roomForBrowser['roundsData'][$roundNumber]['currentWord'] = $this->maskedWord($round);
                unset($roomForBrowser['roundsData'][$roundNumber]['wordId'], $roomForBrowser['roundsData'][$roundNumber]['packId']);
            }
        }

        $me = $this->playerId($request);
        $current = $this->currentTurnPlayer($room);
        $latestRound = end($room['roundsData']);
        $break = $this->activeBreak($room);
        $isMyTurn = empty($room['endTime']) && $break === null && $latestRound && !$latestRound['isAnswered']
            && $current !== null && $current['id'] === $me;
        $myPlayer = $room['playersList'][$me] ?? [];

        return [
            'version' => $version,
            'unchanged' => false,
            'you' => $me,
            'is_my_turn' => $isMyTurn,
            'current_player_id' => $current['id'] ?? null,
            'current_player_name' => $current['name'] ?? '',
            // Untuk tanda "bersiap" (kuning) di layar pemain berikutnya
            'next_player_id' => empty($room['endTime']) ? $this->upcomingPlayerId($room) : null,
            // -1 = urutan giliran dibalik (item Reverse)
            'turn_direction' => $this->turnDirection($room),
            'online' => $this->onlineIds($room),
            'you_are_host' => $this->isHost($request, $room),
            'game_over' => !empty($room['endTime']),
            'game_session_data' => $roomForBrowser,
            'current_turn' => $this->getCurrentTurnNumber($room),
            'leaderboard' => $this->getScoreLeaderboard($roomForBrowser),
            'players_turn' => $this->getPlayerTurnsOrder($roomForBrowser),
            'hints' => $this->getHintsData($room),
            'timer' => $this->getTimerData($room),
            'break' => $break,
            // Saat halaman baru dibuka ($sinceEvent null), event lama tidak dikirim, supaya tidak tampil ulang
            'events' => $sinceEvent === null ? [] : array_values(array_filter($room['events'] ?? [], fn ($event) => (int) $event['id'] > $sinceEvent)),
            'last_event_id' => (int) ($room['eventSeq'] ?? 0),
            // Toko. Isi tas (items) hanya milik browser ini; pemain lain hanya terlihat jumlahnya (itemCount).
            'shop' => [
                'enabled' => ShopItems::enabledIn($room),
                'max_items' => ShopItems::maxItems($room),
                'can_buy' => $this->shopBuyRefusal($room, $me) === null,
                'buy_own_turn' => $this->shopBuyOwnTurn($room),
                'my_score' => (int) ($myPlayer['score'] ?? 0),
                'my_items' => (object) array_filter(array_map('intval', (array) ($myPlayer['items'] ?? [])), fn ($count) => $count > 0),
                'my_effects' => ItemEffects::effects($myPlayer),
                // Item giliran (Reverse / Block / Shuffle) sudah dipakai di giliran ini, dan jumlah pemain yang masih ada
                'turn_item_used' => $this->turnItemUsedThisTurn($room, $me),
                'used_this_turn' => $this->itemsUsedThisTurn($room, $me),
                'active_players' => $this->activePlayerCount($room),
            ],
        ];
    }

    // Kalimat dengan huruf yang belum ditebak / dibuka Reveal diganti "_" (spasi tetap), misal "B_D_ _A__"
    private function maskedWord(array $round): string
    {
        $hidden = array_flip($this->hiddenPositions($round));
        $masked = '';
        foreach (str_split((string) ($round['currentWord'] ?? '')) as $position => $char) {
            $masked .= isset($hidden[$position]) ? '_' : $char;
        }

        return $masked;
    }

    /**
     * Posisi (index di currentWord, spasi ikut dihitung) huruf/angka yang masih tersembunyi: belum ditebak dan belum
     * dibuka Reveal (revealedPositions). Dipakai untuk kalimat yang ditampilkan, skor tebakan dan Reveal.
     */
    private function hiddenPositions(array $round): array
    {
        $guessed = $round['guessedLetters'] ?? [];
        $revealed = array_flip(array_map('intval', (array) ($round['revealedPositions'] ?? [])));
        $hidden = [];
        foreach (str_split((string) ($round['currentWord'] ?? '')) as $position => $char) {
            if ($char !== ' ' && !isset($revealed[$position]) && !in_array($char, $guessed, true)) {
                $hidden[] = $position;
            }
        }

        return $hidden;
    }

    private function nowMs(): int
    {
        return now()->getTimestampMs();
    }

    // Pemain yang sedang giliran di ronde terakhir. Strict, karena null == 0 bernilai true di PHP.
    private function currentTurnPlayer(array $room): ?array
    {
        $round = empty($room['roundsData']) ? false : end($room['roundsData']);
        if (!$round) {
            return null;
        }

        $turn = (int) $round['currentPlayerTurn'];
        foreach ($room['playersList'] ?? [] as $player) {
            if ($player['order'] !== null && (int) $player['order'] === $turn) {
                return $player;
            }
        }

        return null;
    }

    // Arah giliran: 1 = normal (order naik), -1 = terbalik (item Reverse). Room lama tanpa turnDirection = normal.
    private function turnDirection(array $room): int
    {
        return ($room['turnDirection'] ?? 1) === -1 ? -1 : 1;
    }

    // [order => pemain], hanya pemain yang sudah punya order
    private function playersByOrder(array $room): array
    {
        $byOrder = [];
        foreach ($room['playersList'] ?? [] as $player) {
            if ($player['order'] !== null) {
                $byOrder[(int) $player['order']] = $player;
            }
        }

        return $byOrder;
    }

    /**
     * order pemain berikutnya setelah $fromOrder (berputar, mengikuti arah giliran), melewati pemain yang sudah keluar
     * dari game (leftAt). $fromOrder = -1 berarti mulai dari order 0 (selalu arah normal).
     * Kalau semua pemain sudah keluar, tetap pemain berikutnya.
     */
    private function nextTurnOrder(array $room, int $fromOrder): int
    {
        $count = count($room['playersList'] ?? []);
        if ($count === 0) {
            return 0;
        }

        $byOrder = $this->playersByOrder($room);
        $direction = $fromOrder < 0 ? 1 : $this->turnDirection($room);
        $fromOrder = max(-1, $fromOrder);

        for ($step = 1; $step <= $count; $step++) {
            $order = ((($fromOrder + $step * $direction) % $count) + $count) % $count;
            if (isset($byOrder[$order]) && empty($byOrder[$order]['leftAt'])) {
                return $order;
            }
        }

        return ((($fromOrder + $direction) % $count) + $count) % $count;
    }

    /**
     * Pindahkan giliran ke pemain berikutnya di ronde terakhir. Jam giliran berikutnya mulai $startAtMs
     * (default: sekarang). Semua kode yang memindahkan giliran harus lewat sini, supaya jamnya ikut di-reset
     * dan pemain yang diblok dilewati.
     */
    private function passTurn(array &$room, ?int $startAtMs = null): void
    {
        $round = end($room['roundsData']);
        $roundNumber = (int) $round['roundNumber'];

        $room['roundsData'][$roundNumber]['currentPlayerTurn'] = $this->nextTurnOrder($room, (int) $round['currentPlayerTurn']);
        $room['roundsData'][$roundNumber]['turnCount'] = (int) $round['turnCount'] + 1;
        $room['roundsData'][$roundNumber]['turnStartedAt'] = $startAtMs ?? $this->nowMs();

        $this->consumeBlocksAtTurnStart($room);
    }

    /**
     * Giliran baru saja sampai ke pemain di ronde terakhir: kalau pemain itu punya blok (Block / Targeted Block),
     * gilirannya dilewati. Blok dipakai habis, giliran yang dilewati dihitung sebagai giliran (turnCount naik,
     * tanpa pengurangan poin), dan efek lain padanya (buff, Half Point) tetap menunggu giliran aslinya.
     * Berulang kalau pemain berikutnya juga diblok; selalu berhenti karena tiap putaran menghabiskan 1 blok.
     * Yang dilewati dikumpulkan di $pendingBlocked dan ikut ke event berikutnya (addEvent).
     */
    private function consumeBlocksAtTurnStart(array &$room): void
    {
        $limit = count($room['playersList'] ?? []) * 2 + 1;
        for ($i = 0; $i < $limit; $i++) {
            $round = end($room['roundsData']);
            if (!$round || $round['isAnswered']) {
                return;
            }
            $player = $this->currentTurnPlayer($room);
            if ($player === null || !empty($player['leftAt'])) {
                return;
            }
            $byId = ItemEffects::takeBlock($room, $player['id']);
            if ($byId === null) {
                return;
            }

            $roundNumber = (int) $round['roundNumber'];
            $this->appendTurnLog($room, $roundNumber, 'blocked', $player['id'], (int) $round['turnCount'], null, null, 0, ['byPlayerId' => $byId]);
            $this->pendingBlocked[] = [
                'playerId' => $player['id'],
                'playerName' => $player['name'],
                'byPlayerId' => $byId,
                'byPlayerName' => $room['playersList'][$byId]['name'] ?? null,
            ];

            $room['roundsData'][$roundNumber]['currentPlayerTurn'] = $this->nextTurnOrder($room, (int) $round['currentPlayerTurn']);
            $room['roundsData'][$roundNumber]['turnCount'] = (int) $round['turnCount'] + 1;
        }
    }

    /**
     * Catat event untuk ditampilkan di layar semua pemain (polling mengirim event yang id-nya lebih besar
     * dari yang terakhir dilihat layar itu). Hanya EVENTS_KEPT event terakhir yang disimpan.
     * Giliran yang barusan dilewati karena diblok ($pendingBlocked) ikut sebagai 'blocked' di event ini.
     */
    private function addEvent(array &$room, string $type, array $data): int
    {
        if (!empty($this->pendingBlocked)) {
            $data['blocked'] = $this->pendingBlocked;
            $this->pendingBlocked = [];
        }

        $id = (int) ($room['eventSeq'] ?? 0) + 1;
        $room['eventSeq'] = $id;
        $room['events'][] = ['id' => $id, 'type' => $type, 'at' => $this->nowMs()] + $data;
        $room['events'] = array_values(array_slice($room['events'], -self::EVENTS_KEPT));

        return $id;
    }

    /**
     * Jeda yang diatur server (awal game, setelah ronde selesai, setelah waktu habis): semua layar menampilkan
     * popup yang sama selama sisa jedanya, semua aksi ditolak, dan jam giliran berikutnya baru mulai saat jeda
     * selesai (turnStartedAt = akhir jeda). Jadi tidak tergantung kapan masing-masing layar menutup popup.
     */
    private function startBreak(array &$room, string $type, int $durationMs, array $data): void
    {
        // Pemain yang barusan diblok juga disebut di popup jedanya
        if (!empty($this->pendingBlocked)) {
            $data['blocked'] = $this->pendingBlocked;
        }
        $eventId = $this->addEvent($room, $type, $data);
        $until = $this->nowMs() + $durationMs;
        $room['break'] = ['eventId' => $eventId, 'type' => $type, 'until' => $until, 'durationMs' => $durationMs] + $data;

        $round = end($room['roundsData']);
        if ($round && !$round['isAnswered']) {
            $room['roundsData'][(int) $round['roundNumber']]['turnStartedAt'] = $until;
        }
    }

    // Jeda yang sedang berjalan (dengan sisa waktunya), atau null
    private function activeBreak(array $room): ?array
    {
        $break = $room['break'] ?? null;
        if (!is_array($break)) {
            return null;
        }

        $remaining = (int) $break['until'] - $this->nowMs();
        if ($remaining <= 0) {
            return null;
        }

        unset($break['until']);
        $break['remainingMs'] = $remaining;

        return $break;
    }

    // ===== Pemain online / offline (lihat RoomStore::touchPresence) =====

    // [id pemain => detik epoch], dibaca sekali per request. Browser yang sedang request ini sudah di-touch RoomAccess.
    private function lastSeen(array $room): array
    {
        return $this->lastSeenCache ??= RoomStore::lastSeen((string) ($room['code'] ?? ''));
    }

    // Id pemain yang belum keluar dan masih online
    private function onlineIds(array $room): array
    {
        return RoomPlayers::onlineIds($room, $this->lastSeen($room));
    }

    private function isOnline(array $room, string $playerId): bool
    {
        return in_array($playerId, $this->onlineIds($room), true);
    }

    // Host sedang offline (atau sudah keluar) dan ada pemain lain yang online, selama game belum selesai
    private function hostNeedsHandover(array $room): bool
    {
        if (!empty($room['endTime'])) {
            return false;
        }

        $online = $this->onlineIds($room);

        return !empty($online) && !in_array((string) ($room['hostPlayerId'] ?? ''), $online, true);
    }

    // Pindahkan host ke pemain online yang paling dulu bergabung. Host lama tetap pemain biasa kalau kembali online.
    private function handOverHostIfOffline(array &$room): void
    {
        if (!$this->hostNeedsHandover($room)) {
            return;
        }

        $oldId = (string) ($room['hostPlayerId'] ?? '');
        $newId = RoomPlayers::nextHost($room, $oldId, $this->onlineIds($room));
        if ($newId === null) {
            return;
        }

        $room['hostPlayerId'] = $newId;
        $this->addEvent($room, 'host_changed', [
            'playerId' => $newId,
            'playerName' => $room['playersList'][$newId]['name'],
            'oldHostName' => $room['playersList'][$oldId]['name'] ?? null,
        ]);
    }

    // Pemain yang sedang giliran offline, di luar jeda, dan masih ada pemain lain yang online
    private function currentPlayerOffline(array $room): bool
    {
        if (!$this->gameAlreadyStarted($room) || !empty($room['endTime']) || empty($room['roundsData'])) {
            return false;
        }

        $round = end($room['roundsData']);
        if ($round['isAnswered'] || $this->activeBreak($room) !== null) {
            return false;
        }

        $current = $this->currentTurnPlayer($room);

        return $current !== null && !empty($this->onlineIds($room)) && !$this->isOnline($room, $current['id']);
    }

    /**
     * Lewati giliran pemain yang offline (tanpa pengurangan skor), sampai giliran jatuh ke pemain yang online.
     * Tiap giliran yang dilewati dicatat di turnLog dan jadi event, supaya semua layar tahu kenapa gilirannya pindah.
     */
    private function skipOfflinePlayers(array &$room): void
    {
        $count = count($room['playersList'] ?? []);
        for ($i = 0; $i < $count && $this->currentPlayerOffline($room); $i++) {
            $round = end($room['roundsData']);
            $player = $this->currentTurnPlayer($room);

            $this->appendTurnLog($room, (int) $round['roundNumber'], 'skipped', $player['id'], (int) $round['turnCount'], null, null, 0);
            $this->passTurn($room);

            $next = $this->currentTurnPlayer($room);
            $this->addEvent($room, 'skipped', [
                'playerId' => $player['id'],
                'playerName' => $player['name'],
                'nextPlayerId' => $next['id'] ?? null,
                'nextPlayerName' => $next['name'] ?? null,
            ]);
        }
    }

    /**
     * Pemain online berikutnya setelah yang sedang giliran, mengikuti arah giliran dan melewati pemain yang akan
     * diblok (untuk tanda "bersiap" di layarnya, dan target item Block). Null kalau tidak ada.
     */
    private function upcomingPlayerId(array $room): ?string
    {
        $current = $this->currentTurnPlayer($room);
        if ($current === null) {
            return null;
        }

        $byOrder = $this->playersByOrder($room);
        $direction = $this->turnDirection($room);
        $online = $this->onlineIds($room);
        $count = count($room['playersList']);
        for ($step = 1; $step < $count; $step++) {
            $player = $byOrder[((((int) $current['order'] + $step * $direction) % $count) + $count) % $count] ?? null;
            if ($player !== null && in_array($player['id'], $online, true) && ItemEffects::effects($player)['block'] === null) {
                return $player['id'];
            }
        }

        return null;
    }

    /**
     * Keluarkan pemain dari game yang sedang berjalan (keluar sendiri: 'left', dikeluarkan host: 'kicked').
     * Pemainnya tetap di playersList (skor dan urutannya masih dipakai), tapi tokenHash-nya dihapus dan diberi leftAt,
     * jadi tidak bisa kembali dan gilirannya dilewati (nextTurnOrder). Kalau sedang gilirannya, giliran langsung pindah;
     * kalau sedang jeda, jam pemain berikutnya tetap mulai saat jeda selesai.
     */
    private function removeFromGame(array &$room, string $playerId, string $type): void
    {
        if ($type === 'kicked' && !empty($room['playersList'][$playerId]['tokenHash'])) {
            // Supaya browser pemain itu mendapat pesan "dikeluarkan oleh host" (lihat RoomAccess)
            $room['kickedTokenHashes'][] = $room['playersList'][$playerId]['tokenHash'];
        }
        unset($room['playersList'][$playerId]['tokenHash']);
        $room['playersList'][$playerId]['leftAt'] = now('Asia/Jakarta')->toDateTimeString();
        if ($type === 'kicked') {
            $room['playersList'][$playerId]['kicked'] = true;
        }
        // Item yang dipegang dan efek padanya ikut hilang (efek yang dia pasang ke pemain lain tetap berlaku)
        ItemEffects::clearPlayer($room, $playerId);

        $round = end($room['roundsData']);
        if ($round && !$round['isAnswered']) {
            $this->appendTurnLog($room, (int) $round['roundNumber'], $type, $playerId, (int) $round['turnCount'], null, null, 0);
            $current = $this->currentTurnPlayer($room);
            if ($current !== null && $current['id'] === $playerId) {
                $break = $room['break'] ?? null;
                $breakUntil = is_array($break) && (int) $break['until'] > $this->nowMs() ? (int) $break['until'] : null;
                $this->passTurn($room, $breakUntil);
            }
        }

        $this->addEvent($room, $type, [
            'playerId' => $playerId,
            'playerName' => $room['playersList'][$playerId]['name'],
        ]);
    }

    /**
     * Dicek sebelum aksi pemain (tebak huruf / kalimat, buka hint). Null kalau boleh, atau response penolakan.
     * Hanya pemain yang sedang giliran yang boleh beraksi, dan tidak selama jeda.
     */
    private function actionRefusal(Request $request, array $room)
    {
        if (!$this->gameAlreadyStarted($room) || empty($room['roundsData'])) {
            return $this->gameNotReadyResponse();
        }
        if (!empty($room['endTime'])) {
            return response()->json(['error' => 'Game sudah selesai.'], 409);
        }

        $round = end($room['roundsData']);
        if ($round['isAnswered']) {
            return response()->json(['error' => 'Ronde ini sudah selesai.'], 409);
        }
        if ($this->activeBreak($room) !== null) {
            return response()->json(['error' => 'Tunggu sebentar, giliran berikutnya belum dimulai.'], 409);
        }

        $current = $this->currentTurnPlayer($room);
        if ($current === null) {
            return $this->gameNotReadyResponse();
        }
        if ($current['id'] !== $this->playerId($request)) {
            return response()->json(['error' => "Sekarang giliran {$current['name']}, bukan giliranmu."], 403);
        }

        return null;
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
            // Harga hint berikutnya (tiap hint bisa punya harga sendiri dari pack-nya)
            'penalty' => $this->hintPenaltyFor($latestRound, $revealed),
            'unlocks_after_turn' => $unlocksAfterTurn,
            'locked' => $locked,
            'used_this_turn' => $usedThisTurn,
            // Aturan hint-nya saja; giliran siapa dicek terpisah (is_my_turn)
            'can_reveal' => !$latestRound['isAnswered'] && !$locked && !$usedThisTurn && $revealed < count($hints),
        ];
    }

    // Harga hint ke-($index + 1) di ronde ini: dari pack-nya kalau diisi, selain itu hint_penalty dari config
    private function hintPenaltyFor(array $round, int $index): int
    {
        $penalty = $round['hintPenalties'][$index] ?? null;

        return is_int($penalty) && $penalty >= 0 ? $penalty : $this->mainService->hintPenalty();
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
        $nowMs = $this->nowMs();
        // turnStartedAt di masa depan = masih jeda, jamnya belum jalan
        $running = $limit > 0
            && empty($room['endTime'])
            && !$latestRound['isAnswered']
            && isset($latestRound['turnStartedAt'])
            && $nowMs >= (int) $latestRound['turnStartedAt'];

        $elapsedMs = $running ? $nowMs - (int) $latestRound['turnStartedAt'] : 0;

        return [
            'limit_seconds' => $limit,
            'running' => $running,
            // Sisa waktu dihitung server, supaya jam komputer yang beda tidak berpengaruh
            'remaining_ms' => $running ? max(0, $limit * 1000 - $elapsedMs) : 0,
            'penalty' => $this->mainService->turnTimeoutPenalty(),
        ];
    }

    // Apakah waktu giliran yang sedang berjalan sudah habis (belum diproses)
    private function timeoutDue(array $room): bool
    {
        $limit = $this->turnTimeLimit($room);
        if ($limit <= 0 || empty($room['startTime']) || !empty($room['endTime']) || empty($room['roundsData'])) {
            return false;
        }

        $round = end($room['roundsData']);
        if ($round['isAnswered'] || !isset($round['turnStartedAt'])) {
            return false;
        }

        return $this->nowMs() - (int) $round['turnStartedAt'] >= $limit * 1000;
    }

    /**
     * Kalau waktu giliran sudah habis: kurangi skor pemain yang sedang giliran, catat di timeoutLog dan turnLog,
     * pindahkan giliran, lalu mulai jeda TIMEOUT_BREAK_MS (pemberitahuan "Waktu habis" di semua layar).
     * Jam giliran berikutnya mulai saat jeda selesai. Paling banyak 1 giliran per panggilan, dan tidak melakukan
     * apa-apa kalau waktunya belum habis (termasuk selama jeda), jadi aman dipanggil berulang.
     * Mengembalikan info timeout, atau null kalau tidak ada yang berubah.
     */
    private function applyTurnTimeoutIfExpired(array &$room): ?array
    {
        if (!$this->timeoutDue($room)) {
            return null;
        }

        $round = end($room['roundsData']);
        $currentPlayer = $this->currentTurnPlayer($room);
        if ($currentPlayer === null) {
            return null;
        }

        $penalty = $this->mainService->turnTimeoutPenalty();
        $roundNumber = (int) $round['roundNumber'];
        $turn = (int) $round['turnCount'];

        $this->addScore($room, $currentPlayer['id'], -$penalty);
        $room['roundsData'][$roundNumber]['timeoutLog'][] = [
            'turn' => $turn,
            'playerId' => $currentPlayer['id'],
            'penalty' => $penalty,
        ];
        // Giliran ini selesai tanpa tebakan: efek item pemain ini hangus (Safety Net tidak menutup pengurangan waktu habis)
        $consumed = ItemEffects::consumeTurnEffects($room, $currentPlayer['id']);
        $this->appendTurnLog($room, $roundNumber, 'timeout', $currentPlayer['id'], $turn, null, null, -$penalty, $consumed ? ['consumed' => $consumed] : []);
        $this->passTurn($room);

        $next = $this->currentTurnPlayer($room);
        $this->startBreak($room, 'timeout', self::TIMEOUT_BREAK_MS, [
            'playerId' => $currentPlayer['id'],
            'playerName' => $currentPlayer['name'],
            'points' => -$penalty,
            'nextPlayerId' => $next['id'] ?? null,
            'nextPlayerName' => $next['name'] ?? null,
        ]);

        return [
            'player_name' => $currentPlayer['name'],
            'penalty' => $penalty,
        ];
    }

    // Hanya untuk room lama: jalankan jam giliran yang berhenti (turnStartedAt = null) tanpa jeda dari server
    private function startTurnClockIfPaused(array &$room): void
    {
        if (empty($room['startTime']) || !empty($room['endTime']) || empty($room['roundsData'])) {
            return;
        }

        $round = end($room['roundsData']);
        if ($round['isAnswered'] || isset($round['turnStartedAt'])) {
            return;
        }

        $room['roundsData'][(int) $round['roundNumber']]['turnStartedAt'] = $this->nowMs();
    }

    public function show_hint(Request $request)
    {
        return RoomStore::mutate($this->roomCode($request), function (array &$room) use ($request) {
            if ($timeout = $this->applyTurnTimeoutIfExpired($room)) {
                return response()->json(['state' => 'timeout'] + $timeout, 200);
            }
            if ($refusal = $this->actionRefusal($request, $room)) {
                return $refusal;
            }

            $currentRound = end($room['roundsData']);
            $currentRoundNum = (int) $currentRound['roundNumber'];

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

            $currentPlayer = $this->currentTurnPlayer($room);
            $turn = (int) ($currentRound['turnCount'] ?? 1);

            // Hint tidak menghabiskan giliran, hanya mengurangi skor pemain yang sedang giliran
            $penalty = $this->hintPenaltyFor($currentRound, $revealed);
            $room['roundsData'][$currentRoundNum]['hintsRevealed'] = $revealed + 1;
            $room['roundsData'][$currentRoundNum]['hintLog'][] = [
                'turn' => $turn,
                'playerId' => $currentPlayer['id'],
                'penalty' => $penalty,
            ];
            $this->addScore($room, $currentPlayer['id'], -$penalty);
            $this->appendTurnLog($room, $currentRoundNum, 'hint', $currentPlayer['id'], $turn, $hints[$revealed], null, -$penalty);
            $this->addEvent($room, 'hint', [
                'playerId' => $currentPlayer['id'],
                'playerName' => $currentPlayer['name'],
                'value' => $hints[$revealed],
                'hintNumber' => $revealed + 1,
                'hintsTotal' => count($hints),
                'points' => -$penalty,
            ]);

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

    // ===== Toko (lihat config/shop.php, ShopItems dan ItemEffects) =====

    // Alasan toko tidak bisa dipakai sama sekali sekarang (game belum mulai / sudah selesai / toko mati), atau null
    private function shopRefusal(array $room, string $playerId): ?string
    {
        if (!$this->gameAlreadyStarted($room) || empty($room['roundsData'])) {
            return 'Game belum dimulai.';
        }
        if (!empty($room['endTime'])) {
            return 'Game sudah selesai.';
        }
        if (!ShopItems::enabledIn($room)) {
            return 'Toko tidak aktif di game ini.';
        }
        $player = $room['playersList'][$playerId] ?? null;
        if ($player === null || !empty($player['leftAt'])) {
            return 'Kamu sudah tidak ada di game ini.';
        }

        return null;
    }

    // Boleh belanja saat giliran sendiri (pengaturan host). Game yang dimulai sebelum pengaturan ini ada: tidak boleh, seperti dulu.
    private function shopBuyOwnTurn(array $room): bool
    {
        return (bool) ($room['shopBuyOwnTurn'] ?? false);
    }

    // Alasan tidak bisa belanja sekarang (aturan umum, tanpa harga / isi tas), atau null. Kalau host mematikan
    // "Belanja saat giliran sendiri", belanja hanya di luar giliran sendiri.
    private function shopBuyRefusal(array $room, string $playerId): ?string
    {
        if ($refusal = $this->shopRefusal($room, $playerId)) {
            return $refusal;
        }
        if ($this->shopBuyOwnTurn($room)) {
            return null;
        }

        $round = end($room['roundsData']);
        $current = $this->currentTurnPlayer($room);
        // Selama jeda belum ada yang sedang giliran, jadi pemain berikutnya pun masih boleh belanja
        if (!$round['isAnswered'] && $this->activeBreak($room) === null && $current !== null && $current['id'] === $playerId) {
            return 'Tidak bisa belanja saat giliranmu sendiri.';
        }

        return null;
    }

    /**
     * Beli 1 item. Harga dari server yang berlaku; expectedPrice = harga yang dilihat browser. Kalau harga server lebih
     * mahal, pembelian ditolak (supaya tidak membayar lebih dari yang dilihat). Pembelian tidak diumumkan, pemain lain
     * hanya melihat jumlah item bertambah.
     */
    public function shop_buy(Request $request)
    {
        $key = (string) $request->input('item', '');
        $expectedPrice = $request->input('expectedPrice');
        $expectedPrice = is_numeric($expectedPrice) ? (int) $expectedPrice : null;

        return RoomStore::mutate($this->roomCode($request), function (array &$room) use ($request, $key, $expectedPrice) {
            $playerId = $this->playerId($request);
            // Waktu yang sudah habis diproses dulu, supaya aturan "bukan giliranmu" memakai giliran yang benar
            $this->applyTurnTimeoutIfExpired($room);

            if ($refusal = $this->shopBuyRefusal($room, $playerId)) {
                return response()->json(['error' => $refusal], 409);
            }
            $item = ShopItems::find($key);
            if ($item === null) {
                return response()->json(['error' => 'Item tidak ditemukan.'], 422);
            }

            $player = $room['playersList'][$playerId];
            $maxItems = ShopItems::maxItems($room);
            if (ShopItems::heldCount($player) >= $maxItems) {
                return response()->json(['error' => "Tasmu penuh (maksimal {$maxItems} item). Pakai item dulu."], 422);
            }

            $price = ShopItems::price($item, $player);
            if ($expectedPrice !== null && $price > $expectedPrice) {
                return response()->json(['error' => "Harga {$item['name']} berubah jadi {$price} poin.", 'price' => $price], 409);
            }
            if ((int) $player['score'] < $price) {
                return response()->json(['error' => "Poinmu tidak cukup untuk membeli {$item['name']} ({$price} poin)."], 422);
            }

            $this->addScore($room, $playerId, -$price);
            $items = array_map('intval', (array) ($player['items'] ?? []));
            $items[$key] = ($items[$key] ?? 0) + 1;
            $room['playersList'][$playerId]['items'] = $items;
            $room['playersList'][$playerId]['spent'] = (int) ($player['spent'] ?? 0) + $price;

            return response()->json(['success' => true, 'item' => $key, 'itemName' => $item['name'], 'price' => $price], 200);
        });
    }

    /**
     * Pakai 1 item dari tas. Item 'any' boleh dipakai kapan saja (termasuk saat giliran sendiri, efeknya langsung
     * berlaku untuk giliran itu); item 'own_turn' (Reverse, Block, Shuffle) hanya saat giliran sendiri, maksimal 1 per
     * giliran. Kalau efeknya tidak bisa dipasang (misal slot buff masih terisi, atau pemain itu sudah akan diblok),
     * item tidak berkurang. Pemakaian diumumkan ke semua pemain.
     */
    public function shop_use(Request $request)
    {
        $key = (string) $request->input('item', '');
        $targetId = $request->input('target');
        $targetId = is_string($targetId) && $targetId !== '' ? $targetId : null;

        return RoomStore::mutate($this->roomCode($request), function (array &$room) use ($request, $key, $targetId) {
            $playerId = $this->playerId($request);
            $this->applyTurnTimeoutIfExpired($room);

            if ($refusal = $this->shopRefusal($room, $playerId)) {
                return response()->json(['error' => $refusal], 409);
            }
            $item = ShopItems::find($key);
            $player = $room['playersList'][$playerId];
            $items = array_map('intval', (array) ($player['items'] ?? []));
            if ($item === null || ($items[$key] ?? 0) < 1) {
                return response()->json(['error' => 'Kamu tidak punya item ini.'], 422);
            }
            if ($item['use'] === ShopItems::USE_OWN_TURN && $this->actionRefusal($request, $room) !== null) {
                return response()->json(['error' => "{$item['name']} hanya bisa dipakai saat giliranmu."], 409);
            }
            if ($item['target'] === ShopItems::TARGET_SELF) {
                $targetId = null;
            }

            if ($key === 'steal') {
                // Steal punya alurnya sendiri: putar roda, giliran selesai, jeda roda di semua layar
                return $this->useSteal($room, $playerId, $targetId);
            }

            $revealed = null;
            if (in_array($key, ShopItems::TURN_ITEMS, true)) {
                // Item urutan giliran: maksimal 1 per giliran, dan mengubah data giliran di room (bukan efek pemain)
                if ($this->turnItemUsedThisTurn($room, $playerId)) {
                    return response()->json(['error' => 'Kamu sudah memakai item giliran di giliran ini.'], 422);
                }
                $error = $this->applyTurnItem($room, $playerId, $key, $item['name'], $targetId);
            } elseif ($key === 'reveal') {
                $error = $this->applyReveal($room, $playerId, $revealed);
            } else {
                $error = ItemEffects::apply($room, $playerId, $key, $targetId);
            }
            if ($error) {
                return response()->json(['error' => $error], 422);
            }

            $this->takeItem($room, $playerId, $key);

            $round = end($room['roundsData']);
            $target = $targetId !== null ? $room['playersList'][$targetId] : null;
            $this->appendTurnLog($room, (int) $round['roundNumber'], 'item', $playerId, (int) $round['turnCount'], $key, null, 0,
                array_filter(['targetId' => $targetId, 'revealed' => $revealed], fn ($value) => $value !== null));
            $this->addEvent($room, 'item_used', [
                'playerId' => $playerId,
                'playerName' => $player['name'],
                'item' => $key,
                'itemName' => $item['name'],
                'targetId' => $targetId,
                'targetName' => $target['name'] ?? null,
                'direction' => $this->turnDirection($room),
                'revealedCount' => $revealed,
            ]);

            return response()->json(['success' => true, 'item' => $key, 'itemName' => $item['name'], 'targetName' => $target['name'] ?? null, 'revealedCount' => $revealed], 200);
        });
    }

    // Kurangi 1 item dari tas pemain (setelah item berhasil dipakai)
    private function takeItem(array &$room, string $playerId, string $key): void
    {
        $items = array_map('intval', (array) ($room['playersList'][$playerId]['items'] ?? []));
        $items[$key] = ($items[$key] ?? 0) - 1;
        if ($items[$key] <= 0) {
            unset($items[$key]);
        }
        $room['playersList'][$playerId]['items'] = $items;
    }

    // Item yang sudah dipakai pemain ini di giliran yang sedang berjalan (dari turnLog ronde terakhir)
    private function itemsUsedThisTurn(array $room, string $playerId): array
    {
        $round = empty($room['roundsData']) ? false : end($room['roundsData']);
        if (!$round) {
            return [];
        }

        $used = [];
        foreach ($round['turnLog'] ?? [] as $entry) {
            if (($entry['type'] ?? '') === 'item'
                && ($entry['playerId'] ?? null) === $playerId
                && (int) ($entry['turn'] ?? 0) === (int) $round['turnCount']) {
                $used[] = (string) ($entry['value'] ?? '');
            }
        }

        return array_values(array_unique($used));
    }

    // Pemain ini sudah memakai item urutan giliran (Reverse / Block / Shuffle) di giliran yang sedang berjalan
    private function turnItemUsedThisTurn(array $room, string $playerId): bool
    {
        return !empty(array_intersect($this->itemsUsedThisTurn($room, $playerId), ShopItems::TURN_ITEMS));
    }

    /**
     * Reveal: buka beberapa posisi huruf acak di kalimat ronde ini, tanpa poin; giliran tetap jalan.
     * Jumlahnya ShopItems::revealAmount() dari jumlah huruf/angka. Ditolak kalau huruf yang masih tersembunyi tidak
     * lebih banyak dari itu (supaya ronde tidak selesai karena item), dan maksimal 1 Reveal per giliran.
     * Huruf yang semua posisinya sudah terbuka dianggap sudah ditebak (guessedLetters, tombolnya jadi abu-abu) dan
     * dicatat di revealedLetters. $revealed diisi jumlah huruf yang dibuka.
     */
    private function applyReveal(array &$room, string $playerId, ?int &$revealed): ?string
    {
        if (in_array('reveal', $this->itemsUsedThisTurn($room, $playerId), true)) {
            return 'Reveal sudah dipakai di giliran ini.';
        }

        $round = end($room['roundsData']);
        $roundNumber = (int) $round['roundNumber'];
        $word = (string) $round['currentWord'];
        $amount = ShopItems::revealAmount(strlen(str_replace(' ', '', $word)));
        $hidden = $this->hiddenPositions($round);
        if (count($hidden) <= $amount) {
            return 'Sisa huruf terlalu sedikit untuk Reveal (sisa ' . count($hidden) . ", Reveal membuka {$amount}).";
        }

        shuffle($hidden);
        $positions = array_merge(array_map('intval', (array) ($round['revealedPositions'] ?? [])), array_slice($hidden, 0, $amount));
        sort($positions);
        $room['roundsData'][$roundNumber]['revealedPositions'] = $positions;

        // Huruf yang semua posisinya sekarang terbuka: sama seperti sudah ditebak
        $round = $room['roundsData'][$roundNumber];
        $stillHidden = array_map(fn ($position) => $word[$position], $this->hiddenPositions($round));
        $guessed = $round['guessedLetters'] ?? [];
        $available = $round['availableLetters'] ?? [];
        $revealedLetters = $round['revealedLetters'] ?? [];
        foreach (array_unique(str_split(str_replace(' ', '', $word))) as $char) {
            if (!in_array($char, $guessed, true) && !in_array($char, $stillHidden, true)) {
                $guessed[] = $char;
                $revealedLetters[] = $char;
                $key = array_search($char, $available, true);
                if ($key !== false) {
                    unset($available[$key]);
                }
            }
        }
        $room['roundsData'][$roundNumber]['guessedLetters'] = $guessed;
        $room['roundsData'][$roundNumber]['availableLetters'] = $available;
        $room['roundsData'][$roundNumber]['revealedLetters'] = $revealedLetters;

        $revealed = $amount;

        return null;
    }

    /**
     * Steal: putar roda (di server), curi poin hasil roda dari target (tidak lebih dari skornya), lalu giliran selesai.
     * Efek item yang menunggu giliran pencuri ikut hangus (seperti waktu habis). Semua layar melihat roda berputar
     * lewat jeda 'steal'; jam giliran berikutnya baru mulai setelah jeda itu. Item hanya berkurang kalau berhasil.
     */
    private function useSteal(array &$room, string $playerId, ?string $targetId)
    {
        $target = $targetId !== null ? ($room['playersList'][$targetId] ?? null) : null;
        if ($target === null || !empty($target['leftAt'])) {
            return response()->json(['error' => 'Pilih pemain yang masih ada di game.'], 422);
        }
        if ($targetId === $playerId) {
            return response()->json(['error' => 'Tidak bisa mencuri dari diri sendiri.'], 422);
        }
        $targetScore = (int) $target['score'];
        if ($targetScore <= 0) {
            return response()->json(['error' => "{$target['name']} tidak punya poin untuk dicuri."], 422);
        }

        $this->takeItem($room, $playerId, 'steal');

        $spin = ShopItems::spinStealWheel($targetScore);
        $stolen = min($spin['amount'], $targetScore);
        $this->addScore($room, $playerId, $stolen);
        $this->addScore($room, $targetId, -$stolen);

        $round = end($room['roundsData']);
        $thief = $room['playersList'][$playerId];
        // Steal menyelesaikan giliran: efek yang menunggu pencuri hangus tanpa pengaruh
        $consumed = ItemEffects::consumeTurnEffects($room, $playerId);
        $this->appendTurnLog($room, (int) $round['roundNumber'], 'steal', $playerId, (int) $round['turnCount'], $spin['label'], null, $stolen,
            array_filter(['targetId' => $targetId, 'wheelAmount' => $spin['amount'], 'slice' => $spin['slice'], 'consumed' => $consumed ?: null], fn ($value) => $value !== null));
        $this->passTurn($room);

        $next = $this->currentTurnPlayer($room);
        $this->startBreak($room, 'steal', self::STEAL_BREAK_MS, [
            'playerId' => $playerId,
            'playerName' => $thief['name'],
            'targetId' => $targetId,
            'targetName' => $target['name'],
            'slice' => $spin['slice'],
            'sliceLabel' => $spin['label'],
            'wheelAmount' => $spin['amount'],
            'amount' => $stolen,
            'nextPlayerId' => $next['id'] ?? null,
            'nextPlayerName' => $next['name'] ?? null,
        ]);

        return response()->json(['success' => true, 'state' => 'steal', 'item' => 'steal', 'itemName' => ShopItems::name('steal'), 'targetName' => $target['name'], 'amount' => $stolen], 200);
    }

    // Jumlah pemain yang masih ada di game (belum keluar / dikeluarkan)
    private function activePlayerCount(array $room): int
    {
        return count(array_filter($room['playersList'] ?? [], fn ($player) => empty($player['leftAt'])));
    }

    /**
     * Item urutan giliran, dipakai $playerId saat gilirannya sendiri (sudah dicek pemanggil). Error, atau null kalau
     * berhasil (item baru dikurangi setelah ini). Block mengisi $targetId dengan pemain yang diblok.
     * - reverse: arah giliran dibalik, giliran sekarang tetap jalan;
     * - block: pemain berikutnya (yang tampil sebagai "berikutnya", lihat upcomingPlayerId) diblok;
     * - shuffle: urutan semua pemain diacak ulang, arah kembali normal, pemain ini tetap giliran.
     */
    private function applyTurnItem(array &$room, string $playerId, string $key, string $itemName, ?string &$targetId): ?string
    {
        if ($key === 'block') {
            $targetId = $this->upcomingPlayerId($room);
            if ($targetId === null) {
                return 'Tidak ada pemain berikutnya yang bisa diblok.';
            }

            return ItemEffects::placeBlock($room, $playerId, $targetId);
        }

        // Dengan 2 pemain, membalik atau mengacak urutan tidak mengubah apa-apa
        if ($this->activePlayerCount($room) <= 2) {
            return "{$itemName} hanya bisa dipakai kalau ada minimal 3 pemain.";
        }

        if ($key === 'reverse') {
            $room['turnDirection'] = -$this->turnDirection($room);

            return null;
        }

        if ($key === 'shuffle') {
            $round = end($room['roundsData']);
            $oldOrders = array_map(fn ($player) => $player['order'], $room['playersList']);
            // Usahakan urutannya benar-benar berubah (dengan 3 pemain, hasil acak bisa sama persis)
            for ($try = 0; $try < 5; $try++) {
                $shuffled = $this->shuffle_player_order($room['playersList']);
                if (array_map(fn ($player) => $player['order'], $shuffled) !== $oldOrders) {
                    break;
                }
            }
            $room['playersList'] = $shuffled;
            unset($room['turnDirection']);
            // Pemain ini tetap giliran, di posisi barunya
            $room['roundsData'][(int) $round['roundNumber']]['currentPlayerTurn'] = (int) $room['playersList'][$playerId]['order'];

            return null;
        }

        return 'Item ini belum bisa dipakai.';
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
     * Ronde baru dibuat dengan jam berhenti (turnStartedAt null); yang memanggil memulai jedanya (startBreak).
     * Mengembalikan true kalau barusan urutan pemain diacak untuk ronde baru (pengaturan "Acak Urutan Tiap Ronde").
     */
    private function make_new_rounds(array &$room): bool
    {
        $roundsAmount = $room['roundsAmount'];

        if (empty($room['roundsData'])) {
            // No rounds started, initialize first round and first turn
            $room['roundsData'][1] = $this->new_round_data(1, $room['loadedWordsList'][0], $this->nextTurnOrder($room, -1));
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
                    // Urutan diacak ulang dan ronde baru mulai dari order 0 (selalu pemain yang belum keluar).
                    // Yang tidak boleh jalan pertama: pemenang ronde sebelumnya (sama seperti tanpa acak, ronde baru
                    // mulai dari pemain setelah pemenang), lalu kalau masih ada pilihan, pemain pertama ronde sebelumnya
                    // (pemain dengan order 0 sekarang). Log giliran menyimpan playerId (bukan order), jadi ronde lama tidak terpengaruh.
                    $previousFirst = collect($room['playersList'])->first(fn ($player) => $player['order'] !== null && (int) $player['order'] === 0);
                    $room['playersList'] = $this->shuffle_player_order($room['playersList'], [
                        $currentRound['roundWinner'] ?? null,
                        $previousFirst['id'] ?? null,
                    ]);
                    // Urutan baru, arah giliran kembali normal (kalau sebelumnya dibalik item Reverse)
                    unset($room['turnDirection']);
                    $nextPlayerTurn = $this->nextTurnOrder($room, -1);
                } else {
                    $nextPlayerTurn = $this->nextTurnOrder($room, (int) $currentRound['currentPlayerTurn']);
                }

                $room['roundsData'][$currentRoundNumber + 1] = $this->new_round_data(
                    $currentRoundNumber + 1,
                    $room['loadedWordsList'][$currentRoundNumber],
                    $nextPlayerTurn
                );
                $room['currentRound'] = $currentRoundNumber + 1;
                // Pemain pertama ronde baru yang diblok juga dilewati
                $this->consumeBlocksAtTurnStart($room);

                return $shuffleEachRound;
            }
        }

        return false;
    }

    /**
     * Ronde terakhir baru saja terjawab oleh $player: tandai selesai, buat ronde berikutnya (atau akhiri game),
     * lalu mulai jeda ROUND_BREAK_MS dengan popup kalimat yang benar di semua layar.
     */
    // Efek "Double Point" (KW) yang memutar roda di tebakan ini (ada 'slice'-nya), atau null
    private function kwSpin(array $modifiers): ?array
    {
        foreach ($modifiers as $modifier) {
            if (($modifier['item'] ?? null) === 'double_point_kw' && isset($modifier['slice'])) {
                return $modifier;
            }
        }

        return null;
    }

    private function finishRound(array &$room, array $player, string $how, string $value, int $points, array $modifiers = []): void
    {
        $round = end($room['roundsData']);
        $roundNumber = (int) $round['roundNumber'];
        $room['roundsData'][$roundNumber]['isAnswered'] = true;
        $room['roundsData'][$roundNumber]['roundWinner'] = $player['id'];

        $orderShuffled = $this->make_new_rounds($room);
        $gameOver = !empty($room['endTime']);
        $next = $gameOver ? null : $this->currentTurnPlayer($room);

        // Kalau tebakan terakhirnya memutar roda "Double Point" (KW), popupnya memutar roda dulu, jadi jedanya lebih lama
        $spin = $this->kwSpin($modifiers);

        $this->startBreak($room, 'round_end', self::ROUND_BREAK_MS + ($spin ? self::KW_BREAK_MS : 0), [
            'kwSpin' => $spin ? ['slice' => $spin['slice'], 'sliceLabel' => $spin['sliceLabel'] ?? ''] : null,
            'playerId' => $player['id'],
            'playerName' => $player['name'],
            'how' => $how, // letter | sentence
            'value' => $value,
            'points' => $points,
            'modifiers' => $modifiers, // efek item pada tebakan terakhir
            'answer' => trim(strtoupper((string) $round['currentWord'])),
            'roundNumber' => $roundNumber,
            'orderShuffled' => $orderShuffled, // tidak pernah true di ronde terakhir
            'lastRound' => $gameOver,
            'nextPlayerId' => $next['id'] ?? null,
            'nextPlayerName' => $next['name'] ?? null,
        ]);
    }

    public function guess_the_sentence(Request $request)
    {
        $sentence = $request->input('sentence', null);
        $sentence = is_string($sentence) ? $sentence : '';
        // Versi yang rapi (spasi tetap ada) untuk ditampilkan di ringkasan game over
        $sentenceForLog = strtoupper(preg_replace('/\s+/', ' ', trim($sentence)));
        $sentence = trim(strtoupper(str_replace(' ','',$sentence)));

        return RoomStore::mutate($this->roomCode($request), function (array &$room) use ($request, $sentence, $sentenceForLog) {
            // Tebakan yang masuk setelah waktu giliran habis ditolak, giliran langsung dipindah
            if ($timeout = $this->applyTurnTimeoutIfExpired($room)) {
                return response()->json(['state' => 'timeout'] + $timeout, 200);
            }
            if ($refusal = $this->actionRefusal($request, $room)) {
                return $refusal;
            }
            // Cek string kosong secara eksplisit: "0" bernilai false di PHP, jadi `if ($sentence)` akan melewatinya
            if ($sentence === '') {
                return response()->json(['error' => 'Tebakan kalimatnya masih kosong.'], 422);
            }

            $currentRound = end($room['roundsData']);
            $currentRoundNum = (int) $currentRound['roundNumber'];
            $currentPlayer = $this->currentTurnPlayer($room);
            $turnCount = (int) $currentRound['turnCount'];
            $currentWord = trim(strtoupper(str_replace(' ','',$currentRound['currentWord'])));

            // Huruf yang masih tersembunyi (belum ditebak dan belum dibuka Reveal)
            $remainingLettersCount = count($this->hiddenPositions($currentRound));

            $correct = $sentence === $currentWord;
            $baseScore = (int) ($correct ? 100 + ($remainingLettersCount * 20) : $remainingLettersCount * -20);

            // Efek item (Double Point, Safety Net, Half Point, ...) dihitung dan dihabiskan di sini
            $result = ItemEffects::applyGuessPoints($room, $currentPlayer['id'], $baseScore);
            $score = $result['points'];
            $this->addScore($room, $currentPlayer['id'], $score);
            $this->appendTurnLog($room, $currentRoundNum, 'sentence', $currentPlayer['id'], $turnCount, $sentenceForLog, $correct, $score, $this->modifierLogData($result));

            if ($correct) {
                $this->finishRound($room, $currentPlayer, 'sentence', $sentenceForLog, $score, $result['modifiers']);
                return response()->json(['state' => 'next_round', 'points' => $score, 'modifiers' => $result['modifiers']], 200);
            }

            $this->passTurn($room);
            $this->addEvent($room, 'sentence', [
                'playerId' => $currentPlayer['id'],
                'playerName' => $currentPlayer['name'],
                'value' => $sentenceForLog,
                'correct' => false,
                'points' => $score,
                'modifiers' => $result['modifiers'],
            ]);

            return response()->json(['state' => 'next_turn', 'points' => $score, 'modifiers' => $result['modifiers']], 200);
        });
    }

    public function guess_the_leter(Request $request)
    {
        $letter = $request->input('letter', null);
        $letter = is_string($letter) ? trim(strtoupper($letter)) : '';

        return RoomStore::mutate($this->roomCode($request), function (array &$room) use ($request, $letter) {
            // Tebakan yang masuk setelah waktu giliran habis ditolak, giliran langsung dipindah
            if ($timeout = $this->applyTurnTimeoutIfExpired($room)) {
                return response()->json(['state' => 'timeout'] + $timeout, 200);
            }
            if ($refusal = $this->actionRefusal($request, $room)) {
                return $refusal;
            }

            $currentRound = end($room['roundsData']);
            $currentRoundNum = (int) $currentRound['roundNumber'];
            $availableLetters = $currentRound['availableLetters'];
            $guessedLetters = $currentRound['guessedLetters'];

            // Cek string kosong secara eksplisit (tombol "0" mengirim "0", yang bernilai false di PHP), dan
            // perbandingan strict (true / ===) supaya "0" tidak dibandingkan secara longgar
            $key = $letter === '' ? false : array_search($letter, $availableLetters, true);
            if ($key === false || in_array($letter, $guessedLetters, true)) {
                return response()->json(['error' => 'Huruf ini sudah ditebak atau tidak bisa ditebak.'], 422);
            }

            $currentPlayer = $this->currentTurnPlayer($room);
            $turnCount = (int) $currentRound['turnCount'];
            $currentWord = str_replace(' ','',trim(strtoupper($currentRound['currentWord'])));
            $uniqueLetters = [];
            $occurrences = 0;
            foreach (str_split($currentWord) as $char) {
                if (!in_array($char, $uniqueLetters, true)) { $uniqueLetters[] = $char; }
                if ($char === $letter) { $occurrences++; }
            }
            // Skor dihitung dari huruf itu yang masih tersembunyi (yang sudah dibuka Reveal tidak dihitung)
            $hiddenOccurrences = 0;
            foreach ($this->hiddenPositions($currentRound) as $position) {
                if ($currentRound['currentWord'][$position] === $letter) { $hiddenOccurrences++; }
            }

            $baseScore = (int) ($occurrences > 0 ? 25 + (round(100 / max(1, $hiddenOccurrences))) : -25);

            $guessedLetters[] = $letter;
            unset($availableLetters[$key]);
            $allRevealed = empty(array_diff($uniqueLetters, $guessedLetters));

            $room['roundsData'][$currentRoundNum]['availableLetters'] = $availableLetters;
            $room['roundsData'][$currentRoundNum]['guessedLetters'] = $guessedLetters;
            // Efek item (Double Point, Safety Net, Half Point, ...) dihitung dan dihabiskan di sini
            $result = ItemEffects::applyGuessPoints($room, $currentPlayer['id'], $baseScore);
            $score = $result['points'];
            $this->addScore($room, $currentPlayer['id'], $score);
            $this->appendTurnLog($room, $currentRoundNum, 'letter', $currentPlayer['id'], $turnCount, $letter, $occurrences > 0, $score, $this->modifierLogData($result));

            if ($allRevealed) {
                $this->finishRound($room, $currentPlayer, 'letter', $letter, $score, $result['modifiers']);
                return response()->json(['state' => 'next_round', 'points' => $score, 'modifiers' => $result['modifiers']], 200);
            }

            $this->passTurn($room);
            $eventData = [
                'playerId' => $currentPlayer['id'],
                'playerName' => $currentPlayer['name'],
                'value' => $letter,
                'correct' => $occurrences > 0,
                'points' => $score,
                'modifiers' => $result['modifiers'],
            ];

            // Roda "Double Point" (KW) diputar: semua layar menontonnya di jeda kw_spin, menggantikan event huruf biasa
            if ($spin = $this->kwSpin($result['modifiers'])) {
                $next = $this->currentTurnPlayer($room);
                $this->startBreak($room, 'kw_spin', self::KW_BREAK_MS, $eventData + [
                    'basePoints' => $result['base'],
                    'slice' => $spin['slice'],
                    'sliceLabel' => $spin['sliceLabel'] ?? '',
                    'nextPlayerId' => $next['id'] ?? null,
                    'nextPlayerName' => $next['name'] ?? null,
                ]);

                return response()->json(['state' => 'kw_spin', 'points' => $score, 'modifiers' => $result['modifiers']], 200);
            }

            $this->addEvent($room, 'letter', $eventData);

            return response()->json(['state' => 'next_turn', 'points' => $score, 'modifiers' => $result['modifiers']], 200);
        });
    }

    public function game_over_screen(Request $request)
    {
        $room = $this->roomSnapshot($request);
        $scoreBoard = $this->getScoreLeaderboard(['playersList' => RoomPlayers::listForBrowser($room)]);
        // Total belanja Toko per pemain (rahasia selama game, ditampilkan setelah game selesai)
        $shopEnabled = ShopItems::enabledIn($room);
        foreach ($scoreBoard as $index => $player) {
            $scoreBoard[$index]['spent'] = $shopEnabled ? (int) ($room['playersList'][$player['id']]['spent'] ?? 0) : null;
        }

        return view('game-views.game-over-screen', [
            'leaderBoard' => $scoreBoard,
            'shopEnabled' => $shopEnabled,
            'summary' => $this->buildGameSummary($room),
        ]);
    }

    // Untuk modal "Detail Room" di header. Hanya field yang ditampilkan, jadi jawaban dan hash token tidak ikut terkirim.
    public function room_details(Request $request)
    {
        $room = $this->roomSnapshot($request);
        $online = $this->onlineIds($room);
        $players = RoomPlayers::listForBrowser($room);
        foreach ($players as $id => $player) {
            $players[$id]['online'] = in_array((string) $id, $online, true);
            $players[$id]['isYou'] = (string) $id === $this->playerId($request);
        }

        return response()->json([
            'code' => $room['code'],
            'roomName' => $room['roomName'] ?? $room['code'],
            'sessionCreatedAt' => $room['sessionCreatedAt'] ?? null,
            'startTime' => $room['startTime'] ?? null,
            'endTime' => $room['endTime'] ?? null,
            'playersList' => $players,
            // Tombol host di modal (keluarkan pemain, akhiri game, hapus room) mengikuti host saat ini, bukan saat halaman dibuka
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
     * - di tengah game: pemainnya tetap di daftar, tapi tidak bisa kembali dan gilirannya dilewati (removeFromGame);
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
                $this->removeFromGame($room, $playerId, 'left');
            } else {
                unset($room['playersList'][$playerId]);
            }

            if ((string) ($room['hostPlayerId'] ?? '') === $playerId) {
                // Pemain yang online didahulukan
                $room['hostPlayerId'] = RoomPlayers::nextHost($room, $playerId, $this->onlineIds($room));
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
                // Toko: nama item (baris "item"), target, dan efek item pada tebakan / waktu habis
                'itemName' => ($event['type'] ?? '') === 'item' ? ShopItems::name((string) ($event['value'] ?? '')) : null,
                'target' => isset($event['targetId']) ? $playerName($event['targetId']) : null,
                'by' => isset($event['byPlayerId']) ? $playerName($event['byPlayerId']) : null, // baris 'blocked': yang memblok
                'revealed' => isset($event['revealed']) ? (int) $event['revealed'] : null, // Reveal: jumlah huruf yang dibuka
                'wheelAmount' => isset($event['wheelAmount']) ? (int) $event['wheelAmount'] : null, // Steal: poin menurut roda
                'basePoints' => isset($event['basePoints']) ? (int) $event['basePoints'] : null,
                'modifiers' => array_map(fn ($modifier) => [
                    'item' => (string) ($modifier['item'] ?? ''),
                    'name' => ShopItems::name((string) ($modifier['item'] ?? '')),
                    'result' => (string) ($modifier['result'] ?? ItemEffects::RESULT_NONE),
                ], array_merge((array) ($event['modifiers'] ?? []), (array) ($event['consumed'] ?? []))),
            ], $round['turnLog'] ?? []);

            $summary[] = [
                'number' => (int) ($round['roundNumber'] ?? 0),
                'word' => $word,
                'answered' => (bool) ($round['isAnswered'] ?? false),
                'winner' => !empty($round['roundWinner']) ? $playerName($round['roundWinner']) : null,
                'hasTurnLog' => array_key_exists('turnLog', $round),
                'events' => $events,
                // Huruf yang dibuka Reveal (semua posisinya) tidak dihitung sebagai ditebak
                'guessedLetters' => array_values(array_diff($round['guessedLetters'] ?? [], $round['revealedLetters'] ?? [])),
                'revealedLetters' => array_values($round['revealedLetters'] ?? []),
                'descHtml' => $info['descHtml'],
                'imageUrl' => $info['imageUrl'],
            ];
        }

        return $summary;
    }
}
