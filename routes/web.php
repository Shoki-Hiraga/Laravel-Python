<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\PythonController;
use App\Http\Controllers\FormController;
use App\Http\Controllers\ImageController;
use App\Http\Controllers\PdfToExcelController;
use App\Http\Controllers\PurchaseResultsImageController;
use App\Http\Controllers\PythonRunnerController;
use App\Http\Controllers\PythonRunnerWindowsController;
use App\Http\Controllers\TierFormController;


/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

// ---- Public pages ----
Route::get('/', function () {
    return view('main.index'); // ← TOPはこっちを採用
})->name('TOP');

Route::get('/test', [PythonController::class, 'index'])->name('test');

Route::get('/autoscale', function () {
    return view('main.autoscale');
})->name('autoscale');


Route::get('/keisan_system_audit', function () {
    return view('main.Keisan_System_audit');
})->name('keisan_system_audit');

Route::get('/keisan_system_manage', function () {
    return view('main.Keisan_System_manage');
})->name('keisan_system_manage');

Route::get('/system_audit', function () {
    return view('main.System_audit');
})->name('system_audit');

Route::get('/aws_tran', function () {
    return view('main.AWS_transfer');
})->name('aws_tran');

Route::get('/aws_opt', function () {
    return view('main.AWS_optimization');
})->name('aws_opt');

Route::get('/q_top', function () {
    return view('main.q_top');
})->name('q_top');

Route::get('/q_top/historia-article', function () {
    return view('main.q_historia');
})->name('historia_article');

// ---- Form ----
Route::get('/form', [FormController::class, 'showForm'])->name('form');
Route::post('/form', [FormController::class, 'submitForm']);

// ---- Image Processing ----
Route::get('/images', [ImageController::class, 'index'])->name('images');
Route::post('/images/upload', [ImageController::class, 'upload']);
Route::post('/images/process', [ImageController::class, 'process']);
Route::get('/images/download/{id}', [ImageController::class, 'download']);
Route::delete('/images/{id}', [ImageController::class, 'destroy'])->name('images.destroy');

// ---- Purchase Result Image ----
Route::get('/purchase-results-images', [PurchaseResultsImageController::class, 'index'])->name('purchase_results_images.index');
Route::get('/purchase-results-images/create', [PurchaseResultsImageController::class, 'create'])->name('purchase_results_images.create');
Route::get('/purchase-results-images/{id}/download', [PurchaseResultsImageController::class, 'download'])->name('purchase_results_images.download');
Route::delete('/purchase-results-images/{id}', [PurchaseResultsImageController::class, 'destroy'])->name('purchase_results_images.destroy');
Route::post('/purchase-results-images', [PurchaseResultsImageController::class, 'store'])->name('purchase_results_images.store');

// ---- PDF to Excel ----
Route::get('/pdf-to-excel', [PdfToExcelController::class, 'index'])->name('pdf');
Route::post('/pdf-to-excel/upload', [PdfToExcelController::class, 'upload']);
Route::get('/pdf-to-excel/{id}', [PdfToExcelController::class, 'show']);
Route::post('/pdf-to-excel/{id}/process', [PdfToExcelController::class, 'process']);
Route::get('/pdf-to-excel/{id}/download', [PdfToExcelController::class, 'download']);

// ---- Tier判定フォーム ----
Route::prefix('tier-form')->controller(TierFormController::class)->group(function () {
    Route::get('/', 'index')->name('tier_form');
    Route::get('/list', 'list')->name('tier_form.list');
    Route::get('/makers/{maker}/models', 'models')->whereNumber('maker')->name('tier_form.models');
    Route::get('/models/{model}/grades', 'grades')->whereNumber('model')->name('tier_form.grades');
    Route::get('/types', 'types')->name('tier_form.types');
    Route::get('/judge', 'judge')->name('tier_form.judge');
});

// ---- Auth Required (Breeze) ----
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', function () {
        return view('dashboard');
    })->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// ---- Python Runner (環境判定して Controller 切り替え) ----
Route::middleware(['auth'])->group(function () {

    if (app()->environment('local')) {
        // ✅ Windows / ローカル環境
        Route::get('/python-runner', [PythonRunnerWindowsController::class, 'index'])->name('python.runner');
        Route::post('/python-runner/execute', [PythonRunnerWindowsController::class, 'execute'])->name('python.execute');
        Route::get('/python-log/{file}', [PythonRunnerWindowsController::class, 'log'])->where('file', '.*')->name('python.log');
        Route::post('/python-stop/{file}', [PythonRunnerWindowsController::class, 'stop'])->where('file', '.*')->name('python.stop');
    } else {
        // ✅ Linux / 本番環境
        Route::get('/python-runner', [PythonRunnerController::class, 'index'])->name('python.runner');
        Route::post('/python-runner/execute', [PythonRunnerController::class, 'execute'])->name('python.execute');
        Route::get('/python-log/{file}', [PythonRunnerController::class, 'log'])->where('file', '.*')->name('python.log');
        Route::post('/python-stop/{file}', [PythonRunnerController::class, 'stop'])->where('file', '.*')->name('python.stop');
    }
});

require __DIR__.'/auth.php';
