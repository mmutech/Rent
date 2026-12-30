<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('/agent/index', 'pages::agent.index')
        ->middleware('can:view-agent')
        ->name('agent.index');
    Route::livewire('/agent/create', 'pages::agent.create')
        ->middleware('can:create-agent')
        ->name('agent.create');
    Route::livewire('/agent/{agent}/edit', 'pages::agent.edit')
        ->middleware('can:update-agent')
        ->name('agent.edit');
    Route::livewire('/agent/{agent}/show', 'pages::agent.show')
        ->middleware('can:view-agent')
        ->name('agent.show');
});
