<?php

use App\Http\Controllers\ChatController;
use App\Http\Controllers\SupportInboxController;
use App\Http\Controllers\SupportKnowledgeController;
use App\Http\Controllers\SupportLoginController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ChatController::class, 'show'])->block(30, 25);
Route::post('/chat/messages', [ChatController::class, 'send'])
    ->middleware('throttle:8,1')
    ->block(30, 25);
Route::post('/chat/new', [ChatController::class, 'startNew'])->block(30, 25);

Route::get('/support/login', [SupportLoginController::class, 'show'])->name('login');
Route::post('/support/login', [SupportLoginController::class, 'login'])->middleware('throttle:5,1');

Route::prefix('support')->name('support.')->middleware(['auth', 'can:manage-support'])->group(function () {
    Route::post('/logout', [SupportLoginController::class, 'logout'])->name('logout');
    Route::get('/', [SupportInboxController::class, 'index'])->name('index');
    Route::get('/knowledge', [SupportKnowledgeController::class, 'index'])->name('knowledge.index');
    Route::get('/knowledge/new', [SupportKnowledgeController::class, 'create'])->name('knowledge.create');
    Route::post('/knowledge', [SupportKnowledgeController::class, 'store'])->name('knowledge.store');
    Route::get('/knowledge/{article}', [SupportKnowledgeController::class, 'edit'])->whereNumber('article')->name('knowledge.edit');
    Route::put('/knowledge/{article}', [SupportKnowledgeController::class, 'update'])->whereNumber('article')->name('knowledge.update');
    Route::post('/knowledge/{article}/index', [SupportKnowledgeController::class, 'reindex'])->whereNumber('article')
        ->middleware('throttle:10,1')->name('knowledge.reindex');
    Route::get('/{conversation}', [SupportInboxController::class, 'show'])->whereUuid('conversation')->name('show');
    Route::post('/{conversation}/reply', [SupportInboxController::class, 'reply'])->whereUuid('conversation')->name('reply');
    Route::post('/{conversation}/resolve', [SupportInboxController::class, 'resolve'])->whereUuid('conversation')->name('resolve');
});
