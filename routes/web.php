<?php

use App\Http\Controllers\Auth\LoginController;
use App\Livewire\CampaignManager;
use App\Livewire\Dashboard;
use App\Livewire\InstanceManager;
use App\Livewire\LeadBoard;
use App\Livewire\SystemSettings;
use Illuminate\Support\Facades\Route;

Route::get('/login', [LoginController::class, 'create'])->name('login')->middleware('guest');
Route::post('/login', [LoginController::class, 'store'])->middleware('guest');
Route::post('/logout', [LoginController::class, 'destroy'])->name('logout')->middleware('auth');

Route::middleware('auth')->group(function () {
    Route::get('/', Dashboard::class)->name('dashboard');
    Route::get('/instances', InstanceManager::class)->name('instances');
    Route::get('/campaigns', CampaignManager::class)->name('campaigns');
    Route::get('/leads', LeadBoard::class)->name('leads');
    Route::get('/settings', SystemSettings::class)->name('settings');
});
