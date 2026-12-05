<?php

namespace App\Http\Controllers;

use App\Services\RoomPlayers;
use App\Services\UserStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Daftar, masuk dan keluar akun. Akun tidak wajib: tanpa akun tetap bisa membuat dan bergabung ke room.
 * Form-nya ada di modal main menu; kalau ada error, main menu membuka modal yang sama lagi (lihat "_form").
 * Tidak ada fitur lupa password.
 */
class AuthController extends Controller
{
    private const PASSWORD_MIN = 8;
    private const PASSWORD_MAX = 72; // batas bcrypt
    private const LOGIN_ATTEMPTS_PER_MINUTE = 5;

    public function register(Request $request)
    {
        if (Auth::check()) {
            return redirect()->route('main-menu');
        }

        $request->merge([
            'username' => trim((string) $request->input('username')),
            'displayName' => RoomPlayers::cleanName($request->input('displayName')),
        ]);

        // Nama tampilan memakai aturan yang sama dengan nama pemain, supaya bisa langsung dipakai di room
        $validated = $request->validate([
            'displayName' => ['required', 'string', 'max:' . RoomPlayers::NAME_MAX, 'regex:/^[\w\- ]+$/'],
            'username' => [
                'required',
                'string',
                'min:3',
                'max:20',
                'regex:/^' . UserStore::USERNAME_PATTERN . '$/',
                function ($attribute, $value, $fail) {
                    if (is_string($value) && UserStore::isReserved($value)) {
                        $fail('Username ini tidak boleh dipakai. Pilih username lain.');
                    } elseif (is_string($value) && UserStore::usernameTaken($value)) {
                        $fail('Username ini sudah dipakai. Pilih username lain.');
                    }
                },
            ],
            'password' => ['required', 'string', 'min:' . self::PASSWORD_MIN, 'max:' . self::PASSWORD_MAX, 'confirmed'],
        ], [
            'displayName.required' => 'Nama tampilan wajib diisi.',
            'displayName.max' => 'Nama tampilan maksimal ' . RoomPlayers::NAME_MAX . ' karakter.',
            'displayName.regex' => 'Nama tampilan hanya boleh berisi huruf, angka, spasi, - dan _.',
            'username.required' => 'Username wajib diisi.',
            'username.min' => 'Username minimal 3 karakter.',
            'username.max' => 'Username maksimal 20 karakter.',
            'username.regex' => 'Username hanya boleh berisi huruf, angka dan _ (tanpa spasi).',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal ' . self::PASSWORD_MIN . ' karakter.',
            'password.max' => 'Password maksimal ' . self::PASSWORD_MAX . ' karakter.',
            'password.confirmed' => 'Ulangi password tidak sama dengan password.',
        ]);

        // Dicek sekali lagi saat dibuat: kalau ada orang lain yang mendaftarkan username yang sama barusan
        $user = UserStore::create($validated['username'], $validated['displayName'], Hash::make($validated['password']));
        if ($user === null) {
            return $this->backToForm($request, 'register', ['username' => 'Username ini baru saja dipakai orang lain. Pilih username lain.']);
        }

        // Langsung masuk, dan diingat (tidak ada fitur lupa password, jadi sebisa mungkin tidak perlu login ulang)
        Auth::loginUsingId($user['id'], true);
        $request->session()->regenerate();
        $this->touchLastLogin($user['id']);

        return redirect()->route('main-menu')->with('success', "Akun {$user['username']} berhasil dibuat. Selamat datang, {$user['displayName']}!");
    }

    public function login(Request $request)
    {
        if (Auth::check()) {
            return redirect()->route('main-menu');
        }

        $username = trim((string) $request->input('username'));
        $password = (string) $request->input('password');
        if ($username === '' || $password === '') {
            return $this->backToForm($request, 'login', ['username' => 'Isi username dan password.']);
        }

        // Dibatasi per username + IP, supaya password tidak bisa ditebak dengan mencoba-coba
        $throttleKey = 'login:' . UserStore::usernameKey($username) . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, self::LOGIN_ATTEMPTS_PER_MINUTE)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return $this->backToForm($request, 'login', ['username' => "Terlalu banyak percobaan masuk. Coba lagi dalam {$seconds} detik."]);
        }

        if (!Auth::attempt(['username' => $username, 'password' => $password], $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey, 60);
            return $this->backToForm($request, 'login', ['username' => 'Username atau password salah.']);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();
        $this->touchLastLogin(Auth::id());

        return redirect()->route('main-menu')->with('success', 'Selamat datang kembali, ' . Auth::user()->displayName() . '!');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        // Sesi baru (cookie room tk_room terpisah, jadi room yang sedang diikuti tidak ikut hilang)
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // "Keluar Akun" ada di header semua halaman. Dari halaman room (lobby / game), kembali ke halaman itu
        // tanpa popup, supaya pemain tidak terlempar keluar dari game atau menutupi popup giliran.
        $back = $this->sameSitePreviousUrl($request);
        if ($back !== null && $back !== route('main-menu')) {
            return redirect()->to($back);
        }

        return redirect()->route('main-menu')->with('success', 'Kamu sudah keluar dari akun.');
    }

    // Halaman sebelumnya (dari header Referer), hanya kalau masih di situs ini. Selain itu null.
    private function sameSitePreviousUrl(Request $request): ?string
    {
        $previous = (string) $request->headers->get('referer', '');
        $root = rtrim($request->root(), '/');
        if ($previous === '' || !($previous === $root || str_starts_with($previous, $root . '/'))) {
            return null;
        }

        return rtrim($previous, '/') === $root ? route('main-menu') : $previous;
    }

    /**
     * Saran username dari nama tampilan (untuk form daftar). ?acak=1 untuk saran acak yang baru.
     */
    public function username_suggestions(Request $request)
    {
        $name = RoomPlayers::cleanName(mb_substr((string) $request->query('name', ''), 0, 60));

        return response()->json([
            'suggestions' => UserStore::suggestUsernames($name, 5, $request->boolean('acak')),
        ]);
    }

    // Cek username yang diketik sendiri: boleh dipakai atau tidak, dan alasannya
    public function username_check(Request $request)
    {
        $username = trim((string) $request->query('username', ''));

        if (!UserStore::isValidUsername($username)) {
            return response()->json(['available' => false, 'message' => 'Username 3-20 karakter: huruf, angka dan _ saja.']);
        }
        if (UserStore::isReserved($username)) {
            return response()->json(['available' => false, 'message' => 'Username ini tidak boleh dipakai.']);
        }
        if (UserStore::usernameTaken($username)) {
            return response()->json(['available' => false, 'message' => 'Username ini sudah dipakai.']);
        }

        return response()->json(['available' => true, 'message' => 'Username ini bisa dipakai.']);
    }

    private function touchLastLogin(?string $id): void
    {
        UserStore::mutate($id, function (array &$user) {
            $user['lastLoginAt'] = now('Asia/Jakarta')->toDateTimeString();
        });
    }

    // Kembali ke main menu dengan modal form yang sama terbuka lagi. Password tidak ikut diisi ulang.
    private function backToForm(Request $request, string $form, array $errors)
    {
        return redirect()->route('main-menu')
            ->withInput($request->except(['password', 'password_confirmation']) + ['_form' => $form])
            ->withErrors($errors);
    }
}
