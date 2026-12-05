@extends('layouts.main-layout')
@section('page-title')
@endsection
@push('css')
<style>
    .word-row{
        display:flex;
        justify-content:center;
        align-items: center;
        margin-bottom:0.25rem;
        margin-top:0.25rem;
    }

    /* Ukuran kotak huruf mengecil kalau layar sempit (misal di-zoom), maksimal tetap 3rem x 4rem
       seperti desain aslinya. 17 = 16 kolom maksimal + ruang untuk margin. */
    .letter{
        width: clamp(1.5rem, calc((100vw - 5rem) / 17), 3rem);
        aspect-ratio: 3 / 4;
        margin:0.125rem;
        display:flex;
        justify-content:center;
        align-items:center;
        opacity:1;
        transition:.3s;
        user-select:none;
        border:2px solid rgba(0,0,0,0);
    }

    .letter p{
        font-size: clamp(0.9rem, calc((100vw - 5rem) / 30), 2rem);
        font-weight:bold;
        margin:0;
    }

    .letter.filled{
        border:2px solid #212529;
    }

    .letter.show{
        opacity:1;
    }

    /* Tombol huruf boleh mengecil (maksimal tetap 3.5rem) supaya keyboard tidak keluar dari kolomnya */
    .guess-the-letter-btn{
        flex: 0 1 3.5rem;
        min-width: 0;
        max-width: 3rem;
        margin: 0.125rem;
        padding-inline: 0;
        font-size: clamp(0.875rem, 1.5vw, 1.25rem);
        text-align: center;
    }

    /* Nama pemain di atas foto profil (indikator giliran). Boleh melebar sampai ke padding kartunya
       (4.5rem - jarak 0.25rem antar kartu), satu baris saja. Ukuran font dikecilkan lewat JS
       (fitPlayerNameLabel) kalau nama panjang; kalau tetap tidak muat, dipotong dengan "...". */
    .player-turn-name{
        width: calc(100% + 0.75rem);
        margin-inline: -0.375rem;
        font-size: 0.75rem;
        line-height: 1rem;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .leaderboard-area{
        height: 16rem;
        max-height: 16rem;
    }

    /* Timer giliran: bar penuh di awal, lalu menyusut ke arah tengah (karena justify-content: center) */
    .turn-timer-track{
        width: min(100%, 40rem);
        height: 0.5rem;
        display: flex;
        justify-content: center;
        background-color: rgba(33, 37, 41, 0.08);
        border-radius: 1rem;
        overflow: hidden;
    }

    .turn-timer-bar{
        width: 100%;
        height: 100%;
        border-radius: 1rem;
        background-color: hsl(120, 70%, 42%);
    }

    /* Cahaya tipis di tepi area putih: hijau = giliranmu, kuning = giliranmu berikutnya (bersiap).
       Bayangan inset di elemen yang di-scroll tetap diam di tepinya, tidak ikut ter-scroll. */
    .main-content-area{
        transition: box-shadow 0.6s ease;
    }

    .main-content-area.turn-glow-now{
        box-shadow: inset 0 0 3rem 0.5rem rgba(var(--bs-success-rgb), 0.4);
    }

    .main-content-area.turn-glow-next{
        box-shadow: inset 0 0 3rem 0.5rem rgba(var(--bs-warning-rgb), 0.5);
    }

    /* Pemain offline di indikator giliran */
    .player-offline-icon{
        position: absolute;
        right: -0.25rem;
        bottom: -0.25rem;
        font-size: 0.75rem;
        line-height: 1;
        padding: 0.15rem;
        border-radius: 50%;
        background-color: var(--bs-secondary);
        color: var(--bs-white);
    }
</style>
@endpush
@section('content')
<div class="mb-2" id="words-display-area">

</div>
<div class="mb-3 d-flex flex-column align-items-center" id="hint-area">
    <button type="button" class="btn btn-sm btn-outline-dark fw-bold" id="showHintButton" disabled>
        <i class="bi bi-lightbulb-fill pe-1"></i><span class="hint-label">Show Hint</span> <span id="hintCounter" class="fw-normal"></span>
    </button>
    <ol class="m-0 mt-2 d-none" id="revealedHintsList" style="max-width: 60vw;"></ol>
</div>
<div class="w-100 px-4 d-flex flex-row justify-content-center overflow-x-auto" style="max-width: 80vw;" id="player-turns-indicator-area">

</div>
{{-- "Giliranmu!" atau "Giliran <nama>". Hanya pemain yang sedang giliran yang tombolnya aktif. --}}
<p class="m-0 small fw-bold text-center" id="turnBanner">&nbsp;</p>
<div class="w-100 px-4 mt-2 d-none flex-column align-items-center" style="max-width: 80vw;" id="turn-timer-area">
    <div class="turn-timer-track">
        <div class="turn-timer-bar" id="turnTimerBar"></div>
    </div>
    <p class="m-0 mt-1 small fw-bold" id="turnTimerLabel"></p>
</div>
<hr class="content-divider">
{{-- Setiap kolom berisi judul + isinya sendiri, supaya di layar sempit (zoom besar) bisa ditumpuk
     ke bawah. Di layar normal (md ke atas) posisinya sama seperti sebelumnya: 2 / 4 / 1 / 5. --}}
<div class="row m-0 p-0 g-0 gy-4 gy-md-0 w-100 d-flex flex-row justify-content-center">
    <div class="col-12 col-md-2 order-last order-md-0 d-flex flex-column">
        <p class="fw-bold m-0 fs-5 mb-2 text-center">Leaderboard</p>
        <div class="d-flex flex-column align-items-start justify-content-start overflow-y-auto leaderboard-area" id="leaderboardArea">

        </div>
    </div>
    <div class="col-12 col-md-4 d-flex flex-column">
        <p class="fw-bold m-0 fs-5 mb-2 text-center">Tebak Kalimatnya</p>
        <div class="flex-grow-1 d-flex flex-row align-items-center justify-content-center">
            <div class="input-group m-0 w-75">
                <input type="text" id="guessTheSentenceInput" class="form-control border-dark">
                <button class="btn btn-dark fw-bold" type="button" id="guessTheSentenceButton">Tebak!</button>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-1 d-flex flex-column">
        <p class="fw-bold m-0 fs-5 mb-2 d-none d-md-block" aria-hidden="true">&nbsp;</p>
        <div class="flex-grow-1 d-flex align-items-center justify-content-center">
            <p class="fw-bold m-0 fs-5">Atau</p>
        </div>
    </div>
    <div class="col-12 col-md-5 d-flex flex-column text-center">
        <p class="fw-bold m-0 fs-5 mb-2">Tebak Hurufnya</p>
        <div class="flex-grow-1 d-flex flex-column justify-content-center">
            <div class="m-0 p-0 w-100 d-flex flex-row justify-content-center align-items-center">
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="1">1</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="2">2</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="3">3</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="4">4</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="5">5</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="6">6</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="7">7</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="8">8</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="9">9</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="0">0</button>
            </div>
            <div class="m-0 p-0 w-100 d-flex flex-row justify-content-center align-items-center">
                <div class="guess-the-letter-btn"></div>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="Q">Q</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="W">W</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="E">E</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="R">R</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="T">T</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="Y">Y</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="U">U</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="I">I</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="O">O</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="P">P</button>
            </div>
            <div class="m-0 p-0 w-100 d-flex flex-row justify-content-center align-items-center">
                <div class="guess-the-letter-btn"></div>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="A">A</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="S">S</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="D">D</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="F">F</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="G">G</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="H">H</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="J">J</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="K">K</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="L">L</button>
            </div>
            <div class="m-0 p-0 w-100 d-flex flex-row justify-content-center align-items-center">
                <div class="guess-the-letter-btn"></div>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="Z">Z</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="X">X</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="C">C</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="V">V</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="B">B</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="N">N</button>
                <button type="button" class="btn btn-outline-dark guess-the-letter-btn" value="M">M</button>
                <div class="guess-the-letter-btn"></div>
            </div>
        </div>
    </div>
</div>
@endsection
@push('modals')

@endpush
@push('js')
<script>
    /*
     * Game screen multiplayer:
     * - Data dimuat ulang terus (polling) tiap GAME_POLL_INTERVAL_MS. Dengan ?since=<version> server cukup membalas
     *   unchanged kalau tidak ada yang berubah.
     * - Hanya pemain yang sedang giliran yang tombolnya aktif (server juga menolak pemain lain).
     * - Jeda (awal game, ronde selesai, waktu habis) diatur server: semua layar menampilkan popup yang sama selama
     *   sisa jedanya (break.remainingMs), sekali per jeda (break.eventId). Jam giliran berikutnya mulai saat jeda selesai.
     * - Aksi pemain lain (tebak huruf / kalimat, hint, keluar) tampil sebagai notifikasi kecil, sekali per event.
     */
    $(document).ready(function() {
        const wordsDisplayArea = $("div#words-display-area");
        const guessTheSentenceInput = $("input#guessTheSentenceInput");
        const guessTheSentenceButton = $("button#guessTheSentenceButton");
        const showHintButton = $("button#showHintButton");
        const turnBanner = $("p#turnBanner");
        const maxCols = 16;
        const pollIntervalMs = @json($pollIntervalMs);
        const dataUrl = "{{ route('game.game-screen-data', ['roomCode' => $currentRoom['code']]) }}";
        const gameOverUrl = "{{ route('game.game-over-screen', ['roomCode' => $currentRoom['code']]) }}";
        const csrfToken = "{{ csrf_token() }}";
        // Di HP, fokus ke input memunculkan keyboard layar, jadi fokus otomatis hanya untuk mouse
        const finePointer = window.matchMedia('(pointer: fine)').matches;

        var myId = @json($currentRoom['playerId']);
        var isMyTurn = false;
        var currentPlayerId = null;
        var currentPlayerName = '';
        var nextPlayerId = null;     // pemain online berikutnya setelah yang sedang giliran
        var breakActive = false;
        var gameOver = false;
        var onlineIds = [];
        var lastPlayersTurn = [];
        var guessedLetters = [];
        var hintsState = { revealed: [], total: 0, penalty: 0, can_reveal: false };

        // Polling
        var version = null;          // version room terakhir yang ditampilkan
        var lastEventId = null;      // null = belum pernah memuat data (event lama tidak ditampilkan ulang)
        var shownBreakEventId = null;
        var breakPopupOpen = false;
        var requestRunning = false;
        var pendingFull = false;
        var pollTimer = null;
        var breakEndTimer = null;
        var actionRunning = false;   // supaya klik ganda tidak mengirim 2 aksi
        var stopped = false;

        // ===== Timer giliran =====
        // Sisa waktu selalu diambil dari server (remaining_ms), browser hanya menghitung mundur. Saat habis, browser
        // langsung memuat data; server yang memutuskan waktunya habis dan memindahkan giliran.
        const turnTimerArea = $("div#turn-timer-area");
        const turnTimerBar = $("div#turnTimerBar");
        const turnTimerLabel = $("p#turnTimerLabel");
        var timerState = null;
        var timerDeadline = 0;
        var timerFrame = null;
        var timeoutCheckSent = false;

        function displayTimer(timer) {
            timerState = timer;
            if (!timer || !timer.limit_seconds || !timer.running) {
                turnTimerArea.removeClass('d-flex').addClass('d-none');
                if (timerFrame) { cancelAnimationFrame(timerFrame); timerFrame = null; }
                return;
            }

            turnTimerArea.removeClass('d-none').addClass('d-flex');
            timerDeadline = performance.now() + timer.remaining_ms;
            timeoutCheckSent = false;
            if (!timerFrame) { timerFrame = requestAnimationFrame(tickTimer); }
        }

        function tickTimer() {
            timerFrame = null;
            if (!timerState || !timerState.running) { return; }

            const totalMs = timerState.limit_seconds * 1000;
            const remainingMs = Math.max(0, timerDeadline - performance.now());
            const ratio = Math.min(1, remainingMs / totalMs);

            // Hue 120 (hijau) -> 60 (kuning) -> 30 (oranye) -> 0 (merah), berubah perlahan sesuai sisa waktu
            turnTimerBar.css({
                'width': `${ratio * 100}%`,
                'background-color': `hsl(${Math.round(120 * ratio)}, 75%, 45%)`,
            });
            turnTimerLabel.text(`${Math.ceil(remainingMs / 1000)} detik`);

            if (remainingMs <= 0) {
                if (!timeoutCheckSent) {
                    timeoutCheckSent = true;
                    fetchState(true); // server memproses waktu habis lalu memulai jeda
                }
                return;
            }

            timerFrame = requestAnimationFrame(tickTimer);
        }

        // ===== Polling =====
        // full = true: minta data lengkap walaupun version sama (misal setelah jeda selesai, supaya timer mulai)
        function fetchState(full) {
            if (stopped) { return; }
            if (requestRunning) {
                pendingFull = pendingFull || full;
                return;
            }
            requestRunning = true;
            clearTimeout(pollTimer);

            const params = {};
            if (!full && version !== null) { params.since = version; }
            if (lastEventId !== null) { params.event = lastEventId; }

            $.ajax({
                type: "GET",
                url: dataUrl,
                data: params,
                cache: false,
                success: function(result) {
                    if (result && !result.unchanged) {
                        applyState(result);
                    } else if (result && result.online) {
                        applyOnline(result.online);
                    }
                },
                error: function(err) {
                    console.log(err);
                    if (err.status === 403 || err.status === 404) {
                        // Room dihapus atau sudah keluar: muat ulang, nanti diarahkan ke main menu dengan pesannya
                        stopped = true;
                        window.location.reload();
                    }
                },
                complete: function() {
                    requestRunning = false;
                    if (pendingFull) {
                        pendingFull = false;
                        fetchState(true);
                    } else {
                        scheduleNextPoll();
                    }
                }
            });
        }

        // Saat tab tidak terlihat, polling diperlambat; begitu terlihat lagi langsung dimuat lengkap
        function scheduleNextPoll() {
            clearTimeout(pollTimer);
            if (!stopped) {
                pollTimer = setTimeout(() => fetchState(false), document.hidden ? pollIntervalMs * 5 : pollIntervalMs);
            }
        }

        document.addEventListener('visibilitychange', function() {
            if (!document.hidden) {
                fetchState(true);
            }
        });

        function applyState(result) {
            version = result.version;
            myId = result.you;

            // Notifikasi aksi pemain lain (bukan saat halaman baru dibuka, dan tidak menimpa popup jeda)
            if (lastEventId !== null && !breakPopupOpen) {
                const others = (result.events || []).filter(event =>
                    ['letter', 'sentence', 'hint', 'left', 'kicked', 'skipped', 'host_changed'].includes(event.type)
                    // Aksi sendiri tidak perlu diberitahu, kecuali host pindah ke kamu
                    && (event.playerId !== myId || event.type === 'host_changed')
                );
                if (others.length > 0) {
                    showEventToast(others.at(-1)); // SweetAlert hanya bisa 1 sekaligus, jadi yang terbaru saja
                }
            }
            lastEventId = result.last_event_id;

            const wasMyTurn = isMyTurn;
            isMyTurn = result.is_my_turn;
            currentPlayerId = result.game_over ? null : result.current_player_id;
            currentPlayerName = result.current_player_name || '';
            nextPlayerId = result.next_player_id;
            breakActive = !!result.break;
            gameOver = result.game_over;
            onlineIds = result.online || [];

            const gameSessionData = result.game_session_data;
            const roundData = gameSessionData.roundsData;
            const latestRound = roundData[Object.keys(roundData).at(-1)];
            guessedLetters = latestRound ? latestRound.guessedLetters : [];

            $("title").text(`Round ${gameSessionData.currentRound}, Turn ${result.current_turn} - {{ config('app.name', 'Laravel') }}`);
            $("#header-screen-title").html(`
                Round ${gameSessionData.currentRound}, Turn ${result.current_turn}
                <i class="bi bi-arrow-clockwise ps-2" style="cursor: pointer;" id="reloadGameScreen"></i>
            `);

            displayLeaderboard(result.leaderboard);
            if (latestRound) { displayBaseWords(latestRound); }
            displayPlayersTurn(result.players_turn);
            displayHints(result.hints);

            // Jeda dari server: popup sekali per jeda, lalu data lengkap dimuat tepat saat jedanya selesai
            clearTimeout(breakEndTimer);
            if (result.break) {
                breakEndTimer = setTimeout(() => fetchState(true), result.break.remainingMs + 150);
                if (result.break.eventId !== shownBreakEventId) {
                    showBreakPopup(result.break, result.game_over);
                }
            } else if (result.game_over) {
                stopped = true;
                window.location.href = gameOverUrl;
                return;
            }

            displayTimer(breakPopupOpen ? null : result.timer);
            updateControls();

            if (isMyTurn && !wasMyTurn && finePointer) {
                guessTheSentenceInput.focus();
            }
        }

        // Status online berubah tanpa mengubah version room, jadi diperbarui juga dari balasan "unchanged"
        function applyOnline(online) {
            const changed = online.length !== onlineIds.length || online.some(id => !onlineIds.includes(id));
            onlineIds = online;
            if (changed) {
                displayPlayersTurn(lastPlayersTurn);
            }
        }

        /*
         * Cahaya di tepi area putih (lihat CSS .turn-glow-*):
         * - hijau: sedang giliranmu;
         * - kuning: giliranmu sebentar lagi, yaitu kamu pemain berikutnya, atau giliranmu dimulai setelah jeda ini.
         */
        function updateTurnGlow() {
            let glow = null;
            if (!gameOver) {
                if (isMyTurn) {
                    glow = 'now';
                } else if (currentPlayerId === myId || (!breakActive && nextPlayerId === myId)) {
                    glow = 'next';
                }
            }
            $(".main-content-area")
                .toggleClass('turn-glow-now', glow === 'now')
                .toggleClass('turn-glow-next', glow === 'next');
        }

        // ===== Popup jeda dan notifikasi =====
        function showBreakPopup(br, gameOver) {
            shownBreakEventId = br.eventId;
            breakPopupOpen = true;
            displayTimer(null);
            updateControls();
            $('.modal.show').modal('hide'); // modal Bootstrap (Peraturan, Credits, Detail Room). Popup SweetAlert lain otomatis tergantikan

            const content = breakContent(br);
            Swal.fire({
                icon: content.icon,
                titleText: content.title,
                html: content.body[0],
                theme: 'bootstrap-5',
                timer: br.remainingMs,
                timerProgressBar: true,
                showConfirmButton: false,
                allowOutsideClick: false,
                allowEscapeKey: false,
                // Tanpa animasi tutup: animasi bawaan bisa membuat popup masih terlihat
                // beberapa detik setelah jeda selesai, menutupi giliran berikutnya
                hideClass: { popup: '' },
            }).then(() => {
                breakPopupOpen = false;
                if (gameOver) {
                    stopped = true;
                    window.location.href = gameOverUrl;
                    return;
                }
                updateControls(); // data lengkap (dan timer) dimuat oleh breakEndTimer
            });
        }

        // Nama untuk ditampilkan di tengah kalimat: "kamu" kalau pemain itu adalah browser ini
        function who(playerId, playerName) {
            return playerId === myId ? 'kamu' : playerName;
        }

        // Isi popup jeda. Teks dari server (nama, kalimat) dipasang dengan .text()
        function breakContent(br) {
            const body = $("<div>").addClass("d-flex flex-column align-items-center m-0 p-0");
            const line = (cls) => $("<p>").addClass(`m-0 ${cls || ''}`);
            const nextLine = () => br.nextPlayerId === myId
                ? line('mt-2 fw-bold text-success').text('Giliranmu, bersiap!')
                : line('mt-2').append('Giliran ', $("<b>").text(br.nextPlayerName || '-'), ', bersiap!');

            if (br.type === 'round_end') {
                body.append(line('my-2 fw-bold fs-4').text(`"${br.answer}"`));
                body.append(line().append('Ditebak oleh ', $("<b>").text(who(br.playerId, br.playerName)), ` (+${br.points} poin)`));
                if (br.lastRound) {
                    body.append(line('mt-2 fw-bold').text('Itu ronde terakhir! Menuju hasil akhir...'));
                } else {
                    if (br.orderShuffled) {
                        body.append(line('mt-2 fw-bold text-primary').text('Urutan pemain diacak!'));
                    }
                    body.append(nextLine());
                }
                return { icon: 'success', title: 'Kalimat Berhasil Ditebak!', body: body };
            }

            if (br.type === 'game_ended') {
                body.append(line().append('Host ', $("<b>").text(who(br.playerId, br.playerName)), ' mengakhiri game.'));
                if (br.answer) {
                    body.append(line('mt-2').text(`Jawaban ronde ${br.roundNumber}:`));
                    body.append(line('fw-bold fs-4').text(`"${br.answer}"`));
                }
                body.append(line('mt-2 fw-bold').text('Menuju hasil akhir...'));
                return { icon: 'info', title: 'Game Diakhiri', body: body };
            }

            if (br.type === 'timeout') {
                const title = br.playerId === myId
                    ? `Waktumu habis! ${br.points} poin!`
                    : `Waktu ${br.playerName} habis! ${br.points} poin`;
                body.append(nextLine());
                return { icon: 'warning', title: title, body: body };
            }

            // game_start
            body.append(nextLine());
            return { icon: 'info', title: `Ronde ${br.roundNumber || 1} dimulai!`, body: body };
        }

        function showEventToast(event) {
            let icon = 'info';
            let title = '';
            let text = '';

            if (event.type === 'letter') {
                icon = event.correct ? 'success' : 'error';
                title = `${event.playerName} menebak huruf ${event.value}`;
                text = event.correct ? `Benar! +${event.points} poin` : `Salah, ${event.points} poin`;
            } else if (event.type === 'sentence') {
                icon = 'error';
                title = `${event.playerName} menebak "${event.value}"`;
                text = `Salah, ${event.points} poin`;
            } else if (event.type === 'hint') {
                title = `${event.playerName} membuka hint ${event.hintNumber}/${event.hintsTotal} (${event.points < 0 ? `${event.points} poin` : 'gratis'})`;
                text = event.value;
            } else if (event.type === 'left') {
                title = `${event.playerName} keluar dari game`;
                text = 'Gilirannya akan dilewati.';
            } else if (event.type === 'kicked') {
                icon = 'warning';
                title = `${event.playerName} dikeluarkan oleh host`;
                text = 'Gilirannya akan dilewati.';
            } else if (event.type === 'skipped') {
                icon = 'warning';
                title = `${event.playerName} sedang offline, gilirannya dilewati`;
                text = event.nextPlayerId === myId ? 'Sekarang giliranmu!' : `Sekarang giliran ${event.nextPlayerName || '-'}.`;
            } else if (event.type === 'host_changed') {
                title = event.playerId === myId ? 'Kamu sekarang host room ini' : `${event.playerName} sekarang host room ini`;
                text = event.oldHostName ? `${event.oldHostName} sedang offline.` : '';
            }

            Swal.fire({
                toast: true,
                position: 'top',
                icon: icon,
                titleText: title,
                text: text,
                timer: event.type === 'hint' ? 6000 : 3500,
                timerProgressBar: true,
                showConfirmButton: false,
            });
        }

        function showErrorToast(message) {
            Swal.fire({
                toast: true,
                position: 'top',
                icon: 'error',
                titleText: message,
                timer: 3500,
                timerProgressBar: true,
                showConfirmButton: false,
            });
        }

        // ===== Tampilan =====
        // Tombol hanya aktif untuk pemain yang sedang giliran, di luar jeda, dan tidak sedang mengirim aksi
        function updateControls() {
            const canAct = isMyTurn && !breakPopupOpen && !actionRunning;

            $("button.guess-the-letter-btn").each(function() {
                const guessed = guessedLetters.includes($(this).val());
                $(this)
                    .toggleClass('btn-secondary', guessed)
                    .toggleClass('btn-outline-dark', !guessed)
                    .prop('disabled', guessed || !canAct);
            });

            guessTheSentenceInput.prop('disabled', !canAct).attr('placeholder', isMyTurn ? 'Tebak kalimatnya...' : 'Tunggu giliranmu');
            guessTheSentenceButton.prop('disabled', !canAct);
            showHintButton.prop('disabled', !(canAct && hintsState.can_reveal));

            // Warna banner sama dengan cahaya di tepi layar (hijau = giliranmu, kuning = bersiap)
            turnBanner.removeClass('text-success text-warning-emphasis text-muted');
            if (isMyTurn) {
                turnBanner.addClass('text-success').text('Giliranmu!');
            } else if (currentPlayerId !== null && currentPlayerId === myId) {
                // Giliran berikutnya milik browser ini, tapi masih jeda
                turnBanner.addClass('text-warning-emphasis').text('Giliranmu sebentar lagi, bersiap!');
            } else if (currentPlayerName && !breakActive && nextPlayerId === myId) {
                turnBanner.addClass('text-warning-emphasis').text(`Giliran ${currentPlayerName}, kamu berikutnya. Bersiap!`);
            } else {
                turnBanner.addClass('text-muted').text(currentPlayerName ? `Giliran ${currentPlayerName}` : ' ');
            }

            updateTurnGlow();
        }

        function wrapSentence(sentence) {
            const words = sentence.trim().split(/\s+/);
            const rows = [];
            let currentRow = "";

            words.forEach(word => {
                // If this is the first word in the row
                if (currentRow === "") {
                    currentRow = word;
                    return;
                }
                // Check if adding this word would exceed maxCols
                if ((currentRow + " " + word).length <= maxCols) {
                    currentRow += " " + word;
                } else {
                    rows.push(currentRow);
                    currentRow = word;
                }
            });

            if (currentRow !== "") {
                rows.push(currentRow);
            }

            return rows;
        }

        function displayLeaderboard(leaderboard) {
            const leaderboardArea = $("div#leaderboardArea");
            leaderboardArea.html('');

            leaderboard.forEach((player, index) => {
                var bgGradient = null;

                if (index == 0) {
                    bgGradient = 'linear-gradient(to right, rgba(255,204,0,1), rgba(255,230,129,1), rgba(0,0,0,0))';
                } else if (index == 1) {
                    bgGradient = 'linear-gradient(to right, rgba(204,204,204,1), rgba(231,231,231,1), rgba(0,0,0,0))';
                } else if (index == 2) {
                    bgGradient = 'linear-gradient(to right, rgba(223,170,135,1), rgba(233,198,175,1), rgba(0,0,0,0))';
                }

                leaderboardArea.append($("<div>")
                    .addClass('w-100 px-2 my-1 d-flex flex-row align-items-center justify-content-start')
                    .css('min-height','3rem')
                    .css('background-image',`${bgGradient}`)
                    .append($("<div>")
                        .css('min-width','2rem')
                        .html(`<p class="m-0 text-end fw-bold pe-2" style="font-size:1.5rem; line-height: 0;">
                            ${index + 1}.
                        </p>`)
                    )
                    .append($("<div>")
                        .addClass('w-100 d-flex flex-row justify-content-between')
                        .append(
                            $("<p>").addClass('m-0 fw-bold').css({ 'line-height': '1rem', 'font-size': '0.875rem' })
                                .toggleClass('text-success', player.id === myId)
                                .attr('title', player.name)
                                .text((player.name.length > 12) ? player.name.substring(0,11)+'...' : player.name),
                            $("<p>").addClass('m-0 fw-bold').css('line-height', '1.25rem').text(player.score)
                        )
                    )
                );
            });
        }

        function displayPlayersTurn(playersTurn) {
            lastPlayersTurn = playersTurn;
            const playersTurnArea = $("div#player-turns-indicator-area");
            // Tutup tooltip lama dulu, supaya tidak tertinggal saat elemennya diganti
            playersTurnArea.find('[data-bs-toggle="tooltip"]').each(function() {
                const tooltip = bootstrap.Tooltip.getInstance(this);
                if (tooltip) { tooltip.dispose(); }
            });
            playersTurnArea.html('');

            playersTurn.forEach(element => {
                const left = !!element.leftAt;
                const offline = !left && !onlineIds.includes(element.id);
                const status = left ? (element.kicked ? ' (dikeluarkan)' : ' (keluar)') : (offline ? ' (offline)' : '');
                playersTurnArea.append($("<div>")
                    .addClass('p-0 px-2 d-flex flex-column align-items-center justify-content-center')
                    .toggleClass('opacity-50', left || offline)
                    .css('height', '6rem')
                    .css('width', '4.5rem')
                    .css('max-height', '6rem')
                    .css('max-width', '4.5rem')
                    .css('min-height', '6rem')
                    .css('min-width', '4.5rem')
                    .append($("<p>")
                        .addClass('player-turn-name fw-bold text-center m-0')
                        .toggleClass('text-success', element.id === myId)
                        .text(element.name)
                    )
                    .append($("<div>")
                        .addClass(`image-profile-element-container w-100 position-relative${element.currentlyPlay ? ' border border-3 border-info bg-info-subtle' : ''}`)
                        .attr('data-bs-toggle','tooltip')
                        .attr('data-bs-title', element.name + (element.id === myId ? ' (kamu)' : '') + (element.isHost ? ' (host)' : '') + status)
                        .append($("<img>")
                            .addClass("profile-pic-container")
                            .attr('id',`profilePic_${element.id}`)
                            .attr('src',element.profilePicPath)
                        )
                        .append(offline ? $("<i>").addClass('bi bi-wifi-off player-offline-icon') : null)
                    )
                    .append($("<p>")
                        .addClass('fw-bold text-center m-0')
                        .css('font-size','0.75rem')
                        .text(element.score)
                    )
                );
            });

            // Harus setelah elemennya ada di halaman, supaya lebarnya bisa diukur
            playersTurnArea.find('.player-turn-name').each(function() {
                fitPlayerNameLabel(this);
            });

            playersTurnArea.find('[data-bs-toggle="tooltip"]').each(function() {
                new bootstrap.Tooltip(this);
            });
        }

        // Kecilkan font nama sampai muat dalam satu baris, maksimal sama dengan skor (0.75rem),
        // minimal 0.625rem. Kalau di ukuran minimal masih kepanjangan, CSS memotongnya dengan "...".
        function fitPlayerNameLabel(label) {
            const maxRem = 0.75;
            const minRem = 0.625;
            let sizeRem = maxRem;
            label.style.fontSize = `${sizeRem}rem`;
            while (label.scrollWidth > label.clientWidth && sizeRem > minRem) {
                sizeRem = Math.max(minRem, sizeRem - 0.025);
                label.style.fontSize = `${sizeRem}rem`;
            }
        }

        // currentWord dari server sudah disamarkan: huruf yang belum ditebak = "_", misal "B_D_ _A__"
        function displayBaseWords(latestRound) {
            wordsDisplayArea.html('');
            const rows = wrapSentence(latestRound.currentWord);

            for (const rowText of rows) {
                let row = $("<div class='word-row'></div>");
                for (let i = 0; i < rowText.length; i++) {
                    const char = rowText[i];
                    let cell = $("<div class='letter'></div>");
                    if (char !== ' ') {
                        cell.addClass("filled");
                        if (char !== '_') {
                            cell.addClass('show').attr("data-letter", char).append($("<p>").text(char));
                        }
                    }
                    row.append(cell);
                }
                wordsDisplayArea.append(row);
            }
        }

        function displayHints(hints) {
            hintsState = hints || { revealed: [], total: 0, penalty: 0, can_reveal: false };
            const revealedHintsList = $("ol#revealedHintsList");
            revealedHintsList.html('');

            hintsState.revealed.forEach(hint => {
                // .text() supaya isi hint dari file JSON tidak dibaca sebagai HTML
                revealedHintsList.append($("<li>").addClass('fw-semibold').text(hint));
            });
            revealedHintsList.toggleClass('d-none', hintsState.revealed.length === 0);

            showHintButton.find('.hint-label').text(hintsState.total ? 'Show Hint' : 'Tidak ada hint');
            var hintCounterText = '';
            if (hintsState.total && hintsState.locked) {
                // Server juga menolak hint sebelum giliran ini, tombol ini hanya penanda
                hintCounterText = `(Terbuka di giliran ke-${(hintsState.unlocks_after_turn) + 1})`;
            } else if (hintsState.total && hintsState.used_this_turn && hintsState.revealed.length < hintsState.total) {
                hintCounterText = `(${hintsState.revealed.length}/${hintsState.total})`;
            } else if (hintsState.total) {
                // Harga hint berikutnya; tiap hint bisa punya harga sendiri dari pack-nya
                hintCounterText = `(${hintsState.revealed.length}/${hintsState.total}, ${hintsState.penalty > 0 ? `-${hintsState.penalty} poin` : 'gratis'})`;
            }
            $("span#hintCounter").text(hintCounterText);
        }

        // ===== Aksi pemain yang sedang giliran =====
        // Setelah aksi apa pun, data lengkap langsung dimuat (popup ronde selesai / waktu habis datang dari situ)
        function sendAction(url, data, onSuccess) {
            if (actionRunning || !isMyTurn || breakPopupOpen) { return; }
            actionRunning = true;
            updateControls();

            $.ajax({
                type: "POST",
                url: url,
                data: Object.assign({ "_token": csrfToken }, data),
                success: function(result) {
                    if (onSuccess) { onSuccess(result); }
                },
                error: function(err) {
                    console.log(err);
                    // 409 = sedang jeda / ronde sudah selesai: data terbaru yang menjelaskan keadaannya
                    if (err.status !== 409) {
                        showErrorToast((err.responseJSON && err.responseJSON.error) || `Terjadi kesalahan (HTTP ${err.status}).`);
                    }
                },
                complete: function() {
                    actionRunning = false;
                    fetchState(true);
                }
            });
        }

        showHintButton.on('click', function() {
            if (!hintsState.can_reveal || !isMyTurn) { return; }

            Swal.fire({
                icon: 'question',
                title: 'Buka hint?',
                text: hintsState.penalty > 0 ? `Skormu akan dikurangi ${hintsState.penalty} poin.` : 'Hint ini gratis, skormu tidak berkurang.',
                theme: 'bootstrap-5',
                showCancelButton: true,
                confirmButtonText: 'Ya, buka hint',
                cancelButtonText: 'Batal',
                customClass: {
                    confirmButton: 'btn btn-primary',
                    cancelButton: 'btn btn-secondary',
                },
            }).then((confirmation) => {
                if (!confirmation.isConfirmed) { return; }

                sendAction("{{ route('game.show-hint', ['roomCode' => $currentRoom['code']]) }}", {}, function(result) {
                    if (result && result.state === 'hint_revealed') {
                        Swal.fire({
                            icon: 'info',
                            title: `Hint ${result.hint_number}/${result.hints_total}`,
                            text: result.hint,
                            theme: 'bootstrap-5',
                            customClass: {
                                confirmButton: 'btn btn-primary',
                            },
                        });
                    }
                });
            });
        });

        $("#header-screen-title").on('click', 'i#reloadGameScreen', function() {
            fetchState(true);
        });

        $("button.guess-the-letter-btn").on('click', function() {
            const letter = $(this).val();
            if (letter) {
                sendAction("{{ route('game.guess-the-letter', ['roomCode' => $currentRoom['code']]) }}", { letter: letter });
            }
        });

        guessTheSentenceInput.on('keyup', function(e) {
            if (e.originalEvent.keyCode == '13' || e.originalEvent.key == 'Enter') {
                guessTheSentenceButton.trigger('click');
            }
        });

        guessTheSentenceButton.on('click', function() {
            const sentence = guessTheSentenceInput.val();
            if (sentence && isMyTurn) {
                sendAction("{{ route('game.guess-the-sentence', ['roomCode' => $currentRoom['code']]) }}", { sentence: sentence });
                guessTheSentenceInput.val('');
            }
        });

        updateControls();
        fetchState(true);
    });
</script>
@endpush
