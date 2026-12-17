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

    /* Jumlah item Toko yang dipegang pemain, di sudut kanan atas avatar (sudut kanan bawah untuk ikon offline) */
    .player-item-count{
        position: absolute;
        right: -0.25rem;
        top: -0.25rem;
        font-size: 0.65rem;
        line-height: 1;
        padding: 0.2rem 0.35rem;
    }

    /* Pemain yang giliran berikutnya akan dilewati (Block / Targeted Block), di sudut kiri atas avatar */
    .player-block-icon{
        position: absolute;
        left: -0.25rem;
        top: -0.25rem;
        font-size: 0.75rem;
        line-height: 1;
        padding: 0.15rem;
        border-radius: 50%;
        background-color: var(--bs-dark);
        color: var(--bs-white);
    }

    /* Roda di popup jeda (Steal, "Double Point" KW; lihat spinWheel di JS). Penunjuk di atas, roda berputar searah jarum jam. */
    .spin-wheel-wrap{
        position: relative;
        width: 13rem;
        height: 13rem;
        margin: 0.5rem auto;
    }
    .spin-wheel{
        position: absolute;
        inset: 0;
        border-radius: 50%;
        border: 0.25rem solid var(--bs-dark);
        transform: rotate(0deg);
        will-change: transform;
    }
    .spin-wheel-label{
        position: absolute;
        left: 50%;
        top: 50%;
        font-size: 0.8rem;
        font-weight: 700;
        line-height: 1;
        white-space: nowrap;
        color: var(--bs-white);
        text-shadow: 0 0 0.2rem rgba(0, 0, 0, 0.8);
    }
    .spin-wheel-label-lg{
        font-size: 1.3rem;
    }
    .spin-wheel-pointer{
        position: absolute;
        left: 50%;
        top: -0.6rem;
        transform: translateX(-50%);
        z-index: 1;
        width: 0;
        height: 0;
        border-left: 0.6rem solid transparent;
        border-right: 0.6rem solid transparent;
        border-top: 1.1rem solid var(--bs-danger);
        filter: drop-shadow(0 0.1rem 0.1rem rgba(0, 0, 0, 0.4));
    }

    /* ===== Laci Toko (partials/shop-drawer) =====
       Menempel di sisi kanan area tengah (lihat .main-content-wrapper di layout). Tertutup = digeser keluar ke kanan,
       hanya tab "pembatas buku" yang terlihat. Lebar maksimal 32rem; di layar sempit sampai tab-nya 2.5rem dari kiri. */
    .shop-drawer{
        --shop-tab-width: 2.25rem;
        position: absolute;
        top: 0;
        right: 0;
        bottom: 0;
        width: min(32rem, calc(100% - 2.5rem - var(--shop-tab-width)));
        transform: translateX(100%);
        transition: transform 0.3s ease;
        z-index: 1030; /* di bawah modal Bootstrap dan SweetAlert */
    }

    .shop-drawer.open{
        transform: translateX(0);
    }

    .shop-drawer-panel{
        height: 100%;
        display: flex;
        flex-direction: column;
        background-color: var(--bs-white);
        border-left: 2px solid var(--bs-dark);
        box-shadow: none;
        transition: box-shadow 0.3s ease;
    }

    .shop-drawer.open .shop-drawer-panel{
        box-shadow: -0.5rem 0 1.5rem rgba(0, 0, 0, 0.2);
    }

    .shop-drawer-body{
        flex-grow: 1;
        min-height: 0;
        overflow-y: auto;
    }

    .shop-drawer-tabs{
        position: absolute;
        right: 100%;
        top: 1rem;
        display: flex;
        flex-direction: column;
        gap: 0.375rem;
    }

    .shop-tab{
        position: relative;
        width: var(--shop-tab-width);
        padding: 0.5rem 0;
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 0.25rem;
        border: 2px solid var(--bs-dark);
        border-right: none;
        border-radius: 0.5rem 0 0 0.5rem;
        color: var(--bs-white);
        font-weight: bold;
        font-size: 0.875rem;
        box-shadow: -0.125rem 0.125rem 0.375rem rgba(0, 0, 0, 0.2);
    }

    .shop-tab-shop{
        background-color: var(--bs-warning);
        color: var(--bs-dark);
    }

    .shop-tab-items{
        background-color: var(--bs-primary);
    }

    .shop-tab.active{
        background-color: var(--bs-white);
        color: var(--bs-dark);
    }

    .shop-tab.disabled-look{
        filter: grayscale(0.8);
        opacity: 0.85;
    }

    /* Teks tab ditulis tegak, dibaca dari bawah ke atas seperti pembatas buku */
    .shop-tab-label{
        writing-mode: vertical-rl;
        transform: rotate(180deg);
    }

    .shop-tab-badge{
        position: absolute;
        top: -0.4rem;
        left: -0.4rem;
        font-size: 0.65rem;
    }

    .shop-item-card{
        display: flex;
        flex-direction: row;
        gap: 0.75rem;
        align-items: flex-start;
        padding: 0.625rem;
        border: 1px solid var(--bs-border-color);
        border-radius: 0.5rem;
        background-color: var(--bs-light);
    }

    .shop-item-icon{
        width: 3rem;
        height: 3rem;
        flex-shrink: 0;
        object-fit: contain;
    }

    /* Di HP, tab laci menempel di kanan isi game: beri ruang supaya tidak menutupi tombol huruf */
    @media (max-width: 767.98px){
        .main-content-area.has-shop-drawer{
            padding-right: 2.5rem;
        }
    }
</style>
@endpush
@push('content-overlay')
    @include('game-views.partials.shop-drawer')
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
{{-- Muncul saat arah giliran dibalik (item Reverse) --}}
<span class="badge rounded-pill text-bg-warning mb-1 d-none" id="turnDirectionBadge">
    <i class="bi bi-arrow-counterclockwise pe-1"></i>Urutan giliran terbalik
</span>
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
        var nextPlayerId = null;     // pemain online berikutnya setelah yang sedang giliran (yang diblok dilewati)
        var turnDirection = 1;       // -1 = urutan giliran dibalik (item Reverse)
        var breakActive = false;
        var gameOver = false;
        var onlineIds = [];
        var lastPlayersTurn = [];
        var guessedLetters = [];
        var currentMasked = '';      // kalimat ronde ini dari server (huruf tersembunyi = "_")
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
                const toastTypes = ['letter', 'sentence', 'hint', 'left', 'kicked', 'skipped', 'host_changed', 'item_used'];
                const events = (result.events || []).filter(event => toastTypes.includes(event.type));
                const others = events.filter(event =>
                    // Aksi sendiri tidak perlu diberitahu, kecuali host pindah ke kamu
                    event.playerId !== myId || event.type === 'host_changed'
                );
                if (others.length > 0) {
                    showEventToast(others.at(-1)); // SweetAlert hanya bisa 1 sekaligus, jadi yang terbaru saja
                } else {
                    // Aksi sendiri yang membuat giliran pemain lain dilewati (diblok) tetap diberitahu
                    const ownBlocked = events.filter(event => event.blocked && event.blocked.length).at(-1);
                    if (ownBlocked) {
                        showBlockedToast(ownBlocked.blocked);
                    }
                }
            }
            lastEventId = result.last_event_id;

            const wasMyTurn = isMyTurn;
            isMyTurn = result.is_my_turn;
            currentPlayerId = result.game_over ? null : result.current_player_id;
            currentPlayerName = result.current_player_name || '';
            nextPlayerId = result.next_player_id;
            turnDirection = result.turn_direction === -1 ? -1 : 1;
            $("#turnDirectionBadge").toggleClass('d-none', turnDirection !== -1 || result.game_over);
            breakActive = !!result.break;
            gameOver = result.game_over;
            onlineIds = result.online || [];

            const gameSessionData = result.game_session_data;
            const roundData = gameSessionData.roundsData;
            const latestRound = roundData[Object.keys(roundData).at(-1)];
            guessedLetters = latestRound ? latestRound.guessedLetters : [];
            currentMasked = latestRound ? String(latestRound.currentWord || '') : '';

            $("title").text(`Round ${gameSessionData.currentRound}, Turn ${result.current_turn} - {{ config('app.name', 'Laravel') }}`);
            $("#header-screen-title").html(`
                Round ${gameSessionData.currentRound}, Turn ${result.current_turn}
                <i class="bi bi-arrow-clockwise ps-2" style="cursor: pointer;" id="reloadGameScreen"></i>
            `);

            shopState = result.shop || null; // dipakai displayPlayersTurn (jumlah item di avatar)
            displayLeaderboard(result.leaderboard);
            if (latestRound) { displayBaseWords(latestRound); }
            displayPlayersTurn(result.players_turn);
            displayHints(result.hints);
            applyShop(result.shop, isMyTurn && !wasMyTurn);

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
                didOpen: content.onOpen, // misal memutar roda Steal
                backdrop: content.backdrop || true,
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
            // Pemain yang gilirannya barusan dilewati karena diblok, lalu siapa yang giliran berikutnya
            const nextLine = () => $("<div>").addClass("d-flex flex-column align-items-center")
                .append(blockedText(br.blocked) ? line('mt-2 small fw-semibold text-danger').text(blockedText(br.blocked)) : null)
                .append(br.nextPlayerId === myId
                    ? line('mt-2 fw-bold text-success').text('Giliranmu, bersiap!')
                    : line('mt-2').append('Giliran ', $("<b>").text(br.nextPlayerName || '-'), ', bersiap!'));

            if (br.type === 'round_end') {
                body.append(line('my-2 fw-bold fs-4').text(`"${br.answer}"`));
                // Detail ronde (poin, giliran berikutnya). Kalau roda "Double Point" (KW) diputar, baru muncul setelah rodanya berhenti
                const details = $("<div>").addClass("d-flex flex-column align-items-center");
                details.append(line().append('Ditebak oleh ', $("<b>").text(who(br.playerId, br.playerName)), ` (${br.points >= 0 ? '+' : ''}${br.points} poin)`));
                if (br.modifiers && br.modifiers.length) {
                    details.append(line('small fw-semibold text-primary').text(modifiersText(br.modifiers)));
                }
                if (br.lastRound) {
                    details.append(line('mt-2 fw-bold').text('Itu ronde terakhir! Menuju hasil akhir...'));
                } else {
                    if (br.orderShuffled) {
                        details.append(line('mt-2 fw-bold text-primary').text('Urutan pemain diacak!'));
                    }
                    details.append(nextLine());
                }

                const content = { icon: 'success', title: 'Kalimat Berhasil Ditebak!', body: body };
                if (br.kwSpin) {
                    body.append(line('small').append($("<b>").text(capitalize(who(br.playerId, br.playerName))), ' memakai ', $("<b>").text(itemName('double_point_kw')), '...'));
                    // Sisa jeda setelah roda berhenti cukup untuk membaca detail rondenya
                    const spin = spinWheel(kwWheelSlices(), kwSliceColor, br.kwSpin.slice, Math.min(4000, br.remainingMs - 5500), true);
                    body.append(spin.element);
                    details.addClass('invisible');
                    content.backdrop = SPIN_BACKDROP;
                    content.onOpen = () => spin.start(() => details.removeClass('invisible'));
                }
                body.append(details);
                return content;
            }

            if (br.type === 'kw_spin') {
                return kwSpinContent(br, body, line, nextLine);
            }

            if (br.type === 'steal') {
                return stealContent(br, body, line, nextLine);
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

        // Latar popup roda: hampir gelap total, supaya skor baru di papan tidak membocorkan hasil roda sebelum berhenti.
        // Sengaja tanpa blur (filter / backdrop-filter): di layar HP popup-nya ikut jadi tembus pandang.
        const SPIN_BACKDROP = 'rgba(33, 37, 41, 0.95)';

        /*
         * Roda untuk popup jeda: bagian-bagiannya (besar sesuai weight, mulai dari atas searah jarum jam) dan warnanya
         * dari colorFor(slice, index). start(onDone) memutar roda selama spinMs sampai bagian chosen (pilihan server)
         * ada di bawah penunjuk, lalu memanggil onDone. Layar yang membuka popup terlambat dapat spinMs lebih kecil,
         * jadi rodanya berputar lebih cepat dan hasilnya tetap terlihat sebelum jeda selesai.
         */
        function spinWheel(slices, colorFor, chosen, spinMs, bigLabels) {
            const total = slices.reduce((sum, slice) => sum + slice.weight, 0) || 1;
            let angle = 0;
            const stops = [];
            const wheel = $("<div>").addClass("spin-wheel");
            const parts = slices.map((slice, index) => {
                const size = slice.weight / total * 360;
                stops.push(`${colorFor(slice, index)} ${angle}deg ${angle + size}deg`);
                const center = angle + size / 2;
                // Teks searah jari-jari roda supaya muat di bagian yang sempit, atau tegak menghadap keluar (bigLabels) untuk roda dengan sedikit bagian lebar
                const transform = bigLabels
                    ? `translate(-50%, -50%) rotate(${center}deg) translateY(-4.2rem)`
                    : `translate(-50%, -50%) rotate(${center}deg) translateY(-4.4rem) rotate(90deg)`;
                wheel.append($("<span>").addClass("spin-wheel-label").toggleClass("spin-wheel-label-lg", !!bigLabels).css("transform", transform).text(slice.label));
                angle += size;
                return { center, size };
            });
            wheel.css('background', `conic-gradient(${stops.join(', ')})`);

            const part = parts[chosen] || { center: 0, size: 0 };
            // Berhenti sedikit acak di dalam bagian yang dipilih, setelah beberapa putaran penuh
            const jitter = (Math.random() - 0.5) * part.size * 0.6;
            const finalRotation = 360 * 5 - part.center - jitter;
            const duration = Math.max(0, spinMs);

            return {
                element: $("<div>").addClass("spin-wheel-wrap").append($("<div>").addClass("spin-wheel-pointer"), wheel),
                start: (onDone) => {
                    if (duration < 300) {
                        wheel.css('transform', `rotate(${finalRotation}deg)`);
                        onDone();
                        return;
                    }
                    wheel.css('transition', `transform ${duration}ms cubic-bezier(0.15, 0.6, 0.2, 1)`);
                    requestAnimationFrame(() => requestAnimationFrame(() => wheel.css('transform', `rotate(${finalRotation}deg)`)));
                    setTimeout(onDone, duration);
                },
            };
        }

        // Bagian roda "Double Point" (KW) dari config/shop.php kw_wheel
        function kwWheelSlices() {
            return shopCatalog.kwWheel || [];
        }

        // x2 hijau, x1 abu-abu, kurang dari x1 merah
        function kwSliceColor(slice) {
            return slice.factor > 1 ? '#198754' : (slice.factor < 1 ? '#dc3545' : '#6c757d');
        }

        /*
         * Popup "Double Point" (KW): tebakan huruf benar dengan item itu, roda menentukan pengali poinnya (pilihan
         * server), lalu hasil dan giliran berikutnya muncul.
         */
        function kwSpinContent(br, body, line, nextLine) {
            const guesser = capitalize(who(br.playerId, br.playerName));
            const slice = kwWheelSlices()[br.slice] || { label: br.sliceLabel, factor: 1 };

            body.append(line('mb-2').append($("<b>").text(guesser), ' menebak huruf ', $("<b>").text(br.value), ' dengan ', $("<b>").text(itemName('double_point_kw')), '...'));
            const spin = spinWheel(kwWheelSlices(), kwSliceColor, br.slice, Math.min(3500, br.remainingMs - 2000), true);
            body.append(spin.element);

            const result = $("<div>").addClass("d-flex flex-column align-items-center invisible");
            const points = `${br.points > 0 ? '+' : ''}${br.points} poin`;
            if (slice.factor > 1) {
                result.append(line('mt-2 fw-bold fs-5 text-success').text(`${slice.label}! ${guesser} dapat ${points}!`));
            } else if (slice.factor < 1) {
                result.append(line('mt-2 fw-bold fs-5 text-danger').text(`${slice.label}! ${guesser} cuma dapat ${points}...`));
            } else {
                result.append(line('mt-2 fw-bold fs-5 text-secondary').text(`${slice.label}... ${guesser} cuma dapat ${points}.`));
            }
            // Efek lain di tebakan yang sama (misal Half Point dari pemain lain)
            const others = (br.modifiers || []).filter(modifier => modifier.item !== 'double_point_kw');
            if (others.length) {
                result.append(line('small fw-semibold text-primary').text(modifiersText(others)));
            }
            result.append(nextLine());
            body.append(result);

            return {
                icon: undefined,
                title: itemName('double_point_kw'),
                body: body,
                backdrop: SPIN_BACKDROP,
                onOpen: () => spin.start(() => result.removeClass('invisible')),
            };
        }

        /*
         * Popup Steal: roda (bagian-bagiannya dari config/shop.php steal_wheel) berputar ke bagian yang dipilih server,
         * lalu hasilnya muncul.
         */
        function stealContent(br, body, line, nextLine) {
            const colors = ['#0d6efd', '#198754', '#fd7e14', '#6f42c1', '#d63384', '#20c997', '#dc3545', '#0dcaf0'];
            const thief = who(br.playerId, br.playerName);
            const target = who(br.targetId, br.targetName);

            // Bagian 0 poin selalu abu-abu gelap, sisanya bergantian warna
            let colorIndex = 0;
            const colorFor = (slice) => slice.label === '0' ? '#343a40' : colors[colorIndex++ % colors.length];
            const spin = spinWheel(shopCatalog.stealWheel || [], colorFor, br.slice, Math.min(4000, br.remainingMs - 2200));

            body.append(line('mb-2').append($("<b>").text(capitalize(thief)), ' memutar roda untuk mencuri dari ', $("<b>").text(target), '...'));
            body.append(spin.element);

            const result = $("<div>").addClass("d-flex flex-column align-items-center invisible");
            if (br.amount > 0) {
                const resultText = br.targetId === myId
                    ? `${capitalize(thief)} mencuri ${br.amount} poin darimu!`
                    : `${capitalize(thief)} mencuri ${br.amount} poin dari ${target}!`;
                result.append(line('mt-2 fw-bold fs-5 text-danger').text(resultText));
                if (br.wheelAmount > br.amount) {
                    const wheelText = String(br.sliceLabel).includes('%') ? `${br.sliceLabel} (${br.wheelAmount} poin)` : `${br.wheelAmount} poin`;
                    result.append(line('small').text(`Roda: ${wheelText}, tapi ${target} cuma punya ${br.amount} poin.`));
                }
            } else {
                result.append(line('mt-2 fw-bold fs-5').text('Zonk! Tidak ada poin yang dicuri.'));
            }
            result.append(nextLine());
            body.append(result);

            return {
                icon: undefined,
                title: 'Steal!',
                body: body,
                backdrop: SPIN_BACKDROP,
                onOpen: () => spin.start(() => result.removeClass('invisible')),
            };
        }

        function capitalize(text) {
            return text ? text.charAt(0).toUpperCase() + text.slice(1) : text;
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
            } else if (event.type === 'item_used') {
                // Pemakaian item selalu diumumkan; target "kamu" kalau item dipakai ke browser ini
                const toMe = event.targetId === myId;
                icon = toMe ? 'warning' : 'info';
                title = `${event.playerName} memakai ${event.itemName}` + (event.targetId ? ` ke ${toMe ? 'kamu' : event.targetName}` : '');
                if (event.item === 'half_point') {
                    text = toMe ? 'Poin tebakan benarmu di giliran berikutnya jadi setengah!' : '';
                } else if (event.item === 'block' || event.item === 'targeted_block') {
                    text = toMe ? 'Giliranmu berikutnya dilewati!' : `Giliran ${event.targetName} berikutnya dilewati.`;
                } else if (event.item === 'reverse') {
                    text = event.direction === -1 ? 'Urutan giliran dibalik!' : 'Urutan giliran kembali normal!';
                } else if (event.item === 'shuffle') {
                    text = 'Urutan pemain diacak!';
                } else if (event.item === 'reveal') {
                    text = `${event.revealedCount} huruf terbuka!`;
                }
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

            if ((event.type === 'letter' || event.type === 'sentence') && event.modifiers && event.modifiers.length) {
                text = `${text} (${modifiersText(event.modifiers)})`;
            }
            // Giliran yang dilewati karena diblok setelah aksi ini
            if (blockedText(event.blocked)) {
                text = text ? `${text}. ${blockedText(event.blocked)}` : blockedText(event.blocked);
            }

            Swal.fire({
                toast: true,
                position: 'top',
                icon: icon,
                titleText: title,
                text: text,
                timer: event.type === 'hint' ? 6000 : (event.blocked ? 4500 : 3500),
                timerProgressBar: true,
                showConfirmButton: false,
            });
        }

        // "Giliran Ani dilewati (diblok Budi)." untuk daftar blocked dari server, atau '' kalau kosong
        function blockedText(blocked) {
            if (!blocked || !blocked.length) {
                return '';
            }
            return blocked.map(b => (b.playerId === myId ? 'Giliranmu' : `Giliran ${b.playerName}`)
                + ` dilewati (diblok ${b.byPlayerId === myId ? 'olehmu' : (b.byPlayerName || '-')}).`).join(' ');
        }

        function showBlockedToast(blocked) {
            Swal.fire({
                toast: true,
                position: 'top',
                icon: 'info',
                titleText: blockedText(blocked),
                timer: 3500,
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
                        .append(!left && element.effects && element.effects.block
                            ? $("<i>").addClass('bi bi-slash-circle-fill player-block-icon')
                                .attr('title', `Giliran berikutnya dilewati (diblok ${playerNameById(element.effects.block)})`)
                            : null)
                        .append(!left && shopState && shopState.enabled && element.itemCount > 0
                            ? $("<span>").addClass('badge rounded-pill text-bg-danger player-item-count')
                                .attr('title', `${element.itemCount} item`).text(element.itemCount)
                            : null)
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

        // Efek item pada tebakan sendiri ditampilkan sebagai notifikasi. Kalau ronde selesai, popup jedanya yang menampilkannya.
        function showOwnGuessResult(result) {
            if (result && result.state === 'next_turn' && result.modifiers && result.modifiers.length) {
                Swal.fire({
                    toast: true,
                    position: 'top',
                    icon: result.points >= 0 ? 'success' : 'error',
                    titleText: `${result.points > 0 ? '+' : ''}${result.points} poin`,
                    text: modifiersText(result.modifiers),
                    timer: 4000,
                    timerProgressBar: true,
                    showConfirmButton: false,
                });
            }
        }

        $("button.guess-the-letter-btn").on('click', function() {
            const letter = $(this).val();
            if (letter) {
                sendAction("{{ route('game.guess-the-letter', ['roomCode' => $currentRoom['code']]) }}", { letter: letter }, showOwnGuessResult);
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
                sendAction("{{ route('game.guess-the-sentence', ['roomCode' => $currentRoom['code']]) }}", { sentence: sentence }, showOwnGuessResult);
                guessTheSentenceInput.val('');
            }
        });

        // ===== Toko =====
        // Katalog dari config/shop.php. Isi tas, skor dan "boleh belanja" datang dari polling (result.shop);
        // harga yang ditampilkan hanya perkiraan, server yang memutuskan harga sebenarnya.
        const shopCatalog = @json($shopCatalog);
        const shopItemsByKey = Object.fromEntries(shopCatalog.items.map(item => [item.key, item]));
        const shopBuyUrl = "{{ route('game.shop-buy', ['roomCode' => $currentRoom['code']]) }}";
        const shopUseUrl = "{{ route('game.shop-use', ['roomCode' => $currentRoom['code']]) }}";
        const shopDrawer = $("#shopDrawer");
        var shopState = null;           // result.shop terakhir
        var shopActionRunning = false;
        var shopActiveTab = 'shop';
        var shopTargetPickerFor = null; // key item yang sedang memilih target
        var shopRenderKey = null;       // supaya isi laci tidak dibuat ulang kalau tidak ada yang berubah
        const turnItems = ['reverse', 'block', 'shuffle']; // item giliran: maksimal 1 per giliran

        function itemName(key) {
            return shopItemsByKey[key] ? shopItemsByKey[key].name : key;
        }

        function shopPrice(item, score) {
            if (typeof item.price === 'number') {
                return item.price;
            }
            return Math.max(item.price.min, Math.ceil(Math.max(0, score) * item.price.percent / 100));
        }

        function heldCount() {
            return shopState ? Object.values(shopState.my_items || {}).reduce((sum, count) => sum + count, 0) : 0;
        }

        function playerNameById(id) {
            const player = lastPlayersTurn.find(p => p.id === id);
            return player ? player.name : '-';
        }

        // Teks efek item pada satu tebakan, misal "Double Point ×2 · Half Point ½"
        function modifiersText(modifiers) {
            return (modifiers || []).map(modifier => {
                const name = itemName(modifier.item);
                switch (modifier.result) {
                    case 'double': return `${name} ×2`;
                    case 'halved': return `${name} ½`;
                    case 'saved': return `${name}: poin aman`;
                    case 'failed': return `${name} rusak! (×1)`;
                    case 'double_penalty': return `${name}: pengurangan ×2`;
                    default: return `${name} hangus`;
                }
            }).join(' · ');
        }

        function setShopOpen(open, tab) {
            if (tab) {
                shopActiveTab = tab;
                shopTargetPickerFor = null;
                shopRenderKey = null;
            }
            shopDrawer.toggleClass('open', open);
            renderShop();
        }

        $(".shop-tab").on('click', function() {
            const tab = $(this).attr('data-shop-tab');
            const open = shopDrawer.hasClass('open');
            setShopOpen(!(open && shopActiveTab === tab), tab);
        });
        $("#shopDrawerClose").on('click', () => setShopOpen(false));
        $(document).on('keydown', function(e) {
            if (e.key === 'Escape' && shopDrawer.hasClass('open') && !Swal.isVisible()) {
                setShopOpen(false);
            }
        });

        function applyShop(shop, turnJustStarted) {
            shopState = shop;
            const enabled = !!(shop && shop.enabled) && !gameOver;
            shopDrawer.toggleClass('d-none', !enabled);
            $(".main-content-area").toggleClass('has-shop-drawer', enabled);
            if (!enabled) {
                return;
            }
            // Giliranmu dimulai: laci ditutup supaya papan dan tombol terlihat
            if (turnJustStarted && shopDrawer.hasClass('open')) {
                shopDrawer.removeClass('open');
            }
            renderShop();
        }

        function renderShop() {
            if (!shopState || !shopState.enabled) {
                return;
            }
            const score = shopState.my_score;
            const held = heldCount();
            const maxItems = shopState.max_items;
            const open = shopDrawer.hasClass('open');

            $("#shopMyScore").text(score);
            $("#shopHeldCount").text(held);
            $("#shopMaxItems").text(maxItems);
            $("#shopItemsBadge").text(held).toggleClass('d-none', held === 0);
            $(".shop-tab").each(function() {
                $(this).toggleClass('active', open && $(this).attr('data-shop-tab') === shopActiveTab)
                    .attr('aria-selected', open && $(this).attr('data-shop-tab') === shopActiveTab ? 'true' : 'false');
            });
            $(".shop-tab-shop").toggleClass('disabled-look', !shopState.can_buy);
            $("#shopDrawerTitle").text(shopActiveTab === 'shop' ? 'Toko' : 'Item Kamu');
            $("#shopPane").toggleClass('d-none', shopActiveTab !== 'shop');
            $("#itemsPane").toggleClass('d-none', shopActiveTab !== 'items');

            const key = JSON.stringify([shopState, shopActiveTab, shopTargetPickerFor, shopActionRunning, isMyTurn, breakPopupOpen, nextPlayerId, currentMasked,
                lastPlayersTurn.map(p => [p.id, p.name, !!p.leftAt, p.effects || null])]);
            if (key === shopRenderKey) {
                return;
            }
            shopRenderKey = key;

            if (shopActiveTab === 'shop') {
                renderShopCatalog(score, held, maxItems);
            } else {
                renderItemsPane();
            }
        }

        function itemCard(item) {
            const card = $("<div>").addClass("shop-item-card");
            if (item.icon) {
                card.append($("<img>").addClass("shop-item-icon").attr({ src: item.icon, alt: '' }));
            }
            const body = $("<div>").addClass("flex-grow-1 min-w-0 d-flex flex-column gap-1");
            card.append(body);
            return { card: card, body: body };
        }

        function renderShopCatalog(score, held, maxItems) {
            let notice = '';
            if (!shopState.can_buy) {
                notice = isMyTurn && !shopState.buy_own_turn ? 'Sedang giliranmu. Belanja hanya bisa saat bukan giliranmu.' : 'Toko sedang tidak bisa dipakai.';
            } else if (held >= maxItems) {
                notice = `Tasmu penuh (${maxItems} item). Pakai item dulu sebelum membeli lagi.`;
            }
            $("#shopBuyNotice").text(notice).toggleClass('d-none', notice === '');

            const catalog = $("#shopCatalog").empty();
            shopCatalog.groups.forEach(group => {
                const items = shopCatalog.items.filter(item => item.group === group.key);
                if (!items.length) {
                    return;
                }
                const section = $("<div>").addClass("d-flex flex-column gap-2");
                section.append($("<h6>").addClass("fw-bold m-0").text(group.label));
                items.forEach(item => {
                    const price = shopPrice(item, score);
                    let reason = '';
                    if (!shopState.can_buy) {
                        reason = 'Tidak bisa belanja sekarang';
                    } else if (held >= maxItems) {
                        reason = 'Tasmu penuh';
                    } else if (score < price) {
                        reason = 'Poinmu tidak cukup';
                    }

                    const parts = itemCard(item);
                    parts.body
                        .append($("<div>").addClass("d-flex flex-row align-items-start gap-2")
                            .append($("<span>").addClass("fw-bold flex-grow-1").text(item.name))
                            .append($("<span>").addClass("badge text-bg-warning text-nowrap").text(`${price} poin`)))
                        .append($("<p>").addClass("small m-0").text(item.description))
                        .append($("<div>").addClass("d-flex justify-content-end")
                            .append($("<button>").attr({ type: 'button', title: reason || `Beli ${item.name}` })
                                .addClass("btn btn-sm btn-dark shop-buy-button")
                                .attr('data-item', item.key).attr('data-price', String(price))
                                .prop('disabled', reason !== '' || shopActionRunning)
                                .append($("<i>").addClass("bi bi-cart-plus pe-1"), reason || 'Beli')));
                    section.append(parts.card);
                });
                catalog.append(section);
            });
        }

        function renderItemsPane() {
            // Efek yang sedang menunggu giliranmu
            const effects = shopState.my_effects || {};
            const effectsList = $("#itemsEffectsList").empty();
            if (effects.buff) {
                effectsList.append($("<div>").addClass("small")
                    .append($("<i>").addClass("bi bi-stars text-success pe-1"), $("<b>").text(itemName(effects.buff)),
                        isMyTurn ? ' berlaku di giliran ini.' : ' berlaku di giliranmu berikutnya.'));
            }
            if (effects.half) {
                effectsList.append($("<div>").addClass("small text-danger")
                    .append($("<i>").addClass("bi bi-heartbreak-fill pe-1"), $("<b>").text(itemName('half_point')),
                        ' dari ', $("<b>").text(playerNameById(effects.half)), ': poin tebakan benarmu berikutnya jadi setengah.'));
            }
            if (effects.block) {
                effectsList.append($("<div>").addClass("small text-danger")
                    .append($("<i>").addClass("bi bi-slash-circle-fill pe-1"), 'Kamu akan diblok oleh ',
                        $("<b>").text(playerNameById(effects.block)), ': giliranmu berikutnya dilewati.'));
            }
            $("#itemsEffectsArea").toggleClass('d-none', !effects.buff && !effects.half && !effects.block);

            const list = $("#itemsList").empty();
            const owned = Object.entries(shopState.my_items || {}).filter(([key, count]) => count > 0 && shopItemsByKey[key]);
            $("#itemsEmpty").toggleClass('d-none', owned.length > 0);
            // Host bisa mematikan "Belanja saat giliran sendiri"
            $("#itemsEmptyWhen").toggleClass('d-none', !!shopState.buy_own_turn);

            owned.forEach(([key, count]) => {
                const item = shopItemsByKey[key];
                const parts = itemCard(item);
                parts.body
                    .append($("<div>").addClass("d-flex flex-row align-items-start gap-2")
                        .append($("<span>").addClass("fw-bold flex-grow-1").text(item.name))
                        .append($("<span>").addClass("badge text-bg-primary").text(`×${count}`)))
                    .append($("<p>").addClass("small m-0").text(item.description));

                const actions = $("<div>").addClass("d-flex flex-row flex-wrap justify-content-end gap-1");
                if (item.target === 'other' && shopTargetPickerFor === key) {
                    // Pilih target: pemain lain yang masih ada di game (Targeted Block: yang belum akan diblok)
                    const targets = lastPlayersTurn.filter(p => p.id !== myId && !p.leftAt);
                    const picker = $("<div>").addClass("w-100 d-flex flex-column gap-1");
                    picker.append($("<span>").addClass("small fw-semibold").text('Pakai ke siapa?'));
                    targets.forEach(player => {
                        // Targeted Block: yang sudah akan diblok tidak bisa dipilih. Steal: yang poinnya 0 atau kurang.
                        let note = '';
                        if (key === 'targeted_block' && player.effects && player.effects.block) {
                            note = ' (sudah akan diblok)';
                        } else if (key === 'steal') {
                            note = player.score > 0 ? ` (${player.score} poin)` : ' (tidak ada poin)';
                        }
                        const blockedTarget = note !== '' && !(key === 'steal' && player.score > 0);
                        picker.append($("<button>").attr('type', 'button')
                            .addClass("btn btn-sm btn-outline-danger text-start shop-use-button")
                            .attr('data-item', key).attr('data-target', player.id)
                            .prop('disabled', shopActionRunning || blockedTarget)
                            .text(player.name + note));
                    });
                    if (!targets.length) {
                        picker.append($("<span>").addClass("small text-muted").text('Tidak ada pemain lain.'));
                    }
                    picker.append($("<button>").attr('type', 'button').addClass("btn btn-sm btn-secondary align-self-end shop-target-cancel").text('Batal'));
                    actions.append(picker);
                } else {
                    // Item giliran (own_turn): hanya saat giliranmu, maksimal 1 per giliran
                    const reason = useRefusal(item);
                    let label = reason || 'Pakai';
                    if (!reason && key === 'block') {
                        label = `Blok ${playerNameById(nextPlayerId)}`;
                    }
                    actions.append($("<button>").attr('type', 'button')
                        .addClass(`btn btn-sm ${item.target === 'other' ? 'btn-danger shop-pick-target' : 'btn-success shop-use-button'}`)
                        .attr('data-item', key)
                        .attr('title', reason || `Pakai ${item.name}`)
                        .prop('disabled', shopActionRunning || reason !== '')
                        .append($("<i>").addClass("bi bi-lightning-charge-fill pe-1"), $("<span>").text(label)));
                }
                parts.body.append(actions);
                list.append(parts.card);
            });
        }

        // Kenapa item ini belum bisa dipakai sekarang (hanya cerminan aturan server), atau '' kalau bisa
        function useRefusal(item) {
            if (item.use !== 'own_turn') {
                return '';
            }
            if (!isMyTurn || breakPopupOpen) {
                return 'Hanya saat giliranmu';
            }
            if (turnItems.includes(item.key) && shopState.turn_item_used) {
                return 'Sudah pakai item giliran';
            }
            if (item.key === 'reveal') {
                if ((shopState.used_this_turn || []).includes('reveal')) {
                    return 'Sudah dipakai giliran ini';
                }
                // Sama dengan aturan server: huruf tersembunyi harus lebih banyak dari jumlah yang dibuka
                const letters = currentMasked.replace(/ /g, '').length;
                const hidden = (currentMasked.match(/_/g) || []).length;
                const amount = Math.min(shopCatalog.reveal.max, Math.max(1, Math.ceil(letters * shopCatalog.reveal.percent / 100)));
                if (hidden <= amount) {
                    return 'Sisa huruf terlalu sedikit';
                }
            }
            if ((item.key === 'reverse' || item.key === 'shuffle') && shopState.active_players <= 2) {
                return 'Minimal 3 pemain';
            }
            if (item.key === 'block' && !nextPlayerId) {
                return 'Tidak ada yang bisa diblok';
            }
            return '';
        }

        function shopRequest(url, data, onSuccess) {
            if (shopActionRunning) { return; }
            shopActionRunning = true;
            renderShop();

            $.ajax({
                type: "POST",
                url: url,
                data: Object.assign({ "_token": csrfToken }, data),
                success: function(result) {
                    if (onSuccess) { onSuccess(result); }
                },
                error: function(err) {
                    console.log(err);
                    showErrorToast((err.responseJSON && err.responseJSON.error) || `Terjadi kesalahan (HTTP ${err.status}).`);
                },
                complete: function() {
                    shopActionRunning = false;
                    shopTargetPickerFor = null;
                    shopRenderKey = null;
                    fetchState(true);
                }
            });
        }

        function showShopToast(title) {
            Swal.fire({
                toast: true,
                position: 'top',
                icon: 'success',
                titleText: title,
                timer: 3000,
                timerProgressBar: true,
                showConfirmButton: false,
            });
        }

        $("#shopCatalog").on('click', '.shop-buy-button', function() {
            const key = $(this).attr('data-item');
            shopRequest(shopBuyUrl, { item: key, expectedPrice: $(this).attr('data-price') }, function(result) {
                showShopToast(`${result.itemName} dibeli (-${result.price} poin)`);
            });
        });

        $("#itemsList")
            .on('click', '.shop-pick-target', function() {
                shopTargetPickerFor = $(this).attr('data-item');
                renderShop();
            })
            .on('click', '.shop-target-cancel', function() {
                shopTargetPickerFor = null;
                renderShop();
            })
            .on('click', '.shop-use-button', function() {
                const data = { item: $(this).attr('data-item') };
                if ($(this).attr('data-target')) {
                    data.target = $(this).attr('data-target');
                }
                shopRequest(shopUseUrl, data, function(result) {
                    if (result.state === 'steal') {
                        return; // hasilnya tampil di popup roda (jeda Steal)
                    }
                    if (result.revealedCount) {
                        showShopToast(`${result.itemName}: ${result.revealedCount} huruf terbuka`);
                        return;
                    }
                    showShopToast(result.targetName ? `${result.itemName} dipakai ke ${result.targetName}` : `${result.itemName} dipakai`);
                });
            });

        updateControls();
        fetchState(true);
    });
</script>
@endpush
