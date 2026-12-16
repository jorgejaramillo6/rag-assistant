<?php

use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ChatController; // NUEVO
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', function () {
        return Inertia::render('dashboard');
    })->name('dashboard');

    // Documentos: listar (página) y subir (formulario)
    Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
    Route::post('documents', [DocumentController::class, 'store'])->name('documents.store');

        // NUEVO: chat RAG
    Route::get('chat', [ChatController::class, 'index'])->name('chat.index');
    Route::post('chat/ask', [ChatController::class, 'ask'])
        ->middleware('throttle:20,1') // máx. 20 preguntas por minuto por usuario
        ->name('chat.ask');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';