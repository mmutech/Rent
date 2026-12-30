<?php

use App\Http\Controllers\Payments\PaymentCallbackController;
use App\Http\Controllers\Payments\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('/payment/index', 'pages::payment.index')
        ->middleware('can:view-payment')
        ->name('payment.index');
    Route::livewire('/payment/create', 'pages::payment.create')
        ->middleware('can:create-payment')
        ->name('payment.create');
    Route::livewire('/payment/checkout', 'pages::payment.checkout')
        ->middleware('can:create-payment')
        ->name('payment.checkout');
    Route::livewire('/payment/{payment}/gateway', 'pages::payment.gateway')
        ->middleware('can:view-payment')
        ->name('payment.gateway');
    Route::livewire('/payment/{payment}/edit', 'pages::payment.edit')
        ->middleware('can:update-payment')
        ->name('payment.edit');
    Route::livewire('/payment/{payment}/show', 'pages::payment.show')
        ->middleware('can:view-payment')
        ->name('payment.show');
});

Route::middleware('throttle:60,1')->group(function () {
    Route::post('/webhooks/payments/{provider}', PaymentWebhookController::class)
        ->name('webhooks.payment');

    Route::get('/payment/callback/{provider}', PaymentCallbackController::class)
        ->name('payment.callback');
});
