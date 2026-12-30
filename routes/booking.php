<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('/booking/index', 'pages::booking.index')
        ->middleware('can:view-booking')
        ->name('booking.index');
    Route::livewire('/booking/create', 'pages::booking.create')
        ->middleware('can:create-booking')
        ->name('booking.create');
    Route::livewire('/booking/{booking}/edit', 'pages::booking.edit')
        ->middleware('can:update-booking')
        ->name('booking.edit');
    Route::livewire('/booking/{booking}/show', 'pages::booking.show')
        ->middleware('can:view-booking')
        ->name('booking.show');
});
