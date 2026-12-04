@extends('layouts.main-layout')
@section('page-title')
    Main Menu
@endsection
@push('css')
<style>
    .word-row{
        display:flex;
        justify-content:center;
        margin-bottom:0.25rem;
        margin-top:0.25rem;
    }

    .letter{
        min-width: 3rem;
        width:100%;
        height:4rem;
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
        font-size:2rem;
        font-weight:bold;
        margin:0;
    }

    .letter.filled{
        border:2px solid #212529;
    }

    .letter.show{
        opacity:1;
    }

    /* Pilihan avatar di form buat / gabung room */
    .avatar-option.active {
        background-color: var(--bs-success-bg-subtle);
        border-color: var(--bs-success);
        border-width: 3px;
    }
    .avatar-option:disabled {
        opacity: 0.25;
    }

    #joinRoomCodeInput {
        letter-spacing: 0.3em;
        text-transform: uppercase;
    }
</style>
@endpush
@section('content')
<div id="game-icon-area">

</div>
@php
    // Room yang game-nya belum selesai harus ditinggalkan dulu ("Keluar Room") sebelum buat / gabung room lain
    $mustLeaveFirst = $rememberedRoom && !$rememberedRoom['finished'];
@endphp
@if ($rememberedRoom)
    {{-- Room tempat browser ini bergabung (diingat lewat cookie), selama room-nya masih ada --}}
    <div class="row m-0 mt-4 d-flex justify-content-center w-100">
        <div class="col-12 col-md-8 col-lg-6">
            <div class="border border-dark rounded-2 bg-white p-3 text-center">
                <p class="m-0 small text-muted">Kamu tergabung di room</p>
                <p class="m-0 fw-bold fs-5 text-truncate">{{ $rememberedRoom['name'] }} <span class="font-monospace">({{ $rememberedRoom['code'] }})</span></p>
                <p class="m-0 mb-2 small">
                    sebagai <span class="fw-bold">{{ $rememberedRoom['playerName'] }}</span>{{ $rememberedRoom['isHost'] ? ' (Host)' : '' }}
                    &middot; {{ $rememberedRoom['finished'] ? 'game selesai' : ($rememberedRoom['started'] ? 'sedang main' : 'menunggu di lobby') }}
                </p>
                <div class="d-flex flex-row justify-content-center gap-2">
                    <a href="{{ route('continue-game') }}" class="btn btn-dark fw-bold" id="resumeGameBtn"><i class="bi bi-box-arrow-in-right pe-2"></i>Lanjutkan</a>
                    <form method="POST" action="{{ route('game.leave', ['roomCode' => $rememberedRoom['code']]) }}" id="leaveRoomForm" class="m-0">
                        @csrf
                        <button type="submit" class="btn btn-outline-danger fw-bold"><i class="bi bi-door-open pe-2"></i>Keluar Room</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endif
<div class="row m-0 mt-4 gy-2 gy-sm-0 d-flex flex-row justify-content-center align-items-center w-100">
    <div class="col-12 col-sm-6 col-md-4">
        <button type="button" class="btn btn-lg btn-outline-dark w-100 fw-bold" id="newGameBtn" @disabled($mustLeaveFirst)>Buat Room Baru</button>
    </div>
    <div class="col-12 col-sm-6 col-md-4">
        <button type="button" class="btn btn-lg btn-outline-dark w-100 fw-bold" id="joinGameBtn" @disabled($mustLeaveFirst)>Gabung Room</button>
    </div>
    @if ($mustLeaveFirst)
        <div class="col-12 mt-2">
            <p class="m-0 small text-muted text-center">Keluar dulu dari room di atas untuk membuat atau bergabung ke room lain.</p>
        </div>
    @endif
</div>
@endsection
@push('modals')
<div class="modal fade" id="startNewGameModal" tabindex="-1" aria-labelledby="startNewGameModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <form action="{{ route('start-new-game') }}" method="POST" class="d-flex flex-column h-100 overflow-hidden">
                @csrf
                <input type="hidden" name="_form" value="create">
                <div class="modal-header justify-content-center">
                    <h1 class="modal-title fs-3" id="startNewGameModalLabel">Buat Room Baru</h1>
                </div>
                <div class="modal-body">
                    <div class="mx-auto d-flex flex-column gap-3" style="max-width: 36rem;">
                        <div>
                            <label class="form-label mb-1" for="roomNameInput">Nama Room</label>
                            <input type="text" class="form-control border-dark-subtle" id="roomNameInput" name="roomName" placeholder="Misal: Main Bareng Kantor" maxlength="40" value="{{ old('_form') === 'create' ? old('roomName') : '' }}" required>
                        </div>
                        <div>
                            <label class="form-label mb-1" for="createPlayerNameInput">Nama Kamu</label>
                            <input type="text" class="form-control border-dark-subtle" id="createPlayerNameInput" name="playerName" placeholder="Nama yang tampil di game" maxlength="{{ \App\Services\RoomPlayers::NAME_MAX }}" value="{{ old('playerName') }}" required>
                        </div>
                        <div>
                            <p class="form-label mb-1">Avatar</p>
                            @include('game-views.partials.avatar-picker', ['pickerId' => 'createAvatarPicker'])
                        </div>
                        <p class="small text-muted m-0">Kamu akan jadi <span class="fw-bold">host</span>: yang memilih pack kata dan memulai game. Pemain lain bergabung dengan kode room.</p>
                        @if ($rememberedRoom && $rememberedRoom['finished'])
                            <p class="small text-muted m-0">Room sebelumnya (<span class="fw-bold">{{ $rememberedRoom['code'] }}</span>) sudah selesai dan akan ditinggalkan.</p>
                        @endif
                    </div>
                </div>
                <div class="modal-footer justify-content-center">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-lg btn-dark">Buat!</button>
                </div>
            </form>
        </div>
    </div>
</div>
<div class="modal fade" id="joinRoomModal" tabindex="-1" aria-labelledby="joinRoomModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <form action="{{ route('join-room') }}" method="POST" class="d-flex flex-column h-100 overflow-hidden">
                @csrf
                <input type="hidden" name="_form" value="join">
                <div class="modal-header justify-content-center">
                    <h1 class="modal-title fs-3" id="joinRoomModalLabel">Gabung Room</h1>
                </div>
                <div class="modal-body">
                    <div class="mx-auto d-flex flex-column gap-3" style="max-width: 36rem;">
                        <div>
                            <label class="form-label mb-1" for="joinRoomCodeInput">Kode Room</label>
                            <input type="text" class="form-control form-control-lg border-dark-subtle font-monospace fw-bold text-center" id="joinRoomCodeInput" name="roomCode" placeholder="KODE" maxlength="8" autocomplete="off" autocapitalize="characters" spellcheck="false" value="{{ old('_form') === 'join' ? old('roomCode') : ($joinCode ?? '') }}" required>
                            {{-- Diisi JS setelah kode lengkap: nama room, jumlah pemain, atau pesan kalau tidak bisa bergabung --}}
                            <p class="small m-0 mt-1 text-center" id="joinRoomInfo">&nbsp;</p>
                        </div>
                        <div>
                            <label class="form-label mb-1" for="joinPlayerNameInput">Nama Kamu</label>
                            <input type="text" class="form-control border-dark-subtle" id="joinPlayerNameInput" name="playerName" placeholder="Nama yang tampil di game" maxlength="{{ \App\Services\RoomPlayers::NAME_MAX }}" value="{{ old('playerName') }}" required>
                        </div>
                        <div>
                            <p class="form-label mb-1">Avatar</p>
                            @include('game-views.partials.avatar-picker', ['pickerId' => 'joinAvatarPicker'])
                        </div>
                        @if ($rememberedRoom && $rememberedRoom['finished'])
                            <p class="small text-muted m-0">Room sebelumnya (<span class="fw-bold">{{ $rememberedRoom['code'] }}</span>) sudah selesai dan akan ditinggalkan.</p>
                        @endif
                    </div>
                </div>
                <div class="modal-footer justify-content-center">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-lg btn-dark">Gabung!</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endpush
@push('js')
<script>
    $(document).ready(function() {
        const startNewButton = $("button#newGameBtn");
        const startNewGameModal = $("div#startNewGameModal");
        const joinButton = $("button#joinGameBtn");
        const joinRoomModal = $("div#joinRoomModal");
        const joinRoomCodeInput = $("#joinRoomCodeInput");
        const joinRoomInfo = $("#joinRoomInfo");
        const joinAvatarPicker = $("#joinAvatarPicker");
        const codePattern = /^{{ \App\Services\RoomStore::CODE_PATTERN }}$/;
        const roomPreviewUrl = "{{ route('room-preview', ['roomCode' => 'XXXXXX']) }}";

        const words = [
            { text: "GAME", start: 0 },
            { text: "TEBAK", start: 1 },
            { text: "KALIMAT", start: 0 }
        ];
        const maxCols = 7;

        for (const word of words)
        {
            let row = $("<div class='word-row'></div>");
            for(let i=0; i<maxCols; i++){
                let cell = $("<div class='letter w-100'></div>");
                if(i >= word.start && i < word.start + word.text.length){
                    cell
                        .addClass("filled")
                        .attr("data-letter", word.text[i-word.start]);

                }
                row.append(cell);
            }
            $("#game-icon-area").append(row);
        }

        function animateGameIcon()
        {
            const letters = [...new Set(
                $(".filled").map(function(){
                    return $(this).data("letter");
                }).get()
            )].sort(()=>Math.random()-0.5);

            letters.forEach((letter, index) => {
                setTimeout(() => {
                    $(`.filled[data-letter="${letter}"]`).each(function(){
                        $(this)
                            .append($("<p>")
                                .text(letter)
                                .css("opacity",0)
                                .animate({
                                    opacity:1
                                },250)
                            );
                    });
                }, index * 500);
            });

            const totalTime = letters.length * 500;

            setTimeout(() => {
                $(".filled p").animate({
                    opacity:0
                }, 500, function() {
                    $(this).remove();
                });
            }, totalTime + 1000);

            setTimeout(() => {
                animateGameIcon();
            }, totalTime + 2000);
        }

        // ===== Pilihan avatar (partial avatar-picker) =====
        function selectAvatar(picker, option) {
            picker.find('.avatar-picker-input').val(option.attr('data-id'));
            picker.find('.avatar-picker-preview').attr('src', option.attr('data-path'));
            picker.find('.avatar-option').removeClass('active');
            option.addClass('active');
        }

        function randomAvatar(picker) {
            const currentId = picker.find('.avatar-picker-input').val();
            const options = picker.find('.avatar-option:not(:disabled)').filter(function() {
                return $(this).attr('data-id') !== currentId;
            });
            if (options.length > 0) {
                selectAvatar(picker, options.eq(Math.floor(Math.random() * options.length)));
            }
        }

        // Avatar yang sudah dipakai pemain lain di room tujuan tidak bisa dipilih
        function setTakenAvatars(picker, takenIds) {
            picker.find('.avatar-option').each(function() {
                $(this).prop('disabled', takenIds.includes($(this).attr('data-id')));
            });
            picker.find('.avatar-picker-note').text(takenIds.length > 0 ? 'Avatar yang buram sudah dipakai pemain lain.' : '');
            if (takenIds.includes(picker.find('.avatar-picker-input').val())) {
                randomAvatar(picker);
            }
        }

        $('.avatar-picker').on('click', '.avatar-option', function() {
            const picker = $(this).closest('.avatar-picker');
            selectAvatar(picker, $(this));
            picker.find('.collapse').collapse('hide');
        });

        $('.avatar-picker').on('click', '.avatar-picker-random', function() {
            randomAvatar($(this).closest('.avatar-picker'));
        });

        // ===== Gabung Room: cek kode room setelah 6 karakter diketik =====
        let previewRequest = null;
        let lastPreviewCode = null;

        function normalizeCode(value) {
            return String(value).toUpperCase().replace(/[^A-Z0-9]/g, '');
        }

        function setJoinInfo(text, className) {
            joinRoomInfo.removeClass('text-danger text-success text-muted').addClass(className).text(text || ' ');
        }

        function checkJoinCode() {
            const code = normalizeCode(joinRoomCodeInput.val());
            if (code === lastPreviewCode) {
                return;
            }
            lastPreviewCode = code;
            if (previewRequest) {
                previewRequest.abort();
                previewRequest = null;
            }

            if (code.length < 6) {
                setTakenAvatars(joinAvatarPicker, []);
                setJoinInfo('', 'text-muted');
                return;
            }
            if (!codePattern.test(code)) {
                setTakenAvatars(joinAvatarPicker, []);
                setJoinInfo('Kode room hanya berisi huruf dan angka, tanpa 0, O, 1 dan I.', 'text-danger');
                return;
            }

            setJoinInfo('Mencari room...', 'text-muted');
            previewRequest = $.ajax({
                type: "GET",
                url: roomPreviewUrl.replace('XXXXXX', code),
                success: function(result) {
                    setTakenAvatars(joinAvatarPicker, result.takenAvatars || []);
                    if (result.status === 'lobby') {
                        setJoinInfo(`Room "${result.roomName}" · ${result.playerCount} pemain menunggu`, 'text-success');
                    } else if (result.status === 'playing') {
                        setJoinInfo(`Room "${result.roomName}" sudah mulai main, tidak bisa bergabung lagi.`, 'text-danger');
                    } else {
                        setJoinInfo(`Game di room "${result.roomName}" sudah selesai.`, 'text-danger');
                    }
                },
                error: function(err) {
                    if (err.statusText === 'abort') {
                        return;
                    }
                    setTakenAvatars(joinAvatarPicker, []);
                    if (err.status === 404) {
                        setJoinInfo(`Room dengan kode ${code} tidak ditemukan.`, 'text-danger');
                    } else if (err.status === 429) {
                        setJoinInfo('Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.', 'text-danger');
                    } else {
                        setJoinInfo(`Gagal mengecek room (HTTP ${err.status}).`, 'text-danger');
                    }
                },
                complete: function() {
                    previewRequest = null;
                }
            });
        }

        joinRoomCodeInput.on('input', function() {
            checkJoinCode();
        });

        // ===== Tombol dan modal =====
        startNewButton.on('click', function() {
            startNewGameModal.modal('show');
        });

        joinButton.on('click', function() {
            joinRoomModal.modal('show');
        });

        startNewGameModal.on('shown.bs.modal', function () {
            $(this).find('input#roomNameInput').first().focus();
        });

        joinRoomModal.on('shown.bs.modal', function () {
            checkJoinCode();
            if (normalizeCode(joinRoomCodeInput.val()).length === 6) {
                $('#joinPlayerNameInput').focus();
            } else {
                joinRoomCodeInput.focus();
            }
        });

        $('#leaveRoomForm').on('submit', function(e) {
            e.preventDefault();
            const form = this;
            @if ($rememberedRoom && $rememberedRoom['started'] && !$rememberedRoom['finished'])
                const warning = 'Game di room ini sedang berjalan. Kalau keluar sekarang, kamu tidak bisa kembali ke game ini.';
            @else
                const warning = 'Kamu bisa bergabung lagi nanti dengan kode room yang sama, selama game-nya belum dimulai.';
            @endif
            Swal.fire({
                title: 'Keluar dari room?',
                text: warning,
                icon: 'warning',
                theme: 'bootstrap-5',
                showCancelButton: true,
                confirmButtonText: 'Ya, keluar',
                cancelButtonText: 'Batal',
                customClass: {
                    confirmButton: 'btn btn-danger',
                    cancelButton: 'btn btn-secondary',
                },
            }).then((result) => {
                if (result.isConfirmed) {
                    form.submit();
                }
            });
        });

        // Buka modal yang tadi di-submit kalau ada error validasi, atau modal gabung dari link undangan (/?join=KODE).
        // Ditunda sampai popup error dari layout tertutup, supaya fokus tidak direbut modal.
        function openModalAfterAlert(modal) {
            if (typeof Swal !== 'undefined' && Swal.isVisible()) {
                const waitForAlert = setInterval(function() {
                    if (!Swal.isVisible()) {
                        clearInterval(waitForAlert);
                        modal.modal('show');
                    }
                }, 200);
            } else {
                modal.modal('show');
            }
        }

        @if ($errors->any() && old('_form') === 'create' && !$mustLeaveFirst)
            openModalAfterAlert(startNewGameModal);
        @elseif ($errors->any() && old('_form') === 'join' && !$mustLeaveFirst)
            openModalAfterAlert(joinRoomModal);
        @elseif ($joinCode && !$mustLeaveFirst)
            openModalAfterAlert(joinRoomModal);
        @elseif ($joinCode && $rememberedRoom && $rememberedRoom['code'] !== $joinCode)
            Swal.fire({
                icon: 'info',
                title: 'Keluar room dulu',
                text: 'Kamu masih tergabung di room {{ $rememberedRoom['code'] }}. Keluar dulu dari room itu untuk bergabung ke room {{ $joinCode }}.',
                theme: 'bootstrap-5',
                customClass: {
                    confirmButton: 'btn btn-primary',
                },
            });
        @endif

        animateGameIcon();
    });
</script>
@endpush
