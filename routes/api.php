<?php

use App\Http\Controllers\WebhookController;
use App\Http\Middleware\VerifyWebhookSignature;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;

// Order matters: verify the signature first, so unauthenticated traffic is rejected cheaply,
// then rate limit per source.
Route::post('/webhooks/{source}', [WebhookController::class, 'receive'])
    ->middleware([VerifyWebhookSignature::class, ThrottleRequests::using('webhooks')])
    ->name('webhooks.receive');
