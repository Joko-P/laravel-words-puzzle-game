@extends('layouts.main-layout')
{{--
    Tata letak Admin Panel: header dan footer biasa, lalu di tengah menu samping seperti YouTube.
    - Layar lebar (lg ke atas): menu lengkap (ikon + teks), bisa dikecilkan jadi ikon saja dengan tombol ☰ (diingat browser).
    - Tablet (md): selalu ikon dengan teks kecil di bawahnya.
    - HP: menu disembunyikan, tombol ☰ di atas konten membuka menu dari samping (offcanvas).
    Halaman admin mengisi section "admin-content" (dan "page-title" seperti biasa).
--}}
@php($adminMenu = [
    ['route' => 'admin.packs', 'active' => 'admin.packs*', 'icon' => 'bi-collection', 'iconActive' => 'bi-collection-fill', 'label' => 'Packs'],
    ['route' => 'admin.users', 'active' => 'admin.users*', 'icon' => 'bi-people', 'iconActive' => 'bi-people-fill', 'label' => 'Users'],
])
@push('css')
<style>
    .admin-shell {
        min-height: 0;
    }
    .admin-sidenav {
        width: 15rem;
        flex-shrink: 0;
        overflow-y: auto;
        border-right: 1px solid var(--bs-border-color);
        background-color: var(--bs-light);
    }
    .admin-nav-item {
        display: flex;
        flex-direction: row;
        align-items: center;
        gap: 1.25rem;
        padding: 0.55rem 0.85rem;
        border-radius: 0.6rem;
        color: var(--bs-body-color);
        text-decoration: none;
        white-space: nowrap;
    }
    .admin-nav-item i {
        font-size: 1.3rem;
        line-height: 1;
    }
    .admin-nav-item:hover {
        background-color: var(--bs-secondary-bg);
        color: var(--bs-body-color);
    }
    .admin-nav-item.active {
        background-color: var(--bs-secondary-bg);
        font-weight: 700 !important;
    }
    .admin-nav-item.active span {
        font-weight: 700 !important;
    }
    /* Menu kecil: ikon dengan teks kecil di bawahnya (seperti "mini guide" YouTube) */
    .admin-shell.admin-nav-mini .admin-sidenav {
        width: 5rem;
    }
    .admin-shell.admin-nav-mini .admin-nav-item {
        flex-direction: column;
        gap: 0.3rem;
        padding: 0.8rem 0.25rem;
        font-size: 0.7rem;
    }
    .admin-shell.admin-nav-mini .admin-nav-section-title {
        display: none;
    }
    @media (min-width: 768px) and (max-width: 991.98px) {
        .admin-sidenav {
            width: 5rem;
        }
        .admin-nav-item {
            flex-direction: column;
            gap: 0.3rem;
            padding: 0.8rem 0.25rem;
            font-size: 0.7rem;
        }
        .admin-nav-section-title {
            display: none;
        }
    }
    .admin-main {
        min-width: 0;
        overflow-y: auto;
    }
    /* Ikon pack (sama seperti di Pack Kataku) */
    .pack-icon {
        width: 3.25rem;
        height: 3.25rem;
        flex-shrink: 0;
        border-radius: 50%;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        font-size: 1.5rem;
        line-height: 1;
        user-select: none;
    }
    .pack-icon img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    .min-w-0 {
        min-width: 0;
    }
    .text-pre-line {
        white-space: pre-line;
        overflow-wrap: anywhere;
    }
</style>
@endpush
@section('full-content')
<div class="admin-shell d-flex w-100" id="adminShell">
    <nav class="admin-sidenav d-none d-md-flex flex-column gap-1 p-2" aria-label="Menu admin">
        <button type="button" class="btn admin-nav-item border-0 d-none d-lg-flex" id="adminNavToggle" title="Kecilkan / lebarkan menu">
            <i class="bi bi-list"></i><span>Admin Panel</span>
        </button>
        <span class="d-flex d-lg-none justify-content-center text-muted py-2" title="Admin Panel"><i class="bi bi-shield-lock fs-5"></i></span>
        <hr class="my-1">
        @foreach ($adminMenu as $item)
            @php($active = request()->routeIs($item['active']))
            <a href="{{ route($item['route']) }}" class="admin-nav-item {{ $active ? 'active' : '' }}" @if ($active) aria-current="page" @endif>
                <i class="bi {{ $active ? $item['iconActive'] : $item['icon'] }}"></i><span>{{ $item['label'] }}</span>
            </a>
        @endforeach
        <hr class="my-1">
        <a href="{{ route('main-menu') }}" class="admin-nav-item"><i class="bi bi-house"></i><span>Main Menu</span></a>
    </nav>
    <main class="admin-main flex-grow-1 d-flex flex-column">
        {{-- HP: tombol menu di atas konten --}}
        <div class="d-flex d-md-none align-items-center gap-2 px-2 py-1 border-bottom bg-light">
            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="offcanvas" data-bs-target="#adminNavOffcanvas" aria-controls="adminNavOffcanvas" title="Menu admin">
                <i class="bi bi-list fs-5"></i>
            </button>
            <span class="fw-bold">Admin Panel</span>
        </div>
        <div class="p-2 p-md-3 w-100 mx-auto" style="max-width: 1200px;">
            @yield('admin-content')
        </div>
    </main>
</div>
@endsection
@push('modals')
<div class="offcanvas offcanvas-start" tabindex="-1" id="adminNavOffcanvas" aria-labelledby="adminNavOffcanvasLabel" style="width: 16rem;">
    <div class="offcanvas-header py-2">
        <h5 class="offcanvas-title fw-bold" id="adminNavOffcanvasLabel"><i class="bi bi-shield-lock pe-2"></i>Admin Panel</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Tutup"></button>
    </div>
    <div class="offcanvas-body d-flex flex-column gap-1 p-2">
        @foreach ($adminMenu as $item)
            @php($active = request()->routeIs($item['active']))
            <a href="{{ route($item['route']) }}" class="admin-nav-item {{ $active ? 'active' : '' }}" @if ($active) aria-current="page" @endif>
                <i class="bi {{ $active ? $item['iconActive'] : $item['icon'] }}"></i><span>{{ $item['label'] }}</span>
            </a>
        @endforeach
        <hr class="my-1">
        <a href="{{ route('main-menu') }}" class="admin-nav-item"><i class="bi bi-house"></i><span>Main Menu</span></a>
    </div>
</div>
@endpush
@push('js')
<script>
    $(function() {
        // Menu kecil / lebar di layar lebar, diingat di browser ini
        const shell = $("#adminShell");
        const storageKey = 'adminNavMini';
        try {
            shell.toggleClass('admin-nav-mini', localStorage.getItem(storageKey) === '1');
        } catch (e) {}
        $("#adminNavToggle").on('click', function() {
            shell.toggleClass('admin-nav-mini');
            try {
                localStorage.setItem(storageKey, shell.hasClass('admin-nav-mini') ? '1' : '0');
            } catch (e) {}
        });
    });
</script>
@endpush
