<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('/property/index', 'pages::property.index')
        ->middleware('can:view-property')
        ->name('property.index');
    Route::livewire('/property/create', 'pages::property.create')
        ->middleware('can:create-property')
        ->name('property.create');
    Route::livewire('/property/{property}/edit', 'pages::property.edit')
        ->middleware('can:update-property')
        ->name('property.edit');
    Route::livewire('/property/{property}/show', 'pages::property.show')
        ->middleware('can:view-property')
        ->name('property.show');
});
