<?php

use App\Http\Controllers\GameController;
use App\Http\Controllers\MainController;
use App\Services\RoomStore;
use Illuminate\Support\Facades\Route;

Route::get('/', [MainController::class, 'main_menu_index'])->name('main-menu');
Route::post('/start-new-game', [MainController::class, 'start_new_game'])->name('start-new-game');
Route::get('/continue', [MainController::class, 'continue_game'])->name('continue-game');
Route::get('/get-random-picture', [MainController::class, 'get_random_picture'])->name('get-random-picture');

// {roomCode} = kode room 6 karakter (lihat RoomStore). Middleware roomAccess memastikan room-nya ada dan browser ini terdaftar di sana.
Route::name('game.')->prefix('game/{roomCode}')->where(['roomCode' => RoomStore::CODE_PATTERN])->middleware(['roomAccess'])->group(function () {
    Route::get('/details', [GameController::class, 'room_details'])->name('details');
    Route::post('/delete', [GameController::class, 'delete_room'])->name('delete');

    Route::get('/lobby', [GameController::class, 'lobby_index'])->name('lobby');
    Route::get('/get-words-list', [GameController::class,'get_words_list'])->name('get-words-list');
    Route::post('/add-new-player', [GameController::class,'add_new_player'])->name('add-new-player');
    Route::get('/fetch-players-list', [GameController::class,'fetch_players_list'])->name('fetch-players-list');
    Route::post('/delete-player', [GameController::class,'delete_player'])->name('delete-player');

    Route::post('/start-game', [GameController::class,'start_game'])->name('start-game');
    Route::get('/game-screen', [GameController::class,'game_screen'])->name('game-screen');
    Route::get('/game-screen-data', [GameController::class,'game_screen_data'])->name('game-screen-data');
    Route::post('/guessing-the-sentence', [GameController::class,'guess_the_sentence'])->name('guess-the-sentence');
    Route::post('/guessing-the-letter', [GameController::class,'guess_the_leter'])->name('guess-the-letter');
    Route::post('/show-hint', [GameController::class,'show_hint'])->name('show-hint');
    Route::post('/turn-timeout', [GameController::class,'turn_timeout'])->name('turn-timeout');
    Route::get('/game-over-screen', [GameController::class,'game_over_screen'])->name('game-over-screen');
});
