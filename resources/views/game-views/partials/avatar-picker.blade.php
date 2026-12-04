{{--
    Pilihan avatar di dalam form (buat room / gabung room). Mengirim field "profilePicID".
    Parameter: $pickerId (id unik di halaman), $emojis (Emoji::all()), $defaultPic (avatar awal).
    Perilakunya diatur JS di main-menu (klik pilihan, Acak, dan avatar yang sudah dipakai pemain lain dinonaktifkan).
--}}
@php
    $selectedId = old('profilePicID', $defaultPic['id']);
    $selectedPath = \App\Services\Emoji::path((string) $selectedId) ?? $defaultPic['path'];
@endphp
<div class="avatar-picker w-100" id="{{ $pickerId }}">
    <input type="hidden" name="profilePicID" class="avatar-picker-input" value="{{ $selectedId }}">
    <div class="d-flex flex-row align-items-center gap-3">
        <div class="image-profile-element-container flex-shrink-0 m-0" style="width: 4.5rem;">
            <img class="profile-pic-container avatar-picker-preview" src="{{ asset($selectedPath) }}" alt="Avatar">
        </div>
        <div class="d-flex flex-column gap-1">
            <button type="button" class="btn btn-sm btn-outline-dark" data-bs-toggle="collapse" data-bs-target="#{{ $pickerId }}Grid" aria-expanded="false" aria-controls="{{ $pickerId }}Grid"><i class="bi bi-person-bounding-box pe-1"></i>Ubah</button>
            <button type="button" class="btn btn-sm btn-outline-dark avatar-picker-random"><i class="bi bi-dice-3 pe-1"></i>Acak</button>
        </div>
        <small class="text-muted avatar-picker-note"></small>
    </div>
    <div class="collapse mt-2" id="{{ $pickerId }}Grid">
        <div class="row row-cols-4 row-cols-sm-6 row-cols-lg-8 g-1 m-0 p-1 border border-dark-subtle rounded-2 overflow-y-auto" style="max-height: 14rem;">
            @foreach ($emojis as $emoji)
                <div class="col">
                    <button type="button" class="avatar-option btn btn-outline-dark w-100 p-1 {{ $emoji['id'] === $selectedId ? 'active' : '' }}" data-id="{{ $emoji['id'] }}" data-path="{{ asset($emoji['path']) }}" title="{{ $emoji['id'] }}">
                        <img class="w-100 h-auto" src="{{ asset($emoji['path']) }}" alt="{{ $emoji['id'] }}" loading="lazy">
                    </button>
                </div>
            @endforeach
        </div>
    </div>
</div>
