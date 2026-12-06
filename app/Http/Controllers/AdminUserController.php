<?php

namespace App\Http\Controllers;

use App\Services\AdminPacks;
use App\Services\UserStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * Admin Panel → Users: daftar semua akun, dan mengganti password akun pemain (tidak ada fitur lupa password,
 * jadi pemain yang lupa meminta admin). Password akun admin lain tidak bisa diganti dari sini; admin mengganti
 * password-nya sendiri lewat Pengaturan. Role admin tetap diatur manual di file akun.
 */
class AdminUserController extends Controller
{
    public function index()
    {
        $packCounts = [];
        foreach (AdminPacks::all() as $pack) {
            if ($pack['authorId'] !== null) {
                $packCounts[$pack['authorId']] = ($packCounts[$pack['authorId']] ?? 0) + 1;
            }
        }

        $users = array_map(fn ($user) => [
            'id' => $user['id'],
            'username' => (string) ($user['username'] ?? ''),
            'displayName' => (string) ($user['displayName'] ?? ''),
            'isAdmin' => UserStore::isAdmin($user),
            'isYou' => $user['id'] === Auth::id(),
            'createdAt' => $user['createdAt'] ?? null,
            'lastLoginAt' => $user['lastLoginAt'] ?? null,
            'passwordChangedAt' => $user['passwordChangedAt'] ?? null,
            'packCount' => $packCounts[$user['id']] ?? 0,
        ], array_values(UserStore::all()));

        return view('admin.users.index', [
            'users' => $users,
            'passwordMin' => UserStore::PASSWORD_MIN,
            'passwordMax' => UserStore::PASSWORD_MAX,
        ]);
    }

    public function update_password(Request $request, string $userId)
    {
        $target = UserStore::find($userId);
        if ($target === null) {
            return redirect()->route('admin.users')->withErrors(['error' => 'Akun tidak ditemukan.']);
        }
        if ($target['id'] === Auth::id()) {
            return redirect()->route('admin.users')->withErrors(['error' => 'Ganti password akunmu sendiri lewat menu Pengaturan.']);
        }
        if (UserStore::isAdmin($target)) {
            return redirect()->route('admin.users')->withErrors(['error' => 'Password akun admin lain tidak bisa diganti dari sini.']);
        }

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:' . UserStore::PASSWORD_MIN, 'max:' . UserStore::PASSWORD_MAX, 'confirmed'],
        ], [
            'password.required' => 'Password baru wajib diisi.',
            'password.min' => 'Password baru minimal ' . UserStore::PASSWORD_MIN . ' karakter.',
            'password.max' => 'Password baru maksimal ' . UserStore::PASSWORD_MAX . ' karakter.',
            'password.confirmed' => 'Ulangi password baru tidak sama dengan password baru.',
        ]);

        // Semua perangkat yang masuk dengan akun itu ikut dikeluarkan (lihat UserStore::setPassword)
        UserStore::setPassword($target['id'], Hash::make($validated['password']));

        return redirect()->route('admin.users')->with('success', "Password akun @{$target['username']} sudah diganti. Beri tahu pemiliknya password barunya.");
    }
}
