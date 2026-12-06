@extends('admin.layout')
@section('page-title')
    Admin · Users
@endsection
@section('admin-content')
<div class="d-flex flex-row flex-wrap align-items-center gap-2 mb-2">
    <h2 class="m-0 fw-bold fs-3 me-auto">Users <span class="fs-5 fw-normal text-muted">({{ count($users) }})</span></h2>
    <input type="search" class="form-control border-dark-subtle" id="userSearchInput" style="max-width: 22rem;" placeholder="Cari nama atau @username..." value="{{ request('q', '') }}" autocomplete="off">
</div>
<p class="small text-muted mb-3">
    Tidak ada fitur lupa password, jadi pemain yang lupa bisa meminta admin mengganti password-nya di sini. Role admin tetap diatur manual
    (<span class="font-monospace">"role": "admin"</span> di file akunnya).
</p>

<div class="table-responsive border border-dark-subtle rounded-3 bg-white">
    <table class="table table-hover align-middle m-0">
        <thead class="table-light">
            <tr>
                <th>Nama</th>
                <th class="d-none d-md-table-cell">Dibuat</th>
                <th class="d-none d-lg-table-cell">Terakhir Masuk</th>
                <th class="text-center">Pack</th>
                <th class="text-end">Aksi</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($users as $user)
                <tr class="user-row" data-search="{{ mb_strtolower($user['displayName'] . ' @' . $user['username']) }}">
                    <td class="text-break">
                        <span class="fw-bold">{{ $user['displayName'] }}</span>
                        @if ($user['isAdmin'])
                            <span class="badge text-bg-warning ms-1"><i class="bi bi-shield-fill-check pe-1"></i>Admin</span>
                        @endif
                        @if ($user['isYou'])
                            <span class="badge text-bg-secondary ms-1">Kamu</span>
                        @endif
                        <div class="small text-muted">{{ '@' . $user['username'] }}</div>
                    </td>
                    <td class="d-none d-md-table-cell small">{{ $user['createdAt'] ?? '-' }}</td>
                    <td class="d-none d-lg-table-cell small">{{ $user['lastLoginAt'] ?? '-' }}</td>
                    <td class="text-center">
                        @if ($user['packCount'] > 0)
                            <a href="{{ route('admin.packs', ['q' => '@' . $user['username']]) }}" title="Lihat pack buatan akun ini">{{ $user['packCount'] }}</a>
                        @else
                            <span class="text-muted">0</span>
                        @endif
                    </td>
                    <td class="text-end text-nowrap">
                        @if ($user['isYou'])
                            <a href="{{ route('account.settings') }}" class="btn btn-sm btn-outline-secondary" title="Ganti password akunmu sendiri di Pengaturan"><i class="bi bi-gear pe-1"></i>Pengaturan</a>
                        @elseif ($user['isAdmin'])
                            <button type="button" class="btn btn-sm btn-outline-secondary" disabled title="Password admin lain tidak bisa diganti dari sini"><i class="bi bi-key pe-1"></i>Ganti Password</button>
                        @else
                            <button type="button" class="btn btn-sm btn-outline-dark change-password-button"
                                data-url="{{ route('admin.users.password', ['userId' => $user['id']]) }}"
                                data-name="{{ $user['displayName'] }}" data-username="{{ $user['username'] }}">
                                <i class="bi bi-key pe-1"></i>Ganti Password
                            </button>
                        @endif
                    </td>
                </tr>
            @endforeach
            <tr class="{{ empty($users) ? '' : 'd-none' }}" id="userListEmpty">
                <td colspan="5" class="text-center text-muted py-4">Tidak ada akun yang cocok.</td>
            </tr>
        </tbody>
    </table>
</div>
@endsection
@push('modals')
<div class="modal fade" id="changePasswordModal" tabindex="-1" aria-labelledby="changePasswordModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="#" id="changePasswordForm">
                @csrf
                <div class="modal-header">
                    <h1 class="modal-title fs-5 fw-bold" id="changePasswordModalLabel">Ganti Password</h1>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body d-flex flex-column gap-2">
                    <p class="m-0">Akun: <span class="fw-bold" id="changePasswordName"></span> <span class="text-muted" id="changePasswordUsername"></span></p>
                    <div>
                        <label class="form-label mb-1" for="adminNewPasswordInput">Password baru</label>
                        <input type="password" class="form-control border-dark-subtle" id="adminNewPasswordInput" name="password" minlength="{{ $passwordMin }}" maxlength="{{ $passwordMax }}" required autocomplete="new-password">
                    </div>
                    <div>
                        <label class="form-label mb-1" for="adminNewPasswordConfirmInput">Ulangi password baru</label>
                        <input type="password" class="form-control border-dark-subtle" id="adminNewPasswordConfirmInput" name="password_confirmation" minlength="{{ $passwordMin }}" maxlength="{{ $passwordMax }}" required autocomplete="new-password">
                    </div>
                    <p class="small text-muted m-0">
                        Minimal {{ $passwordMin }} karakter. Semua perangkat yang sedang masuk dengan akun ini akan dikeluarkan.
                        Beri tahu pemiliknya password barunya, lalu sarankan dia menggantinya sendiri di Pengaturan.
                    </p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-dark"><i class="bi bi-key pe-1"></i>Ganti Password</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endpush
@push('js')
<script>
    $(function() {
        const searchInput = $("#userSearchInput");

        function applySearch() {
            const query = searchInput.val().toLowerCase().trim();
            let shown = 0;
            $(".user-row").each(function() {
                const match = query === '' || String($(this).attr('data-search')).includes(query);
                $(this).toggleClass('d-none', !match);
                shown += match ? 1 : 0;
            });
            $("#userListEmpty").toggleClass('d-none', shown > 0);
        }
        searchInput.on('input', applySearch);
        applySearch();

        $(".change-password-button").on('click', function() {
            const button = $(this);
            $("#changePasswordForm").attr('action', button.attr('data-url'))[0].reset();
            // .text(), karena nama tampilan diisi pemain
            $("#changePasswordName").text(button.attr('data-name'));
            $("#changePasswordUsername").text('@' + button.attr('data-username'));
            bootstrap.Modal.getOrCreateInstance(document.getElementById('changePasswordModal')).show();
        });
    });
</script>
@endpush
