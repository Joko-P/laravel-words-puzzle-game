@extends('layouts.main-layout')
@section('page-title')
    Pengaturan
@endsection
@section('content')
<div class="w-100 px-2 px-md-4 py-2" style="max-width: 720px;">
    <div class="d-flex flex-row align-items-center gap-2 mb-3">
        <a href="{{ route('main-menu') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left pe-1"></i>Main Menu</a>
    </div>

    {{-- ===== Akun ===== --}}
    <div class="card border-dark-subtle mb-3">
        <div class="card-header fw-bold bg-secondary-subtle">Akun</div>
        <div class="card-body">
            <p class="m-0"><span class="text-muted">Username:</span> <span class="fw-bold">{{ '@' . $user->username() }}</span></p>
            <p class="m-0 small text-muted">Username dipakai untuk masuk dan tidak bisa diganti.</p>
        </div>
    </div>

    {{-- ===== Nama tampilan ===== --}}
    <div class="card border-dark-subtle mb-3">
        <div class="card-header fw-bold bg-secondary-subtle">Nama Tampilan</div>
        <div class="card-body">
            <form method="POST" action="{{ route('account.display-name') }}" class="d-flex flex-column gap-2">
                @csrf
                <div>
                    <label class="form-label mb-1" for="displayNameInput">Nama tampilan</label>
                    <input type="text" class="form-control border-dark-subtle @error('displayName', 'displayName') is-invalid @enderror" id="displayNameInput" name="displayName"
                        maxlength="{{ $nameMax }}" value="{{ old('displayName', $user->displayName()) }}" required autocomplete="nickname">
                    @error('displayName', 'displayName')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    <p class="small text-muted m-0 mt-1">
                        Maksimal {{ $nameMax }} karakter: huruf, angka, spasi, - dan _. Dipakai untuk mengisi "Nama Kamu" saat membuat / bergabung ke room,
                        dan sebagai nama pembuat di pack buatanmu. Nama di room yang sedang kamu ikuti tidak ikut berubah.
                    </p>
                </div>
                <div>
                    <button type="submit" class="btn btn-dark fw-bold"><i class="bi bi-floppy pe-1"></i>Simpan Nama</button>
                </div>
            </form>
        </div>
    </div>

    {{-- ===== Password ===== --}}
    <div class="card border-dark-subtle mb-3">
        <div class="card-header fw-bold bg-secondary-subtle">Ganti Password</div>
        <div class="card-body">
            <form method="POST" action="{{ route('account.password') }}" class="d-flex flex-column gap-2">
                @csrf
                {{-- Untuk pengelola password browser --}}
                <input type="text" class="d-none" name="username" value="{{ $user->username() }}" autocomplete="username" tabindex="-1" aria-hidden="true">
                <div>
                    <label class="form-label mb-1" for="currentPasswordInput">Password saat ini</label>
                    <input type="password" class="form-control border-dark-subtle @error('current_password', 'password') is-invalid @enderror" id="currentPasswordInput" name="current_password" required autocomplete="current-password">
                    @error('current_password', 'password')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div>
                    <label class="form-label mb-1" for="newPasswordInput">Password baru</label>
                    <input type="password" class="form-control border-dark-subtle @error('password', 'password') is-invalid @enderror" id="newPasswordInput" name="password"
                        minlength="{{ $passwordMin }}" maxlength="{{ $passwordMax }}" required autocomplete="new-password">
                    @error('password', 'password')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div>
                    <label class="form-label mb-1" for="newPasswordConfirmInput">Ulangi password baru</label>
                    <input type="password" class="form-control border-dark-subtle" id="newPasswordConfirmInput" name="password_confirmation"
                        minlength="{{ $passwordMin }}" maxlength="{{ $passwordMax }}" required autocomplete="new-password">
                </div>
                <p class="small text-muted m-0">
                    Minimal {{ $passwordMin }} karakter. Setelah diganti, perangkat lain yang masuk dengan akun ini akan dikeluarkan.
                    Tidak ada fitur lupa password, jadi simpan baik-baik (kalau lupa, minta admin untuk menggantinya).
                </p>
                <div>
                    <button type="submit" class="btn btn-dark fw-bold"><i class="bi bi-key pe-1"></i>Ganti Password</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
