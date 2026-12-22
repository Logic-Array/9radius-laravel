<?php

use Illuminate\Support\Facades\Route;
use NineRadius\Laravel\Http\WebhookController;

Route::post((string) config('nineradius.webhook.path', 'radius/webhook'), WebhookController::class)
    ->middleware((array) config('nineradius.webhook.middleware', []))
    ->name('nineradius.webhook');
