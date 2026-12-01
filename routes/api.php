<?php

use App\Http\Controllers\Snp\MonevSnpController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/monev/snp')->middleware('throttle:60,1')->group(function (): void {
    Route::post('/butir/{butir}/kompilasi', [MonevSnpController::class, 'store'])->whereNumber('butir');
    Route::get('/lampiran/{type}/{id}/{document}', [MonevSnpController::class, 'source'])
        ->whereIn('type', ['surat', 'tanggapan', 'tindak-lanjut'])
        ->whereNumber('id')
        ->whereIn('document', ['dokumen', 'dokumen_memo']);
    Route::get('/kompilasi/{id}/lampiran/bahan/{material}', [MonevSnpController::class, 'material'])
        ->whereNumber(['id', 'material']);
    Route::get('/kompilasi/{id}/lampiran/{document}', [MonevSnpController::class, 'compilation'])
        ->whereNumber('id')->whereIn('document', ['dokumen', 'surat', 'memo']);
});
