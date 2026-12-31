<?php

use App\Http\Controllers\Administrasi\ManajemenClusterController;
use App\Http\Controllers\Administrasi\ManajemenDirektoratController;
use App\Http\Controllers\Administrasi\ManajemenUserController;
use App\Http\Controllers\Administrasi\PengajuanController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\MonevSnpTokenController;
use App\Http\Controllers\ButirImageController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Djsn\PerekamanDjsnController;
use App\Http\Controllers\Djsn\ReportDjsnController;
use App\Http\Controllers\Djsn\ReviuDjsnController;
use App\Http\Controllers\Djsn\TanggapanDjsnController;
use App\Http\Controllers\Djsn\TindakLanjutDjsnController;
use App\Http\Controllers\Eksternal\PerekamanEksternalController;
use App\Http\Controllers\Eksternal\ReportEksternalController;
use App\Http\Controllers\Eksternal\ReviuEksternalController;
use App\Http\Controllers\Eksternal\TindakLanjutEksternalController;
use App\Http\Controllers\Kunjungan\ApprovalController as KunjunganApprovalController;
use App\Http\Controllers\Kunjungan\CalendarController as KunjunganCalendarController;
use App\Http\Controllers\Kunjungan\DashboardController as KunjunganDashboardController;
use App\Http\Controllers\Kunjungan\EmployeeController as KunjunganEmployeeController;
use App\Http\Controllers\Kunjungan\MapController as KunjunganMapController;
use App\Http\Controllers\Kunjungan\ReportController as KunjunganReportController;
use App\Http\Controllers\Kunjungan\VisitController as KunjunganVisitController;
use App\Http\Controllers\ProdukHukum\ProdukHukumController;
use App\Http\Controllers\ProdukHukum\ReportProdukHukumController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Ragab\PerekamanRagabController;
use App\Http\Controllers\Ragab\ReportRagabController;
use App\Http\Controllers\Ragab\ReviuRagabController;
use App\Http\Controllers\Ragab\TindakLanjutRagabController;
use App\Http\Controllers\Rawas\PerekamanRawasController;
use App\Http\Controllers\Rawas\ReportRawasController;
use App\Http\Controllers\Rawas\ReviuRawasController;
use App\Http\Controllers\Rawas\TindakLanjutRawasController;
use App\Http\Controllers\ReportDocumentController;
use App\Http\Controllers\ReviuPutaranController;
use App\Http\Controllers\Snp\ArsipSnpController;
use App\Http\Controllers\Snp\DashboardSnpController;
use App\Http\Controllers\Snp\KompilasiSnpController;
use App\Http\Controllers\Snp\MonevSsoController;
use App\Http\Controllers\Snp\PerekamanSnpController;
use App\Http\Controllers\Snp\ReportSnpController;
use App\Http\Controllers\Snp\ReviuSnpController;
use App\Http\Controllers\Snp\SnpButirImageController;
use App\Http\Controllers\Snp\TanggapanSnpController;
use App\Http\Controllers\Snp\TindakLanjutSnpController;
use App\Http\Controllers\WorkflowImageController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

Route::get('/workspace/monev/authorize', [MonevSsoController::class, 'authorizeLogin'])
    ->middleware(['auth', 'verified', 'throttle:20,1'])->name('workspace.monev.authorize');

Route::get('/workspace/apps', function (Request $request): View {
    abort_unless($request->user()->canManageMonevSnpToken(), 403);

    $loginUrl = config('services.monev_sbd.login_url') ?: (app()->isLocal() ? 'http://localhost:8000/login' : null);
    abort_unless($loginUrl, 404);

    if (config('services.monev_sbd.sso_callback') && config('services.monev_sbd.sso_secret')) {
        $loginUrl = config('services.monev_sbd.sso_start') ?: $loginUrl;

        if ($request->getHost() === 'localhost' && config('services.monev_sbd.sso_start')) {
            $loginUrl .= '?sidewas_host=localhost';
        }
    }

    return view('workspace-apps', ['monevLoginUrl' => $loginUrl]);
})->middleware(['auth', 'verified'])->name('workspace.apps');

Route::get('/', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

// Route::get('/register', function () {
//     return view('auth.register');
// });

// Route::get('/dashboard', function () {
//     return view('dashboard');
// })->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::post('/profile/monev-snp-token', [MonevSnpTokenController::class, 'store'])
        ->middleware(['verified', 'throttle:6,1'])->name('profile.monev-snp-token.store');
    Route::delete('/profile/monev-snp-token', [MonevSnpTokenController::class, 'destroy'])
        ->name('profile.monev-snp-token.destroy');
});

Route::prefix('kunjungan')->name('kunjungan.')->middleware(['auth', 'verified', 'can:access-kunjungan'])->group(function () {
    Route::get('/dashboard', KunjunganDashboardController::class)->name('dashboard');
    Route::get('/', [KunjunganVisitController::class, 'index'])->name('visits.index');
    Route::get('/create', [KunjunganVisitController::class, 'create'])->name('visits.create');
    Route::post('/', [KunjunganVisitController::class, 'store'])->name('visits.store');
    Route::get('/history', [KunjunganVisitController::class, 'history'])->name('history');
    Route::get('/calendar', KunjunganCalendarController::class)->name('calendar');
    Route::get('/map', KunjunganMapController::class)->name('map');
    Route::get('/approvals', [KunjunganApprovalController::class, 'index'])->name('approvals.index');
    Route::post('/{visit}/approve', [KunjunganApprovalController::class, 'approve'])->name('approvals.approve');
    Route::post('/{visit}/reject', [KunjunganApprovalController::class, 'reject'])->name('approvals.reject');
    Route::post('/{visit}/report/{report}/approve', [KunjunganApprovalController::class, 'approveReport'])->name('reports.approve');
    Route::post('/{visit}/report/{report}/reject', [KunjunganApprovalController::class, 'rejectReport'])->name('reports.reject');
    Route::get('/employees', [KunjunganEmployeeController::class, 'index'])->name('employees.index');
    Route::get('/{visit}', [KunjunganVisitController::class, 'show'])->name('visits.show');
    Route::get('/{visit}/edit', [KunjunganVisitController::class, 'edit'])->name('visits.edit');
    Route::put('/{visit}', [KunjunganVisitController::class, 'update'])->name('visits.update');
    Route::post('/{visit}/resubmit', [KunjunganVisitController::class, 'resubmit'])->name('visits.resubmit');
    Route::post('/{visit}/finish', [KunjunganVisitController::class, 'finish'])->name('visits.finish');
    Route::post('/{visit}/cancel', [KunjunganVisitController::class, 'cancel'])->name('visits.cancel');
    Route::post('/{visit}/report', [KunjunganReportController::class, 'store'])->name('reports.store');
    Route::get('/{visit}/report/{report}', [KunjunganReportController::class, 'show'])->name('reports.show');
    Route::get('/{visit}/report/{report}/download', [KunjunganReportController::class, 'download'])->name('reports.download');
});

require __DIR__.'/auth.php';

Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])
    ->name('google.redirect');

Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])
    ->name('google.callback');

// TODO: ADMINISTRASI
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/administrasi/manajemen-user', [ManajemenUserController::class, 'index'])
        ->name('administrasi.manajemen-user.index');

    Route::post('/administrasi/manajemen-user', [ManajemenUserController::class, 'store'])
        ->name('administrasi.manajemen-user.store');

    Route::patch('/administrasi/manajemen-user/{user}', [ManajemenUserController::class, 'update'])
        ->name('administrasi.manajemen-user.update');

    Route::delete('/administrasi/manajemen-user/{user}', [ManajemenUserController::class, 'destroy'])
        ->name('administrasi.manajemen-user.destroy');

    Route::get('/administrasi/manajemen-direktorat', [ManajemenDirektoratController::class, 'index'])
        ->name('administrasi.manajemen-direktorat.index');
    Route::post('/administrasi/manajemen-direktorat', [ManajemenDirektoratController::class, 'storeDirektorat'])
        ->name('administrasi.manajemen-direktorat.store');
    Route::patch('/administrasi/manajemen-direktorat/{direktorat}', [ManajemenDirektoratController::class, 'updateDirektorat'])
        ->name('administrasi.manajemen-direktorat.update');
    Route::patch('/administrasi/manajemen-direktorat/{direktorat}/status', [ManajemenDirektoratController::class, 'statusDirektorat'])
        ->name('administrasi.manajemen-direktorat.status');
    Route::delete('/administrasi/manajemen-direktorat/{direktorat}', [ManajemenDirektoratController::class, 'destroyDirektorat'])
        ->name('administrasi.manajemen-direktorat.destroy');
    Route::post('/administrasi/manajemen-direktorat/unit', [ManajemenDirektoratController::class, 'storeUnit'])
        ->name('administrasi.manajemen-direktorat.unit.store');
    Route::patch('/administrasi/manajemen-direktorat/unit/{unitKerja}', [ManajemenDirektoratController::class, 'updateUnit'])
        ->name('administrasi.manajemen-direktorat.unit.update');
    Route::patch('/administrasi/manajemen-direktorat/unit/{unitKerja}/status', [ManajemenDirektoratController::class, 'statusUnit'])
        ->name('administrasi.manajemen-direktorat.unit.status');
    Route::delete('/administrasi/manajemen-direktorat/unit/{unitKerja}', [ManajemenDirektoratController::class, 'destroyUnit'])
        ->name('administrasi.manajemen-direktorat.unit.destroy');
    Route::post('/administrasi/manajemen-direktorat/komite', [ManajemenDirektoratController::class, 'storeKomite'])
        ->name('administrasi.manajemen-direktorat.komite.store');
    Route::patch('/administrasi/manajemen-direktorat/komite/{komite}', [ManajemenDirektoratController::class, 'updateKomite'])
        ->name('administrasi.manajemen-direktorat.komite.update');
    Route::delete('/administrasi/manajemen-direktorat/komite/{komite}', [ManajemenDirektoratController::class, 'destroyKomite'])
        ->name('administrasi.manajemen-direktorat.komite.destroy');

    Route::prefix('administrasi/manajemen-cluster')->name('administrasi.manajemen-cluster.')->group(function () {
        Route::get('/', [ManajemenClusterController::class, 'index'])->name('index');
        Route::post('/cluster', [ManajemenClusterController::class, 'storeCluster'])->name('cluster.store');
        Route::patch('/cluster/{cluster}/status', [ManajemenClusterController::class, 'statusCluster'])->whereNumber('cluster')->name('cluster.status');
        Route::patch('/cluster/{cluster}/subcluster/{subCluster}/status', [ManajemenClusterController::class, 'statusSubCluster'])->whereNumber(['cluster', 'subCluster'])->name('subcluster.status');
        Route::patch('/cluster/{cluster}', [ManajemenClusterController::class, 'updateCluster'])->whereNumber('cluster')->name('cluster.update');
        Route::delete('/cluster/{cluster}', [ManajemenClusterController::class, 'destroyCluster'])->whereNumber('cluster')->name('cluster.destroy');
        Route::post('/subcluster', [ManajemenClusterController::class, 'storeSubCluster'])->name('subcluster.store');
        Route::patch('/cluster/{cluster}/subcluster/{subCluster}', [ManajemenClusterController::class, 'updateSubCluster'])->whereNumber(['cluster', 'subCluster'])->name('subcluster.update');
        Route::delete('/cluster/{cluster}/subcluster/{subCluster}', [ManajemenClusterController::class, 'destroySubCluster'])->whereNumber(['cluster', 'subCluster'])->name('subcluster.destroy');
        Route::get('/{module}', [ManajemenClusterController::class, 'show'])->name('show');
    });

    Route::get('/administrasi/pengajuan', [PengajuanController::class, 'index'])
        ->name('administrasi.pengajuan.index');

    Route::patch('/administrasi/pengajuan/{deleteRequest}/verify', [PengajuanController::class, 'verify'])
        ->name('administrasi.pengajuan.verify');

    Route::patch('/administrasi/pengajuan/{deleteRequest}/approve', [PengajuanController::class, 'approve'])
        ->name('administrasi.pengajuan.approve');

    Route::patch('/administrasi/pengajuan/{deleteRequest}/reject', [PengajuanController::class, 'reject'])
        ->name('administrasi.pengajuan.reject');
});

// TODO: PRODUK HUKUM
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/produk-hukum', [ProdukHukumController::class, 'index'])
        ->name('produk-hukum.index');

    Route::post('/produk-hukum', [ProdukHukumController::class, 'store'])
        ->name('produk-hukum.store');

    Route::get('/produk-hukum/rekap/pilihan', [ReportProdukHukumController::class, 'options'])
        ->name('produk-hukum.report.options');

    Route::post('/produk-hukum/rekap/download', [ReportProdukHukumController::class, 'download'])
        ->name('produk-hukum.report.download');

    Route::get('/produk-hukum/{produkHukum}', [ProdukHukumController::class, 'show'])
        ->name('produk-hukum.show');

    Route::post('/produk-hukum/{produkHukum}/request-access', [ProdukHukumController::class, 'requestAccess'])
        ->name('produk-hukum.request-access');

    Route::delete('/produk-hukum/{produkHukum}/request-delete', [ProdukHukumController::class, 'requestDelete'])
        ->name('produk-hukum.request-delete');

    Route::get('/produk-hukum/file/{file}/download', [ProdukHukumController::class, 'downloadFile'])
        ->name('produk-hukum.file.download');

    Route::get('/produk-hukum/file/{file}/preview', [ProdukHukumController::class, 'previewFile'])
        ->name('produk-hukum.file.preview');
});

Route::prefix('snp/arsip')->name('snp.arsip.')->middleware(['auth', 'verified', 'can:manage-snp-archive'])->group(function () {
    Route::get('/', [ArsipSnpController::class, 'index'])->name('index');
    Route::get('/tambah', [ArsipSnpController::class, 'create'])->name('create');
    Route::post('/', [ArsipSnpController::class, 'store'])->name('store');
    Route::get('/{arsip:uuid}/edit', [ArsipSnpController::class, 'edit'])->whereUuid('arsip')->name('edit');
    Route::patch('/{arsip:uuid}', [ArsipSnpController::class, 'update'])->whereUuid('arsip')->name('update');
    Route::delete('/{arsip:uuid}', [ArsipSnpController::class, 'destroy'])->whereUuid('arsip')->name('destroy');
    Route::get('/{arsip:uuid}/butir/tambah', [ArsipSnpController::class, 'createButir'])->whereUuid('arsip')->name('butir.create');
    Route::get('/{arsip:uuid}/butir/{butir}/edit', [ArsipSnpController::class, 'editButir'])->whereUuid(['arsip', 'butir'])->name('butir.edit');
    Route::post('/{archiveKey}/unggah/{jenis}', [ArsipSnpController::class, 'upload'])
        ->whereUuid('archiveKey')->whereIn('jenis', ['dokumen', 'gambar'])->name('upload');
});

Route::prefix('snp/arsip')->name('snp.arsip.')->middleware(['auth', 'verified', 'can:view-snp-archive'])->group(function () {
    Route::get('/{arsip:uuid}/dokumen/{slot}', [ArsipSnpController::class, 'dokumen'])
        ->whereUuid('arsip')->where('slot', '[a-z0-9-]+')->name('dokumen');
    Route::get('/{archiveKey}/gambar/{filename}', [ArsipSnpController::class, 'gambar'])
        ->whereUuid('archiveKey')->where('filename', '[a-f0-9-]{36}\.(png|jpg)')->name('gambar');
});

// TODO: SNP
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/snp/dashboard', [DashboardSnpController::class, 'index'])
        ->name('snp.dashboard');
    Route::get('/snp/dashboard/detil', [DashboardSnpController::class, 'detail'])
        ->name('snp.dashboard.detail');

    Route::get('/snp/perekaman', [PerekamanSnpController::class, 'index'])
        ->name('snp.perekaman');

    Route::post('/snp/perekaman', [PerekamanSnpController::class, 'storeRecord'])
        ->name('snp.perekaman.store');

    Route::post('/snp/perekaman/cek-nomor-surat', [PerekamanSnpController::class, 'checkLetterNumber'])
        ->name('snp.perekaman.cek-nomor-surat');

    Route::get('/snp/perekaman/tenggat', [PerekamanSnpController::class, 'previewDeadline'])
        ->name('snp.perekaman.tenggat');

    Route::get('/snp/perekaman/penerima-notifikasi', [PerekamanSnpController::class, 'notificationEmailOptions'])
        ->name('snp.perekaman.penerima-notifikasi');

    Route::post('/snp/perekaman/{record}/notifikasi/kirim-ulang', [PerekamanSnpController::class, 'retryNotifications'])
        ->name('snp.perekaman.notifikasi.kirim-ulang');

    Route::post('/snp/perekaman/{record}/butir', [PerekamanSnpController::class, 'storeButir'])
        ->name('snp.perekaman.butir.store');

    Route::post('/snp/perekaman/{record}/gambar', [SnpButirImageController::class, 'store'])
        ->middleware('throttle:30,1')->name('snp.butir-images.store');
    Route::get('/snp/perekaman/{record}/gambar/{filename}', [SnpButirImageController::class, 'show'])
        ->name('snp.butir-images.show');

    Route::patch('/snp/perekaman/{record}', [PerekamanSnpController::class, 'update'])
        ->name('snp.perekaman.update');

    Route::get('/snp/perekaman/{record}/dokumen', [PerekamanSnpController::class, 'downloadDokumen'])
        ->name('snp.perekaman.dokumen');

    Route::get('/snp/perekaman/{record}/dokumen-memo', [PerekamanSnpController::class, 'downloadDokumenMemo'])
        ->name('snp.perekaman.dokumen-memo');

    Route::delete('/snp/perekaman/{record}/request-delete', [PerekamanSnpController::class, 'requestDelete'])
        ->name('snp.perekaman.destroy.request');

    Route::delete('/snp/perekaman/{record}/permanent-delete', [PerekamanSnpController::class, 'deletePermanently'])
        ->name('snp.perekaman.destroy.permanent');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/snp/tanggapan', [TanggapanSnpController::class, 'index'])
        ->name('snp.tanggapan.index');

    Route::post('/snp/tanggapan/{butir}', [TanggapanSnpController::class, 'store'])
        ->name('snp.tanggapan.store');

    Route::patch('/snp/tanggapan/{tanggapan}', [TanggapanSnpController::class, 'update'])
        ->name('snp.tanggapan.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/snp/kompilasi', [KompilasiSnpController::class, 'index'])
        ->name('snp.kompilasi.index');

    Route::post('/snp/kompilasi/{butir}', [KompilasiSnpController::class, 'store'])
        ->name('snp.kompilasi.store');

    Route::patch('/snp/kompilasi/{kompilasi}/data-surat', [KompilasiSnpController::class, 'updateSurat'])
        ->name('snp.kompilasi.surat.update');

    Route::post('/snp/kompilasi/{butir}/gambar', [WorkflowImageController::class, 'snpKompilasi'])
        ->middleware('throttle:30,1')->name('snp.kompilasi.images.store');

    Route::get('/snp/kompilasi/{kompilasi}/dokumen', [KompilasiSnpController::class, 'downloadDokumen'])
        ->name('snp.kompilasi.dokumen');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/snp/reviu', [ReviuSnpController::class, 'index'])
        ->name('snp.reviu.index');

    Route::patch('/snp/reviu/{review}', [ReviuSnpController::class, 'update'])
        ->name('snp.reviu.update');

    Route::patch('/snp/reviu/{review}/koreksi', [ReviuSnpController::class, 'correct'])
        ->name('snp.reviu.correct');

    Route::post('/snp/reviu/{review}/gambar', [WorkflowImageController::class, 'snpReviu'])
        ->middleware('throttle:30,1')->name('snp.reviu.images.store');

    Route::get('/snp/reviu/{review}/dokumen', [ReviuSnpController::class, 'downloadDokumen'])
        ->name('snp.reviu.dokumen');

    Route::get('/snp/reviu/{review}/dokumen-memo', [ReviuSnpController::class, 'downloadDokumenMemo'])
        ->name('snp.reviu.dokumen-memo');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/snp/tindak-lanjut', [TindakLanjutSnpController::class, 'index'])
        ->name('snp.tindak-lanjut.index');

    Route::post('/snp/tindak-lanjut', [TindakLanjutSnpController::class, 'store'])
        ->name('snp.tindak-lanjut.store');

    Route::patch('/snp/tindak-lanjut/{tindakLanjut}', [TindakLanjutSnpController::class, 'update'])
        ->name('snp.tindak-lanjut.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/snp/report', [ReportSnpController::class, 'index'])
        ->name('snp.report.index');

    Route::get('/snp/report/monitoring', [ReportSnpController::class, 'unduhMonitoring'])
        ->name('snp.report.monitoring');

    Route::get('/snp/report/kompilasi/{kompilasi}/dokumen/{filename}', [ReportDocumentController::class, 'show'])
        ->defaults('module', 'snp')->whereNumber('kompilasi')->name('snp.report.dokumen');

    Route::post('/snp/report/cetak', [ReportSnpController::class, 'cetak'])
        ->name('snp.report.cetak');

    Route::post('/snp/report/download', [ReportSnpController::class, 'download'])
        ->name('snp.report.download');

    Route::post('/snp/report/cetak-custom', [ReportSnpController::class, 'cetakCustom'])
        ->name('snp.report.cetak-custom');

    Route::post('/snp/report/download-custom', [ReportSnpController::class, 'downloadCustom'])
        ->name('snp.report.download-custom');

    Route::post('/snp/report/cetak-excel', [ReportSnpController::class, 'cetakExcel'])
        ->name('snp.report.cetak-excel');

    Route::post('/snp/report/cetak-excel-custom', [ReportSnpController::class, 'cetakExcelCustom'])
        ->name('snp.report.cetak-excel-custom');
});

// TODO: RAGAB
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/ragab/perekaman', [PerekamanRagabController::class, 'index'])
        ->name('ragab.perekaman');

    Route::post('/ragab/perekaman', [PerekamanRagabController::class, 'storeRecord'])
        ->name('ragab.perekaman.store');

    Route::post('/ragab/perekaman/{record}/butir', [PerekamanRagabController::class, 'storeButir'])
        ->name('ragab.perekaman.butir.store');

    Route::post('/ragab/perekaman/{record}/gambar', [ButirImageController::class, 'store'])
        ->defaults('module', 'ragab')
        ->whereNumber('record')
        ->middleware('throttle:30,1')->name('ragab.butir-images.store');
    Route::get('/ragab/perekaman/{record}/gambar/{filename}', [ButirImageController::class, 'show'])
        ->defaults('module', 'ragab')
        ->whereNumber('record')
        ->name('ragab.butir-images.show');

    Route::patch('/ragab/perekaman/{record}', [PerekamanRagabController::class, 'update'])
        ->name('ragab.perekaman.update');

    Route::get('/ragab/perekaman/{record}/dokumen', [PerekamanRagabController::class, 'downloadDokumen'])
        ->name('ragab.perekaman.dokumen');

    Route::get('/ragab/perekaman/{record}/dokumen-memo', [PerekamanRagabController::class, 'downloadDokumenMemo'])
        ->name('ragab.perekaman.dokumen-memo');

    Route::delete('/ragab/perekaman/{record}/request-delete', [PerekamanRagabController::class, 'requestDelete'])
        ->name('ragab.perekaman.destroy.request');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/ragab/tindak-lanjut', [TindakLanjutRagabController::class, 'index'])
        ->name('ragab.tindak-lanjut.index');

    Route::post('/ragab/tindak-lanjut', [TindakLanjutRagabController::class, 'store'])
        ->name('ragab.tindak-lanjut.store');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/ragab/reviu', [ReviuRagabController::class, 'index'])
        ->name('ragab.reviu.index');

    Route::patch('/ragab/reviu/{review}', [ReviuRagabController::class, 'update'])
        ->name('ragab.reviu.update');

    Route::get('/ragab/reviu/{review}/dokumen', [ReviuRagabController::class, 'downloadDokumen'])
        ->name('ragab.reviu.dokumen');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/ragab/report', [ReportRagabController::class, 'index'])
        ->name('ragab.report.index');

    Route::post('/ragab/report/cetak', [ReportRagabController::class, 'cetak'])
        ->name('ragab.report.cetak');

    Route::post('/ragab/report/cetak-custom', [ReportRagabController::class, 'cetakCustom'])
        ->name('ragab.report.cetak-custom');

    Route::post('/ragab/report/cetak-excel', [ReportRagabController::class, 'cetakExcel'])
        ->name('ragab.report.cetak-excel');

    Route::post('/ragab/report/cetak-excel-custom', [ReportRagabController::class, 'cetakExcelCustom'])
        ->name('ragab.report.cetak-excel-custom');
});

// TODO: RAPAT EKSTERNAL
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/eksternal/perekaman', [PerekamanEksternalController::class, 'index'])
        ->name('eksternal.perekaman');

    Route::post('/eksternal/perekaman', [PerekamanEksternalController::class, 'storeRecord'])
        ->name('eksternal.perekaman.store');

    Route::post('/eksternal/perekaman/{record}/butir', [PerekamanEksternalController::class, 'storeButir'])
        ->name('eksternal.perekaman.butir.store');

    Route::post('/eksternal/perekaman/{record}/gambar', [ButirImageController::class, 'store'])
        ->defaults('module', 'eksternal')
        ->whereNumber('record')
        ->middleware('throttle:30,1')->name('eksternal.butir-images.store');
    Route::get('/eksternal/perekaman/{record}/gambar/{filename}', [ButirImageController::class, 'show'])
        ->defaults('module', 'eksternal')
        ->whereNumber('record')
        ->name('eksternal.butir-images.show');

    Route::patch('/eksternal/perekaman/{record}', [PerekamanEksternalController::class, 'update'])
        ->name('eksternal.perekaman.update');

    Route::get('/eksternal/perekaman/{record}/dokumen', [PerekamanEksternalController::class, 'downloadDokumen'])
        ->name('eksternal.perekaman.dokumen');

    Route::get('/eksternal/perekaman/{record}/dokumen-memo', [PerekamanEksternalController::class, 'downloadDokumenMemo'])
        ->name('eksternal.perekaman.dokumen-memo');

    Route::delete('/eksternal/perekaman/{record}/request-delete', [PerekamanEksternalController::class, 'requestDelete'])
        ->name('eksternal.perekaman.destroy.request');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/eksternal/tindak-lanjut', [TindakLanjutEksternalController::class, 'index'])
        ->name('eksternal.tindak-lanjut.index');

    Route::post('/eksternal/tindak-lanjut', [TindakLanjutEksternalController::class, 'store'])
        ->name('eksternal.tindak-lanjut.store');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/eksternal/reviu', [ReviuEksternalController::class, 'index'])
        ->name('eksternal.reviu.index');

    Route::patch('/eksternal/reviu/{review}', [ReviuEksternalController::class, 'update'])
        ->name('eksternal.reviu.update');

    Route::get('/eksternal/reviu/{review}/dokumen', [ReviuEksternalController::class, 'downloadDokumen'])
        ->name('eksternal.reviu.dokumen');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/eksternal/report', [ReportEksternalController::class, 'index'])
        ->name('eksternal.report.index');

    Route::post('/eksternal/report/cetak', [ReportEksternalController::class, 'cetak'])
        ->name('eksternal.report.cetak');

    Route::post('/eksternal/report/cetak-custom', [ReportEksternalController::class, 'cetakCustom'])
        ->name('eksternal.report.cetak-custom');

    Route::post('/eksternal/report/cetak-excel', [ReportEksternalController::class, 'cetakExcel'])
        ->name('eksternal.report.cetak-excel');

    Route::post('/eksternal/report/cetak-excel-custom', [ReportEksternalController::class, 'cetakExcelCustom'])
        ->name('eksternal.report.cetak-excel-custom');
});

// TODO: RAWAS
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/rawas/perekaman', [PerekamanRawasController::class, 'index'])
        ->name('rawas.perekaman');

    Route::post('/rawas/perekaman', [PerekamanRawasController::class, 'storeRecord'])
        ->name('rawas.perekaman.store');

    Route::post('/rawas/perekaman/{record}/butir', [PerekamanRawasController::class, 'storeButir'])
        ->name('rawas.perekaman.butir.store');

    Route::post('/rawas/perekaman/{record}/gambar', [ButirImageController::class, 'store'])
        ->defaults('module', 'rawas')
        ->whereNumber('record')
        ->middleware('throttle:30,1')->name('rawas.butir-images.store');
    Route::get('/rawas/perekaman/{record}/gambar/{filename}', [ButirImageController::class, 'show'])
        ->defaults('module', 'rawas')
        ->whereNumber('record')
        ->name('rawas.butir-images.show');

    Route::patch('/rawas/perekaman/{record}', [PerekamanRawasController::class, 'update'])
        ->name('rawas.perekaman.update');

    Route::get('/rawas/perekaman/{record}/dokumen', [PerekamanRawasController::class, 'downloadDokumen'])
        ->name('rawas.perekaman.dokumen');

    Route::get('/rawas/perekaman/{record}/dokumen-memo', [PerekamanRawasController::class, 'downloadDokumenMemo'])
        ->name('rawas.perekaman.dokumen-memo');

    Route::delete('/rawas/perekaman/{record}/request-delete', [PerekamanRawasController::class, 'requestDelete'])
        ->name('rawas.perekaman.destroy.request');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/rawas/tindak-lanjut', [TindakLanjutRawasController::class, 'index'])
        ->name('rawas.tindak-lanjut.index');

    Route::post('/rawas/tindak-lanjut', [TindakLanjutRawasController::class, 'store'])
        ->name('rawas.tindak-lanjut.store');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/rawas/reviu', [ReviuRawasController::class, 'index'])
        ->name('rawas.reviu.index');

    Route::patch('/rawas/reviu/{review}', [ReviuRawasController::class, 'update'])
        ->name('rawas.reviu.update');

    Route::get('/rawas/reviu/{review}/dokumen', [ReviuRawasController::class, 'downloadDokumen'])
        ->name('rawas.reviu.dokumen');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/rawas/report', [ReportRawasController::class, 'index'])
        ->name('rawas.report.index');

    Route::post('/rawas/report/cetak', [ReportRawasController::class, 'cetak'])
        ->name('rawas.report.cetak');

    Route::post('/rawas/report/cetak-custom', [ReportRawasController::class, 'cetakCustom'])
        ->name('rawas.report.cetak-custom');

    Route::post('/rawas/report/cetak-excel', [ReportRawasController::class, 'cetakExcel'])
        ->name('rawas.report.cetak-excel');

    Route::post('/rawas/report/cetak-excel-custom', [ReportRawasController::class, 'cetakExcelCustom'])
        ->name('rawas.report.cetak-excel-custom');
});

// TODO: DJSN
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/djsn/perekaman', [PerekamanDjsnController::class, 'index'])
        ->name('djsn.perekaman');

    Route::post('/djsn/perekaman', [PerekamanDjsnController::class, 'storeRecord'])
        ->name('djsn.perekaman.store');

    Route::post('/djsn/perekaman/{record}/butir', [PerekamanDjsnController::class, 'storeButir'])
        ->name('djsn.perekaman.butir.store');

    Route::post('/djsn/perekaman/{record}/gambar', [ButirImageController::class, 'store'])
        ->defaults('module', 'djsn')
        ->whereNumber('record')
        ->middleware('throttle:30,1')->name('djsn.butir-images.store');
    Route::get('/djsn/perekaman/{record}/gambar/{filename}', [ButirImageController::class, 'show'])
        ->defaults('module', 'djsn')
        ->whereNumber('record')
        ->name('djsn.butir-images.show');

    Route::patch('/djsn/perekaman/{record}', [PerekamanDjsnController::class, 'update'])
        ->name('djsn.perekaman.update');

    Route::get('/djsn/perekaman/{record}/dokumen', [PerekamanDjsnController::class, 'downloadDokumen'])
        ->name('djsn.perekaman.dokumen');

    Route::delete('/djsn/perekaman/{record}/request-delete', [PerekamanDjsnController::class, 'requestDelete'])
        ->name('djsn.perekaman.destroy.request');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/djsn/tanggapan', [TanggapanDjsnController::class, 'index'])
        ->name('djsn.tanggapan.index');

    Route::get('/djsn/kompilasi', [ReviuPutaranController::class, 'kompilasiIndex'])
        ->name('djsn.kompilasi.index');
    Route::post('/djsn/kompilasi/{butir}', [ReviuPutaranController::class, 'kompilasiStore'])
        ->whereNumber('butir')->name('djsn.kompilasi.store');
    Route::post('/djsn/kompilasi/{butir}/gambar', [WorkflowImageController::class, 'djsnKompilasi'])
        ->whereNumber('butir')->middleware('throttle:30,1')->name('djsn.kompilasi.images.store');
    Route::get('/djsn/kompilasi/{kompilasi}/dokumen', [ReviuPutaranController::class, 'kompilasiDokumen'])
        ->whereNumber('kompilasi')->name('djsn.kompilasi.dokumen');

    Route::post('/djsn/tanggapan/{butir}', [TanggapanDjsnController::class, 'store'])
        ->name('djsn.tanggapan.store');

    Route::patch('/djsn/tanggapan/{tanggapan}', [TanggapanDjsnController::class, 'update'])
        ->name('djsn.tanggapan.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/djsn/reviu', [ReviuDjsnController::class, 'index'])
        ->name('djsn.reviu.index');

    Route::get('/djsn/reviu/{review}/hasil-dokumen', [ReviuPutaranController::class, 'reviewDokumen'])
        ->defaults('module', 'djsn')->whereNumber('review')->name('djsn.reviu.hasil-dokumen');
    Route::get('/snp/reviu/{review}/hasil-dokumen', [ReviuPutaranController::class, 'reviewDokumen'])
        ->defaults('module', 'snp')->whereNumber('review')->name('snp.reviu.hasil-dokumen');

    Route::patch('/djsn/reviu/{review}', [ReviuDjsnController::class, 'update'])
        ->name('djsn.reviu.update');

    Route::post('/djsn/reviu/{review}/gambar', [WorkflowImageController::class, 'djsnReviu'])
        ->middleware('throttle:30,1')->name('djsn.reviu.images.store');

    Route::get('/djsn/reviu/{review}/dokumen', [ReviuDjsnController::class, 'downloadDokumen'])
        ->name('djsn.reviu.dokumen');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/djsn/tindak-lanjut', [TindakLanjutDjsnController::class, 'index'])
        ->name('djsn.tindak-lanjut.index');

    Route::post('/djsn/tindak-lanjut', [TindakLanjutDjsnController::class, 'store'])
        ->name('djsn.tindak-lanjut.store');

    Route::patch('/djsn/tindak-lanjut/{tindakLanjut}', [TindakLanjutDjsnController::class, 'update'])
        ->name('djsn.tindak-lanjut.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/djsn/report', [ReportDjsnController::class, 'index'])
        ->name('djsn.report.index');

    Route::get('/djsn/report/kompilasi/{kompilasi}/dokumen/{filename}', [ReportDocumentController::class, 'show'])
        ->defaults('module', 'djsn')->whereNumber('kompilasi')->name('djsn.report.dokumen');

    Route::post('/djsn/report/cetak', [ReportDjsnController::class, 'cetak'])
        ->name('djsn.report.cetak');

    Route::post('/djsn/report/cetak-custom', [ReportDjsnController::class, 'cetakCustom'])
        ->name('djsn.report.cetak-custom');

    Route::post('/djsn/report/cetak-excel', [ReportDjsnController::class, 'cetakExcel'])
        ->name('djsn.report.cetak-excel');

    Route::post('/djsn/report/cetak-excel-custom', [ReportDjsnController::class, 'cetakExcelCustom'])
        ->name('djsn.report.cetak-excel-custom');
});
