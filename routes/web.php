<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdminPackController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\MainController;
use App\Http\Controllers\ManagePackController;
use App\Services\UserPacks;
use App\Services\RoomStore;
use App\Services\UserStore;
use Illuminate\Support\Facades\Route;

Route::get('/', [MainController::class, 'main_menu_index'])->name('main-menu');
Route::post('/start-new-game', [MainController::class, 'start_new_game'])->name('start-new-game');
Route::get('/continue', [MainController::class, 'continue_game'])->name('continue-game');
// Dibatasi per menit, supaya kode room tidak bisa ditebak dengan mencoba-coba secara cepat
Route::middleware('throttle:30,1')->group(function () {
    Route::post('/join-room', [MainController::class, 'join_room'])->name('join-room');
    Route::get('/room-preview/{roomCode}', [MainController::class, 'room_preview'])->where(['roomCode' => RoomStore::CODE_PATTERN])->name('room-preview');
});

// Akun (opsional, disimpan sebagai file JSON, lihat UserStore). Login juga dibatasi per username di AuthController.
Route::middleware('throttle:auth-forms')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])->name('register');
    Route::post('/login', [AuthController::class, 'login'])->name('login');
});
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
Route::middleware('throttle:username-tools')->group(function () {
    Route::get('/username-suggestions', [AuthController::class, 'username_suggestions'])->name('username-suggestions');
    Route::get('/username-check', [AuthController::class, 'username_check'])->name('username-check');
});

// Pengaturan akun (dropdown akun di header): nama tampilan dan password
Route::name('account.')->prefix('settings')->middleware('auth')->group(function () {
    Route::get('/', [AccountController::class, 'settings'])->name('settings');
    Route::middleware('throttle:auth-forms')->group(function () {
        Route::post('/display-name', [AccountController::class, 'update_display_name'])->name('display-name');
        Route::post('/password', [AccountController::class, 'update_password'])->name('password');
    });
});

// Admin Panel: hanya akun dengan "role": "admin" (middleware admin). Packs = periksa / verifikasi / sembunyikan / hapus pack,
// Users = daftar akun dan ganti password pemain.
Route::name('admin.')->prefix('admin')->middleware(['auth', 'admin'])->group(function () {
    Route::get('/', fn () => redirect()->route('admin.packs'))->name('index');
    Route::get('/packs', [AdminPackController::class, 'index'])->name('packs');
    Route::prefix('packs/{packId}')->where(['packId' => UserPacks::FILE_ID_PATTERN])->name('packs.')->group(function () {
        Route::get('/', [AdminPackController::class, 'show'])->name('show');
        Route::post('/verify', [AdminPackController::class, 'verify'])->name('verify');
        Route::post('/unverify', [AdminPackController::class, 'unverify'])->name('unverify');
        Route::post('/hide', [AdminPackController::class, 'hide'])->name('hide');
        Route::post('/unhide', [AdminPackController::class, 'unhide'])->name('unhide');
        Route::post('/delete', [AdminPackController::class, 'destroy'])->name('delete');
    });
    Route::get('/users', [AdminUserController::class, 'index'])->name('users');
    Route::post('/users/{userId}/password', [AdminUserController::class, 'update_password'])->where('userId', UserStore::ID_PATTERN)->name('users.password');
});

// Pack kata buatan pemain ("Unggah Pack Kata!"), harus masuk akun. Tiap akun hanya bisa mengubah pack miliknya sendiri.
Route::name('manage-pack.')->prefix('manage-pack')->middleware('auth')->group(function () {
    Route::get('/', [ManagePackController::class, 'index'])->name('index');
    Route::get('/create', [ManagePackController::class, 'create'])->name('create');
    Route::get('/csrf-token', [ManagePackController::class, 'csrf_token'])->name('csrf-token');
    Route::post('/upload-image', [ManagePackController::class, 'upload_image'])->middleware('throttle:pack-uploads')->name('upload-image');
    Route::post('/preview-description', [ManagePackController::class, 'preview_description'])->middleware('throttle:pack-previews')->name('preview-description');
    Route::post('/discard-image', [ManagePackController::class, 'discard_image'])->middleware('throttle:pack-uploads')->name('discard-image');
    Route::post('/', [ManagePackController::class, 'store'])->middleware('throttle:pack-saves')->name('store');
    Route::get('/{packId}/edit', [ManagePackController::class, 'edit'])->where('packId', UserPacks::ID_PATTERN)->name('edit');
    Route::post('/{packId}/update', [ManagePackController::class, 'update'])->where('packId', UserPacks::ID_PATTERN)->middleware('throttle:pack-saves')->name('update');
    Route::post('/{packId}/delete', [ManagePackController::class, 'destroy'])->where('packId', UserPacks::ID_PATTERN)->middleware('throttle:pack-saves')->name('delete');
});

// {roomCode} = kode room 6 karakter (lihat RoomStore). Middleware roomAccess memastikan room-nya ada dan browser ini salah satu pemainnya.
Route::name('game.')->prefix('game/{roomCode}')->where(['roomCode' => RoomStore::CODE_PATTERN])->middleware(['roomAccess'])->group(function () {
    Route::get('/details', [GameController::class, 'room_details'])->name('details');
    Route::post('/delete', [GameController::class, 'delete_room'])->name('delete');
    Route::post('/leave', [GameController::class, 'leave_room'])->name('leave');

    Route::get('/lobby', [GameController::class, 'lobby_index'])->name('lobby');
    Route::get('/lobby-state', [GameController::class, 'lobby_state'])->name('lobby-state');
    Route::post('/lobby-settings', [GameController::class,'update_lobby_settings'])->name('lobby-settings');
    Route::post('/kick-player', [GameController::class,'kick_player'])->name('kick-player');
    Route::post('/end-game', [GameController::class,'end_game'])->name('end-game');

    Route::post('/start-game', [GameController::class,'start_game'])->name('start-game');
    Route::get('/game-screen', [GameController::class,'game_screen'])->name('game-screen');
    Route::get('/game-screen-data', [GameController::class,'game_screen_data'])->name('game-screen-data');
    Route::post('/guessing-the-sentence', [GameController::class,'guess_the_sentence'])->name('guess-the-sentence');
    Route::post('/guessing-the-letter', [GameController::class,'guess_the_leter'])->name('guess-the-letter');
    Route::post('/show-hint', [GameController::class,'show_hint'])->name('show-hint');
    // Toko Item: beli (hanya di luar giliran sendiri) dan pakai item
    Route::post('/shop/buy', [GameController::class,'shop_buy'])->name('shop-buy');
    Route::post('/shop/use', [GameController::class,'shop_use'])->name('shop-use');
    Route::get('/game-over-screen', [GameController::class,'game_over_screen'])->name('game-over-screen');
});
