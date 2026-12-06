@extends('layouts.main-layout')
@section('page-title')
    {{ $packId ? 'Edit Pack' : 'Buat Pack Baru' }}
@endsection
@push('css')
<style>
    .pack-icon {
        width: 6rem;
        height: 6rem;
        flex-shrink: 0;
        border-radius: 50%;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        font-size: 2.8rem;
        line-height: 1;
        user-select: none;
    }
    .pack-icon img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    .image-box {
        position: relative;
        width: 100%;
        max-width: 9rem;
        aspect-ratio: 1 / 1;
        margin: 0 auto;
        border: 2px dashed var(--bs-border-color);
        border-radius: 0.5rem;
        background-color: var(--bs-light);
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
    }
    .image-box img {
        width: 100%;
        height: 100%;
        object-fit: contain;
        background-color: var(--bs-white);
    }
    .image-box .image-spinner {
        position: absolute;
    }
    .image-box.busy img {
        opacity: 0.35;
    }
    /* Input tag: badge per tag, lalu kotak ketik di belakangnya */
    .tag-input {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.25rem;
        cursor: text;
        min-height: calc(1.5em + 0.75rem + 2px);
    }
    .tag-input input {
        flex: 1 1 8rem;
        min-width: 6rem;
        border: 0;
        outline: 0;
        background: transparent;
    }
    .tag-chip .btn-close {
        font-size: 0.55em;
    }
    .word-row .card-header {
        min-width: 0;
    }
    .min-w-0 {
        min-width: 0;
    }
    .field-error {
        font-size: 0.8rem;
        color: var(--bs-danger);
    }
    .hint-penalty-input {
        max-width: 7.5rem;
    }
    .desc-preview {
        min-height: calc(2 * 1.5em + 0.75rem + 2px);
        cursor: text;
        overflow-wrap: anywhere;
    }
</style>
@endpush
@section('content')
<div class="w-100 px-2 px-md-4 py-2" style="max-width: 1100px;" id="packEditor">
    <div class="d-flex flex-row flex-wrap align-items-center gap-2 mb-3">
        <a href="{{ route('manage-pack.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left pe-1"></i>Pack Kataku</a>
        <button type="button" class="btn btn-dark fw-bold ms-auto save-pack-button"><i class="bi bi-floppy pe-1"></i>Simpan Pack</button>
    </div>

    @if (!$imagesAvailable)
        <div class="alert alert-warning small py-2">
            <i class="bi bi-exclamation-triangle-fill pe-1"></i>
            Unggah gambar sedang tidak tersedia, karena ekstensi PHP <span class="font-monospace">gd</span> belum aktif di server. Pack tetap bisa disimpan tanpa gambar baru.
        </div>
    @endif
    @if ($initial && $initial['hidden'])
        <div class="alert alert-danger small py-2">
            <p class="m-0 fw-semibold"><i class="bi bi-eye-slash-fill pe-1"></i>Pack ini disembunyikan oleh admin, jadi tidak bisa dipilih di lobby.</p>
            <p class="m-0" style="white-space: pre-line; overflow-wrap: anywhere;">Alasan: {{ $initial['hiddenReason'] ?? '(tidak ada alasan)' }}</p>
            <p class="m-0 mt-1">Perbaiki sesuai alasan di atas lalu simpan. Pack tetap tersembunyi sampai admin memeriksanya lagi dan menampilkannya.</p>
        </div>
    @endif
    @if ($initial && $initial['verified'])
        <div class="alert alert-info small py-2">
            <i class="bi bi-info-circle pe-1"></i>
            Pack ini sudah terverifikasi. Kalau disimpan, statusnya kembali <span class="fw-semibold">Belum Diverifikasi</span> sampai admin memeriksanya lagi.
        </div>
    @endif

    {{-- ===== Info pack ===== --}}
    <div class="card border-dark-subtle mb-3">
        <div class="card-header fw-bold bg-secondary-subtle">Info Pack</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-12 col-md-3 d-flex flex-column align-items-center gap-2 text-center">
                    <div class="position-relative">
                        <div class="pack-icon border" id="packIconPreview" aria-hidden="true"></div>
                        <div class="spinner-border position-absolute top-50 start-50 translate-middle d-none" id="packIconSpinner" role="status"></div>
                    </div>
                    <div class="d-flex flex-row gap-1">
                        <label class="btn btn-sm btn-outline-dark mb-0 @if (!$imagesAvailable) disabled @endif">
                            <i class="bi bi-upload pe-1"></i>Pilih Ikon
                            <input type="file" class="d-none" id="packIconInput" accept="image/jpeg,image/png,image/webp,image/gif" @disabled(!$imagesAvailable)>
                        </label>
                        <button type="button" class="btn btn-sm btn-outline-danger d-none" id="packIconRemove" title="Hapus ikon"><i class="bi bi-x-lg"></i></button>
                    </div>
                    <div class="field-error d-none" data-error-for="icon"></div>
                    <p class="small text-muted m-0">
                        Opsional. Tanpa gambar, ikonnya huruf pertama nama pack{{ $packId ? '' : ', dengan warna acak yang dipilih saat pack pertama kali disimpan' }}.
                    </p>
                </div>
                <div class="col-12 col-md-9 d-flex flex-column gap-3">
                    <div>
                        <label class="form-label mb-1 fw-semibold" for="packNameInput">Nama Pack <span class="text-danger">*</span></label>
                        <input type="text" class="form-control border-dark-subtle" id="packNameInput" maxlength="{{ $limits['nameMax'] }}" placeholder="Misal: Band Indonesia 90-an" autocomplete="off">
                        <div class="field-error d-none" data-error-for="name"></div>
                    </div>
                    <div>
                        <label class="form-label mb-1 fw-semibold" for="packDescriptionInput">Deskripsi <span class="text-danger">*</span></label>
                        <textarea class="form-control border-dark-subtle" id="packDescriptionInput" rows="3" maxlength="{{ $limits['descriptionMax'] }}" placeholder="Pack ini berisi tentang apa? Tampil di lobby saat host memilih pack."></textarea>
                        <div class="d-flex flex-row">
                            <div class="field-error d-none" data-error-for="description"></div>
                            <div class="small text-muted ms-auto" id="packDescriptionCounter"></div>
                        </div>
                    </div>
                    <div>
                        <label class="form-label mb-1 fw-semibold" for="packTagInput">Tag <span class="text-muted fw-normal">(opsional)</span></label>
                        <div class="form-control border-dark-subtle tag-input" id="packTagsBox">
                            <input type="text" id="packTagInput" maxlength="{{ $limits['tagMax'] }}" autocomplete="off">
                        </div>
                        <div class="form-text m-0">Tekan Enter atau koma untuk menambah tag. Maksimal {{ $limits['tagsMax'] }} tag, masing-masing {{ $limits['tagMax'] }} karakter. Dipakai untuk pencarian pack di lobby.</div>
                        <div class="field-error d-none" data-error-for="tags"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- ===== Kata - kata ===== --}}
    <div class="card border-dark-subtle mb-3">
        <div class="card-header bg-secondary-subtle d-flex flex-row flex-wrap align-items-center gap-2">
            <span class="fw-bold">Kata - Kata</span>
            <span class="small" id="wordCountInfo"></span>
        </div>
        <div class="card-body">
            <ul class="small text-muted ps-3 mb-3">
                <li>Kata hanya boleh berisi huruf A-Z, angka 0-9 dan spasi, maksimal {{ $limits['wordMax'] }} karakter, dan setiap kata (dipisah spasi) maksimal {{ $limits['wordPartMax'] }} huruf. Minimal {{ $limits['wordsMin'] }} kata, maksimal {{ $limits['wordsMax'] }}.</li>
                <li>Petunjuk (maksimal {{ $limits['hintsMax'] }}) dibuka berurutan, jadi tulis dari yang paling samar. Harga kosong = harga bawaan ({{ $limits['defaultHintPenalty'] }} poin), 0 = gratis.</li>
                <li>Deskripsi boleh memakai <code>&lt;b&gt;</code>, <code>&lt;i&gt;</code>, <code>&lt;u&gt;</code>, <code>&lt;s&gt;</code>, <code>&lt;br&gt;</code> dan link <code>&lt;a href='https://...'&gt;teks&lt;/a&gt;</code>. Tombol <span class="fw-semibold">Pratinjau</span> menampilkannya persis seperti di ringkasan akhir game.</li>
                <li>Gambar (opsional) diperkecil otomatis menjadi maksimal {{ $limits['imageSide'] }} px dan disimpan sebagai JPG. Gambar baru benar-benar tersimpan setelah pack disimpan.</li>
            </ul>
            <div class="field-error d-none mb-2" data-error-for="words"></div>
            <div id="wordRows"></div>
            <button type="button" class="btn btn-outline-dark w-100 fw-bold" id="addWordButton"><i class="bi bi-plus-lg pe-1"></i>Tambah Kata</button>
        </div>
    </div>

    <div class="d-flex flex-row justify-content-end gap-2 mb-3">
        <a href="{{ route('manage-pack.index') }}" class="btn btn-secondary">Batal</a>
        <button type="button" class="btn btn-dark fw-bold save-pack-button"><i class="bi bi-floppy pe-1"></i>Simpan Pack</button>
    </div>
</div>

<template id="wordRowTemplate">
    <div class="card border-dark-subtle mb-2 word-row">
        <div class="card-header d-flex flex-row align-items-center gap-2 py-1">
            <span class="fw-bold word-number"></span>
            <span class="small text-muted text-truncate font-monospace min-w-0 word-preview"></span>
            <button type="button" class="btn btn-sm btn-outline-danger ms-auto remove-word-button" title="Hapus kata ini"><i class="bi bi-trash"></i><span class="d-none d-sm-inline ps-1">Hapus</span></button>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-12 col-md-3 text-center">
                    <div class="small mb-1">Gambar <span class="text-muted">(opsional)</span></div>
                    <div class="image-box">
                        <i class="bi bi-image text-muted fs-2 image-placeholder"></i>
                        <img class="d-none image-preview" alt="">
                        <div class="spinner-border spinner-border-sm d-none image-spinner" role="status"></div>
                    </div>
                    <div class="d-flex flex-row gap-1 mt-1 justify-content-center">
                        <label class="btn btn-sm btn-outline-dark mb-0 image-pick-label">
                            <i class="bi bi-upload pe-1"></i>Pilih
                            <input type="file" class="d-none word-image-input" accept="image/jpeg,image/png,image/webp,image/gif">
                        </label>
                        <button type="button" class="btn btn-sm btn-outline-danger d-none word-image-remove" title="Hapus gambar"><i class="bi bi-x-lg"></i></button>
                    </div>
                    <div class="field-error d-none" data-error="image"></div>
                </div>
                <div class="col-12 col-md-9 d-flex flex-column gap-2">
                    <div>
                        <label class="small mb-1">Kata / Kalimat <span class="text-danger">*</span></label>
                        <input type="text" class="form-control border-dark-subtle font-monospace fw-bold text-uppercase word-input" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="Misal: PENGGARIS BESI">
                        <div class="d-flex flex-row gap-2">
                            <div class="field-error d-none" data-error="word"></div>
                            <div class="small text-muted ms-auto word-counter"></div>
                        </div>
                    </div>
                    <div>
                        <div class="d-flex flex-row flex-wrap align-items-end gap-1 mb-1">
                            <label class="small">Deskripsi <span class="text-muted">(opsional, tampil di ringkasan akhir game)</span></label>
                            <div class="btn-group btn-group-sm ms-auto" role="group" aria-label="Mode deskripsi">
                                <button type="button" class="btn btn-outline-secondary active desc-edit-button" aria-pressed="true"><i class="bi bi-pencil pe-1"></i>Edit</button>
                                <button type="button" class="btn btn-outline-secondary desc-preview-button" aria-pressed="false"><i class="bi bi-eye pe-1"></i>Pratinjau</button>
                            </div>
                        </div>
                        <textarea class="form-control border-dark-subtle word-desc-input" rows="2"></textarea>
                        {{-- Diisi HTML dari server (WordsList::formatDescription), sama persis dengan ringkasan game over --}}
                        <div class="form-control border-dark-subtle d-none desc-preview" title="Klik untuk kembali mengedit"></div>
                        <div class="field-error d-none" data-error="desc"></div>
                    </div>
                    <div>
                        <div class="small mb-1">Petunjuk <span class="text-muted">(opsional, dari yang paling samar)</span></div>
                        <div class="d-flex flex-column gap-1 hint-rows"></div>
                        <div class="field-error d-none" data-error="hints"></div>
                        <button type="button" class="btn btn-sm btn-outline-secondary mt-1 add-hint-button"><i class="bi bi-plus-lg pe-1"></i>Tambah Petunjuk</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<template id="hintRowTemplate">
    <div class="hint-row">
        <div class="input-group input-group-sm">
            <span class="input-group-text hint-number"></span>
            <input type="text" class="form-control border-dark-subtle hint-text-input" placeholder="Isi petunjuk" autocomplete="off">
            <input type="number" class="form-control border-dark-subtle hint-penalty-input" min="0" step="1" inputmode="numeric">
            <button type="button" class="btn btn-outline-danger remove-hint-button" title="Hapus petunjuk ini"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="field-error d-none" data-error="text"></div>
        <div class="field-error d-none" data-error="penalty"></div>
    </div>
</template>
@endsection
@push('js')
<script>
    $(function() {
        const LIMITS = {{ Js::from($limits) }};
        const IMAGES_AVAILABLE = {{ Js::from($imagesAvailable) }};
        const INITIAL = {{ Js::from($initial) }};
        const URLS = {
            save: {{ Js::from($saveUrl) }},
            upload: {{ Js::from(route('manage-pack.upload-image')) }},
            discard: {{ Js::from(route('manage-pack.discard-image')) }},
            csrf: {{ Js::from(route('manage-pack.csrf-token')) }},
            preview: {{ Js::from(route('manage-pack.preview-description')) }},
        };
        let csrfToken = {{ Js::from(csrf_token()) }};
        let dirty = false;
        let pendingUploads = 0;
        let saving = false;

        const editor = $("#packEditor");
        const wordRows = $("#wordRows");
        const nameInput = $("#packNameInput");
        const descriptionInput = $("#packDescriptionInput");

        function markDirty() {
            dirty = true;
        }
        editor.on('input change', 'input, textarea', markDirty);
        // Peringatan kalau halaman ditutup / pindah sebelum disimpan
        window.addEventListener('beforeunload', function(event) {
            if (dirty) {
                event.preventDefault();
                event.returnValue = '';
            }
        });

        function alertBox(icon, title, text) {
            return Swal.fire({
                icon, title, text,
                theme: 'bootstrap-5',
                customClass: { confirmButton: 'btn btn-primary' },
            });
        }

        // ===== Request ke server (token CSRF diperbarui sekali kalau sesi sempat habis) =====

        class RequestError extends Error {
            constructor(message, data = null) {
                super(message);
                this.data = data;
            }
        }

        async function refreshCsrf() {
            const response = await fetch(URLS.csrf, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
            if (response.redirected || !response.ok) {
                throw new RequestError('Kamu sudah tidak masuk akun. Buka main menu di tab baru, masuk lagi, lalu kembali ke tab ini dan simpan ulang.');
            }
            csrfToken = (await response.json()).token;
        }

        async function request(url, options, retried = false) {
            const headers = Object.assign({
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            }, options.headers || {});

            let response;
            try {
                response = await fetch(url, Object.assign({}, options, { headers, credentials: 'same-origin' }));
            } catch (error) {
                throw new RequestError('Tidak bisa terhubung ke server. Periksa koneksi, lalu coba lagi.');
            }

            if (response.status === 419 && !retried) {
                await refreshCsrf();
                return request(url, options, true);
            }
            // Middleware auth mengalihkan ke main menu kalau sudah tidak masuk akun
            if (response.redirected || response.status === 401) {
                throw new RequestError('Kamu sudah tidak masuk akun. Buka main menu di tab baru, masuk lagi, lalu kembali ke tab ini dan simpan ulang.');
            }
            if (response.status === 429) {
                throw new RequestError('Terlalu banyak permintaan dalam waktu singkat. Tunggu sebentar, lalu coba lagi.');
            }

            let data = null;
            try {
                data = await response.json();
            } catch (error) {
                data = null;
            }
            if (!response.ok) {
                throw new RequestError(data?.error || `Terjadi kesalahan di server (${response.status}). Coba lagi.`, data);
            }
            return data || {};
        }

        // ===== Gambar: diunggah begitu dipilih, server mengembalikan token + pratinjau =====

        // Perkecil dulu di browser (sisi terpanjang 1024 px, sesuai orientasi foto), supaya unggahan cepat dan
        // tidak terkena batas ukuran file PHP. Server tetap memproses ulang. Kalau gagal, file aslinya yang dikirim.
        async function shrinkImage(file) {
            if (typeof createImageBitmap !== 'function') {
                return null;
            }
            const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
            const scale = Math.min(1, 1024 / Math.max(bitmap.width, bitmap.height));
            const canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(bitmap.width * scale));
            canvas.height = Math.max(1, Math.round(bitmap.height * scale));
            const context = canvas.getContext('2d');
            context.fillStyle = '#FFFFFF';
            context.fillRect(0, 0, canvas.width, canvas.height);
            context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
            if (bitmap.close) {
                bitmap.close();
            }
            return await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.9));
        }

        async function uploadImage(file) {
            if (!IMAGES_AVAILABLE) {
                throw new RequestError('Unggah gambar sedang tidak tersedia di server ini.');
            }
            let blob = null;
            try {
                blob = await shrinkImage(file);
            } catch (error) {
                blob = null;
            }
            blob ||= file;
            if (blob.size > LIMITS.maxUploadBytes) {
                throw new RequestError(`Gambar terlalu besar. Maksimal ${LIMITS.maxUploadLabel}.`);
            }

            const data = new FormData();
            data.append('image', blob, blob === file ? file.name : 'gambar.jpg');
            return request(URLS.upload, { method: 'POST', body: data });
        }

        // Gambar sementara yang tidak jadi dipakai. Kalau gagal tidak apa-apa: server menghapusnya sendiri nanti.
        function discardToken(token) {
            if (!token) {
                return;
            }
            const body = new FormData();
            body.append('token', token);
            request(URLS.discard, { method: 'POST', body }).catch(() => {});
        }

        /**
         * Satu tempat gambar (ikon pack atau gambar kata). Kalau gambar diganti selagi yang sebelumnya masih
         * diunggah, hasil yang lama dibuang (seq), jadi yang terpakai selalu pilihan terakhir.
         */
        function createImageSlot(options) {
            const slot = { action: options.initialUrl ? 'keep' : 'none', token: null, seq: 0 };

            function setRemovable() {
                options.removeButton.toggleClass('d-none', slot.action === 'none');
            }
            options.show(options.initialUrl || null);
            setRemovable();

            options.input.on('change', async function() {
                const file = this.files[0];
                this.value = '';
                if (!file) {
                    return;
                }

                const mySeq = ++slot.seq;
                options.error('');
                options.busy(true);
                pendingUploads++;
                try {
                    const result = await uploadImage(file);
                    if (mySeq !== slot.seq) {
                        discardToken(result.token);
                        return;
                    }
                    if (slot.action === 'upload') {
                        discardToken(slot.token);
                    }
                    slot.action = 'upload';
                    slot.token = result.token;
                    options.show(result.preview);
                    setRemovable();
                    markDirty();
                } catch (error) {
                    if (mySeq === slot.seq) {
                        options.error(error.message);
                    }
                } finally {
                    pendingUploads--;
                    if (mySeq === slot.seq) {
                        options.busy(false);
                    }
                }
            });

            options.removeButton.on('click', function() {
                slot.seq++;
                if (slot.action === 'upload') {
                    discardToken(slot.token);
                }
                slot.action = 'none';
                slot.token = null;
                options.show(null);
                options.busy(false);
                options.error('');
                setRemovable();
                markDirty();
            });

            slot.payload = () => slot.action === 'upload' ? { action: 'upload', token: slot.token } : { action: slot.action };
            slot.isUploading = () => options.isBusy();
            slot.destroy = function() {
                slot.seq++;
                if (slot.action === 'upload') {
                    discardToken(slot.token);
                }
            };
            return slot;
        }

        function showFieldError(target, message) {
            if (message) {
                const current = target.text();
                target.text(current ? `${current} ${message}` : message).removeClass('d-none');
            } else {
                target.text('').addClass('d-none');
            }
        }

        // ===== Ikon pack =====

        const iconPreview = $("#packIconPreview");
        const iconColors = INITIAL?.icon ? { color: INITIAL.icon.color, background: INITIAL.icon.background } : { color: '#FFFFFF', background: '#6C757D' };
        let iconUrl = INITIAL?.icon?.url || null;

        function iconLetter() {
            const match = nameInput.val().match(/[\p{L}\p{N}]/u);
            return match ? match[0].toUpperCase() : '?';
        }
        function renderIcon() {
            iconPreview.empty().css({ color: '', backgroundColor: '' });
            if (iconUrl) {
                iconPreview.append($("<img>").attr({ src: iconUrl, alt: '' }));
            } else {
                iconPreview.css({ color: iconColors.color, backgroundColor: iconColors.background }).text(iconLetter());
            }
        }
        let iconBusy = false;
        const iconSlot = createImageSlot({
            initialUrl: iconUrl,
            input: $("#packIconInput"),
            removeButton: $("#packIconRemove"),
            show(url) {
                iconUrl = url;
                renderIcon();
            },
            busy(state) {
                iconBusy = state;
                $("#packIconSpinner").toggleClass('d-none', !state);
            },
            isBusy: () => iconBusy,
            error(message) {
                showFieldError($('[data-error-for="icon"]').text(''), message);
            },
        });
        nameInput.on('input', function() {
            if (!iconUrl) {
                renderIcon();
            }
        });

        // ===== Deskripsi pack =====

        function updateDescriptionCounter() {
            $("#packDescriptionCounter").text(`${descriptionInput.val().length}/${LIMITS.descriptionMax}`);
        }
        descriptionInput.on('input', updateDescriptionCounter);

        // ===== Tag: Enter atau koma menambah tag sebagai badge =====

        const tagsBox = $("#packTagsBox");
        const tagInput = $("#packTagInput");
        let tags = [];

        function renderTags() {
            tagsBox.find('.tag-chip').remove();
            tags.forEach(function(tag, index) {
                const remove = $("<button>").attr({ type: 'button', 'aria-label': `Hapus tag ${tag}` }).addClass("btn-close btn-close-white")
                    .on('click', function(event) {
                        event.stopPropagation();
                        tags.splice(index, 1);
                        renderTags();
                        markDirty();
                    });
                $("<span>").addClass("badge rounded-pill text-bg-dark d-inline-flex align-items-center gap-1 tag-chip")
                    .append($("<span>").text(tag), remove)
                    .insertBefore(tagInput);
            });
            const full = tags.length >= LIMITS.tagsMax;
            tagInput.prop('disabled', full).attr('placeholder', full ? 'Tag sudah penuh' : (tags.length ? 'Tambah tag...' : 'Ketik tag, lalu Enter'));
        }

        function addTags(text) {
            const tagError = $('[data-error-for="tags"]');
            text.split(',').forEach(function(raw) {
                const tag = raw.trim().replace(/\s+/g, ' ').slice(0, LIMITS.tagMax);
                if (tag === '') {
                    return;
                }
                if (tags.length >= LIMITS.tagsMax) {
                    showFieldError(tagError.text(''), `Maksimal ${LIMITS.tagsMax} tag.`);
                    return;
                }
                if (!tags.some((existing) => existing.toLowerCase() === tag.toLowerCase())) {
                    tags.push(tag);
                    markDirty();
                }
            });
            renderTags();
        }

        tagInput.on('keydown', function(event) {
            if (event.key === 'Enter' || event.key === ',') {
                event.preventDefault();
                addTags(tagInput.val());
                tagInput.val('');
            } else if (event.key === 'Backspace' && tagInput.val() === '' && tags.length) {
                tags.pop();
                renderTags();
                markDirty();
            }
        });
        // Keyboard HP sering tidak mengirim event keydown untuk koma, jadi dicek juga dari isinya (termasuk tempel teks)
        tagInput.on('input', function() {
            const value = tagInput.val();
            if (value.includes(',')) {
                const parts = value.split(',');
                const rest = parts.pop();
                addTags(parts.join(','));
                tagInput.val(rest);
            }
        });
        tagInput.on('blur', function() {
            if (tagInput.val().trim() !== '') {
                addTags(tagInput.val());
                tagInput.val('');
            }
        });
        tagsBox.on('click', () => tagInput.trigger('focus'));

        // ===== Baris kata =====

        function rowHasContent(row) {
            return row.find('.word-input').val().trim() !== ''
                || row.find('.word-desc-input').val().trim() !== ''
                || row.data('imageSlot').payload().action !== 'none'
                || row.find('.hint-text-input').toArray().some((input) => input.value.trim() !== '');
        }

        function renumberWords() {
            const rows = wordRows.children('.word-row');
            rows.each(function(index) {
                $(this).find('.word-number').text(`#${index + 1}`);
            });
            const count = rows.length;
            $("#wordCountInfo")
                .text(`${count} / ${LIMITS.wordsMax} kata` + (count < LIMITS.wordsMin ? ` (minimal ${LIMITS.wordsMin})` : ''))
                .toggleClass('text-danger fw-semibold', count < LIMITS.wordsMin)
                .toggleClass('text-muted', count >= LIMITS.wordsMin);
            $("#addWordButton").prop('disabled', count >= LIMITS.wordsMax);
        }

        function renumberHints(row) {
            const hints = row.find('.hint-row');
            hints.each(function(index) {
                $(this).find('.hint-number').text(index + 1);
            });
            row.find('.add-hint-button').prop('disabled', hints.length >= LIMITS.hintsMax);
        }

        // Cek ringan saat mengetik (aturan yang sama dicek lagi di server)
        function checkWord(row) {
            const input = row.find('.word-input');
            const word = input.val().trim().replace(/\s+/g, ' ');
            row.find('.word-preview').text(word);
            row.find('.word-counter').text(`${input.val().length}/${LIMITS.wordMax}`);

            let message = '';
            if (word !== '' && !/^[A-Z0-9 ]+$/.test(word)) {
                message = 'Hanya huruf A-Z, angka 0-9 dan spasi.';
            } else if (word.split(' ').some((part) => part.length > LIMITS.wordPartMax)) {
                message = `Setiap kata (dipisah spasi) maksimal ${LIMITS.wordPartMax} huruf.`;
            }
            showFieldError(row.find('[data-error="word"]').text(''), message);
            input.toggleClass('is-invalid', message !== '');
        }

        function addHintRow(row, hint) {
            const hintRow = $($.parseHTML($("#hintRowTemplate").html().trim()));
            hintRow.find('.hint-text-input').attr('maxlength', LIMITS.hintMax).val(hint?.text ?? '');
            hintRow.find('.hint-penalty-input')
                .attr({
                    max: LIMITS.hintPenaltyMax,
                    placeholder: `Harga: ${LIMITS.defaultHintPenalty}`,
                    title: `Harga petunjuk dalam poin. Kosongkan untuk harga bawaan (${LIMITS.defaultHintPenalty}), 0 = gratis.`,
                })
                .val(hint?.penalty ?? '');
            hintRow.find('.remove-hint-button').on('click', function() {
                hintRow.remove();
                renumberHints(row);
                markDirty();
            });
            row.find('.hint-rows').append(hintRow);
            renumberHints(row);
            return hintRow;
        }

        function addWordRow(data, focus) {
            const row = $($.parseHTML($("#wordRowTemplate").html().trim()));
            row.data('wordId', data?.id ?? null);

            const wordInput = row.find('.word-input').attr('maxlength', LIMITS.wordMax).val(data?.word ?? '');
            row.find('.word-desc-input').attr('maxlength', LIMITS.wordDescMax).val(data?.desc ?? '');

            const box = row.find('.image-box');
            if (!IMAGES_AVAILABLE) {
                row.find('.image-pick-label').addClass('disabled').find('input').prop('disabled', true);
            }
            const slot = createImageSlot({
                initialUrl: data?.imageUrl ?? null,
                input: row.find('.word-image-input'),
                removeButton: row.find('.word-image-remove'),
                show(url) {
                    box.find('.image-preview').toggleClass('d-none', !url).attr('src', url || '');
                    box.find('.image-placeholder').toggleClass('d-none', !!url);
                },
                busy(state) {
                    box.toggleClass('busy', state);
                    box.find('.image-spinner').toggleClass('d-none', !state);
                },
                isBusy: () => box.hasClass('busy'),
                error(message) {
                    showFieldError(row.find('[data-error="image"]').text(''), message);
                },
            });
            row.data('imageSlot', slot);

            // Deskripsi: Edit / Pratinjau. Pratinjau dibuat server, supaya sama persis dengan ringkasan game over
            // dan masalahnya (tag tidak boleh, link mencurigakan) langsung terlihat sebelum disimpan.
            const descInput = row.find('.word-desc-input');
            const descPreview = row.find('.desc-preview');
            const descError = row.find('[data-error="desc"]');
            let previewSeq = 0;
            function setDescMode(preview, focus = true) {
                row.find('.desc-edit-button').toggleClass('active', !preview).attr('aria-pressed', String(!preview));
                row.find('.desc-preview-button').toggleClass('active', preview).attr('aria-pressed', String(preview));
                descInput.toggleClass('d-none', preview);
                descPreview.toggleClass('d-none', !preview);
                if (!preview) {
                    previewSeq++;
                    if (focus) {
                        descInput.trigger('focus');
                    }
                }
            }
            row.data('setDescMode', setDescMode);
            row.find('.desc-edit-button').on('click', () => setDescMode(false));
            row.find('.desc-preview-button').on('click', async function() {
                setDescMode(true);
                const mySeq = ++previewSeq;
                descPreview.empty().append(
                    $("<span>").addClass("spinner-border spinner-border-sm me-2"),
                    $("<span>").addClass("text-muted").text('Memuat pratinjau...')
                );
                try {
                    const body = new FormData();
                    body.append('desc', descInput.val());
                    const result = await request(URLS.preview, { method: 'POST', body });
                    if (mySeq !== previewSeq) {
                        return;
                    }
                    descPreview.empty();
                    if (result.html) {
                        // HTML dari WordsList::formatDescription(): semua sudah di-escape kecuali tag sederhana & link http(s)
                        descPreview.html(result.html);
                        descPreview.find('a').attr({ target: '_blank', rel: 'noopener noreferrer' });
                    } else {
                        descPreview.append($("<span>").addClass("text-muted fst-italic").text('Belum ada deskripsi.'));
                    }
                    showFieldError(descError.text(''), result.problem || '');
                    descInput.toggleClass('is-invalid', !!result.problem);
                } catch (error) {
                    if (mySeq === previewSeq) {
                        descPreview.empty().append($("<span>").addClass("text-danger").text(error.message));
                    }
                }
            });
            // Klik di pratinjau = kembali mengedit, kecuali yang diklik link (untuk mengecek link-nya)
            descPreview.on('click', function(event) {
                if (!$(event.target).closest('a').length) {
                    setDescMode(false);
                }
            });

            // Pack baru: 1 baris petunjuk kosong. Pack lama: petunjuknya sendiri (boleh tidak ada).
            (data ? data.hints : [null]).forEach((hint) => addHintRow(row, hint));

            wordInput.on('input', function() {
                // Langsung huruf besar, posisi kursor dipertahankan
                const start = this.selectionStart;
                const end = this.selectionEnd;
                this.value = this.value.toUpperCase();
                this.setSelectionRange(start, end);
                checkWord(row);
            });
            row.find('.add-hint-button').on('click', function() {
                addHintRow(row, null).find('.hint-text-input').trigger('focus');
                markDirty();
            });
            row.find('.remove-word-button').on('click', function() {
                const remove = function() {
                    slot.destroy();
                    row.remove();
                    renumberWords();
                    markDirty();
                };
                if (!rowHasContent(row)) {
                    remove();
                    return;
                }
                Swal.fire({
                    title: 'Hapus kata ini?',
                    text: 'Kata, deskripsi, gambar dan petunjuknya ikut terhapus dari form.',
                    icon: 'warning',
                    theme: 'bootstrap-5',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, hapus',
                    cancelButtonText: 'Batal',
                    customClass: { confirmButton: 'btn btn-danger', cancelButton: 'btn btn-secondary' },
                }).then((answer) => {
                    if (answer.isConfirmed) {
                        remove();
                    }
                });
            });

            wordRows.append(row);
            checkWord(row);
            renumberWords();
            if (focus) {
                row[0].scrollIntoView({ block: 'center', behavior: 'smooth' });
                wordInput.trigger('focus');
            }
            return row;
        }

        $("#addWordButton").on('click', function() {
            if (wordRows.children('.word-row').length < LIMITS.wordsMax) {
                addWordRow(null, true);
                markDirty();
            }
        });

        // ===== Simpan =====

        function collectPayload() {
            if (tagInput.val().trim() !== '') {
                addTags(tagInput.val());
                tagInput.val('');
            }

            const words = wordRows.children('.word-row').toArray().map(function(element) {
                const row = $(element);
                // Baris petunjuk yang benar-benar kosong dilewati; urutannya dicatat untuk menandai error
                const sentHints = row.find('.hint-row').toArray().filter(function(hintElement) {
                    const hint = $(hintElement);
                    return hint.find('.hint-text-input').val().trim() !== '' || hint.find('.hint-penalty-input').val().trim() !== '';
                });
                row.data('sentHints', sentHints);

                return {
                    id: row.data('wordId'),
                    word: row.find('.word-input').val(),
                    desc: row.find('.word-desc-input').val(),
                    image: row.data('imageSlot').payload(),
                    hints: sentHints.map(function(hintElement) {
                        const hint = $(hintElement);
                        const penalty = hint.find('.hint-penalty-input').val().trim();
                        return {
                            text: hint.find('.hint-text-input').val(),
                            penalty: penalty === '' ? null : (/^\d+$/.test(penalty) ? Number(penalty) : penalty),
                        };
                    }),
                };
            });

            return {
                name: nameInput.val(),
                description: descriptionInput.val(),
                tags: tags.slice(),
                icon: iconSlot.payload(),
                words,
            };
        }

        function clearErrors() {
            editor.find('.field-error').text('').addClass('d-none');
            editor.find('.is-invalid').removeClass('is-invalid');
        }

        // Error dari server, key-nya posisi di form: "name", "tags.2", "words.3.word", "words.0.hints.1.penalty", ...
        function applyErrors(errors) {
            let first = null;
            const rows = wordRows.children('.word-row');

            Object.entries(errors).forEach(function([key, message]) {
                const parts = key.split('.');
                let target = $();
                let input = $();

                if (parts[0] === 'words' && parts.length > 2) {
                    const row = rows.eq(Number(parts[1]));
                    if (parts[2] === 'hints' && parts.length > 4) {
                        const hint = $((row.data('sentHints') || [])[Number(parts[3])]);
                        target = hint.find(`[data-error="${parts[4]}"]`);
                        input = hint.find(parts[4] === 'penalty' ? '.hint-penalty-input' : '.hint-text-input');
                    } else {
                        if (parts[2] === 'desc') {
                            row.data('setDescMode')(false, false);
                        }
                        target = row.find(`[data-error="${parts[2]}"]`);
                        input = row.find({ word: '.word-input', desc: '.word-desc-input' }[parts[2]] || '.no-input');
                    }
                } else {
                    target = $(`[data-error-for="${parts[0]}"]`);
                    input = $({ name: '#packNameInput', description: '#packDescriptionInput', tags: '#packTagsBox' }[parts[0]] || '.no-input');
                }

                showFieldError(target, message);
                input.addClass('is-invalid');
                first ??= target.length ? target : null;
            });

            if (first) {
                first.closest('.word-row, .card')[0]?.scrollIntoView({ block: 'center', behavior: 'smooth' });
            }
        }

        // Tanda error hilang begitu isiannya diubah
        editor.on('input', '.is-invalid', function() {
            if (!$(this).hasClass('word-input')) {
                $(this).removeClass('is-invalid');
            }
        });

        function setSaving(state) {
            saving = state;
            $(".save-pack-button").prop('disabled', state)
                .html(state ? '<span class="spinner-border spinner-border-sm me-1"></span>Menyimpan...' : '<i class="bi bi-floppy pe-1"></i>Simpan Pack');
        }

        $(".save-pack-button").on('click', async function() {
            if (saving) {
                return;
            }
            if (pendingUploads > 0) {
                alertBox('info', 'Tunggu sebentar', 'Masih ada gambar yang sedang diunggah. Simpan lagi setelah selesai.');
                return;
            }

            clearErrors();
            const payload = collectPayload();
            setSaving(true);
            try {
                const result = await request(URLS.save, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload),
                });
                dirty = false;
                window.location.href = result.redirect;
            } catch (error) {
                setSaving(false);
                if (error.data?.errors) {
                    applyErrors(error.data.errors);
                    alertBox('error', 'Belum bisa disimpan', `${error.message} Bagian yang salah sudah ditandai merah.`);
                } else {
                    alertBox('error', 'Gagal menyimpan', error.message);
                }
            }
        });

        // ===== Isi awal =====

        if (INITIAL) {
            nameInput.val(INITIAL.name);
            descriptionInput.val(INITIAL.description);
            tags = INITIAL.tags.slice(0, LIMITS.tagsMax);
            INITIAL.words.forEach((word) => addWordRow(word, false));
        } else {
            for (let i = 0; i < LIMITS.wordsMin; i++) {
                addWordRow(null, false);
            }
        }
        renderTags();
        renderIcon();
        updateDescriptionCounter();
        renumberWords();
        dirty = false;
    });
</script>
@endpush
