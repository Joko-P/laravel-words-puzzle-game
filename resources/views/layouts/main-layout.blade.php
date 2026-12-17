@inject('mainService', 'App\Services\MainService')
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>@yield('page-title') - {{ config('app.name', 'Laravel') }}</title>
    <link href="{{ asset('images/game-icon.png') }}" rel="icon" />
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
    <link href="{{ asset('css/sweetalert2.min.css') }}" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:ital,wght@0,100;0,200;0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,100;1,200;1,300;1,400;1,500;1,600;1,700;1,800;1,900&amp;display=swap" rel="stylesheet">
    @stack('head')
    <style>
        body *:not(b) {
            font-weight: 500;
            font-family: 'Poppins', sans-serif;
        }
        .modal-backdrop.show {
            backdrop-filter: blur(4px);
            opacity: 1;
            background-color: rgba(0, 0, 0, 0.5);
        }
        .modal-backdrop {
            background-color: rgba(0, 0, 0, 0);
        }
        .image-profile-element-container {
            text-align: center;
            margin: 0 auto;
            border: var(--bs-dark) 2px solid;
            background-color: var(--bs-white);
            border-radius: 100%;
            max-width: 128px;
            max-height: 128px;
            padding: 0;
        }
        .profile-pic-container {
            scale: 0.75;
        }

        /* Layout dasar: tinggi tepat 1 layar. Header & footer selalu terlihat, dan kalau konten
           tidak muat (layar kecil / di-zoom), hanya area konten di tengah yang di-scroll. */
        .app-shell {
            height: 100vh;
            height: 100dvh; /* di HP, ikut tinggi layar yang terlihat (address bar) */
        }
        .main-header-area,
        .main-footer-area {
            min-height: 7.5vh;
            flex-shrink: 0;
        }
        .main-content-area {
            min-height: 0; /* supaya area ini boleh lebih pendek dari isinya, lalu di-scroll */
            overflow-y: auto;
        }
        /* Pembungkus area tengah: ikut menyusut seperti area tengahnya, dan memotong panel yang
           disembunyikan di luar sisinya (laci Toko), supaya halaman tidak bisa digeser ke samping */
        .main-content-wrapper {
            min-height: 0;
            overflow: hidden;
        }
        .main-header-area p,
        #header-screen-title {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .main-header-logo {
            max-height: 5vh;
            min-height: 1.5rem;
        }
        /* margin auto (bukan justify-content center) supaya konten yang lebih tinggi dari layar
           tidak terpotong di bagian atas */
        .main-content-inner {
            margin-block: auto;
        }
        .main-content-full {
            overflow: hidden;
        }
        /* Akun di kanan atas header */
        .header-account-toggle {
            max-width: 100%;
            border: 1px solid transparent;
        }
        .header-account-toggle:hover,
        .header-account-toggle[aria-expanded="true"] {
            background-color: var(--bs-light);
            border-color: var(--bs-border-color);
        }
        .header-account {
            min-width: 0;
        }
        .header-account-avatar {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            flex-shrink: 0;
            width: 2.25rem;
            height: 2.25rem;
            border-radius: 50%;
            background-color: var(--bs-secondary);
            color: var(--bs-white);
            font-size: 1.25rem;
        }
        .header-account-name {
            max-width: 10rem;
        }
        .header-account-info {
            max-width: 16rem;
        }
        .content-divider {
            align-self: stretch;
            margin-inline: 2rem;
        }

        @media (min-width: 992px) and (max-height: 800px) {
            html {
                font-size: 12px;
            }
        }
        @media (max-width: 600px) {
            html {
                font-size: 10px;
            }
        }
    </style>
    @stack('css')
</head>
<body>
    <div class="app-shell d-flex flex-column bg-dark w-100 p-2 align-items-center">
        <div class="w-100 bg-secondary-subtle main-header-area d-flex align-items-center py-1 px-2 rounded-top-4">
            <div class="row m-0 gx-2 d-flex flex-row justify-content-between align-items-center w-100">
                <div class="col-3 col-md-2">
                    <a href="{{ url('') }}">
                        <img src="{{ asset('images/game-icon.png') }}" alt="Game Icon" class="img-fluid main-header-logo">
                    </a>
                </div>
                <div class="col-6 col-md-8">
                    <h4 class="m-0 text-center fw-bold" id="header-screen-title">@yield('page-title')</h4>
                    <p class="m-0 text-center fw-bold" style="cursor: pointer; font-size: 0.875rem; line-height: 1rem;" id="sessionDetailsButton">{{ isset($currentRoom) ? $currentRoom['name'] . ' (' . $currentRoom['code'] . ')' : '-' }}</p>
                </div>
                {{-- Akun: tombol Masuk (tamu, hanya di main menu, karena modal login/daftar ada di sana)
                     atau foto profil + nama yang membuka dropdown (di semua halaman) --}}
                <div class="col-3 col-md-2 d-flex justify-content-end">
                    @auth
                        <div class="dropdown header-account">
                            <button type="button" class="btn btn-sm d-flex align-items-center gap-2 rounded-pill p-1 pe-md-3 header-account-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Akun: {{ auth()->user()->displayName() }}">
                                <span class="header-account-avatar"><i class="bi bi-person-fill"></i></span>
                                <span class="d-none d-md-inline fw-bold text-truncate header-account-name">{{ auth()->user()->displayName() }}</span>
                            </button>
                            <div class="dropdown-menu dropdown-menu-end shadow" style="z-index: 9999;">
                                <div class="px-3 py-1 header-account-info">
                                    <p class="m-0 fw-bold text-truncate">{{ auth()->user()->displayName() }}</p>
                                    <p class="m-0 small text-muted text-truncate">{{ '@' . auth()->user()->username() }}</p>
                                    @if (auth()->user()->isAdmin())
                                        <span class="badge text-bg-warning mt-1"><i class="bi bi-shield-fill-check pe-1"></i>Admin</span>
                                    @endif
                                </div>
                                <hr class="dropdown-divider">
                                @if (auth()->user()->isAdmin())
                                    <a href="{{ route('admin.packs') }}" class="dropdown-item"><i class="bi bi-shield-lock pe-2"></i>Admin Panel</a>
                                @endif
                                <a href="{{ route('account.settings') }}" class="dropdown-item"><i class="bi bi-gear pe-2"></i>Pengaturan</a>
                                <form method="POST" action="{{ route('logout') }}" class="m-0">
                                    @csrf
                                    <button type="submit" class="dropdown-item"><i class="bi bi-box-arrow-right pe-2"></i>Keluar</button>
                                </form>
                            </div>
                        </div>
                    @else
                        @if (request()->routeIs('main-menu'))
                            <button type="button" class="btn btn-dark fw-bold" data-bs-toggle="modal" data-bs-target="#loginModal" title="Masuk atau daftar akun">
                                <i class="bi bi-box-arrow-in-right"></i><span class="d-none d-md-inline ps-1">Masuk</span>
                            </button>
                        @endif
                    @endauth
                </div>
            </div>
        </div>
        {{-- Pembungkus area tengah, supaya panel yang menumpuk di atasnya (stack content-overlay, misal laci Toko
             di game screen) bisa ditempel di antara header dan footer dengan position: absolute --}}
        <div class="main-content-wrapper w-100 flex-grow-1 d-flex flex-column position-relative">
        @hasSection('full-content')
            {{-- Halaman dengan tata letak sendiri yang mengisi seluruh area tengah dan mengatur scroll-nya sendiri
                 (misal Admin Panel dengan menu samping) --}}
            <div class="w-100 bg-light main-content-area main-content-full flex-grow-1 d-flex">
                @yield('full-content')
            </div>
        @else
            <div class="w-100 bg-light main-content-area flex-grow-1 d-flex flex-column py-2">
                <div class="main-content-inner w-100 d-flex flex-column align-items-center">
                    @yield('content')
                </div>
            </div>
        @endif
            @stack('content-overlay')
        </div>
        <div class="w-100 bg-secondary-subtle main-footer-area d-flex align-items-center gap-2 py-1 px-3 rounded-bottom-4">
            <button type="button" class="btn btn-link btn-sm p-0 fw-bold text-decoration-none flex-shrink-0" onclick="displayGameRules();"><i class="bi bi-book pe-1"></i>Game Rules</button>
            <div class="flex-grow-1" style="min-width: 0;">
                @yield('footer-area')
            </div>
            <button type="button" class="btn btn-link btn-sm p-0 fw-bold text-decoration-none flex-shrink-0" onclick="displayCredits();"><i class="bi bi-info-circle pe-1"></i>Credits</button>
        </div>
    </div>
    <div class="modal fade" id="sessionDetailsModal" tabindex="-1" aria-labelledby="sessionDetailsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
            <div class="modal-content">
                <div class="modal-header justify-content-center">
                    <h1 class="modal-title fs-3" id="sessionDetailsModalLabel">Detail Room</h1>
                </div>
                <div class="modal-body py-3 d-flex flex-column align-items-center justify-content-center">
                    <div class="row m-0 p-0 px-5 g-2 w-100">
                        <div class="col-4 d-flex flex-row justify-content-between">
                            <p class="m-0">Nama Room</p>
                            <p class="m-0">:</p>
                        </div>
                        <div class="col-8">
                            <p class="m-0 fw-bold" id="namaSesiInput"></p>
                        </div>
                        <div class="col-4 d-flex flex-row justify-content-between">
                            <p class="m-0">Kode Room</p>
                            <p class="m-0">:</p>
                        </div>
                        <div class="col-8">
                            <p class="m-0 fw-bold font-monospace" id="roomCodeInput"></p>
                        </div>
                        <div class="col-4 d-flex flex-row justify-content-between">
                            <p class="m-0">Room Dibuat</p>
                            <p class="m-0">:</p>
                        </div>
                        <div class="col-8">
                            <p class="m-0 fw-bold" id="createdAtInput"></p>
                        </div>
                        <div class="col-4 d-flex flex-row justify-content-between">
                            <p class="m-0">Game Mulai</p>
                            <p class="m-0">:</p>
                        </div>
                        <div class="col-8">
                            <p class="m-0 fw-bold" id="startInput"></p>
                        </div>
                        <div class="col-4 d-flex flex-row justify-content-between">
                            <p class="m-0">Game Selesai</p>
                            <p class="m-0">:</p>
                        </div>
                        <div class="col-8">
                            <p class="m-0 fw-bold" id="finishInput"></p>
                        </div>
                        <hr class="my-2 border border-dark">
                        <div class="col-12 m-0">
                            <p class="m-0 text-center fw-bold fs-3">Players List</p>
                        </div>
                        <div class="col-12">
                            <div class="row m-0 p-0 g-1 row-cols-1 row-cols-sm-1 row-cols-md-2 row-cols-lg-3" id="playersListDetailArea">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer justify-content-center">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    <button type="button" class="btn btn-outline-danger" onclick="confirmLeaveRoom()">Keluar Room</button>
                    {{-- Hanya host (diatur JS dari youAreHost, karena host bisa berganti selama game). Server juga mengecek ini. --}}
                    <button type="button" class="btn btn-warning d-none" id="endGameButton">Akhiri Game</button>
                    <button type="button" class="btn btn-danger d-none" id="sessionDeleteButton">Hapus Room</button>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade" id="creditsModal" tabindex="-1" aria-labelledby="creditsModal" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header justify-content-center">
                    <h1 class="modal-title fs-3" id="creditsModal">Komponen yang Digunakan</h1>
                </div>
                <div class="modal-body py-3 d-flex flex-column align-items-center justify-content-center">
                    <p class="w-100">
                        Made by <a href="https://github.com/Joko-P" target="_blank">Joko_P</a>.<br>
                        Heavily inspired by <a href="https://www.youtube.com/@MagicTheNoah" target="_blank">Magic the Noah</a>'s <a href="https://www.youtube.com/watch?v=5jKrwKQWXQ0">video</a>. 
                    </p>
                    <ul class="row m-0 row-cols-2">
                        <li><a href="https://laravel.com/" target="_blank"><p class="m-0 mb-1 text-start">Laravel 13</p></a></li>
                        <li><a href="https://getbootstrap.com/docs/5.3/" target="_blank"><p class="m-0 mb-1 text-start">Bootstrap 5.3.8</p></a></li>
                        <li><a href="https://jquery.com/" target="_blank"><p class="m-0 mb-1 text-start">jQuery 4.0.0</p></a></li>
                        <li><a href="https://sweetalert2.github.io/" target="_blank"><p class="m-0 mb-1 text-start">SweetAlert2</p></a></li>
                        <li><a href="https://openmoji.org/" target="_blank"><p class="m-0 mb-1 text-start">OpenMoji</p></a></li>
                        <li><a href="https://wikipedia.org/" target="_blank"><p class="m-0 mb-1 text-start">Wikipedia</p></a></li>
                    </ul>
                </div>
                <div class="modal-footer justify-content-center">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade" id="gameRulesModal" tabindex="-1" aria-labelledby="gameRulesModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
            <div class="modal-content">
                <div class="modal-header justify-content-center">
                    <h1 class="modal-title fs-3" id="gameRulesModalLabel">Peraturan Game</h1>
                </div>
                <div class="modal-body py-3 d-flex flex-column align-items-start justify-content-start">
                    <ol class="m-0 w-100">
                        <li>Sistem <span style="font-style: italic;">Scoring</span> :</li>
                        <ul class="m-0 w-100" style="padding-left: 1.25rem;">
                            <li>
                                <b>Jika menebak huruf/angka</b>, akan ada skor dasar 25.<br>
                                Nilai akhir dihitung dengan 25 + (100 / jumlah huruf/angka ditebak)<br>
                                Contoh, jika menebak huruf 'A' dan ada 5 huruf 'A' yang muncul, maka skor yang didapat : 25 + (100 / 5) => <b>45</b>.<br>
                                Contoh lain jika menebak huruf 'W' dan ada 2 huruf yang muncul, maka skor yang didapat : 25 + (100 / 2) => <b>75</b>.<br>
                                Huruf yang sudah dibuka item Reveal tidak ikut dihitung, hanya yang masih tersembunyi.<br>
                                <b>Namun jika huruf/angka yang ditebak tidak ada di kalimat, maka -25 poin</b>.
                            </li>
                            <li>
                                <b>Jika menebak kalimat</b>, akan ada skor dasar 100 dan skor 20 per-huruf.<br>
                                Jika tebakan <span class="text-success fw-bold">benar</span>, maka skor yang didapat 100 + (sisa huruf * 20). Sisa huruf = huruf yang masih tersembunyi.<br>
                                Jika tebakan <span class="text-danger fw-bold">salah</span>, maka skor yang didapat (sisa huruf * <b>-</b>20).<br>
                            </li>
                            <li>
                                <b>Jika membuka hint</b>, 1 hint akan ditampilkan (urut dari hint pertama).<br>
                                Hint baru bisa dibuka <b>setelah giliran ke-{{ $mainService->hintUnlocksAfterTurn() }}</b> di setiap ronde, <b>maksimal 1 hint per giliran</b>.<br>
                                Pemain yang sedang giliran <b>dikurangi {{ $mainService->hintPenalty() }} poin</b>, tapi gilirannya tidak hilang.<br>
                                Beberapa pack memberi harga sendiri untuk hint tertentu (bisa lebih mahal, lebih murah, atau gratis). Harga hint berikutnya selalu tertulis di tombol hint.
                            </li>
                            <li>
                                <b>Jika batas waktu diatur</b> (di "Pengaturan Lainnya" saat lobby), setiap giliran punya waktu yang sama.<br>
                                Waktu tetap berjalan walaupun sedang membuka hint atau mengetik kalimat.<br>
                                Kalau waktunya habis, <b>pemain dikurangi {{ $mainService->turnTimeoutPenalty() }} poin</b> dan giliran pindah ke pemain berikutnya.<br>
                                Waktu berhenti selama jeda (4 detik setelah ronde selesai, 2,5 detik setelah waktu habis), jadi pemain berikutnya selalu mendapat waktu penuh.
                            </li>
                            <li>
                                <b>Hanya pemain yang sedang giliran</b> yang bisa menebak atau membuka hint, dari layarnya sendiri.<br>
                                Selama jeda (awal game, setelah ronde selesai, setelah waktu habis), semua pemain melihat pemberitahuan yang sama dan belum ada yang bisa beraksi.<br>
                                Tepi layar <b class="text-success">bercahaya hijau</b> saat giliranmu, dan <b class="text-warning-emphasis">kuning</b> saat giliranmu berikutnya (bersiap!).
                            </li>
                            <li>
                                Pemain yang keluar atau dikeluarkan host di tengah game <b>dilewati gilirannya</b>.<br>
                                Pemain yang <b>offline</b> (layarnya tidak terhubung lebih dari {{ \App\Services\RoomPlayers::offlineAfterSeconds() }} detik, misal tab ditutup atau HP terkunci)
                                juga dilewati gilirannya, <b>tanpa pengurangan poin</b>, sampai dia online lagi.<br>
                                Kalau host offline, host pindah ke pemain lain yang masih online.
                                Host bisa mengeluarkan pemain dan mengakhiri game lebih awal dari "Detail Room" (klik nama room di atas).
                            </li>
                            <li>
                                <b>Toko</b> (kalau diaktifkan host di "Pengaturan Lainnya"): buka tab <b>Toko</b> di sisi kanan layar game.<br>
                                Item dibeli dengan <b>poin</b>, kapan saja, kecuali kalau host mematikan "Belanja saat giliran sendiri" (maka hanya <b>saat bukan giliranmu</b>). Jumlah item yang boleh dipegang dibatasi host.<br>
                                Item di tab <b>Item</b> bisa dipakai kapan saja. Kalau dipakai saat giliranmu, efeknya langsung berlaku di giliran itu; selain itu di giliranmu berikutnya.
                                Efeknya hangus setelah giliran itu selesai (menebak atau waktu habis), tapi tetap menunggu kalau gilirannya dilewati.<br>
                                Hanya 1 item penambah poin (Safety Net / Double Point) yang bisa aktif sekaligus, dan setiap pemain hanya bisa terkena 1 Half Point sekaligus.
                                Item yang tidak bisa dipakai tidak berkurang.<br>
                                Item <b>giliran</b> (Reverse, Block, Shuffle) hanya bisa dipakai saat giliranmu, maksimal 1 per giliran. Reverse membalik arah giliran,
                                Shuffle mengacak ulang urutan pemain (keduanya minimal 3 pemain), dan Block melewati giliran pemain berikutnya.
                                Targeted Block melewati giliran berikutnya pemain yang kamu pilih, kapan saja. Setiap pemain hanya bisa terkena 1 blok sekaligus,
                                dan giliran yang diblok tetap dihitung sebagai giliran (tanpa pengurangan poin).<br>
                                <b>Reveal</b> (saat giliranmu, maksimal 1 per giliran) membuka beberapa huruf acak tanpa poin, dan giliranmu tetap jalan.
                                Tidak bisa dipakai kalau huruf yang tersisa terlalu sedikit.<br>
                                <b>Steal</b> (saat giliranmu) memutar roda untuk mencuri poin dari pemain yang kamu pilih (ada bagian 0 poin!),
                                tapi giliranmu langsung selesai. Poin pemain itu tidak bisa jadi minus.<br>
                                Isi tas pemain lain rahasia, hanya jumlahnya yang terlihat (angka merah di avatar). Setiap item yang dipakai diumumkan ke semua pemain.
                            </li>
                            <li>
                                <b>Jika "Acak Urutan Tiap Ronde" dicentang</b> (di "Pengaturan Lainnya" saat lobby), urutan giliran diacak ulang setiap ronde baru.<br>
                                Pemain yang jalan pertama di ronde sebelumnya <b>tidak akan jalan pertama lagi</b> di ronde berikutnya, dan arah giliran kembali normal.<br>
                                Tanpa pengaturan ini, urutan tetap sama sepanjang game, dan ronde baru dimulai oleh pemain setelah pemain yang menyelesaikan ronde sebelumnya.
                            </li>
                            <li>
                                <b>Jika skor sama</b>, peringkat diurutkan berdasarkan nama (A-Z).
                            </li>
                        </ul>
                    </ol>
                </div>
                <div class="modal-footer justify-content-center">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>
    @stack('modals')
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js" integrity="sha384-FKyoEForCGlyvwx9Hj09JcYn3nv7wiPVlz7YYwJrWVcXK/BmnVDxM+D2scQbITxI" crossorigin="anonymous"></script>
    <script src="{{ asset('js/jquery-4.0.0.min.js') }}"></script>
    <script src="{{ asset('js/sweetalert2.all.min.js') }}"></script>
    <script>
        // Pesan error / berhasil bisa berisi nama room atau nama pack buatan pemain, jadi dikirim sebagai data JSON
        // dan dimasukkan dengan .text(). Jangan ditulis langsung ke dalam string JS `...` (bisa menjalankan ${...}).
        @if ($errors->any())
            (function () {
                const list = $('<ul class="m-0">');
                @json($errors->all()).forEach((message) => {
                    list.append($('<li>').append($('<p class="m-0 mb-1 text-start">').text(message)));
                });
                Swal.fire({
                    icon: 'error',
                    title: 'Terjadi Kesalahan',
                    theme: 'bootstrap-5',
                    customClass: {
                        confirmButton: 'btn btn-primary',
                    },
                    html: $('<div class="d-flex w-100 justify-content-center m-0 p-0">').append(list)[0],
                });
            })();
        @endif

        @if (session('success'))
            Swal.fire({
                icon: 'success',
                title: 'Berhasil',
                theme: 'bootstrap-5',
                customClass: {
                    confirmButton: 'btn btn-primary',
                },
                html: $('<div class="d-flex w-100 justify-content-center m-0 p-0">').append($('<p class="m-0 my-2">').text(@json(session('success'))))[0],
            });
        @endif

        function displayCredits() {
            $('#creditsModal').modal('show');
        }
        
        function displayGameRules() {
            $('#gameRulesModal').modal('show');
        }

        // Keluar dari room saat ini (dipakai tombol "Keluar Room" di lobby dan di modal Detail Room)
        function confirmLeaveRoom() {
            @if (isset($currentRoom))
                Swal.fire({
                    title: 'Keluar dari room?',
                    text: @json(request()->routeIs('game.game-screen')
                        ? 'Game sedang berjalan. Kalau keluar sekarang, kamu tidak bisa kembali ke game ini.'
                        : 'Kamu bisa bergabung lagi dengan kode room yang sama, selama game-nya belum dimulai.'),
                    icon: 'warning',
                    theme: 'bootstrap-5',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, keluar',
                    cancelButtonText: 'Batal',
                    customClass: {
                        confirmButton: 'btn btn-danger',
                        cancelButton: 'btn btn-secondary',
                    },
                }).then((answer) => {
                    if (!answer.isConfirmed) {
                        return;
                    }
                    $.ajax({
                        type: "POST",
                        url: "{{ route('game.leave', ['roomCode' => $currentRoom['code']]) }}",
                        data: {
                            "_token": "{{ csrf_token() }}"
                        },
                        complete: function() {
                            // Berhasil atau tidak (misal room sudah dihapus), kembali ke main menu
                            window.location.href = "{{ route('main-menu') }}";
                        }
                    });
                });
            @endif
        }

        $(document).ready(function() {
            const sessionDetailsModal = $("#sessionDetailsModal");
            const sessionDetailButton = $("#sessionDetailsButton");
            const sessionDeleteButton = $("#sessionDeleteButton");

            // Di luar room (misal main menu) tidak ada detail yang bisa ditampilkan
            const showNoRoomInfo = function() {
                Swal.fire({
                    icon: 'info',
                    title: 'Belum ada room yang dipilih',
                    theme: 'bootstrap-5',
                    customClass: {
                        confirmButton: 'btn btn-primary',
                    },
                });
            };

            const endGameButton = $("#endGameButton");
            const roomPostData = { "_token": "{{ csrf_token() }}" };

            // Isi modal Detail Room dari server, lalu tampilkan. Dipanggil lagi setelah host mengeluarkan pemain.
            function loadRoomDetails() {
                $.ajax({
                    type: "GET",
                    url: "{{ isset($currentRoom) ? route('game.details', ['roomCode' => $currentRoom['code']]) : '' }}",
                    cache: false,
                    success: function(result) {
                        if (!result) {
                            return;
                        }
                        const playersArea = sessionDetailsModal.find("#playersListDetailArea");
                        playersArea.html('');
                        sessionDetailsModal.find("#namaSesiInput").text(result.roomName);
                        sessionDetailsModal.find("#roomCodeInput").text(result.code);
                        sessionDetailsModal.find("#createdAtInput").text(result.sessionCreatedAt);
                        sessionDetailsModal.find("#startInput").text(result.startTime);
                        sessionDetailsModal.find("#finishInput").text(result.endTime);

                        const gameRunning = !!result.startTime && !result.endTime;
                        // Host saat ini (bisa berganti selama game), bukan host saat halaman dibuka
                        endGameButton.toggleClass('d-none', !(result.youAreHost && gameRunning));
                        sessionDeleteButton.toggleClass('d-none', !result.youAreHost);

                        Object.keys(result.playersList).forEach(playerId => {
                            const playerData = result.playersList[playerId];
                            const status = playerData.leftAt
                                ? $("<span>").addClass("badge text-bg-secondary").text(playerData.kicked ? 'Dikeluarkan' : 'Keluar')
                                : $("<span>").addClass(`badge ${playerData.online ? 'text-bg-success' : 'text-bg-secondary'}`)
                                    .append($("<i>").addClass(`bi ${playerData.online ? 'bi-wifi' : 'bi-wifi-off'} pe-1`), playerData.online ? 'Online' : 'Offline');

                            const kickColumn = $("<div>").addClass("col-1 p-1 text-end");
                            if (result.youAreHost && !playerData.isYou && !playerData.leftAt && !result.endTime) {
                                kickColumn.append($("<button>")
                                    .attr({ type: 'button', title: 'Keluarkan pemain ini' })
                                    .addClass("btn btn-sm btn-outline-danger room-details-kick")
                                    .data('player-id', playerId)
                                    .data('player-name', playerData.name)
                                    .append($("<i>").addClass("bi bi-person-x"))
                                );
                            }

                            playersArea.append($("<div>")
                                .addClass("col")
                                .attr('id', playerId)
                                .append($("<div>")
                                    .addClass("row m-0 p-0 g-0 d-flex flex-row align-items-center")
                                    .toggleClass('opacity-50', !!playerData.leftAt)
                                    .append($("<div>")
                                        .addClass("col-3 p-2")
                                        .append($("<div>").addClass("image-profile-element-container")
                                            .append($("<img>").addClass("profile-pic-container").attr({ id: `profilePic_${playerId}`, src: playerData.profilePicPath }))
                                        )
                                    )
                                    .append($("<div>")
                                        .addClass("col-8 p-1 d-flex flex-column align-items-start justify-content-center")
                                        .append(
                                            $("<p>").addClass("m-0 fw-bold").css("font-size", "1.25rem").text(
                                                playerData.name + (playerData.isHost ? ' (Host)' : '') + (playerData.isYou ? ' (Kamu)' : '')
                                            ),
                                            $("<div>").append(status),
                                            $("<p>").addClass("m-0").css("font-size", "0.875rem").append("Urutan : ", $("<span>").addClass("fw-bold").text(playerData.order === null ? '-' : playerData.order + 1)),
                                            $("<p>").addClass("m-0").css("font-size", "0.875rem").append("Skor : ", $("<span>").addClass("fw-bold").text(playerData.score))
                                        )
                                    )
                                    .append(kickColumn)
                                )
                            );
                        });

                        sessionDetailsModal.modal('show');
                    },
                    error: function(err) {
                        console.log(err);
                        if (err.status == 404 || err.status == 403) {
                            showNoRoomInfo();
                        }
                    }
                });
            }

            function showRequestError(err) {
                Swal.fire({
                    icon: 'error',
                    title: 'Terjadi Kesalahan',
                    text: err.responseJSON?.error ?? `HTTP ${err.status}`,
                    theme: 'bootstrap-5',
                    customClass: {
                        confirmButton: 'btn btn-primary',
                    },
                });
            }

            sessionDetailButton.click(function() {
                @if (!isset($currentRoom))
                    showNoRoomInfo();
                    return;
                @endif
                loadRoomDetails();
            });

            // Host mengeluarkan pemain (di lobby maupun di tengah game). Server mengecek host-nya lagi.
            sessionDetailsModal.on('click', 'button.room-details-kick', function() {
                const playerId = $(this).data('player-id');
                const playerName = $(this).data('player-name');
                Swal.fire({
                    title: 'Keluarkan pemain?',
                    text: `${playerName} akan dikeluarkan dari room ini dan tidak bisa kembali ke game ini.`,
                    icon: 'warning',
                    theme: 'bootstrap-5',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, keluarkan',
                    cancelButtonText: 'Batal',
                    customClass: {
                        confirmButton: 'btn btn-danger',
                        cancelButton: 'btn btn-secondary',
                    },
                }).then((answer) => {
                    if (!answer.isConfirmed) {
                        return;
                    }
                    $.ajax({
                        type: "POST",
                        url: "{{ isset($currentRoom) ? route('game.kick-player', ['roomCode' => $currentRoom['code']]) : '' }}",
                        data: Object.assign({ player_id: playerId }, roomPostData),
                        success: loadRoomDetails,
                        error: showRequestError,
                    });
                });
            });

            // Host mengakhiri game sekarang: semua layar melihat pemberitahuan lalu pindah ke hasil akhir
            endGameButton.click(function() {
                Swal.fire({
                    title: 'Akhiri game sekarang?',
                    text: 'Semua pemain langsung menuju hasil akhir dengan skor saat ini. Ronde yang sedang berjalan tidak dihitung.',
                    icon: 'warning',
                    theme: 'bootstrap-5',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, akhiri',
                    cancelButtonText: 'Batal',
                    customClass: {
                        confirmButton: 'btn btn-warning',
                        cancelButton: 'btn btn-secondary',
                    },
                }).then((answer) => {
                    if (!answer.isConfirmed) {
                        return;
                    }
                    $.ajax({
                        type: "POST",
                        url: "{{ isset($currentRoom) ? route('game.end-game', ['roomCode' => $currentRoom['code']]) : '' }}",
                        data: roomPostData,
                        success: function() {
                            sessionDetailsModal.modal('hide'); // game screen menampilkan jedanya dari polling berikutnya
                        },
                        error: showRequestError,
                    });
                });
            });

            sessionDeleteButton.click(function() {
                const sessionName = sessionDetailsModal.find("#namaSesiInput").text();
                Swal.fire({
                    title: 'Apakah Anda yakin?',
                    text: `Anda akan menghapus room "${sessionName}"!`,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d33',
                    cancelButtonColor: '#3085d6',
                    confirmButtonText: 'Ya, hapus!',
                    cancelButtonText: 'Batal'
                }).then((result) => {
                    if (result.isConfirmed) {
                        $.ajax({
                            type: "POST",
                            url: "{{ isset($currentRoom) ? route('game.delete', ['roomCode' => $currentRoom['code']]) : '' }}",
                            data: {
                                "_token": "{{ csrf_token() }}"
                            },
                            success: function(result) {
                                if (result.success) {
                                    Swal.fire({
                                        icon: 'success',
                                        title: 'Berhasil',
                                        text: result.success,
                                        theme: 'bootstrap-5',
                                        customClass: {
                                            confirmButton: 'btn btn-primary',
                                        }
                                    }).then(() => {
                                        window.location.href = '{{ url('') }}';
                                    });
                                } else if (result.error) {
                                    Swal.fire({
                                        icon: 'error',
                                        title: 'Terjadi Kesalahan',
                                        text: result.error,
                                        theme: 'bootstrap-5',
                                        customClass: {
                                            confirmButton: 'btn btn-primary',
                                        }
                                    });

                                }
                            },
                            error: function(err) {
                                console.log(err);
                            }
                        });
                    }
                });
            });
        });
    </script>
    @stack('js')
</body>
</html>