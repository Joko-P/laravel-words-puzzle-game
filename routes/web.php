<?php

use App\Http\Controllers\GameController;
use App\Http\Controllers\MainController;
use App\Services\RoomStore;
use Illuminate\Support\Facades\Route;

Route::get('/', [MainController::class, 'main_menu_index'])->name('main-menu');
Route::post('/start-new-game', [MainController::class, 'start_new_game'])->name('start-new-game');
Route::get('/continue', [MainController::class, 'continue_game'])->name('continue-game');
// Dibatasi per menit, supaya kode room tidak bisa ditebak dengan mencoba-coba secara cepat
Route::middleware('throttle:30,1')->group(function () {
    Route::post('/join-room', [MainController::class, 'join_room'])->name('join-room');
    Route::get('/room-preview/{roomCode}', [MainController::class, 'room_preview'])->where(['roomCode' => RoomStore::CODE_PATTERN])->name('room-preview');
});

// {roomCode} = kode room 6 karakter (lihat RoomStore). Middleware roomAccess memastikan room-nya ada dan browser ini salah satu pemainnya.
Route::name('game.')->prefix('game/{roomCode}')->where(['roomCode' => RoomStore::CODE_PATTERN])->middleware(['roomAccess'])->group(function () {
    Route::get('/details', [GameController::class, 'room_details'])->name('details');
    Route::post('/delete', [GameController::class, 'delete_room'])->name('delete');
    Route::post('/leave', [GameController::class, 'leave_room'])->name('leave');

    Route::get('/lobby', [GameController::class, 'lobby_index'])->name('lobby');
    Route::get('/lobby-state', [GameController::class, 'lobby_state'])->name('lobby-state');
    Route::get('/get-words-list', [GameController::class,'get_words_list'])->name('get-words-list');
    Route::post('/kick-player', [GameController::class,'kick_player'])->name('kick-player');

    Route::post('/start-game', [GameController::class,'start_game'])->name('start-game');
    Route::get('/game-screen', [GameController::class,'game_screen'])->name('game-screen');
    Route::get('/game-screen-data', [GameController::class,'game_screen_data'])->name('game-screen-data');
    Route::post('/guessing-the-sentence', [GameController::class,'guess_the_sentence'])->name('guess-the-sentence');
    Route::post('/guessing-the-letter', [GameController::class,'guess_the_leter'])->name('guess-the-letter');
    Route::post('/show-hint', [GameController::class,'show_hint'])->name('show-hint');
    Route::post('/turn-timeout', [GameController::class,'turn_timeout'])->name('turn-timeout');
    Route::get('/game-over-screen', [GameController::class,'game_over_screen'])->name('game-over-screen');
});
