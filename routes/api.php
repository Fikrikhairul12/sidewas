<?php

use App\Http\Controllers\Ragab\MonevRagabController;
use App\Http\Controllers\Ragab\TindakLanjutRagabController;
use App\Http\Controllers\Snp\MonevSnpController;
use App\Http\Controllers\Snp\MonevSnpReadController;
use App\Http\Controllers\Snp\MonevSsoController;
use App\Http\Controllers\Snp\SnpApiController;
use App\Http\Controllers\WorkflowImageController;
use Illuminate\Support\Facades\Route;

Route::post('/v1/monev/sso/exchange', [MonevSsoController::class, 'exchange'])
    ->middleware('throttle:30,1');

Route::prefix('v1/monev/ragab')->middleware(['auth:monev-snp', 'throttle:60,1,monev-ragab:', 'cache.headers:private;no_store'])->group(function (): void {
    Route::get('/monitoring', [MonevRagabController::class, 'index']);
    Route::get('/butir/{butir}', [MonevRagabController::class, 'show'])->whereNumber('butir');
    Route::get('/butir/{butir}/lampiran/{type}/{id}', [MonevRagabController::class, 'download'])
        ->whereNumber(['butir', 'id'])->whereIn('type', ['surat', 'memo', 'tindak-lanjut', 'reviu']);
    Route::post('/tindak-lanjut', [TindakLanjutRagabController::class, 'store'])
        ->middleware('throttle:15,1,monev-ragab-write:')->name('api.monev.ragab.tindak-lanjut');
});

Route::prefix('v1/monev/snp')->middleware(['auth:monev-snp', 'throttle:60,1,monev-snp:', 'cache.headers:private;no_store'])->group(function (): void {
    Route::get('/akun', [MonevSnpController::class, 'account']);
    Route::get('/monitoring', [MonevSnpReadController::class, 'monitoring']);
    Route::get('/report', [MonevSnpReadController::class, 'report']);
    Route::get('/detail', [MonevSnpReadController::class, 'detail']);
    Route::post('/butir/{butir}/kompilasi', [MonevSnpController::class, 'store'])->whereNumber('butir');
    Route::post('/butir/{butir}/kompilasi/gambar', [WorkflowImageController::class, 'monevSnpKompilasi'])
        ->whereNumber('butir')->middleware('throttle:30,1,monev-snp-image:');
    Route::get('/lampiran/{type}/{id}/{document}', [MonevSnpController::class, 'source'])
        ->whereIn('type', ['surat', 'tanggapan', 'tindak-lanjut'])
        ->whereNumber('id')
        ->whereIn('document', ['dokumen', 'dokumen_memo']);
    Route::get('/kompilasi/{compilation}/gambar/{image}', [MonevSnpReadController::class, 'compilationImage'])
        ->whereNumber(['compilation', 'image']);
    Route::get('/kompilasi/{id}/lampiran/bahan/{material}', [MonevSnpController::class, 'material'])
        ->whereNumber(['id', 'material']);
    Route::get('/kompilasi/{id}/lampiran/{document}', [MonevSnpController::class, 'compilation'])
        ->whereNumber('id')->whereIn('document', ['dokumen', 'surat', 'memo']);
});

Route::prefix('v1/snp')
    ->name('api.v1.snp.')
    ->middleware(['auth:snp-api', 'throttle:60,1,snp-api:', 'cache.headers:private;no_store'])
    ->group(function (): void {
        Route::get('/ringkasan', [SnpApiController::class, 'summary'])->name('summary');
        Route::get('/klaster', [SnpApiController::class, 'clusters'])->name('clusters');
        Route::get('/surat', [SnpApiController::class, 'index'])->name('index');
        Route::get('/surat/{record}', [SnpApiController::class, 'show'])->whereNumber('record')->name('show');
        Route::post('/surat', [SnpApiController::class, 'store'])->name('store');
        Route::patch('/surat/{record}', [SnpApiController::class, 'update'])->whereNumber('record')->name('update');
        Route::delete('/surat/{record}', [SnpApiController::class, 'destroy'])->whereNumber('record')->name('destroy');
        Route::get('/pengajuan/{pengajuan}', [SnpApiController::class, 'requestStatus'])->whereNumber('pengajuan')->name('request-status');
    });
