<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('/tenant/index', 'pages::tenant.index')
        ->middleware('can:view-tenant')
        ->name('tenant.index');
    Route::livewire('/tenant/create', 'pages::tenant.create')
        ->middleware('can:create-tenant')
        ->name('tenant.create');
    Route::livewire('/tenant/{tenant}/edit', 'pages::tenant.edit')
        ->middleware('can:update-tenant')
        ->name('tenant.edit');
    Route::livewire('/tenant/{tenant}/show', 'pages::tenant.show')
        ->middleware('can:view-tenant')
        ->name('tenant.show');
});
