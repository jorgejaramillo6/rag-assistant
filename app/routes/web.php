<?php

use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\ResourceController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use Illuminate\Support\Facades\Route;

// Aplicación interna: la raíz lleva al inicio (o al login si no hay sesión)
Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth'])->group(function () {
    // Inicio: lo ve todo usuario autenticado
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // Documentos: el menú da acceso a la página; los permisos por recurso
    // los revisa el controlador con DocumentAccess.
    Route::middleware('menu:documents')->group(function () {
        Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
        Route::post('documents', [DocumentController::class, 'store'])->name('documents.store');
        Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');
    });

    // Asistente (chat RAG)
    Route::middleware('menu:chat')->group(function () {
        Route::get('chat', [ChatController::class, 'index'])->name('chat.index');
        Route::post('chat/ask', [ChatController::class, 'ask'])
            ->middleware('throttle:20,1') // máx. 20 preguntas por minuto por usuario
            ->name('chat.ask');
    });

    // Administración: cada mantenedor tiene su propio menú
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::resource('users', UserController::class)
            ->only(['index', 'store', 'update', 'destroy'])
            ->middleware('menu:admin.users');

        Route::resource('profiles', ProfileController::class)
            ->only(['index', 'store', 'update', 'destroy'])
            ->middleware('menu:admin.profiles');

        Route::resource('resources', ResourceController::class)
            ->only(['index', 'store', 'update', 'destroy'])
            ->middleware('menu:admin.resources');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
