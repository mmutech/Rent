<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('/maintenance/index', 'pages::maintenance.index')
        ->middleware('can:view-maintenance-request')
        ->name('maintenance.index');
    Route::livewire('/maintenance/create', 'pages::maintenance.create')
        ->middleware('can:create-maintenance-request')
        ->name('maintenance.create');
    Route::livewire('/maintenance/{maintenance}/edit', 'pages::maintenance.edit')
        ->middleware('can:update-maintenance-request')
        ->name('maintenance.edit');
    Route::livewire('/maintenance/{maintenance}/show', 'pages::maintenance.show')
        ->middleware('can:view-maintenance-request')
        ->name('maintenance.show');
});
