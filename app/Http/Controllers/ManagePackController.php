<?php

namespace App\Http\Controllers;

use App\Services\MainService;
use App\Services\PackImages;
use App\Services\PackSubmission;
use App\Services\UserPacks;
use App\Services\WordsList;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * "Unggah Pack Kata!": pemain yang sudah masuk akun membuat, mengubah dan menghapus pack kata miliknya.
 * Semua route di sini memakai middleware auth. Admin tidak punya hak lebih di sini (verifikasi nanti di
 * halaman admin sendiri); setiap akun hanya bisa melihat dan mengubah pack buatannya sendiri.
 *
 * Form create / edit mengirim pack sebagai JSON (bukan form biasa), dan gambar diunggah satu per satu
 * lebih dulu (upload_image), supaya tidak terkena batas PHP untuk form besar. Lihat PackImages.
 */
class ManagePackController extends Controller
{
    public function index()
    {
        $userId = Auth::id();
        $packs = array_values(array_map(fn ($pack) => [
            'id' => $pack['id'],
            'name' => $pack['name'],
            'description' => $pack['description'],
            'verified' => $pack['verified'],
            'hidden' => $pack['hidden'],
            'hiddenReason' => $pack['hiddenReason'],
            'wordCount' => count($pack['words']),
            'icon' => $pack['icon'],
            'updatedAt' => $pack['updatedAt'],
        ], $this->withIds(UserPacks::ownedBy($userId))));

        return view('manage-pack.index', [
            'packs' => $packs,
            'packCount' => UserPacks::countOwnedBy($userId),
            'maxPacks' => UserPacks::MAX_PACKS_PER_USER,
            'hideUnverified' => (bool) config('game.hide_unverified_packs'),
        ]);
    }

    public function create()
    {
        if (UserPacks::countOwnedBy(Auth::id()) >= UserPacks::MAX_PACKS_PER_USER) {
            return redirect()->route('manage-pack.index')
                ->withErrors('Kamu sudah punya ' . UserPacks::MAX_PACKS_PER_USER . ' pack (batas maksimal). Hapus salah satu dulu untuk membuat pack baru.');
        }

        return view('manage-pack.form', $this->formData(null, null));
    }

    public function edit(string $packId)
    {
        $pack = UserPacks::findOwned($packId, Auth::id());
        if ($pack === null) {
            return $this->packNotFound();
        }

        return view('manage-pack.form', $this->formData($packId, $pack));
    }

    public function store(Request $request)
    {
        return $this->save($request, null);
    }

    public function update(Request $request, string $packId)
    {
        return $this->save($request, $packId);
    }

    public function destroy(string $packId)
    {
        $userId = Auth::id();

        $deleted = UserPacks::withUserLock($userId, function () use ($packId, $userId) {
            if (UserPacks::findOwned($packId, $userId) === null) {
                return null;
            }
            $name = WordsList::find($packId)['name'] ?? $packId;
            UserPacks::delete($packId);
            return $name;
        });

        if ($deleted === null) {
            return $this->packNotFound();
        }

        return redirect()->route('manage-pack.index')->with('success', "Pack \"{$deleted}\" sudah dihapus.");
    }

    /**
     * Unggah satu gambar (ikon pack atau gambar kata). Gambarnya diproses dan disimpan sementara;
     * yang dikembalikan hanya token dan pratinjaunya. Baru dipakai kalau pack-nya disimpan.
     */
    public function upload_image(Request $request)
    {
        $result = PackImages::stage(Auth::id(), $request->file('image'));
        if (isset($result['error'])) {
            return response()->json(['error' => $result['error']], 422);
        }

        return response()->json($result);
    }

    // Gambar sementara yang tidak jadi dipakai (diganti / dihapus sebelum pack disimpan)
    public function discard_image(Request $request)
    {
        PackImages::discard(Auth::id(), $request->input('token'));

        return response()->json(['success' => true]);
    }

    // Pratinjau deskripsi kata (tombol "Pratinjau" di form), dibuat server supaya sama persis dengan ringkasan game over
    public function preview_description(Request $request)
    {
        return response()->json(PackSubmission::previewDescription($request->input('desc')));
    }

    // Token CSRF baru, kalau sesi habis selagi form terbuka lama (akun tetap masuk lewat "ingat saya")
    public function csrf_token(Request $request)
    {
        return response()->json(['token' => csrf_token()]);
    }

    // ===== Bantuan =====

    private function save(Request $request, ?string $packId)
    {
        $userId = Auth::id();
        $user = Auth::user();
        $input = $request->json()->all();

        try {
            return UserPacks::withUserLock($userId, function () use ($input, $packId, $userId, $user) {
                $existing = null;
                if ($packId !== null) {
                    // Dibaca ulang di dalam lock, siapa tahu baru dihapus dari tab lain
                    $existing = UserPacks::findOwned($packId, $userId);
                    if ($existing === null) {
                        return response()->json(['error' => 'Pack ini tidak ditemukan atau bukan milikmu.'], 404);
                    }
                } elseif (UserPacks::countOwnedBy($userId) >= UserPacks::MAX_PACKS_PER_USER) {
                    return response()->json(['error' => 'Kamu sudah punya ' . UserPacks::MAX_PACKS_PER_USER . ' pack (batas maksimal). Hapus salah satu dulu.'], 422);
                }

                $result = PackSubmission::validate($input, $existing, $userId);
                if ($result['errors'] !== []) {
                    return response()->json([
                        'error' => 'Ada ' . count($result['errors']) . ' isian yang perlu diperbaiki.',
                        'errors' => $result['errors'],
                    ], 422);
                }

                $isNew = $packId === null;
                $packId ??= UserPacks::newId($result['data']['name']);
                try {
                    [$pack, $usedImages] = PackSubmission::build($result['data'], $packId, $existing, $userId, $user->displayName());
                    UserPacks::write($packId, $pack);
                } catch (Throwable $e) {
                    if ($isNew) {
                        // Gambar yang sudah sempat dipindah untuk pack yang gagal dibuat
                        PackImages::deleteUnused(UserPacks::wordImagesFolder($packId));
                        PackImages::deleteUnused(UserPacks::iconFolder($packId));
                    }
                    throw $e;
                }

                // Gambar lama yang diganti / dihapus, dan gambar kata yang sudah dihapus dari pack
                PackImages::deleteUnused(UserPacks::wordImagesFolder($packId), $usedImages);
                PackImages::deleteUnused(UserPacks::iconFolder($packId), $usedImages);

                session()->flash('success', $isNew
                    ? "Pack \"{$pack['name']}\" berhasil dibuat dan sudah bisa dipilih di lobby."
                    : "Pack \"{$pack['name']}\" berhasil disimpan.");

                return response()->json(['success' => true, 'redirect' => route('manage-pack.index')]);
            });
        } catch (Throwable $e) {
            Log::error('Gagal menyimpan pack: ' . $e->getMessage(), ['packId' => $packId, 'userId' => $userId]);
            return response()->json(['error' => 'Pack gagal disimpan karena kesalahan di server. Coba lagi.'], 500);
        }
    }

    // Data awal form. $pack null = pack baru (5 baris kata kosong, masing-masing dengan 1 baris petunjuk).
    private function formData(?string $packId, ?array $pack): array
    {
        $initial = null;
        if ($pack !== null) {
            $meta = WordsList::find($packId);
            $words = [];
            foreach ((array) ($pack['words'] ?? []) as $id => $entry) {
                $normalized = WordsList::normalizeEntry($entry, (string) $id);
                if ($normalized === null) {
                    continue;
                }
                $words[] = [
                    'id' => (string) $id,
                    'word' => $normalized['word'],
                    'desc' => $normalized['desc'] ?? '',
                    'imageUrl' => WordsList::imageUrl($normalized['image']),
                    'hints' => array_map(
                        fn ($text, $penalty) => ['text' => $text, 'penalty' => $penalty],
                        $normalized['hints'],
                        $normalized['hintPenalties']
                    ),
                ];
            }

            $initial = [
                'name' => (string) ($pack['name'] ?? ''),
                'description' => (string) ($pack['description'] ?? ''),
                'tags' => array_values(array_filter((array) ($pack['tags'] ?? []), 'is_string')),
                'icon' => $meta['icon'] ?? null,
                'verified' => ($pack['verified'] ?? false) === true,
                'hidden' => $meta['hidden'] ?? false,
                'hiddenReason' => $meta['hiddenReason'] ?? null,
                'words' => $words,
            ];
        }

        return [
            'packId' => $packId,
            'initial' => $initial,
            'saveUrl' => $packId === null ? route('manage-pack.store') : route('manage-pack.update', ['packId' => $packId]),
            'limits' => [
                'nameMax' => PackSubmission::NAME_MAX,
                'descriptionMax' => PackSubmission::DESCRIPTION_MAX,
                'tagsMax' => PackSubmission::TAGS_MAX,
                'tagMax' => PackSubmission::TAG_MAX,
                'wordsMin' => PackSubmission::WORDS_MIN,
                'wordsMax' => PackSubmission::WORDS_MAX,
                'wordMax' => PackSubmission::WORD_MAX,
                'wordPartMax' => PackSubmission::WORD_PART_MAX,
                'wordDescMax' => PackSubmission::WORD_DESC_MAX,
                'hintsMax' => PackSubmission::HINTS_MAX,
                'hintMax' => PackSubmission::HINT_MAX,
                'hintPenaltyMax' => PackSubmission::HINT_PENALTY_MAX,
                'defaultHintPenalty' => app(MainService::class)->hintPenalty(),
                'imageSide' => PackImages::MAX_SIDE,
                'maxUploadBytes' => PackImages::maxUploadBytes(),
                'maxUploadLabel' => PackImages::formatBytes(PackImages::maxUploadBytes()),
            ],
            'imagesAvailable' => PackImages::available(),
        ];
    }

    private function withIds(array $packs): array
    {
        foreach ($packs as $id => $pack) {
            $packs[$id]['id'] = (string) $id;
        }

        return $packs;
    }

    private function packNotFound()
    {
        return redirect()->route('manage-pack.index')->withErrors('Pack tidak ditemukan, atau bukan milikmu.');
    }
}
