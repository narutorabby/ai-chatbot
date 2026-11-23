<?php

use App\Http\Controllers\ChatController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ChatController::class, 'show'])->block(30, 25);
Route::post('/chat/messages', [ChatController::class, 'send'])
    ->middleware('throttle:8,1')
    ->block(30, 25);
