<?php

declare(strict_types=1);

use App\Http\Controllers\AuditEventController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QuestionController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Controllers\WorkspaceMemberController;
use App\Http\Controllers\WorkspaceQuotaController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware('auth')->group(function (): void {
    // Breeze sends users here after logging in; the workspace list is the
    // portal's real landing page, so this is just an alias.
    Route::redirect('/dashboard', '/workspaces')->middleware('verified')->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/workspaces', [WorkspaceController::class, 'index'])->name('workspaces.index');
    Route::get('/workspaces/create', [WorkspaceController::class, 'create'])->name('workspaces.create');
    Route::post('/workspaces', [WorkspaceController::class, 'store'])->name('workspaces.store');

    // Declared after /workspaces/create so that path is never mistaken for a
    // workspace identifier.
    Route::prefix('workspaces/{workspace}')->name('workspaces.')->group(function (): void {
        Route::get('/', [WorkspaceController::class, 'show'])->name('show');
        Route::delete('/', [WorkspaceController::class, 'destroy'])->name('destroy');

        Route::post('documents', [DocumentController::class, 'store'])->name('documents.store');
        Route::post('documents/sync', [DocumentController::class, 'sync'])->name('documents.sync');

        // Asking without a thread opens one; asking inside a thread continues
        // it. Scoped bindings resolve {conversation} as a child of
        // {workspace}, so one workspace's URL cannot reach another's thread.
        Route::post('questions', [QuestionController::class, 'store'])->name('questions.store');

        Route::get('conversations', [ConversationController::class, 'index'])->name('conversations.index');

        Route::scopeBindings()->group(function (): void {
            Route::get('conversations/{conversation}', [ConversationController::class, 'show'])
                ->name('conversations.show');
            Route::post('conversations/{conversation}/questions', [QuestionController::class, 'store'])
                ->name('conversations.questions.store');
        });

        Route::get('audit', [AuditEventController::class, 'index'])->name('audit.index');
        Route::patch('quota', [WorkspaceQuotaController::class, 'update'])->name('quota.update');

        Route::get('members', [WorkspaceMemberController::class, 'index'])->name('members.index');
        Route::post('members', [WorkspaceMemberController::class, 'store'])->name('members.store');
        Route::patch('members/{member}', [WorkspaceMemberController::class, 'update'])->name('members.update');
        Route::delete('members/{member}', [WorkspaceMemberController::class, 'destroy'])->name('members.destroy');
    });
});

require __DIR__.'/auth.php';
