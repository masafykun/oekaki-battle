<?php

use App\Http\Controllers\HomeController;
use App\Http\Controllers\RoomController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home.index');
Route::post('/rooms', [HomeController::class, 'create'])->name('home.create');
Route::post('/rooms/join', [HomeController::class, 'join'])->name('home.join');

Route::prefix('r/{room:code}')->group(function () {
    Route::get('/', [RoomController::class, 'show'])->name('room.show');
    Route::get('/word', [RoomController::class, 'word'])->name('room.word');
    Route::post('/start', [RoomController::class, 'start'])->name('room.start');
    Route::post('/guess', [RoomController::class, 'guess'])->name('room.guess');
    Route::post('/draw', [RoomController::class, 'draw'])->name('room.draw');
    Route::post('/timeout', [RoomController::class, 'timeout'])->name('room.timeout');
    Route::post('/restart', [RoomController::class, 'restart'])->name('room.restart');
});
