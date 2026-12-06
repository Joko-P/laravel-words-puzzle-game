@extends('admin.layout')
@section('page-title')
    Admin · Pack
@endsection
@push('css')
<style>
    .word-image {
        width: 100%;
        max-width: 11rem;
        aspect-ratio: 1 / 1;
        object-fit: cover;
        border-radius: 0.5rem;
        border: 1px solid var(--bs-border-color);
        background-color: var(--bs-white);
    }
    .word-desc {
        overflow-wrap: anywhere;
    }
    .word-desc a,
    .link-list a {
        word-break: break-all;
    }
</style>
@endpush
@section('admin-content')
<div class="d-flex flex-row flex-wrap align-items-center gap-2 mb-3">
    <a href="{{ $backUrl }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left pe-1"></i>Packs</a>
</div>

{{-- ===== Info pack ===== --}}
<div class="card mb-3 {{ $pack['hidden'] ? 'border-danger border-2' : 'border-dark-subtle' }}">
    <div class="card-body">
        <div class="d-flex flex-row align-items-start gap-3">
            @if ($pack['icon'] && $pack['icon']['url'])
                <a href="{{ $pack['icon']['url'] }}" target="_blank" rel="noopener" title="Buka ikon"><div class="pack-icon border" style="width: 4.5rem; height: 4.5rem;"><img src="{{ $pack['icon']['url'] }}" alt="Ikon pack"></div></a>
            @elseif ($pack['icon'])
                <div class="pack-icon" style="width: 4.5rem; height: 4.5rem; font-size: 2rem; color: {{ $pack['icon']['color'] }}; background-color: {{ $pack['icon']['background'] }};" aria-hidden="true">{{ $pack['icon']['letter'] }}</div>
            @else
                <div class="pack-icon bg-dark-subtle text-dark" style="width: 4.5rem; height: 4.5rem;" aria-hidden="true"><i class="bi bi-file-earmark-x fs-3"></i></div>
            @endif
            <div class="flex-grow-1 min-w-0">
                <h2 class="fs-4 fw-bold m-0 text-break">{{ $pack['name'] }}</h2>
                <div class="d-flex flex-row flex-wrap gap-1 my-1">
                    @if ($pack['hidden'])
                        <span class="badge text-bg-danger"><i class="bi bi-eye-slash-fill pe-1"></i>Disembunyikan</span>
                    @endif
                    @if ($pack['broken'] !== null)
                        <span class="badge text-bg-dark"><i class="bi bi-bug-fill pe-1"></i>Rusak</span>
                    @elseif ($pack['verified'])
                        <span class="badge text-bg-success"><i class="bi bi-patch-check-fill pe-1"></i>Terverifikasi</span>
                    @elseif (!$pack['hidden'])
                        <span class="badge text-bg-warning"><i class="bi bi-exclamation-triangle-fill pe-1"></i>Belum Diverifikasi</span>
                    @endif
                    <span class="badge text-bg-light border">{{ $pack['wordCount'] }} kata</span>
                </div>
                <p class="m-0 small text-muted text-break">
                    Id: <span class="font-monospace">{{ $pack['id'] }}</span>
                    ·
                    @if ($pack['manual'])
                        Ditulis manual{{ $pack['author'] ? ', author: ' . $pack['author'] : '' }}
                    @else
                        Dibuat oleh <span class="fw-semibold">{{ $pack['author'] ?? '-' }}</span>
                        @if ($pack['authorUsername'])
                            <a href="{{ route('admin.users', ['q' => '@' . $pack['authorUsername']]) }}">{{ '@' . $pack['authorUsername'] }}</a>
                        @endif
                        @if ($pack['authorMissing'])
                            <span class="text-danger">(akun sudah tidak ada)</span>
                        @endif
                    @endif
                </p>
                <p class="m-0 small text-muted">
                    @if ($pack['createdAt']) Dibuat {{ $pack['createdAt'] }} · @endif
                    Diubah {{ $pack['updatedAt'] ?? '-' }}
                </p>
                @if ($pack['description'])
                    <p class="m-0 mt-2 text-pre-line">{{ $pack['description'] }}</p>
                @endif
                @if (!empty($pack['tags']))
                    <div class="d-flex flex-row flex-wrap gap-1 mt-2">
                        @foreach ($pack['tags'] as $tag)
                            <span class="badge rounded-pill text-bg-secondary">{{ $tag }}</span>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        @if ($pack['hidden'])
            <div class="alert alert-danger small py-2 mt-3 mb-0">
                <p class="m-0 fw-semibold">
                    Disembunyikan{{ $pack['hiddenAt'] ? ' sejak ' . $pack['hiddenAt'] : '' }}. Tidak bisa dipilih di lobby oleh siapa pun.
                    @if ($pack['editedSinceHidden'])
                        <span class="badge text-bg-info ms-1"><i class="bi bi-pencil-fill pe-1"></i>Sudah diubah pembuatnya sejak disembunyikan</span>
                    @endif
                </p>
                <p class="m-0 text-pre-line">Alasan: {{ $pack['hiddenReason'] ?? '(tidak ada alasan)' }}</p>
            </div>
        @endif
        @if ($pack['broken'] !== null)
            <div class="alert alert-dark small py-2 mt-3 mb-0">
                <i class="bi bi-bug-fill pe-1"></i>Pack ini tidak bisa dimuat game: {{ $pack['broken'] }} Detailnya ada di <span class="font-monospace">storage/logs</span>.
            </div>
        @elseif ($pack['skippedWords'] > 0)
            <div class="alert alert-warning small py-2 mt-3 mb-0">
                <i class="bi bi-exclamation-triangle-fill pe-1"></i>{{ $pack['skippedWords'] }} kata di file ini dilewati game karena tidak valid (lihat <span class="font-monospace">storage/logs</span>), jadi tidak tampil di bawah.
            </div>
        @endif
    </div>

    {{-- ===== Aksi ===== --}}
    <div class="card-footer bg-white d-flex flex-row flex-wrap gap-2">
        @if ($pack['broken'] === null)
            @if ($pack['hidden'])
                <form method="POST" action="{{ route('admin.packs.unhide', ['packId' => $pack['id']]) }}" class="m-0">
                    @csrf
                    <button type="submit" class="btn btn-outline-dark"><i class="bi bi-eye pe-1"></i>Tampilkan Lagi</button>
                </form>
                <form method="POST" action="{{ route('admin.packs.verify', ['packId' => $pack['id']]) }}" class="m-0">
                    @csrf
                    <button type="submit" class="btn btn-success"><i class="bi bi-patch-check pe-1"></i>Verifikasi & Tampilkan</button>
                </form>
                <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#hidePackModal"><i class="bi bi-pencil pe-1"></i>Ubah Alasan</button>
            @else
                @if ($pack['verified'])
                    <form method="POST" action="{{ route('admin.packs.unverify', ['packId' => $pack['id']]) }}" class="m-0">
                        @csrf
                        <button type="submit" class="btn btn-outline-dark"><i class="bi bi-patch-minus pe-1"></i>Batalkan Verifikasi</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('admin.packs.verify', ['packId' => $pack['id']]) }}" class="m-0">
                        @csrf
                        <button type="submit" class="btn btn-success"><i class="bi bi-patch-check pe-1"></i>Verifikasi</button>
                    </form>
                @endif
                <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#hidePackModal"><i class="bi bi-eye-slash pe-1"></i>Sembunyikan</button>
            @endif
        @endif
        <form method="POST" action="{{ route('admin.packs.delete', ['packId' => $pack['id']]) }}" class="m-0 ms-auto" id="deletePackForm" data-pack-name="{{ $pack['name'] }}">
            @csrf
            <button type="submit" class="btn btn-danger"><i class="bi bi-trash pe-1"></i>Hapus</button>
        </form>
    </div>
</div>

{{-- ===== Kata - kata ===== --}}
@if (!empty($pack['words']))
    <div class="d-flex flex-row flex-wrap align-items-center gap-2 mb-2">
        <h3 class="fs-5 fw-bold m-0 me-auto">Kata - Kata <span class="fw-normal text-muted">({{ count($pack['words']) }})</span></h3>
        <input type="search" class="form-control form-control-sm border-dark-subtle" id="wordSearchInput" style="max-width: 18rem;" placeholder="Cari kata..." autocomplete="off">
    </div>
    <div class="d-flex flex-column gap-2">
        @foreach ($pack['words'] as $index => $word)
            <div class="card border-dark-subtle word-card" data-word="{{ strtolower($word['word']) }}">
                <div class="card-body py-2">
                    <div class="row g-3">
                        <div class="col-12 col-md-3">
                            <p class="m-0 small text-muted">#{{ $index + 1 }}</p>
                            <p class="m-0 fw-bold font-monospace fs-5 text-break">{{ $word['word'] }}</p>
                            @if ($word['imageUrl'])
                                <a href="{{ $word['imageUrl'] }}" target="_blank" rel="noopener" title="Buka gambar ukuran penuh">
                                    <img src="{{ $word['imageUrl'] }}" alt="Gambar {{ $word['word'] }}" class="word-image mt-1" loading="lazy">
                                </a>
                            @elseif ($word['imagePath'])
                                <p class="m-0 small text-danger">Gambar tidak ditemukan: <span class="font-monospace text-break">{{ $word['imagePath'] }}</span></p>
                            @else
                                <p class="m-0 small text-muted">Tanpa gambar</p>
                            @endif
                        </div>
                        <div class="col-12 col-md-4">
                            <p class="m-0 small fw-semibold text-muted">Petunjuk</p>
                            @if (empty($word['hints']))
                                <p class="m-0 small text-muted">Tanpa petunjuk</p>
                            @else
                                <ol class="m-0 ps-3 small">
                                    @foreach ($word['hints'] as $hint)
                                        <li class="text-break">
                                            {{ $hint['text'] }}
                                            <span class="badge text-bg-light border ms-1">
                                                {{ $hint['penalty'] === null ? $defaultPenalty . ' poin (default)' : ($hint['penalty'] === 0 ? 'gratis' : $hint['penalty'] . ' poin') }}
                                            </span>
                                        </li>
                                    @endforeach
                                </ol>
                            @endif
                        </div>
                        <div class="col-12 col-md-5">
                            <p class="m-0 small fw-semibold text-muted">Deskripsi</p>
                            @if ($word['descHtml'])
                                {{-- formatDescription() sudah meng-escape semuanya kecuali tag yang aman (sama dengan ringkasan game over) --}}
                                <div class="small word-desc">{!! $word['descHtml'] !!}</div>
                                @if (!empty($word['links']))
                                    <div class="small mt-1 p-2 rounded bg-body-tertiary link-list">
                                        <p class="m-0 fw-semibold"><i class="bi bi-link-45deg"></i> Link ({{ count($word['links']) }}):</p>
                                        <ul class="m-0 ps-3">
                                            @foreach ($word['links'] as $link)
                                                <li class="font-monospace">{{ $link }}</li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif
                            @else
                                <p class="m-0 small text-muted">Tanpa deskripsi</p>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
        <p class="text-center text-muted py-3 m-0 d-none" id="wordListEmpty">Tidak ada kata yang cocok.</p>
    </div>
@endif
@endsection
@push('modals')
@if ($pack['broken'] === null)
<div class="modal fade" id="hidePackModal" tabindex="-1" aria-labelledby="hidePackModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="{{ route('admin.packs.hide', ['packId' => $pack['id']]) }}">
                @csrf
                <div class="modal-header">
                    <h1 class="modal-title fs-5 fw-bold" id="hidePackModalLabel">{{ $pack['hidden'] ? 'Ubah Alasan' : 'Sembunyikan Pack' }}</h1>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body d-flex flex-column gap-2">
                    <p class="m-0 small">
                        Pack ini tidak akan bisa dipilih di lobby oleh siapa pun (verifikasinya juga dibatalkan).
                        @unless ($pack['manual'])
                            Pembuatnya akan melihat alasan di bawah di Pack Kataku dan boleh memperbaikinya, tapi pack tetap tersembunyi sampai kamu menampilkannya lagi.
                        @endunless
                    </p>
                    <div>
                        <label class="form-label mb-1 fw-semibold" for="hideReasonInput">Alasan</label>
                        <textarea class="form-control border-dark-subtle" id="hideReasonInput" name="reason" rows="4" maxlength="{{ $reasonMax }}" required
                            placeholder="Misal: Deskripsi kata nomor 3 berisi link ke situs yang mencurigakan.">{{ old('reason', $pack['hiddenReason'] ?? '') }}</textarea>
                        <p class="small text-muted m-0 mt-1">Maksimal {{ $reasonMax }} karakter, teks biasa.</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger"><i class="bi bi-eye-slash pe-1"></i>{{ $pack['hidden'] ? 'Simpan Alasan' : 'Sembunyikan' }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif
@endpush
@push('js')
<script>
    $(function() {
        $("#deletePackForm").on('submit', function(event) {
            event.preventDefault();
            const form = this;
            Swal.fire({
                title: 'Hapus pack ini?',
                // text (bukan html), karena nama pack bisa diisi pemain
                text: `Pack "${$(form).attr('data-pack-name')}" beserta gambarnya akan dihapus permanen dari disk dan tidak bisa dikembalikan. Pembuatnya tidak mendapat pesan apa pun.`,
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

        $("#wordSearchInput").on('input', function() {
            const query = $(this).val().toLowerCase().trim();
            let shown = 0;
            $(".word-card").each(function() {
                const match = query === '' || String($(this).attr('data-word')).includes(query);
                $(this).toggleClass('d-none', !match);
                shown += match ? 1 : 0;
            });
            $("#wordListEmpty").toggleClass('d-none', shown > 0);
        });

        @if ($errors->has('reason'))
            // Alasan kosong / terlalu panjang: buka lagi form-nya (pesan error-nya juga muncul sebagai popup)
            bootstrap.Modal.getOrCreateInstance(document.getElementById('hidePackModal')).show();
        @endif
    });
</script>
@endpush
