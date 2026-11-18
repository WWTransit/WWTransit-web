<?php

use App\Http\Controllers\DepartureController;
use App\Http\Controllers\DiscordAuthController;
use App\Http\Controllers\StopIdentifierUpdateController;
use App\Http\Controllers\StopSearchController;
use App\Http\Controllers\StopSelectionController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');

Route::get('/vertrektijden', [DepartureController::class, 'index'])
    ->name('departures.index');

Route::get('/haltes/zoeken', StopSearchController::class)
    ->name('stops.search');

Route::post('/haltes/selecteren', StopSelectionController::class)
    ->name('stops.select');

Route::patch('/haltes/identifier', StopIdentifierUpdateController::class)
    ->name('stops.identifiers.update');

Route::get('/auth/discord', [DiscordAuthController::class, 'redirect'])
    ->name('auth.discord.redirect');

Route::get('/auth/discord/callback', [DiscordAuthController::class, 'callback'])
    ->name('auth.discord.callback');

Route::post('/uitloggen', [DiscordAuthController::class, 'logout'])
    ->name('logout');
