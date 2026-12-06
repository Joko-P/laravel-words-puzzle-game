<?php

namespace App\Http\Controllers;

use App\Auth\JsonUser;
use App\Http\Middleware\LogoutOnPasswordChange;
use App\Services\RoomPlayers;
use App\Services\UserStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * Halaman "Pengaturan" akun (dropdown akun di header). Untuk sekarang: ganti nama tampilan dan ganti password.
 * Username tidak bisa diganti (perlu klaim ulang di UserStore).
 */
class AccountController extends Controller
{
    public function settings()
    {
        return view('account.settings', [
            'user' => Auth::user(),
            'nameMax' => RoomPlayers::NAME_MAX,
            'passwordMin' => UserStore::PASSWORD_MIN,
            'passwordMax' => UserStore::PASSWORD_MAX,
        ]);
    }

    public function update_display_name(Request $request)
    {
        $request->merge(['displayName' => RoomPlayers::cleanName($request->input('displayName'))]);

        // Aturan yang sama dengan saat daftar (dan nama pemain di room)
        $validated = $request->validateWithBag('displayName', [
            'displayName' => ['required', 'string', 'max:' . RoomPlayers::NAME_MAX, 'regex:/^[\w\- ]+$/'],
        ], [
            'displayName.required' => 'Nama tampilan wajib diisi.',
            'displayName.max' => 'Nama tampilan maksimal ' . RoomPlayers::NAME_MAX . ' karakter.',
            'displayName.regex' => 'Nama tampilan hanya boleh berisi huruf, angka, spasi, - dan _.',
        ]);

        UserStore::mutate(Auth::id(), function (array &$user) use ($validated) {
            $user['displayName'] = $validated['displayName'];
        });

        // Pack buatan akun ini otomatis memakai nama baru (WordsList membaca nama dari akunnya).
        // Nama di room yang sedang diikuti tidak berubah, karena tiap room punya nama pemainnya sendiri.
        return redirect()->route('account.settings')->with('success', "Nama tampilan diganti menjadi {$validated['displayName']}.");
    }

    public function update_password(Request $request)
    {
        $validated = $request->validateWithBag('password', [
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:' . UserStore::PASSWORD_MIN, 'max:' . UserStore::PASSWORD_MAX, 'confirmed'],
        ], [
            'current_password.required' => 'Password saat ini wajib diisi.',
            'password.required' => 'Password baru wajib diisi.',
            'password.min' => 'Password baru minimal ' . UserStore::PASSWORD_MIN . ' karakter.',
            'password.max' => 'Password baru maksimal ' . UserStore::PASSWORD_MAX . ' karakter.',
            'password.confirmed' => 'Ulangi password baru tidak sama dengan password baru.',
        ]);

        $user = Auth::user();
        if (!Hash::check($validated['current_password'], $user->getAuthPassword())) {
            return redirect()->route('account.settings')->withErrors(['current_password' => 'Password saat ini salah.'], 'password');
        }

        $fresh = UserStore::setPassword($user->getAuthIdentifier(), Hash::make($validated['password']));
        if ($fresh === null) {
            return redirect()->route('account.settings')->withErrors(['password' => 'Akun tidak ditemukan. Coba masuk lagi.'], 'password');
        }

        // Perangkat ini tetap masuk (dengan "ingat saya" kalau tadinya diingat); perangkat lain keluar sendiri
        $remembered = $request->cookies->has(Auth::guard()->getRecallerName());
        $account = new JsonUser($fresh);
        Auth::login($account, $remembered);
        LogoutOnPasswordChange::remember($request, $account);

        return redirect()->route('account.settings')->with('success', 'Password berhasil diganti. Perangkat lain yang masuk dengan akun ini sudah dikeluarkan.');
    }
}
