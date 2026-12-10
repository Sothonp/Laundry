<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\ReportPdfController;
use App\Livewire;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Guests
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

/*
|--------------------------------------------------------------------------
| Signed-in staff (admin + employee)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/', fn () => redirect()->route(auth()->user()->isAdmin() ? 'dashboard' : 'transactions.create'));

    Route::livewire('/transactions/new', Livewire\Transactions\Create::class)->name('transactions.create');
    Route::livewire('/transactions', Livewire\Transactions\Index::class)->name('transactions.index');
    Route::livewire('/transactions/{transaction:code}', Livewire\Transactions\Show::class)->name('transactions.show');

    Route::get('/transactions/{transaction:code}/receipt', [ReceiptController::class, 'show'])->name('receipts.show');
    Route::get('/transactions/{transaction:code}/receipt.pdf', [ReceiptController::class, 'pdf'])->name('receipts.pdf');

    // Visible to employees only when an admin granted "can record expenses" (enforced by ExpensePolicy).
    Route::livewire('/expenses', Livewire\Expenses\Index::class)->name('expenses.index');

    /*
    |----------------------------------------------------------------------
    | Admin only: money overview, reports, configuration
    |----------------------------------------------------------------------
    */
    Route::middleware('admin')->group(function () {
        Route::livewire('/dashboard', Livewire\Dashboard::class)->name('dashboard');
        Route::livewire('/transactions/{transaction:code}/edit', Livewire\Transactions\Create::class)->name('transactions.edit');
        Route::livewire('/payments', Livewire\Payments\Index::class)->name('payments.index');
        Route::livewire('/cash-register', Livewire\CashRegister\Index::class)->name('cash-register');

        Route::livewire('/reports/daily', Livewire\Reports\Daily::class)->name('reports.daily');
        Route::livewire('/reports/monthly', Livewire\Reports\Monthly::class)->name('reports.monthly');
        Route::livewire('/reports/yearly', Livewire\Reports\Yearly::class)->name('reports.yearly');
        Route::get('/reports/daily/pdf', [ReportPdfController::class, 'daily'])->name('reports.daily.pdf');
        Route::get('/reports/monthly/pdf', [ReportPdfController::class, 'monthly'])->name('reports.monthly.pdf');
        Route::get('/reports/yearly/pdf', [ReportPdfController::class, 'yearly'])->name('reports.yearly.pdf');

        Route::livewire('/services', Livewire\Services\Index::class)->name('services.index');
        Route::livewire('/employees', Livewire\Employees\Index::class)->name('employees.index');
        Route::livewire('/settings', Livewire\Settings\Index::class)->name('settings');
        Route::livewire('/audit-log', Livewire\AuditLogs\Index::class)->name('audit-log');
    });
});
