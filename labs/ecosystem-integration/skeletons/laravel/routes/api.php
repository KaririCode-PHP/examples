<?php

use App\Http\Controllers\SubscriptionController;
use Illuminate\Support\Facades\Route;

Route::get('/health', [SubscriptionController::class, 'health']);
Route::post('/subscriptions', [SubscriptionController::class, 'subscribe']);
