<?php

use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Admin\ReportController;
use App\Livewire\Admin\Dashboard as AdminDashboard;
use App\Livewire\Admin\DataImports as AdminDataImports;
use App\Livewire\Admin\Users as AdminUsers;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Auth\Sessions;
use App\Livewire\Auth\TwoFactorChallenge;
use App\Livewire\Auth\TwoFactorSetup;
use App\Livewire\Editor\IntentQueue;
use App\Livewire\Intents\IntentThread;
use App\Livewire\Intents\MyIntents;
use App\Livewire\Projects\BrowseProjects;
use App\Livewire\Projects\Favorites as FavoritesComponent;
use App\Livewire\Projects\ProjectEditor;
use App\Livewire\Projects\ViewProject;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check() ? redirect()->route('dashboard') : redirect()->route('login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->name('login');
    Route::get('/register', Register::class)->name('register');
});

Route::middleware('auth')->group(function () {
    Route::get('/2fa', TwoFactorChallenge::class)->name('2fa.challenge');
    Route::post('/logout', LogoutController::class)->name('logout');
});

Route::middleware(['auth','2fa'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/projects', BrowseProjects::class)->name('projects.index');
    Route::get('/projects/new', ProjectEditor::class)->name('projects.new');
    Route::get('/projects/{id}/edit', ProjectEditor::class)->name('projects.edit');
    Route::get('/projects/{id}', ViewProject::class)->name('projects.show');

    Route::get('/intents', MyIntents::class)->name('intents.mine');
    Route::get('/intents/{id}', IntentThread::class)->name('intents.thread');
    Route::get('/favorites', FavoritesComponent::class)->name('favorites');

    Route::get('/profile/2fa', TwoFactorSetup::class)->name('profile.2fa');
    Route::get('/profile/sessions', Sessions::class)->name('profile.sessions');

    Route::middleware('role:admin,editor,author')->group(function () {
        Route::get('/queue', IntentQueue::class)->name('editor.queue');
    });

    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', AdminDashboard::class)->name('dashboard');
        Route::get('/users', AdminUsers::class)->name('users');
        Route::get('/imports', AdminDataImports::class)->name('imports');
        Route::get('/reports/intents', [ReportController::class, 'intents'])->name('reports.intents');
        Route::get('/reports/projects', [ReportController::class, 'projects'])->name('reports.projects');
    });
});
