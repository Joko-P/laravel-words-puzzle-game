@extends('layouts.main-layout')
@section('page-title')
    Pack Kataku
@endsection
@push('css')
<style>
    .pack-icon {
        width: 3.5rem;
        height: 3.5rem;
        flex-shrink: 0;
        border-radius: 50%;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        font-size: 1.6rem;
        line-height: 1;
        user-select: none;
    }
    .pack-icon img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    .pack-desc-clamp {
        white-space: pre-line;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }
    .pack-hidden-reason {
        white-space: pre-line;
        overflow-wrap: anywhere;
    }
    .min-w-0 {
        min-width: 0;
    }
</style>
@endpush
@section('content')
<div class="w-100 px-2 px-md-4 py-2" style="max-width: 1100px;">
    <div class="d-flex flex-row flex-wrap align-items-center gap-2 mb-3">
        <a href="{{ route('main-menu') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left pe-1"></i>Main Menu</a>
        <div class="ms-auto d-flex flex-row align-items-center gap-2">
            <span class="small text-muted">{{ $packCount }} / {{ $maxPacks }} pack</span>
            @if ($packCount >= $maxPacks)
                <button type="button" class="btn btn-dark fw-bold" disabled title="Batas maksimal {{ $maxPacks }} pack. Hapus salah satu dulu."><i class="bi bi-plus-lg pe-1"></i>Buat Baru!</button>
            @else
                <a href="{{ route('manage-pack.create') }}" class="btn btn-dark fw-bold"><i class="bi bi-plus-lg pe-1"></i>Buat Baru!</a>
            @endif
        </div>
    </div>

    <div class="alert alert-secondary small py-2">
        <i class="bi bi-info-circle pe-1"></i>
        Pack yang kamu simpan langsung bisa dipilih host di lobby{{ $hideUnverified ? ', tapi hanya olehmu sendiri sampai diverifikasi admin' : '' }}.
        Setiap kali pack diubah, statusnya kembali <span class="fw-semibold">Belum Diverifikasi</span> sampai admin memeriksanya lagi.
    </div>

    @if (empty($packs))
        <div class="text-center py-5">
            <i class="bi bi-collection fs-1 text-muted"></i>
            <p class="fw-bold fs-5 mt-2 mb-1">Belum ada pack</p>
            <p class="text-muted mb-3">Buat pack kata pertamamu, lalu mainkan bersama teman-teman.</p>
            @if ($packCount < $maxPacks)
                <a href="{{ route('manage-pack.create') }}" class="btn btn-dark fw-bold"><i class="bi bi-plus-lg pe-1"></i>Buat Baru!</a>
            @endif
        </div>
    @else
        <div class="row g-2 row-cols-1 row-cols-lg-2">
            @foreach ($packs as $pack)
                <div class="col">
                    <div class="h-100 d-flex flex-row align-items-start gap-3 p-3 border rounded-3 bg-white {{ $pack['hidden'] ? 'border-danger border-2' : 'border-dark-subtle' }}">
                        @if ($pack['icon']['url'])
                            <div class="pack-icon border" aria-hidden="true"><img src="{{ $pack['icon']['url'] }}" alt=""></div>
                        @else
                            <div class="pack-icon" style="color: {{ $pack['icon']['color'] }}; background-color: {{ $pack['icon']['background'] }};" aria-hidden="true">{{ $pack['icon']['letter'] }}</div>
                        @endif
                        <div class="flex-grow-1 min-w-0">
                            <p class="m-0 fw-bold text-truncate" title="{{ $pack['name'] }}">{{ $pack['name'] }}</p>
                            @if ($pack['hidden'])
                                <div class="small fw-semibold text-danger"><i class="bi bi-eye-slash-fill pe-1"></i>Disembunyikan</div>
                            @elseif ($pack['verified'])
                                <div class="small fw-semibold text-success"><i class="bi bi-patch-check-fill pe-1"></i>Terverifikasi</div>
                            @else
                                <div class="small fw-semibold text-warning-emphasis"><i class="bi bi-exclamation-triangle-fill text-warning pe-1"></i>Belum Diverifikasi</div>
                            @endif
                            <p class="m-0 small text-muted">{{ $pack['wordCount'] }} kata{{ $pack['updatedAt'] ? ' · diubah ' . $pack['updatedAt'] : '' }}</p>
                            @if ($pack['hidden'])
                                <div class="alert alert-danger small py-2 px-2 mt-2 mb-0">
                                    <p class="m-0 fw-semibold">Disembunyikan oleh admin, jadi tidak bisa dipilih di lobby.</p>
                                    <p class="m-0 pack-hidden-reason">Alasan: {{ $pack['hiddenReason'] ?? '(tidak ada alasan)' }}</p>
                                    <p class="m-0 mt-1">Kamu boleh memperbaikinya lewat Edit. Pack tetap tersembunyi sampai admin memeriksanya lagi.</p>
                                </div>
                            @endif
                            @if ($pack['description'])
                                <p class="m-0 mt-1 small pack-desc-clamp" title="{{ $pack['description'] }}">{{ $pack['description'] }}</p>
                            @endif
                            <div class="d-flex flex-row gap-2 mt-2">
                                <a href="{{ route('manage-pack.edit', ['packId' => $pack['id']]) }}" class="btn btn-sm btn-outline-dark"><i class="bi bi-pencil pe-1"></i>Edit</a>
                                <form method="POST" action="{{ route('manage-pack.delete', ['packId' => $pack['id']]) }}" class="m-0 delete-pack-form" data-pack-name="{{ $pack['name'] }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash pe-1"></i>Hapus</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
@push('js')
<script>
    $(function() {
        $(".delete-pack-form").on('submit', function(event) {
            event.preventDefault();
            const form = this;
            const name = $(form).attr('data-pack-name');
            Swal.fire({
                title: 'Hapus pack ini?',
                // text (bukan html), karena nama pack diisi pemain
                text: `Pack "${name}" beserta semua gambarnya akan dihapus permanen dan tidak bisa dikembalikan.`,
                icon: 'warning',
                theme: 'bootstrap-5',
                showCancelButton: true,
                confirmButtonText: 'Ya, hapus',
                cancelButtonText: 'Batal',
                customClass: {
                    confirmButton: 'btn btn-danger',
                    cancelButton: 'btn btn-secondary',
                },
            }).then((answer) => {
                if (answer.isConfirmed) {
                    form.submit();
                }
            });
        });
    });
</script>
@endpush
