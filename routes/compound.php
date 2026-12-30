<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('/compound/index', 'pages::compound.index')
        ->middleware('can:view-compound')
        ->name('compound.index');
    Route::livewire('/compound/create', 'pages::compound.create')
        ->middleware('can:create-compound')
        ->name('compound.create');
    Route::livewire('/compound/{compound}/edit', 'pages::compound.edit')
        ->middleware('can:update-compound')
        ->name('compound.edit');
    Route::livewire('/compound/{compound}/show', 'pages::compound.show')
        ->middleware('can:view-compound')
        ->name('compound.show');
});
