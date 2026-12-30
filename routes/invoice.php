<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('/invoice/index', 'pages::invoice.index')
        ->middleware('can:view-invoice')
        ->name('invoice.index');
    Route::livewire('/invoice/create', 'pages::invoice.create')
        ->middleware('can:create-invoice')
        ->name('invoice.create');
    Route::livewire('/invoice/{invoice}/edit', 'pages::invoice.edit')
        ->middleware('can:update-invoice')
        ->name('invoice.edit');
    Route::livewire('/invoice/{invoice}/show', 'pages::invoice.show')
        ->middleware('can:view-invoice')
        ->name('invoice.show');
});
