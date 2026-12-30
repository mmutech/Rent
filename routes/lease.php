<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('/lease/index', 'pages::lease.index')
        ->middleware('can:view-lease')
        ->name('lease.index');
    Route::livewire('/lease/create', 'pages::lease.create')
        ->middleware('can:create-lease')
        ->name('lease.create');
    Route::livewire('/lease/{lease}/edit', 'pages::lease.edit')
        ->middleware('can:update-lease')
        ->name('lease.edit');
    Route::livewire('/lease/{lease}/show', 'pages::lease.show')
        ->middleware('can:view-lease')
        ->name('lease.show');
    Route::livewire('/lease/{lease}/print', 'pages::lease.print')
        ->middleware('can:print-lease')
        ->name('lease.print');
});
