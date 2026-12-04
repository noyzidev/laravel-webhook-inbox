<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json(['service' => 'laravel-webhook-inbox', 'health' => '/up']));
