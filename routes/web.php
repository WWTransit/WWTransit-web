<?php

use App\Http\Controllers\Admin\OperatorController;
use App\Http\Controllers\AdminStopController;
use App\Http\Controllers\AdminStopLinkController;
use App\Http\Controllers\AdminVehicleController;
use App\Http\Controllers\DepartureController;
use App\Http\Controllers\DiscordAuthController;
use App\Http\Controllers\JourneyPlannerController;
use App\Http\Controllers\OebbJourneyController;
use App\Http\Controllers\Account\SecurityController;
use App\Http\Controllers\OebbTrainController;
use App\Http\Controllers\StopIdentifierUpdateController;
use App\Http\Controllers\StopSearchController;
use App\Http\Controllers\StopSelectionController;
use App\Http\Controllers\TripController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');

Route::prefix('beheer')->name('admin.')->middleware('can:access-admin')->group(function (): void {
    Route::view('/', 'admin.index')->name('index');
    Route::resource('materieel', AdminVehicleController::class)
        ->parameters(['materieel' => 'vehicle'])
        ->names('vehicles')
        ->except('show');
    Route::resource('vervoerders', OperatorController::class)->except('show')
        ->parameters(['vervoerders' => 'operator'])->names([
            'index' => 'operators.index',
            'create' => 'operators.create',
            'store' => 'operators.store',
            'edit' => 'operators.edit',
            'update' => 'operators.update',
            'destroy' => 'operators.destroy',
        ]);
    Route::get('/haltes', [AdminStopController::class, 'index'])->name('stops.index');
    Route::get('/haltes/{stop}/bewerken', [AdminStopController::class, 'edit'])->name('stops.edit');
    Route::patch('/haltes/{stop}', [AdminStopController::class, 'update'])->name('stops.update');
    Route::delete('/haltes/{stop}', [AdminStopController::class, 'destroy'])->name('stops.destroy');
    Route::post('/haltes/{stop}/koppelingen/voorbereiden', [AdminStopLinkController::class, 'create'])->name('stops.links.create');
    Route::post('/haltes/{stop}/koppelingen', [AdminStopLinkController::class, 'store'])->name('stops.links.store');
});

Route::get('/vertrektijden', [DepartureController::class, 'index'])
    ->name('departures.index');

Route::get('/rit', [TripController::class, 'show'])->name('trips.show');

Route::get('/treinen', [OebbTrainController::class, 'index'])
    ->middleware('throttle:30,1')->name('oebb-trains.index');

Route::get('/plan/oebb', [OebbJourneyController::class, 'index'])
    ->middleware('throttle:30,1')->name('oebb-planner.index');

Route::get('/plan', [JourneyPlannerController::class, 'transitous'])
    ->name('transitous-planner.index');
Route::get('/motis', [JourneyPlannerController::class, 'motis'])
    ->name('motis-planner.index');

Route::get('/plan/results', [JourneyPlannerController::class, 'results'])
    ->middleware('throttle:30,1')->name('planner.results');

Route::get('/plan/oebb/stations', [OebbJourneyController::class, 'locations'])
    ->middleware('throttle:60,1')->name('oebb-planner.locations');

Route::get('/plan/oebb/reis/{journey}', [OebbJourneyController::class, 'show'])
    ->where('journey', '[a-zA-Z0-9]{16}')
    ->middleware('throttle:30,1')->name('oebb-planner.show');

Route::get('/haltes/zoeken', StopSearchController::class)
    ->name('stops.search');

Route::post('/haltes/selecteren', StopSelectionController::class)
    ->name('stops.select');

Route::patch('/haltes/identifier', StopIdentifierUpdateController::class)
    ->name('stops.identifiers.update');

Route::get('/auth/discord', [DiscordAuthController::class, 'redirect'])
    ->middleware('throttle:10,1,discord-login')
    ->name('auth.discord.redirect');

Route::get('/auth/discord/callback', [DiscordAuthController::class, 'callback'])
    ->middleware('throttle:10,1,discord-callback')
    ->name('auth.discord.callback');

Route::post('/uitloggen', [DiscordAuthController::class, 'logout'])
    ->name('logout');

Route::prefix('account')->name('account.')->middleware('auth')->group(function (): void {
    Route::get('/security', [SecurityController::class, 'index'])
        ->name('security');
    Route::post('/security/enable', [SecurityController::class, 'enable'])
        ->name('security.enable');
    Route::post('/security/confirm', [SecurityController::class, 'confirm'])
        ->middleware('throttle:5,1')
        ->name('security.confirm');
});
