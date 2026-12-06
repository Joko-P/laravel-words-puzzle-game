@extends('admin.layout')
@section('page-title')
    Admin · Packs
@endsection
@section('admin-content')
@php
    $filters = [
        'all' => ['label' => 'Semua', 'class' => 'secondary'],
        'unverified' => ['label' => 'Belum Diverifikasi', 'class' => 'warning'],
        'verified' => ['label' => 'Terverifikasi', 'class' => 'success'],
        'hidden' => ['label' => 'Disembunyikan', 'class' => 'danger'],
        'broken' => ['label' => 'Rusak', 'class' => 'dark'],
    ];
@endphp
<div class="d-flex flex-row flex-wrap align-items-center gap-2 mb-2">
    <h2 class="m-0 fw-bold fs-3 me-auto">Packs</h2>
    <input type="search" class="form-control border-dark-subtle" id="packSearchInput" style="max-width: 22rem;" placeholder="Cari nama, id, pembuat, @username, tag..." value="{{ $search }}" autocomplete="off">
</div>
<p class="small text-muted mb-2">
    Semua file pack di <span class="font-monospace">storage/app/words-list/</span>, termasuk yang ditulis manual. Buka pack untuk memeriksa semua isinya
    (kata, deskripsi, link, gambar, petunjuk), lalu verifikasi, sembunyikan dengan alasan, atau hapus.
</p>

<div class="d-flex flex-row flex-wrap gap-1 mb-3" role="group" aria-label="Filter status">
    @foreach ($filters as $key => $meta)
        <button type="button" class="btn btn-sm rounded-pill pack-filter {{ $filter === $key ? 'btn-dark' : 'btn-outline-dark' }}" data-filter="{{ $key }}">
            {{ $meta['label'] }} <span class="badge rounded-pill text-bg-{{ $meta['class'] }} ms-1">{{ $counts[$key] }}</span>
        </button>
    @endforeach
</div>

<div class="d-flex flex-column gap-2" id="packList">
    @foreach ($packs as $pack)
        @php
            $statuses = [];
            if ($pack['hidden']) { $statuses[] = 'hidden'; }
            if ($pack['broken'] !== null) { $statuses[] = 'broken'; }
            if (!$pack['hidden'] && $pack['broken'] === null) { $statuses[] = $pack['verified'] ? 'verified' : 'unverified'; }
            $searchText = mb_strtolower(implode(' ', array_filter([
                $pack['name'], $pack['id'], $pack['author'], $pack['authorUsername'] ? '@' . $pack['authorUsername'] : null, implode(' ', $pack['tags']),
            ])));
        @endphp
        <a href="{{ route('admin.packs.show', ['packId' => $pack['id']]) }}" class="pack-row d-flex flex-row align-items-center gap-3 p-2 px-3 border rounded-3 bg-white text-decoration-none text-body {{ $pack['hidden'] ? 'border-danger' : 'border-dark-subtle' }}"
            data-status="{{ implode(' ', $statuses) }}" data-search="{{ $searchText }}">
            @if ($pack['icon'] && $pack['icon']['url'])
                <div class="pack-icon border" aria-hidden="true"><img src="{{ $pack['icon']['url'] }}" alt="" loading="lazy"></div>
            @elseif ($pack['icon'])
                <div class="pack-icon" style="color: {{ $pack['icon']['color'] }}; background-color: {{ $pack['icon']['background'] }};" aria-hidden="true">{{ $pack['icon']['letter'] }}</div>
            @else
                <div class="pack-icon bg-dark-subtle text-dark" aria-hidden="true"><i class="bi bi-file-earmark-x fs-4"></i></div>
            @endif
            <div class="flex-grow-1 min-w-0">
                <div class="d-flex flex-row flex-wrap align-items-center gap-1">
                    <span class="fw-bold text-truncate" style="max-width: 100%;">{{ $pack['name'] }}</span>
                    @if ($pack['hidden'])
                        <span class="badge text-bg-danger"><i class="bi bi-eye-slash-fill pe-1"></i>Disembunyikan</span>
                        @if ($pack['editedSinceHidden'])
                            <span class="badge text-bg-info"><i class="bi bi-pencil-fill pe-1"></i>Sudah diubah pembuat</span>
                        @endif
                    @endif
                    @if ($pack['broken'] !== null)
                        <span class="badge text-bg-dark"><i class="bi bi-bug-fill pe-1"></i>Rusak</span>
                    @elseif ($pack['verified'])
                        <span class="badge text-bg-success"><i class="bi bi-patch-check-fill pe-1"></i>Terverifikasi</span>
                    @elseif (!$pack['hidden'])
                        <span class="badge text-bg-warning"><i class="bi bi-exclamation-triangle-fill pe-1"></i>Belum Diverifikasi</span>
                    @endif
                </div>
                <div class="small text-muted text-truncate">
                    <span class="font-monospace">{{ $pack['id'] }}</span>
                    ·
                    @if ($pack['manual'])
                        <i class="bi bi-file-earmark-code"></i> Manual{{ $pack['author'] ? ' (' . $pack['author'] . ')' : '' }}
                    @else
                        <i class="bi bi-person"></i> {{ $pack['author'] ?? '-' }}{{ $pack['authorUsername'] ? ' @' . $pack['authorUsername'] : '' }}{{ $pack['authorMissing'] ? ' (akun sudah tidak ada)' : '' }}
                    @endif
                    · {{ $pack['wordCount'] }} kata
                    @if ($pack['updatedAt'])
                        · diubah {{ $pack['updatedAt'] }}
                    @endif
                </div>
            </div>
            <i class="bi bi-chevron-right text-muted"></i>
        </a>
    @endforeach
    <p class="text-center text-muted py-4 m-0 {{ empty($packs) ? '' : 'd-none' }}" id="packListEmpty">Tidak ada pack yang cocok.</p>
</div>
@endsection
@push('js')
<script>
    $(function() {
        let currentFilter = @json($filter);
        const searchInput = $("#packSearchInput");

        function normalize(text) {
            return String(text).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').trim();
        }

        function applyFilters() {
            const query = normalize(searchInput.val());
            let shown = 0;
            $(".pack-row").each(function() {
                const row = $(this);
                const statusOk = currentFilter === 'all' || String(row.attr('data-status')).split(' ').includes(currentFilter);
                const searchOk = query === '' || normalize(row.attr('data-search')).includes(query);
                row.toggleClass('d-none', !(statusOk && searchOk));
                if (statusOk && searchOk) {
                    shown++;
                }
            });
            $("#packListEmpty").toggleClass('d-none', shown > 0);

            // Simpan filter di URL, supaya kembali dari halaman detail tetap di filter yang sama
            const url = new URL(window.location.href);
            currentFilter === 'all' ? url.searchParams.delete('status') : url.searchParams.set('status', currentFilter);
            query === '' ? url.searchParams.delete('q') : url.searchParams.set('q', searchInput.val().trim());
            history.replaceState(null, '', url);
        }

        $(".pack-filter").on('click', function() {
            currentFilter = $(this).attr('data-filter');
            $(".pack-filter").removeClass('btn-dark').addClass('btn-outline-dark');
            $(this).removeClass('btn-outline-dark').addClass('btn-dark');
            applyFilters();
        });
        searchInput.on('input', applyFilters);
        applyFilters();
    });
</script>
@endpush
