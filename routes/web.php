<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ResultLookupController;
use App\Http\Controllers\RecapController;
use App\Http\Controllers\AdminAuthController;
use App\Http\Controllers\AdminDashboardController;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::post('/hasil/cari', [ResultLookupController::class, 'lookup'])->middleware('throttle:result-lookup')->name('results.lookup');
Route::get('/hasil-saya', [ResultLookupController::class, 'show'])->middleware('student.result.session')->name('results.show');
Route::get('/hasil-saya/pdf', [ResultLookupController::class, 'downloadPdf'])->middleware('student.result.session')->name('results.pdf');
Route::delete('/hasil-saya', [ResultLookupController::class, 'leave'])->middleware('student.result.session')->name('results.leave');
Route::get('/rekapitulasi', [RecapController::class, 'index'])->name('recap.index');

Route::get('/admin/login', [AdminAuthController::class, 'create'])->name('admin.login');
Route::post('/admin/login', [AdminAuthController::class, 'store'])->middleware('throttle:admin-login')->name('admin.login.store');
Route::middleware('admin.auth')->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::get('/students/{student}', [AdminDashboardController::class, 'show'])->name('students.show');
    Route::post('/pdf', [AdminDashboardController::class, 'upload'])->name('pdf.upload');
    Route::post('/import/csv', [AdminDashboardController::class, 'importCsv'])->middleware('admin.data.modify')->name('import.csv');
    Route::get('/import/template', [AdminDashboardController::class, 'downloadCsvTemplate'])->middleware('admin.data.modify')->name('import.template');
    Route::post('/import/biodata', [AdminDashboardController::class, 'importBiodata'])->middleware('admin.data.modify')->name('import.biodata');
    Route::get('/import/biodata/template', [AdminDashboardController::class, 'downloadBiodataTemplate'])->middleware('admin.data.modify')->name('import.biodata.template');
    Route::get('/export', [AdminDashboardController::class, 'export'])->name('export');
    Route::get('/export/pdf', [AdminDashboardController::class, 'exportPdf'])->name('export.pdf');
    Route::delete('/data/active-year', [AdminDashboardController::class, 'deleteActiveYearData'])->middleware('admin.data.modify')->name('data.delete');
    Route::post('/logout', [AdminAuthController::class, 'destroy'])->name('logout');
});
