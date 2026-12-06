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

    /* Ikon pack: gambar, atau huruf pertama nama pack seperti foto profil default akun Google */
    .pack-icon {
        width: 2.75rem;
        height: 2.75rem;
        flex-shrink: 0;
        border-radius: 50%;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        font-size: 1.3rem;
        line-height: 1;
        user-select: none;
    }
    .pack-icon img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    .pack-icon-lg {
        width: 4.5rem;
        height: 4.5rem;
        font-size: 2.1rem;
    }
    .min-w-0 {
        min-width: 0;
    }
    /* Deskripsi pack: teks biasa, baris barunya dipertahankan */
    .pack-desc {
        white-space: pre-line;
    }
    .pack-desc-clamp {
        white-space: pre-line;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }
    .pack-card {
        cursor: pointer;
        transition: box-shadow 0.15s ease, background-color 0.15s ease, border-color 0.15s ease;
    }
    .pack-card:hover,
    .pack-card:focus-visible {
        box-shadow: 0 0.25rem 0.75rem rgba(0, 0, 0, 0.12);
        outline: none;
    }
    .pack-card.selected {
        border-color: var(--bs-success) !important;
        background-color: var(--bs-success-bg-subtle);
    }
    .pack-card .pack-check {
        visibility: hidden;
    }
    .pack-card.selected .pack-check {
        visibility: visible;
    }
</style>
@endpush
@if ($isHost)
@push('modals')
    {{-- Semua pack (hanya untuk host). Pencarian dilakukan di browser, karena datanya sudah dikirim semua (tanpa kalimatnya). --}}
    <div class="modal fade" id="packBrowserModal" tabindex="-1" aria-labelledby="packBrowserModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-fullscreen">
            <div class="modal-content bg-light">
                <div class="modal-header flex-wrap gap-2 bg-white">
                    <h1 class="modal-title fs-4 fw-bold me-auto" id="packBrowserModalLabel"><i class="bi bi-collection-fill pe-2"></i>Pilih Pack Kata</h1>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    <div class="w-100 d-flex flex-wrap align-items-center gap-2">
                        <div class="input-group flex-grow-1" style="max-width: 32rem;">
                            <span class="input-group-text border-dark-subtle bg-white"><i class="bi bi-search"></i></span>
                            <input type="search" class="form-control border-dark-subtle" id="packSearchInput" placeholder="Cari nama, deskripsi, pembuat, atau tag..." autocomplete="off">
                        </div>
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" role="switch" id="packVerifiedOnlyInput">
                            <label class="form-check-label small" for="packVerifiedOnlyInput">Terverifikasi saja</label>
                        </div>
                        <span class="small text-muted ms-auto" id="packResultCount"></span>
                    </div>
                </div>
                <div class="modal-body">
                    <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 row-cols-xxl-4 g-3" id="packBrowserGrid"></div>
                    <p class="text-center text-muted my-5 d-none" id="packBrowserEmpty"></p>
                </div>
                <div class="modal-footer bg-white">
                    <span class="me-auto small" id="packBrowserSelectionInfo"></span>
                    <button type="button" class="btn btn-outline-secondary" id="packClearSelectionButton">Kosongkan</button>
                    <button type="button" class="btn btn-dark fw-bold" data-bs-dismiss="modal">Selesai</button>
                </div>
            </div>
        </div>
    </div>
@endpush
@endif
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
            @php
                // Setelah validasi start gagal, isi form yang tadi dikirim; selain itu pengaturan yang tersimpan di room
                $hasOld = session()->hasOldInput();
                $initialPacks = $hasOld ? array_values((array) old('wordsList', [])) : $lobbySettings['packs'];
                $initialRounds = $hasOld ? old('jumlahRonde') : $lobbySettings['rounds'];
                $initialTimer = $hasOld ? old('batasWaktu', 0) : $lobbySettings['turnTimeLimit'];
                $initialShuffle = $hasOld ? (bool) old('acakUrutan') : $lobbySettings['shuffleEachRound'];
                $initialShop = $hasOld ? (bool) old('tokoItem', true) : $lobbySettings['shopEnabled'];
                $initialMaxItems = (int) ($hasOld ? old('maksItem', $lobbySettings['maxItems']) : $lobbySettings['maxItems']);
            @endphp
            <div class="h-100 border border-dark rounded-2 bg-white p-3 d-flex flex-column">
                {{-- Pack yang dipilih host, terlihat oleh semua pemain (diperbarui lewat polling) --}}
                <div class="d-flex flex-row justify-content-between align-items-center gap-2 mb-2">
                    <h6 class="m-0 fw-bold">Pack Kata <span class="fw-normal text-muted small" id="selectedPacksInfo"></span></h6>
                    @if ($isHost)
                        <button type="button" class="btn btn-sm btn-dark text-nowrap" data-bs-toggle="modal" data-bs-target="#packBrowserModal"><i class="bi bi-collection-fill pe-1"></i>Pilih Pack</button>
                    @endif
                </div>
                <div class="overflow-y-auto pe-1" id="selectedPacksArea" style="max-height: 11rem;"></div>

                @if ($isHost)
                    <form method="POST" action="{{ route('game.start-game', ['roomCode' => $currentRoom['code']]) }}" id="startGameForm" class="mt-2">
                        @csrf
                        {{-- Diisi dari pack yang dipilih tepat sebelum form dikirim --}}
                        <div id="selectedPackInputs" class="d-none"></div>
                        <div class="row m-0 p-0 gx-1 d-flex flex-row justify-content-center align-items-center w-100">
                            <div class="col-9">
                                <div class="input-group">
                                    <span class="input-group-text border-dark-subtle">Jml Ronde</span>
                                    <input type="number" step="1" min="1" max="16" class="form-control border-dark-subtle" id="jumlahRondeInput" name="jumlahRonde" value="{{ $initialRounds }}" required>
                                </div>
                            </div>
                            <div class="col-3">
                                <button type="submit" class="btn btn-dark btn-lg text-center fs-5 fw-bold w-100 py-1" id="startGameButton">Mulai<i class="bi bi-play-fill ps-2"></i></button>
                            </div>
                            <div class="col-12 pt-1">
                                <p class="m-0 small text-muted" id="roundsHint"></p>
                                <p class="m-0 small text-muted" id="startGameHint"></p>
                                <button class="btn btn-link btn-sm p-0 text-dark text-decoration-none small" type="button" data-bs-toggle="collapse" data-bs-target="#pengaturanLainnya" aria-expanded="false" aria-controls="pengaturanLainnya">
                                    <i class="bi bi-gear-fill pe-1"></i>Pengaturan Lainnya <i class="bi bi-chevron-down small"></i>
                                </button>
                                <div class="collapse" id="pengaturanLainnya">
                                    <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 m-0 p-0 gy-1 gx-3">
                                        <div class="col">
                                            <div class="input-group input-group-sm mt-1">
                                                <span class="input-group-text border-dark-subtle" title="Timer"><i class="bi bi-stopwatch small"></i></span>
                                                <input type="number" step="1" min="0" max="600" value="{{ $initialTimer }}" class="form-control border-dark-subtle" id="batasWaktuInput" name="batasWaktu" inputmode="numeric" title="0 = Tanpa Timer. Recommended Minimum : 30">
                                                <span class="input-group-text border-dark-subtle">Detik</span>
                                            </div>
                                        </div>
                                        <div class="col d-flex align-items-center">
                                            {{-- value="1", karena aturan validasi "boolean" tidak menerima nilai bawaan checkbox ("on") --}}
                                            <div class="form-check mt-1 mb-0 small">
                                                <input class="form-check-input border-dark-subtle" type="checkbox" name="acakUrutan" value="1" id="acakUrutanInput" @checked($initialShuffle)>
                                                <label class="form-check-label" for="acakUrutanInput" title="Urutan giliran pemain diacak ulang setiap ronde baru">Acak Urutan Tiap Ronde</label>
                                            </div>
                                        </div>
                                        <div class="col d-flex align-items-center gap-2">
                                            {{-- Hidden "0" dulu, supaya checkbox yang tidak dicentang tetap terkirim (bawaannya aktif) --}}
                                            <input type="hidden" name="tokoItem" value="0">
                                            <div class="form-check mt-1 mb-0 small text-nowrap">
                                                <input class="form-check-input border-dark-subtle" type="checkbox" name="tokoItem" value="1" id="tokoItemInput" @checked($initialShop)>
                                                <label class="form-check-label" for="tokoItemInput" title="Pemain bisa membeli item dengan poin saat bukan gilirannya">Toko Item</label>
                                            </div>
                                            <div class="input-group input-group-sm mt-1" style="max-width: 9rem;" title="Jumlah item yang boleh dipegang sekaligus">
                                                <span class="input-group-text border-dark-subtle">Maks</span>
                                                <select class="form-select border-dark-subtle" name="maksItem" id="maksItemInput">
                                                    @foreach ($maxItemsOptions as $option)
                                                        <option value="{{ $option }}" @selected($initialMaxItems === $option)>{{ $option }} item</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>
                @else
                    {{-- Hanya host yang memilih pack dan memulai game. Halaman ini pindah sendiri ke game screen saat game dimulai. --}}
                    <div class="d-flex flex-wrap gap-1 mt-2 small" id="lobbySettingsSummary"></div>
                    <div class="d-flex flex-row align-items-center justify-content-center gap-2 mt-3">
                        <div class="spinner-border spinner-border-sm text-dark" role="status" aria-hidden="true"></div>
                        <p class="m-0 fw-bold">Menunggu host memulai game...</p>
                    </div>
                    <p class="m-0 small text-muted text-center">Host: <span class="fw-bold" id="hostNameText">-</span></p>
                @endif
            </div>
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
        const maxPlayers = @json($maxPlayers);
        const startGameButton = $("#startGameButton");
        const startGameHint = $("#startGameHint");

        // ===== Pack kata =====
        // allPacks hanya berisi data tampilan pack (tanpa kalimatnya), dan hanya dikirim ke host
        const allPacks = @json($allPacks);
        const packsById = Object.fromEntries(allPacks.map(pack => [pack.id, pack]));
        const lobbySettingsUrl = "{{ route('game.lobby-settings', ['roomCode' => $currentRoom['code']]) }}";
        const selectedPacksArea = $("#selectedPacksArea");
        const selectedPacksInfo = $("#selectedPacksInfo");
        const roundsInput = $("#jumlahRondeInput");
        const timerInput = $("#batasWaktuInput");
        const shuffleInput = $("#acakUrutanInput");
        const shopInput = $("#tokoItemInput");
        const maxItemsInput = $("#maksItemInput");

        // Pilihan host (urut sesuai saat dipilih). Pack yang file-nya sudah tidak ada dibuang.
        let selectedPacks = isHost ? @json($initialPacks).filter(id => packsById[id]) : [];
        // Jumlah kalimat berbeda dari server (kalimat yang sama di dua pack dihitung sekali), untuk pilihan yang terakhir disimpan
        let serverAvailable = { key: null, count: 0 };

        // Huruf kecil, tanpa aksen, supaya pencarian "kafe" juga menemukan "Kafé"
        function normalizeText(text) {
            return String(text || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
        }

        function packIcon(pack, large) {
            const icon = $("<div>").addClass("pack-icon").toggleClass("pack-icon-lg", !!large).attr('aria-hidden', 'true');
            if (pack.icon.url) {
                icon.append($("<img>").attr({ src: pack.icon.url, alt: '', loading: 'lazy' }));
            } else {
                icon.css({ color: pack.icon.color, backgroundColor: pack.icon.background }).text(pack.icon.letter);
            }
            return icon;
        }

        function packMeta(pack) {
            return `${pack.wordCount} kata` + (pack.author ? ` · oleh ${pack.author}` : '');
        }

        function verifiedLabel(pack) {
            if (pack.verified) {
                return $("<div>").addClass("small fw-semibold text-success")
                    .append($("<i>").addClass("bi bi-patch-check-fill pe-1"), "Terverifikasi");
            }
            return $("<div>").addClass("small fw-semibold text-warning-emphasis")
                .append($("<i>").addClass("bi bi-exclamation-triangle-fill text-warning pe-1"), "Belum Diverifikasi");
        }

        // Daftar pack yang dipilih, tampil untuk semua pemain
        function renderSelectedPacks(packs, availableWords) {
            selectedPacksArea.empty();
            selectedPacksInfo.text(packs.length ? `(${packs.length} pack · ${availableWords} kata)` : '');

            if (!packs.length) {
                selectedPacksArea.append($("<div>").addClass("text-center text-muted small border rounded-2 py-3 px-2").css("border-style", "dashed")
                    .text(isHost ? 'Belum ada pack yang dipilih. Klik "Pilih Pack" untuk memilih.' : 'Host belum memilih pack.'));
                return;
            }

            packs.forEach(pack => {
                const info = $("<div>").addClass("flex-grow-1 min-w-0")
                    .append($("<div>").addClass("fw-bold text-truncate").text(pack.name))
                    .append($("<div>").addClass("small text-muted text-truncate").text(packMeta(pack)));
                if (pack.description) {
                    info.append($("<div>").addClass("small pack-desc-clamp").attr('title', pack.description).text(pack.description));
                }

                const item = $("<div>").addClass("d-flex flex-row align-items-center gap-2 p-2 mb-1 border border-dark-subtle rounded-2 bg-light")
                    .append(packIcon(pack), info);
                if (isHost) {
                    item.append($("<button>").attr({ type: 'button', title: 'Hapus dari pilihan' })
                        .addClass("btn btn-sm btn-outline-danger remove-selected-pack")
                        .data('pack-id', pack.id)
                        .append($("<i>").addClass("bi bi-x-lg")));
                }
                selectedPacksArea.append(item);
            });
        }

        // ===== Host: pilihan pack dan pengaturan =====
        function selectionKey(ids) {
            return [...ids].sort().join('|');
        }

        // Perkiraan jumlah kalimat sampai server membalas (kalimat yang sama di dua pack masih terhitung dua kali)
        function availableWordsForSelection() {
            if (serverAvailable.key === selectionKey(selectedPacks)) {
                return serverAvailable.count;
            }
            return selectedPacks.reduce((sum, id) => sum + (packsById[id]?.wordCount || 0), 0);
        }

        function updateRoundsHint() {
            const available = availableWordsForSelection();
            const rounds = parseInt(roundsInput.val(), 10);
            const hint = $("#roundsHint").removeClass("text-warning-emphasis").addClass("text-muted");
            if (!selectedPacks.length) {
                hint.text('');
            } else if (rounds > 16) {
                hint.removeClass("text-muted").addClass("text-warning-emphasis").text('Maksimal 16 ronde.');
            } else if (rounds > available) {
                hint.removeClass("text-muted").addClass("text-warning-emphasis")
                    .text(`Pack yang dipilih hanya berisi ${available} kata, jadi game ini ${available} ronde.`);
            } else {
                hint.text(`Maksimal ${Math.min(16, available)} ronde dari pack yang dipilih.`);
            }
        }

        function renderHostSelection() {
            renderSelectedPacks(selectedPacks.map(id => packsById[id]).filter(Boolean), availableWordsForSelection());
            updateRoundsHint();

            $("#packBrowserGrid .pack-card").each(function() {
                const selected = selectedPacks.includes($(this).attr('data-pack-id'));
                $(this).toggleClass("selected", selected).attr('aria-pressed', selected ? 'true' : 'false');
            });
            const total = availableWordsForSelection();
            $("#packBrowserSelectionInfo").text(selectedPacks.length ? `${selectedPacks.length} pack dipilih · ${total} kata` : 'Belum ada pack yang dipilih');
            $("#packClearSelectionButton").prop('disabled', !selectedPacks.length);
        }

        function settingsPayload() {
            const rounds = parseInt(roundsInput.val(), 10);
            const timer = parseInt(timerInput.val(), 10);
            return {
                packs: selectedPacks,
                rounds: rounds >= 1 && rounds <= 16 ? rounds : '',
                turnTimeLimit: timer >= 0 && timer <= 600 ? timer : 0,
                shuffleEachRound: shuffleInput.is(':checked') ? 1 : 0,
                shopEnabled: shopInput.is(':checked') ? 1 : 0,
                maxItems: parseInt(maxItemsInput.val(), 10) || '',
            };
        }

        // Disimpan ke room supaya pemain lain melihatnya. Start tetap memakai isi form ini sendiri.
        let saveTimer = null;
        let savedPayload = isHost ? JSON.stringify(settingsPayload()) : null;
        function scheduleSave(delayMs) {
            clearTimeout(saveTimer);
            saveTimer = setTimeout(saveSettings, delayMs);
        }

        function saveSettings() {
            const payload = settingsPayload();
            const key = JSON.stringify(payload);
            if (key === savedPayload) {
                return;
            }
            $.ajax({
                type: "POST",
                url: lobbySettingsUrl,
                data: Object.assign({ "_token": "{{ csrf_token() }}" }, payload),
                success: function(result) {
                    savedPayload = key;
                    if (result && result.settings) {
                        applySettings(result.settings);
                    }
                },
                error: function(err) {
                    console.log(err);
                }
            });
        }

        function togglePack(id) {
            if (!packsById[id]) {
                return;
            }
            selectedPacks = selectedPacks.includes(id) ? selectedPacks.filter(packId => packId !== id) : [...selectedPacks, id];
            renderHostSelection();
            scheduleSave(800);
        }

        // Kartu di modal "Pilih Pack" dibuat sekali; pencarian hanya menyembunyikan / menampilkan
        function buildPackBrowser() {
            const grid = $("#packBrowserGrid").empty();
            allPacks.forEach(pack => {
                const info = $("<div>").addClass("flex-grow-1 min-w-0")
                    .append($("<div>").addClass("d-flex flex-row align-items-start gap-2")
                        .append($("<h6>").addClass("fw-bold m-0 flex-grow-1 text-break").text(pack.name))
                        .append($("<i>").addClass("bi bi-check-circle-fill text-success fs-4 lh-1 pack-check")))
                    .append(verifiedLabel(pack))
                    .append($("<div>").addClass("small text-muted").text(packMeta(pack)));
                if (pack.description) {
                    info.append($("<p>").addClass("small m-0 mt-1 pack-desc").text(pack.description));
                }
                if (pack.tags.length) {
                    const tags = $("<div>").addClass("d-flex flex-wrap gap-1 mt-2");
                    pack.tags.forEach(tag => tags.append($("<span>").addClass("badge rounded-pill text-bg-light border fw-normal").text(tag)));
                    info.append(tags);
                }

                grid.append($("<div>").addClass("col pack-browser-item")
                    .attr('data-search', normalizeText([pack.name, pack.description, pack.author, pack.tags.join(' ')].join(' ')))
                    .attr('data-verified', pack.verified ? '1' : '0')
                    .append($("<div>").addClass("card h-100 border-2 pack-card")
                        .attr({ tabindex: 0, role: 'button', 'data-pack-id': pack.id })
                        .append($("<div>").addClass("card-body d-flex flex-row gap-3").append(packIcon(pack, true), info))));
            });
        }

        function filterPackBrowser() {
            const rawQuery = $("#packSearchInput").val().trim();
            const terms = normalizeText(rawQuery).split(/\s+/).filter(Boolean);
            const verifiedOnly = $("#packVerifiedOnlyInput").is(':checked');
            let shown = 0;

            $("#packBrowserGrid .pack-browser-item").each(function() {
                const haystack = $(this).attr('data-search');
                const match = terms.every(term => haystack.includes(term)) && (!verifiedOnly || $(this).attr('data-verified') === '1');
                $(this).toggleClass("d-none", !match);
                shown += match ? 1 : 0;
            });

            $("#packResultCount").text(`${shown} dari ${allPacks.length} pack`);
            const empty = $("#packBrowserEmpty").toggleClass("d-none", shown > 0);
            if (!allPacks.length) {
                empty.text('Belum ada pack kata. Tambahkan file JSON di storage/app/words-list.');
            } else if (rawQuery !== '') {
                empty.text(`Tidak ada pack yang cocok dengan "${rawQuery}".`);
            } else {
                empty.text('Tidak ada pack yang cocok.');
            }
        }

        if (isHost) {
            buildPackBrowser();
            filterPackBrowser();
            renderHostSelection();

            $("#packBrowserGrid").on('click', '.pack-card', function() {
                togglePack($(this).attr('data-pack-id'));
            }).on('keydown', '.pack-card', function(e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    togglePack($(this).attr('data-pack-id'));
                }
            });
            $("#packSearchInput").on('input', filterPackBrowser);
            $("#packVerifiedOnlyInput").on('change', filterPackBrowser);
            $("#packClearSelectionButton").on('click', function() {
                selectedPacks = [];
                renderHostSelection();
                scheduleSave(800);
            });
            $("#packBrowserModal").on('shown.bs.modal', function() {
                // Di HP keyboard tidak langsung muncul, supaya daftar pack-nya terlihat dulu
                if (window.matchMedia('(min-width: 768px)').matches) {
                    $("#packSearchInput").trigger('focus');
                }
            }).on('hidden.bs.modal', function() {
                scheduleSave(0);
            });

            selectedPacksArea.on('click', '.remove-selected-pack', function() {
                togglePack($(this).data('pack-id'));
            });

            roundsInput.on('input', function() {
                updateRoundsHint();
                scheduleSave(700);
            });
            timerInput.on('input', () => scheduleSave(700));
            roundsInput.add(timerInput).add(shuffleInput).add(shopInput).add(maxItemsInput).on('change', () => scheduleSave(0));
            // Maks item hanya berarti kalau toko aktif
            const syncMaxItems = () => maxItemsInput.prop('disabled', !shopInput.is(':checked'));
            shopInput.on('change', syncMaxItems);
            syncMaxItems();

            $("#startGameForm").on('submit', function(e) {
                if (!selectedPacks.length) {
                    e.preventDefault();
                    Swal.fire({
                        icon: 'warning',
                        title: 'Belum ada pack',
                        text: 'Pilih minimal 1 pack kata dulu lewat tombol "Pilih Pack".',
                        theme: 'bootstrap-5',
                        customClass: {
                            confirmButton: 'btn btn-dark',
                        },
                    });
                    return;
                }
                const inputs = $("#selectedPackInputs").empty();
                selectedPacks.forEach(id => inputs.append($("<input>").attr({ type: 'hidden', name: 'wordsList[]', value: id })));
            });
        }

        // Ringkasan pengaturan untuk pemain selain host
        function renderSettingsSummary(settings) {
            const area = $("#lobbySettingsSummary").empty();
            const badge = (icon, text) => $("<span>").addClass("badge text-bg-light border fw-normal")
                .append($("<i>").addClass(`bi ${icon} pe-1`), text);
            area.append(badge('bi-flag-fill', settings.rounds ? `${Math.min(settings.rounds, settings.availableWords || settings.rounds)} ronde` : 'Jumlah ronde belum diatur'));
            area.append(badge('bi-stopwatch', settings.turnTimeLimit > 0 ? `${settings.turnTimeLimit} detik per giliran` : 'Tanpa timer'));
            if (settings.shuffleEachRound) {
                area.append(badge('bi-shuffle', 'Urutan diacak tiap ronde'));
            }
            area.append(badge('bi-shop', settings.shopEnabled ? `Toko item (maks ${settings.maxItems} item)` : 'Tanpa toko item'));
        }

        // Dari polling (semua pemain) dan dari balasan simpan pengaturan (host)
        function applySettings(settings) {
            if (!settings) {
                return;
            }
            if (isHost) {
                // Host menampilkan pilihannya sendiri; dari server hanya jumlah kalimat berbeda untuk pilihan yang tersimpan
                serverAvailable = { key: selectionKey(settings.packs.map(pack => pack.id)), count: settings.availableWords };
                renderHostSelection();
                return;
            }
            renderSelectedPacks(settings.packs, settings.availableWords);
            renderSettingsSummary(settings);
        }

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
            playerCountText.text(`(${players.length}/${maxPlayers})`);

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
                    applySettings(result.settings);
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
