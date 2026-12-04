@extends('layouts.main-layout')
@inject('mainService', 'App\Services\MainService')
@section('page-title')
    Lobby
@endsection
@push('css')
<style>
    #lobbyRoomCode {
        letter-spacing: 0.25em;
    }
    .invite-qr-box svg {
        display: block;
        width: 100%;
        height: auto;
    }
</style>
@endpush
@section('content')
    <div class="row m-0 mb-4 p-0 gy-3 gy-md-0 d-flex flex-row justify-content-center align-items-stretch" style="width: 90vw; max-width: 90vw;">
        <div class="col-12 col-md-5">
            {{-- Kode room dan link undangan untuk pemain lain --}}
            <div class="h-100 border border-dark rounded-2 bg-white p-3 d-flex flex-column justify-content-center">
                <p class="m-0 small text-muted text-center">Kode Room</p>
                <p class="m-0 text-center fw-bold font-monospace fs-1 lh-1" id="lobbyRoomCode">{{ $currentRoom['code'] }}</p>
                <p class="m-0 mt-2 small text-muted text-center">Pemain lain bisa memilih "Gabung Room" di main menu lalu memasukkan kode ini, atau membuka link berikut (bisa juga lewat QR code):</p>
                <div class="input-group input-group-sm mt-1">
                    <input type="text" class="form-control border-dark-subtle" id="inviteLinkInput" value="{{ $inviteUrl }}" readonly>
                    <button type="button" class="btn btn-outline-dark" id="copyInviteLinkButton"><i class="bi bi-clipboard pe-1"></i>Salin</button>
                    <button type="button" class="btn btn-outline-dark" id="showInviteQrButton" title="Tampilkan QR code link undangan"><i class="bi bi-qr-code pe-1"></i>QR Code</button>
                </div>
                <div class="text-center mt-2">
                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="confirmLeaveRoom()"><i class="bi bi-door-open pe-1"></i>Keluar Room</button>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-7">
            @if ($isHost)
                <form method="POST" action="{{ route('game.start-game', ['roomCode' => $currentRoom['code']]) }}">
                    @csrf
                    <div class="row m-0 p-0 gx-1 d-flex flex-row justify-content-center align-items-center w-100">
                        <div class="col-12 py-2">
                            <h6 class="fw-bold">Daftar Kata - Kata</h6>
                            <div class="p-2 border border-dark-subtle bg-white rounded-2 overflow-y-auto" id="wordsListArea" style="max-height: 8rem;">
                                @foreach ($words_list as $words)
                                <div class="form-check">
                                    <input class="form-check-input border-dark-subtle" name="wordsList[]" type="checkbox" value="{{ $words['id'] }}" id="wordsListId{{ $words['id'] }}" @checked(in_array($words['id'], (array) old('wordsList', []), true))>
                                    <label class="form-check-label" for="wordsListId{{ $words['id'] }}">
                                        {{ $words['name'] }}
                                    </label>
                                </div>
                                @endforeach
                            </div>
                        </div>
                        <div class="col-9">
                            <div class="input-group">
                                <span class="input-group-text border-dark-subtle">Jml Ronde</span>
                                <input type="number" step="1" min="1" max="16" class="form-control border-dark-subtle" id="jumlahRondeInput" name="jumlahRonde" value="{{ old('jumlahRonde') }}" required>
                            </div>
                        </div>
                        <div class="col-3">
                            <button type="submit" class="btn btn-dark btn-lg text-center fs-5 fw-bold w-100 py-1" id="startGameButton">Mulai<i class="bi bi-play-fill ps-2"></i></button>
                        </div>
                        <div class="col-12 pt-1">
                            <p class="m-0 small text-muted" id="startGameHint"></p>
                            <button class="btn btn-link btn-sm p-0 text-dark text-decoration-none small" type="button" data-bs-toggle="collapse" data-bs-target="#pengaturanLainnya" aria-expanded="false" aria-controls="pengaturanLainnya">
                                <i class="bi bi-gear-fill pe-1"></i>Pengaturan Lainnya <i class="bi bi-chevron-down small"></i>
                            </button>
                            <div class="collapse" id="pengaturanLainnya">
                                <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 m-0 p-0 gy-1 gx-3">
                                    <div class="col">
                                        <div class="input-group input-group-sm mt-1">
                                            <span class="input-group-text border-dark-subtle" title="Timer"><i class="bi bi-stopwatch small"></i></span>
                                            <input type="number" step="1" min="0" max="600" value="{{ old('batasWaktu', 0) }}" class="form-control border-dark-subtle" id="batasWaktuInput" name="batasWaktu" inputmode="numeric" title="0 = Tanpa Timer. Recommended Minimum : 30">
                                            <span class="input-group-text border-dark-subtle">Detik</span>
                                        </div>
                                    </div>
                                    <div class="col d-flex align-items-center">
                                        {{-- value="1", karena aturan validasi "boolean" tidak menerima nilai bawaan checkbox ("on") --}}
                                        <div class="form-check mt-1 mb-0 small">
                                            <input class="form-check-input border-dark-subtle" type="checkbox" name="acakUrutan" value="1" id="acakUrutanInput" @checked(old('acakUrutan'))>
                                            <label class="form-check-label" for="acakUrutanInput" title="Urutan giliran pemain diacak ulang setiap ronde baru">Acak Urutan Tiap Ronde</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            @else
                {{-- Hanya host yang memilih pack dan memulai game. Halaman ini pindah sendiri ke game screen saat game dimulai. --}}
                <div class="h-100 border border-dark-subtle rounded-2 bg-white p-3 d-flex flex-column justify-content-center align-items-center text-center">
                    <div class="spinner-border text-dark mb-3" role="status" aria-hidden="true"></div>
                    <p class="m-0 fw-bold fs-5">Menunggu host memulai game...</p>
                    <p class="m-0 small text-muted">Host: <span class="fw-bold" id="hostNameText">-</span></p>
                </div>
            @endif
        </div>
    </div>
    <div class="row m-0 my-2 p-0 d-flex flex-row justify-content-center align-items-center" style="width: 90vw; max-width: 90vw;">
        <div class="col-3 col-md-2"></div>
        <div class="col-6 col-md-8">
            <h2 class="m-0 text-center fw-bold text-nowrap">Daftar Pemain <span class="fs-5 fw-normal" id="playerCountText"></span></h2>
        </div>
        <div class="col-3 col-md-2"></div>
        <div class="col-12">
            <hr class="my-2 border-dark border">
        </div>
    </div>
    <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-4 m-0 p-0 d-flex flex-row justify-content-start align-items-start overflow-y-auto" id="player-list-area" style="width: 90vw; max-width: 90vw; height: 16rem; max-height: 16rem;">
    </div>
@endsection
@push('js')
{{-- Pembuat QR code (qrcode-generator, MIT), dipakai untuk QR link undangan --}}
<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js"></script>
<script>
    $(document).ready(function() {
        const isHost = @json($isHost);
        const pollIntervalMs = @json($pollIntervalMs);
        const lobbyStateUrl = "{{ route('game.lobby-state', ['roomCode' => $currentRoom['code']]) }}";
        const gameScreenUrl = "{{ route('game.game-screen', ['roomCode' => $currentRoom['code']]) }}";
        const playerListArea = $("div#player-list-area");
        const playerCountText = $("#playerCountText");
        const startGameButton = $("#startGameButton");
        const startGameHint = $("#startGameHint");

        // ===== Salin link undangan =====
        $("#copyInviteLinkButton").on('click', function() {
            const button = $(this);
            const input = document.getElementById('inviteLinkInput');
            const done = function() {
                button.html('<i class="bi bi-check-lg pe-1"></i>Tersalin');
                setTimeout(() => button.html('<i class="bi bi-clipboard pe-1"></i>Salin'), 1500);
            };
            // navigator.clipboard hanya ada di https / localhost. Di alamat IP LAN (http) pakai cara lama.
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(input.value).then(done);
            } else {
                input.select();
                document.execCommand('copy');
                done();
            }
        });

        // ===== QR code link undangan =====
        // Pemain yang scan langsung masuk ke form "Gabung Room" dengan kode sudah terisi, tinggal isi nama dan avatar.
        $("#showInviteQrButton").on('click', function() {
            const link = document.getElementById('inviteLinkInput').value;
            const content = $("<div>");

            if (typeof qrcode === 'undefined') {
                content.append($("<p>").addClass("m-0").text("QR code tidak bisa dibuat (library-nya gagal dimuat, mungkin tidak ada internet). Bagikan kode room atau link-nya saja."));
            } else {
                const qr = qrcode(0, 'M');
                qr.addData(link);
                qr.make();
                // SVG buatan library sendiri (hanya kotak hitam-putih), bukan teks dari pemain
                content.append($("<div>").addClass("invite-qr-box mx-auto").css({ 'max-width': '18rem' })
                    .html(qr.createSvgTag({ cellSize: 4, margin: 4, scalable: true })));
            }

            content.append($("<p>").addClass("m-0 mt-2 fw-bold font-monospace fs-3").css('letter-spacing', '0.25em').text(@json($currentRoom['code'])));
            content.append($("<p>").addClass("m-0 small text-muted text-break").text(link));

            // Alamat localhost hanya bisa dibuka dari PC ini sendiri, jadi HP yang scan tidak akan bisa masuk
            const host = new URL(link, window.location.href).hostname;
            if (['localhost', '127.0.0.1', '[::1]', '::1'].includes(host)) {
                content.append($("<div>").addClass("alert alert-warning small text-start mt-2 mb-0 py-2").append(
                    "Link ini memakai alamat localhost, jadi HP tidak bisa membukanya. Jalankan server dengan ",
                    $("<code>").addClass("text-nowrap").text("--host=0.0.0.0"),
                    " lalu buka game lewat alamat IP LAN PC ini."
                ));
            }

            Swal.fire({
                title: 'Scan untuk Gabung',
                html: content[0],
                theme: 'bootstrap-5',
                confirmButtonText: 'Tutup',
                customClass: {
                    confirmButton: 'btn btn-dark',
                },
            });
        });

        // ===== Daftar pemain (polling) =====
        let version = null;
        let pollTimer = null;
        let pollRunning = false;
        let stopped = false;

        function renderPlayers(players) {
            playerListArea.empty();
            playerCountText.text(`(${players.length})`);

            players.forEach(player => {
                const badges = $("<div>").addClass("d-flex flex-wrap gap-1 mt-1");
                if (player.isHost) {
                    badges.append($("<span>").addClass("badge text-bg-warning").append($("<i>").addClass("bi bi-star-fill pe-1"), "Host"));
                    $("#hostNameText").text(player.name);
                }
                if (player.isYou) {
                    badges.append($("<span>").addClass("badge text-bg-success").text("Kamu"));
                }
                // Diperbarui applyOnline() di setiap polling
                badges.append($("<span>").addClass("badge text-bg-secondary player-offline-badge").toggleClass("d-none", !!player.online)
                    .append($("<i>").addClass("bi bi-wifi-off pe-1"), "Offline"));

                const kickColumn = $("<div>").addClass("col-2 p-0 text-end");
                if (isHost && !player.isYou) {
                    kickColumn.append($("<button>")
                        .attr({ type: 'button', title: 'Keluarkan pemain ini' })
                        .addClass("btn btn-lg btn-danger p-2 h-100 fw-bold kick-player")
                        .css({ 'aspect-ratio': '1/1', 'line-height': 0 })
                        .data('player-id', player.id)
                        .data('player-name', player.name)
                        .text("×")
                    );
                }

                playerListArea.append($("<div>")
                    .addClass("col p-1")
                    .attr('data-player-id', player.id)
                    .append($("<div>")
                        .addClass("row m-0 p-2 d-flex flex-row justify-content-start align-items-center border border-dark rounded-2")
                        .addClass(player.isYou ? "bg-success-subtle" : "bg-secondary-subtle")
                        .append($("<div>")
                            .addClass("col-3 p-2")
                            .append($("<div>").addClass("image-profile-element-container")
                                .append($("<img>").addClass("profile-pic-container").attr({ src: player.profilePicPath, alt: player.profilePicID }))
                            )
                        )
                        .append($("<div>")
                            .addClass("col-7 p-2")
                            .append($("<p>").addClass("fw-bold text-start m-0 text-truncate").text(player.name), badges)
                        )
                        .append(kickColumn)
                    )
                );
            });

            if (isHost) {
                const enough = players.length >= 2;
                startGameButton.prop('disabled', !enough);
                startGameHint.text(enough ? '' : 'Minimal 2 pemain untuk memulai. Bagikan kode room ke pemain lain.');
            }
        }

        // Status online tidak mengubah version room, jadi diperbarui dari setiap balasan polling
        function applyOnline(online) {
            playerListArea.find("[data-player-id]").each(function() {
                $(this).find(".player-offline-badge").toggleClass("d-none", online.includes($(this).attr("data-player-id")));
            });
        }

        function pollLobby() {
            if (pollRunning || stopped) {
                return;
            }
            pollRunning = true;

            $.ajax({
                type: "GET",
                url: lobbyStateUrl,
                data: version === null ? {} : { since: version },
                cache: false,
                success: function(result) {
                    if (result && result.online) {
                        applyOnline(result.online);
                    }
                    if (!result || result.unchanged) {
                        return;
                    }
                    version = result.version;

                    if (result.started) {
                        // Host sudah menekan Mulai
                        stopped = true;
                        window.location.href = gameScreenUrl;
                        return;
                    }
                    if (result.youAreHost !== isHost) {
                        // Host berganti (host lama keluar): muat ulang supaya pengaturan host tampil / hilang
                        stopped = true;
                        window.location.reload();
                        return;
                    }

                    renderPlayers(result.players);
                },
                error: function(err) {
                    if (err.status === 403 || err.status === 404) {
                        // Dikeluarkan host, atau room dihapus: muat ulang, nanti diarahkan ke main menu dengan pesannya
                        stopped = true;
                        window.location.reload();
                    } else {
                        console.log(err);
                    }
                },
                complete: function() {
                    pollRunning = false;
                    scheduleNextPoll();
                }
            });
        }

        // Saat tab tidak terlihat, polling diperlambat; begitu terlihat lagi langsung dicek
        function scheduleNextPoll() {
            clearTimeout(pollTimer);
            if (!stopped) {
                pollTimer = setTimeout(pollLobby, document.hidden ? pollIntervalMs * 5 : pollIntervalMs);
            }
        }

        document.addEventListener('visibilitychange', function() {
            if (!document.hidden) {
                clearTimeout(pollTimer);
                pollLobby();
            }
        });

        // ===== Host: keluarkan pemain =====
        playerListArea.on('click', 'button.kick-player', function() {
            const playerId = $(this).data('player-id');
            const playerName = $(this).data('player-name');

            Swal.fire({
                title: 'Keluarkan pemain?',
                text: `${playerName} akan dikeluarkan dari room ini.`,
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
                    url: "{{ route('game.kick-player', ['roomCode' => $currentRoom['code']]) }}",
                    data: {
                        "_token": "{{ csrf_token() }}",
                        player_id: playerId,
                    },
                    error: function(err) {
                        console.log(err);
                        Swal.fire({
                            icon: 'error',
                            title: 'Terjadi Kesalahan',
                            text: err.responseJSON?.error ?? `HTTP ${err.status}`,
                            theme: 'bootstrap-5',
                            customClass: {
                                confirmButton: 'btn btn-primary',
                            },
                        });
                    },
                    complete: function() {
                        clearTimeout(pollTimer);
                        pollLobby();
                    }
                });
            });
        });

        pollLobby();
    });
</script>
@endpush
