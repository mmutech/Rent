<?php

use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login')->name('home');

Route::middleware(['auth', 'verified', 'can:view-dashboard'])->group(function () {
    Route::livewire('dashboard', 'pages::dashboard.index')->name('dashboard');
});

require __DIR__.'/settings.php';
require __DIR__.'/compound.php';
require __DIR__.'/property.php';
require __DIR__.'/tenant.php';
require __DIR__.'/booking.php';
require __DIR__.'/payment.php';
require __DIR__.'/maintenance.php';
require __DIR__.'/agent.php';
require __DIR__.'/invoice.php';
require __DIR__.'/lease.php';
