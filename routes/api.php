<?php

use App\Http\Controllers\Admin\ConversationActionController;
use App\Http\Controllers\Admin\ConversationController;
use App\Http\Controllers\Admin\MetricsController;
use App\Http\Controllers\WhatsAppWebhookController;
use App\Http\Middleware\EnsureAdminToken;
use App\Http\Middleware\VerifyWhatsAppSignature;
use Illuminate\Support\Facades\Route;

Route::prefix('webhooks/whatsapp')->group(function () {
    Route::get('/', [WhatsAppWebhookController::class, 'verify'])
        ->name('webhooks.whatsapp.verify');

    Route::post('/', [WhatsAppWebhookController::class, 'receive'])
        ->middleware(VerifyWhatsAppSignature::class)
        ->name('webhooks.whatsapp.receive');
});

Route::prefix('admin')->middleware(EnsureAdminToken::class)->name('admin.')->group(function () {
    Route::get('metrics', MetricsController::class)->name('metrics');
    Route::get('conversations', [ConversationController::class, 'index'])->name('conversations.index');
    Route::get('conversations/{conversation}', [ConversationController::class, 'show'])->name('conversations.show');
    Route::post('conversations/{conversation}/take-over', [ConversationActionController::class, 'takeOver'])->name('conversations.take-over');
    Route::post('conversations/{conversation}/hand-back', [ConversationActionController::class, 'handBack'])->name('conversations.hand-back');
    Route::post('conversations/{conversation}/close', [ConversationActionController::class, 'close'])->name('conversations.close');
    Route::post('conversations/{conversation}/messages', [ConversationActionController::class, 'sendMessage'])->name('conversations.messages.store');
});
