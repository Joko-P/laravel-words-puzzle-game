<?php

namespace App\Http\Controllers;

use App\Services\AdminPacks;
use App\Services\MainService;
use App\Services\WordsList;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Admin Panel → Packs: memeriksa semua pack (buatan pemain maupun yang ditulis manual), lalu memverifikasi,
 * membatalkan verifikasi, menyembunyikan (dengan alasan), menampilkan lagi, atau menghapusnya.
 * Lihat AdminPacks untuk arti tiap status.
 */
class AdminPackController extends Controller
{
    public function index(Request $request)
    {
        $packs = AdminPacks::all();

        return view('admin.packs.index', [
            'packs' => array_values($packs),
            'counts' => [
                'all' => count($packs),
                'unverified' => count(array_filter($packs, fn ($p) => !$p['verified'] && !$p['hidden'] && $p['broken'] === null)),
                'verified' => count(array_filter($packs, fn ($p) => $p['verified'] && !$p['hidden'])),
                'hidden' => count(array_filter($packs, fn ($p) => $p['hidden'])),
                'broken' => count(array_filter($packs, fn ($p) => $p['broken'] !== null)),
            ],
            'filter' => in_array($request->query('status'), ['unverified', 'verified', 'hidden', 'broken'], true) ? $request->query('status') : 'all',
            'search' => mb_substr((string) $request->query('q', ''), 0, 60),
        ]);
    }

    public function show(Request $request, string $packId)
    {
        $pack = AdminPacks::find($packId);
        if ($pack === null) {
            return $this->notFound();
        }

        // Kembali ke daftar dengan filter / pencarian yang sama, kalau datang dari sana
        $previous = url()->previous();
        $backUrl = str_starts_with($previous, route('admin.packs')) && !str_starts_with($previous, route('admin.packs') . '/')
            ? $previous
            : route('admin.packs');

        return view('admin.packs.show', [
            'pack' => $pack,
            'reasonMax' => WordsList::HIDDEN_REASON_MAX,
            'defaultPenalty' => app(MainService::class)->hintPenalty(),
            'backUrl' => $backUrl,
        ]);
    }

    public function verify(string $packId)
    {
        return $this->act($packId, fn () => AdminPacks::verify($packId), 'diverifikasi');
    }

    public function unverify(string $packId)
    {
        return $this->act($packId, fn () => AdminPacks::unverify($packId), 'dibatalkan verifikasinya');
    }

    public function hide(Request $request, string $packId)
    {
        $reason = trim(str_replace("\r", '', (string) $request->input('reason')));
        if ($reason === '') {
            return back()->withErrors(['reason' => 'Tulis alasan kenapa pack ini disembunyikan. Pembuatnya akan melihat alasan ini.']);
        }
        if (mb_strlen($reason) > WordsList::HIDDEN_REASON_MAX) {
            return back()->withInput()->withErrors(['reason' => 'Alasan maksimal ' . WordsList::HIDDEN_REASON_MAX . ' karakter.']);
        }

        return $this->act($packId, fn () => AdminPacks::hide($packId, $reason), 'disembunyikan');
    }

    public function unhide(string $packId)
    {
        return $this->act($packId, fn () => AdminPacks::unhide($packId), 'ditampilkan lagi');
    }

    public function destroy(string $packId)
    {
        try {
            $name = AdminPacks::delete($packId);
        } catch (Throwable $e) {
            Log::error("Admin gagal menghapus pack {$packId}: " . $e->getMessage());
            return back()->withErrors(['error' => 'Pack gagal dihapus karena kesalahan di server.']);
        }
        if ($name === null) {
            return $this->notFound();
        }

        return redirect()->route('admin.packs')->with('success', "Pack \"{$name}\" sudah dihapus.");
    }

    // ===== Bantuan =====

    private function act(string $packId, callable $action, string $done)
    {
        try {
            $name = $action();
        } catch (Throwable $e) {
            Log::error("Admin gagal mengubah status pack {$packId}: " . $e->getMessage());
            return back()->withErrors(['error' => 'Status pack gagal diubah karena kesalahan di server.']);
        }
        if ($name === null) {
            return $this->notFound();
        }

        return redirect()->route('admin.packs.show', ['packId' => $packId])->with('success', "Pack \"{$name}\" {$done}.");
    }

    private function notFound()
    {
        return redirect()->route('admin.packs')->withErrors(['error' => 'Pack tidak ditemukan, atau file-nya tidak bisa dibaca.']);
    }
}
