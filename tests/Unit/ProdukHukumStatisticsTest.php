<?php

use App\Models\DeleteRequest;
use App\Models\ProdukHukum;
use App\Models\ProdukHukumFile;
use App\Models\ProdukHukumJenisPeraturan;
use App\Models\Role;
use App\Models\RoleType;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->withoutVite();
    config()->set('app.key', 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=');
    config()->set('database.default', 'mysql');
    foreach (['mysql', 'mysql_produk_hukum'] as $connection) {
        config()->set('database.connections.'.$connection, array_merge(config('database.connections.sqlite'), ['database' => ':memory:']));
        DB::purge($connection);
    }
    foreach (['0001_01_01_000000_create_users_table.php', '2026_05_07_000000_create_main_custom_tables.php', '2026_06_23_093422_create_produk_hukum_tables.php'] as $migration) {
        (require database_path('migrations/'.$migration))->up();
    }
    $role = Role::create(['name' => 'super_admin', 'display_name' => 'Super Admin', 'is_universal' => true]);
    $roleType = RoleType::create(['role_id' => $role->id, 'name' => 'super_admin']);
    $this->superAdmin = User::factory()->create(['status' => 'active']);
    $this->superAdmin->roleTypes()->attach($roleType->id, ['status' => 'active']);
    $this->actingAs($this->superAdmin);
    ProdukHukumJenisPeraturan::create(['nama' => 'Peraturan Direksi', 'singkatan' => 'PERDIR', 'is_active' => true]);
});

test('status statistics count all regulations beyond pagination and count documents instead of files', function () {
    foreach (['berlaku' => 11, 'tidak_berlaku' => 2, 'draft' => 3] as $status => $total) {
        for ($index = 0; $index < $total; $index++) {
            $product = ProdukHukum::create(['judul' => 'Peraturan '.$status.' '.$index, 'tahun_peraturan' => 2026, 'status_peraturan' => $status]);
        }
    }
    foreach (['lampiran-a.pdf', 'lampiran-b.pdf'] as $name) {
        ProdukHukumFile::create(['produk_hukum_id' => $product->id, 'nama_file' => $name]);
    }
    $response = $this->get(route('produk-hukum.index'))->assertOk()
        ->assertViewHas('statusStatistics', ['berlaku' => 11, 'tidak_berlaku' => 2, 'draft' => 3])
        ->assertViewHas('produkHukums', fn ($items) => $items->total() === 16 && $items->count() === 8)
        ->assertSee('Statistik Peraturan')->assertSee('Semua Status');

    $document = new DOMDocument;
    $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $cards = $xpath->query('//section[@aria-labelledby="statistik-peraturan-title"]//dl/div');
    expect($cards->length)->toBe(4);
    expect($cards->item(0)->getAttribute('class'))->toContain('statistics-dashboard__hero');
    foreach ([['Total Produk Hukum', '16'], ['Berlaku', '11'], ['Tidak Berlaku', '2'], ['Draf', '3']] as $index => [$label, $count]) {
        $card = $cards->item($index);
        expect(trim($xpath->evaluate('string(.//dt)', $card)))->toBe($label)
            ->and(trim($xpath->evaluate('string(.//span[@data-statistics-number-text])', $card)))->toBe($count)
            ->and($xpath->query('.//svg', $card)->length)->toBe(1);
    }
    expect($xpath->query('//form[@method="GET"]//select[@name="status_peraturan"]')->length)->toBe(1);
});

test('status filter selects the requested status and leaves overview totals unchanged', function (string $status) {
    foreach (['berlaku', 'tidak_berlaku', 'draft'] as $value) {
        ProdukHukum::create(['judul' => 'Peraturan '.$value, 'tahun_peraturan' => 2026, 'status_peraturan' => $value]);
    }
    $response = $this->get(route('produk-hukum.index', ['status_peraturan' => $status]))->assertOk()
        ->assertViewHas('statusStatistics', ['berlaku' => 1, 'tidak_berlaku' => 1, 'draft' => 1])
        ->assertViewHas('produkHukums', fn ($items) => $items->total() === 1 && $items->first()->status_peraturan === $status);

    $document = new DOMDocument;
    $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    expect((new DOMXPath($document))->query('//select[@id="filter-status-peraturan"]/option[@selected]')->item(0)->getAttribute('value'))->toBe($status);
})->with(['berlaku', 'tidak_berlaku', 'draft']);

test('status works together with all existing filters and is retained by pagination', function () {
    $attributes = ['judul' => 'Arsip Digital', 'tahun_peraturan' => 2026, 'bidang_pengaturan' => 'Administrasi', 'jenis_bentuk_peraturan' => 'Peraturan Direksi', 'status_peraturan' => 'draft'];
    for ($index = 0; $index < 9; $index++) {
        ProdukHukum::create($attributes);
    }
    foreach (['judul' => 'Layanan', 'tahun_peraturan' => 2025, 'bidang_pengaturan' => 'Keuangan', 'jenis_bentuk_peraturan' => 'Keputusan Direksi', 'status_peraturan' => 'berlaku'] as $field => $value) {
        ProdukHukum::create(array_replace($attributes, [$field => $value]));
    }
    $filters = ['keyword' => 'Arsip', 'tahun_peraturan' => 2026, 'bidang_pengaturan' => 'Administrasi', 'jenis_bentuk_peraturan' => 'Peraturan Direksi', 'status_peraturan' => 'draft'];
    $this->get(route('produk-hukum.index', $filters))->assertOk()
        ->assertViewHas('produkHukums', function ($items) use ($filters) {
            parse_str(parse_url($items->nextPageUrl(), PHP_URL_QUERY), $query);
            foreach ($filters as $key => $value) {
                expect((string) $query[$key])->toBe((string) $value);
            }

            return $items->total() === 9 && $items->count() === 8;
        });
    $this->get(route('produk-hukum.index', $filters + ['page' => 2]))->assertOk()
        ->assertViewHas('produkHukums', fn ($items) => $items->total() === 9 && $items->count() === 1);
    $this->get(route('produk-hukum.index'))->assertOk()->assertViewHas('produkHukums', fn ($items) => $items->total() === 14);
});

test('empty statuses display zero and an empty status filter includes all records', function () {
    $this->get(route('produk-hukum.index'))->assertOk()
        ->assertSee('Belum ada produk hukum')
        ->assertViewHas('statusStatistics', ['berlaku' => 0, 'tidak_berlaku' => 0, 'draft' => 0]);
    ProdukHukum::create(['judul' => 'Draf saja', 'status_peraturan' => 'draft']);
    $this->get(route('produk-hukum.index', ['status_peraturan' => 'berlaku']))->assertOk()
        ->assertSee('Tidak ada hasil pencarian')
        ->assertSee('1 aktif')
        ->assertViewHas('produkHukums', fn ($items) => $items->isEmpty())
        ->assertViewHas('statusStatistics', ['berlaku' => 0, 'tidak_berlaku' => 0, 'draft' => 1]);
    $this->get(route('produk-hukum.index', ['status_peraturan' => '']))->assertOk()
        ->assertViewHas('produkHukums', fn ($items) => $items->total() === 1);
});

test('invalid status filter is rejected in its own error bag', function () {
    $this->from(route('produk-hukum.index'))->get(route('produk-hukum.index', ['status_peraturan' => 'unknown']))
        ->assertRedirect(route('produk-hukum.index'))->assertSessionHasErrors(['status_peraturan'], null, 'filters');
    $this->get(route('produk-hukum.index'))->assertOk()->assertSee('role="alert"', false);
    $this->getJson(route('produk-hukum.index', ['status_peraturan' => ['draft']]))->assertUnprocessable()->assertJsonValidationErrors('status_peraturan');
});

test('viewer sees counts and status filtering without gaining access to confidential contents', function () {
    $role = Role::create(['name' => 'viewer', 'display_name' => 'Viewer']);
    $roleType = RoleType::create(['role_id' => $role->id, 'name' => 'viewer_produk_hukum']);
    $viewer = User::factory()->create(['status' => 'active']);
    $viewer->roleTypes()->attach($roleType->id, ['status' => 'active']);
    $product = ProdukHukum::create(['judul' => 'Dokumen rahasia', 'status_peraturan' => 'draft', 'sifat_dokumen' => 'rahasia', 'abstrak' => 'Isi tidak boleh ditampilkan']);
    $file = $product->files()->create(['nama_file' => 'Lampiran internal.pdf', 'path_file' => 'produk-hukum/dokumen-internal.pdf']);
    $this->actingAs($viewer)->get(route('produk-hukum.index', ['status_peraturan' => 'draft']))->assertOk()
        ->assertViewHas('statusStatistics', ['berlaku' => 0, 'tidak_berlaku' => 0, 'draft' => 1])
        ->assertSee('Ajukan Akses')
        ->assertDontSee('Isi tidak boleh ditampilkan')
        ->assertDontSee($file->nama_file)
        ->assertDontSee('1 lampiran')
        ->assertDontSee('Tambah Produk Hukum')
        ->assertDontSee('Aksi lainnya');
    $this->get(route('produk-hukum.show', $product))->assertForbidden();
    $this->get(route('produk-hukum.file.preview', $file))->assertForbidden();
    $this->get(route('produk-hukum.file.download', $file))->assertForbidden();
    $this->delete(route('produk-hukum.request-delete', $product))->assertForbidden();
    $this->actingAs(User::factory()->create(['status' => 'active']))->get(route('produk-hukum.index'))->assertForbidden();
});

test('detail links only accessible relations and keeps the filter and page when returning to the catalog', function () {
    $role = Role::create(['name' => 'viewer', 'display_name' => 'Viewer']);
    $roleType = RoleType::create(['role_id' => $role->id, 'name' => 'viewer_produk_hukum']);
    $viewer = User::factory()->create(['status' => 'active']);
    $viewer->roleTypes()->attach($roleType->id, ['status' => 'active']);

    $document = ProdukHukum::create([
        'judul' => 'Arsip Digital', 'abstrak' => 'Ringkasan arsip', 'muatan_substansial' => 'Muatan arsip',
        'sumber_ln_tbn' => 'Sumber penerbitan arsip', 'subjek' => 'Klasifikasi arsip', 'keterangan' => 'Keterangan arsip',
    ]);
    $public = ProdukHukum::create(['judul' => 'Edaran Publik', 'kode_produk_hukum' => 'PH-REF-PUBLIK']);
    $restricted = ProdukHukum::create(['judul' => 'Judul rahasia terkait', 'kode_produk_hukum' => 'PH-REF-TERBATAS', 'sifat_dokumen' => 'rahasia', 'nomor_peraturan_keputusan' => 'NOMOR-TERBATAS']);
    $document->relasis()->create(['jenis_relasi' => 'terkait', 'produk_hukum_terkait_id' => $public->id, 'keterangan' => 'Referensi publik']);
    $document->relasis()->create(['jenis_relasi' => 'mengubah', 'produk_hukum_terkait_id' => $restricted->id, 'keterangan' => 'Deskripsi hubungan terbatas']);
    $document->relasis()->create(['jenis_relasi' => 'mencabut', 'nomor_produk_hukum_terkait' => 'ARSIP-EKSTERNAL', 'judul_terkait' => 'Rujukan eksternal']);
    $filters = ['keyword' => 'Arsip', 'status_peraturan' => 'berlaku', 'page' => 2];
    $documentUrl = route('produk-hukum.show', ['produkHukum' => $document] + $filters);
    $restrictedUrl = route('produk-hukum.show', ['produkHukum' => $restricted] + $filters);

    $this->actingAs($viewer)->get($documentUrl)->assertOk()
        ->assertSee(e(route('produk-hukum.index', $filters)), false)
        ->assertSee(e(route('produk-hukum.show', ['produkHukum' => $public] + $filters)), false)
        ->assertSeeInOrder(['Ringkasan arsip', 'Muatan arsip', 'Sumber penerbitan arsip', 'Klasifikasi arsip', 'Keterangan arsip'])
        ->assertSee('Rujukan eksternal')
        ->assertSee('Peraturan terkait memerlukan persetujuan akses.')
        ->assertDontSee($restricted->judul)
        ->assertDontSee('NOMOR-TERBATAS')
        ->assertDontSee('Deskripsi hubungan terbatas')
        ->assertDontSee(e($restrictedUrl), false);

    DeleteRequest::create([
        'type_code' => 'produk_hukum',
        'database_name' => 'sidewas_produk_hukum',
        'table_name' => 'tb_produk_hukum',
        'record_key' => (string) $restricted->id,
        'record_label' => $restricted->kode_produk_hukum,
        'reason' => json_encode(['action' => 'view_produk_hukum']),
        'status' => 'approved',
        'requested_by' => $viewer->id,
        'requested_at' => now(),
    ]);

    $this->get($documentUrl)->assertOk()
        ->assertSee(e($restrictedUrl), false)
        ->assertSee('Deskripsi hubungan terbatas');
    $this->get($restrictedUrl)->assertOk();
});

test('detail file actions use the existing preview, download, and link responses', function () {
    $document = ProdukHukum::create(['judul' => 'Dokumen lampiran']);
    $filePath = 'produk-hukum/qa-'.Str::uuid().'.pdf';
    $pdf = Pdf::loadHTML('<p>Lampiran peraturan untuk pengujian.</p>')->output();
    Storage::disk('public')->put($filePath, $pdf);

    try {
        $file = $document->files()->create([
            'nama_file' => 'Lampiran peraturan.pdf', 'path_file' => $filePath, 'mime_type' => 'application/pdf',
            'ukuran_file' => strlen($pdf),
        ]);
        $link = $document->files()->create([
            'nama_file' => 'Rujukan JDIH', 'bentuk_file' => 'link', 'link_file' => 'https://example.test/peraturan',
        ]);
        $missing = $document->files()->create(['nama_file' => 'Lampiran belum dimuat.pdf']);

        $this->get(route('produk-hukum.show', $document))->assertOk()
            ->assertSee('Dokumen dan Lampiran')
            ->assertSee(e(route('produk-hukum.file.preview', $file)), false)
            ->assertSee(e(route('produk-hukum.file.download', $file)), false)
            ->assertSee(e(route('produk-hukum.file.download', $link)), false)
            ->assertSee('File belum tersedia.')
            ->assertDontSee(e(route('produk-hukum.file.preview', $missing)), false)
            ->assertDontSee(e(route('produk-hukum.file.download', $missing)), false)
            ->assertDontSee(e(route('produk-hukum.file.preview', $link)), false);
        $preview = $this->get(route('produk-hukum.file.preview', $file))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect($preview->headers->get('Content-Disposition'))->toStartWith('inline');
        $this->get(route('produk-hukum.file.download', $file))->assertDownload($file->nama_file);
        $this->get(route('produk-hukum.file.download', $link))->assertRedirect($link->link_file);
    } finally {
        Storage::disk('public')->delete($filePath);
    }
});

test('the regulation library works across viewport sizes with real list and detail views', function () {
    $this->withVite();
    Vite::useHotFile(storage_path('framework/testing/produk-hukum-vite.hot'));
    $titles = [
        'Pedoman Klasifikasi dan Akses Arsip Pengawasan',
        'Standar Retensi Arsip Digital di Lingkungan Organisasi',
        'Pedoman Pemberkasan Arsip Kegiatan Pengawasan',
        'Perubahan Jadwal Retensi Arsip Keuangan',
        'Ketentuan Pemindahan Arsip Inaktif ke Pusat Dokumen',
        'Petunjuk Pengelolaan Arsip Perjanjian Kerja Sama',
        'Tata Cara Registrasi dan Pemusnahan Arsip',
        'Mekanisme Penyimpanan Arsip Keputusan Direksi',
    ];

    for ($number = 1; $number <= 16; $number++) {
        $product = ProdukHukum::create([
            'judul' => $titles[($number - 1) % count($titles)],
            'nomor_peraturan_keputusan' => 'PD/'.$number.'/2026',
            'tahun_peraturan' => 2026,
            'jenis_bentuk_peraturan' => 'Peraturan Direksi',
            'bidang_pengaturan' => $number % 3 === 0 ? 'Tata Kelola Informasi' : 'Administrasi dan Kearsipan',
            'status_peraturan' => match ($number) {
                3, 7 => 'tidak_berlaku', 4, 8, 16 => 'draft', default => 'berlaku'
            },
            'sifat_dokumen' => $number === 13 ? 'rahasia' : 'publik',
        ]);
        if ($number === 1) {
            $related = $product;
        }
        $product->forceFill(['created_at' => now()->subMinutes(17 - $number)])->save();
    }

    $document = ProdukHukum::create([
        'judul' => 'Peraturan Direksi tentang Tata Kelola Arsip Digital, Keamanan Informasi, dan Jadwal Retensi Dokumen Pengawasan',
        'nomor_peraturan_keputusan' => 'PD/17/2026',
        'tahun_peraturan' => 2026,
        'jenis_bentuk_peraturan' => 'Peraturan Direksi',
        'singkatan_peraturan' => 'PERDIR',
        'bidang_pengaturan' => 'Tata Kelola dan Administrasi',
        'status_peraturan' => 'berlaku',
        'tanggal_penetapan' => '2026-09-01',
        'tanggal_diundangkan' => '2026-09-02',
        'sumber_ln_tbn' => 'Himpunan Peraturan Internal 2026',
        'subjek' => 'Pengelolaan arsip digital dan perlindungan informasi',
        'abstrak' => "Peraturan ini mengatur pengelolaan arsip digital di lingkungan organisasi.\n\nRuang lingkupnya meliputi pencatatan, penyimpanan, serta akses terhadap dokumen pengawasan.",
        'muatan_substansial' => 'Ketentuan mengenai klasifikasi arsip, jadwal retensi, dan tanggung jawab setiap unit pengelola.',
        'keterangan' => 'Digunakan sebagai rujukan pengelolaan arsip oleh unit kerja.',
    ]);
    $document->files()->create(['nama_file' => 'Naskah Peraturan Arsip Digital.pdf', 'path_file' => 'qa-naskah.pdf', 'ukuran_file' => 2479129]);
    $document->files()->create(['nama_file' => 'Lampiran Jadwal Retensi Arsip.xlsx', 'path_file' => 'qa-lampiran.xlsx', 'ukuran_file' => 63926, 'jenis_file' => 'lampiran']);
    $document->files()->create(['nama_file' => 'Panduan Klasifikasi Arsip Digital dan Pedoman Keamanan Informasi Tambahan.pdf', 'path_file' => 'qa-panduan.pdf', 'ukuran_file' => 64623]);
    $document->files()->create(['nama_file' => 'Referensi peraturan', 'bentuk_file' => 'link', 'link_file' => 'https://example.test/referensi-arsip']);
    $document->relasis()->create([
        'jenis_relasi' => 'terkait', 'produk_hukum_terkait_id' => $related->id,
        'keterangan' => 'Pedoman klasifikasi yang dirujuk dalam pengaturan akses arsip.',
    ]);
    $document->relasis()->create(['jenis_relasi' => 'mencabut', 'nomor_produk_hukum_terkait' => 'SE/07/2024', 'judul_terkait' => 'Pedoman penyimpanan arsip tahun 2024']);
    $filters = ['keyword' => 'Arsip', 'status_peraturan' => 'berlaku'];
    $detailRoute = route('produk-hukum.show', ['produkHukum' => $document] + $filters);

    $pages = [
        'index' => $this->get(route('produk-hukum.index'))->assertOk()->getContent(),
        'filtered' => $this->get(route('produk-hukum.index', $filters))->assertOk()->getContent(),
        'page2' => $this->get(route('produk-hukum.index', $filters + ['page' => 2]))->assertOk()->getContent(),
        'empty' => $this->get(route('produk-hukum.index', ['keyword' => 'Tidak ditemukan']))->assertOk()->getContent(),
        'detail' => $this->get($detailRoute)->assertOk()->getContent(),
    ];

    $process = new Process(['node', base_path('tests/Unit/ProdukHukumLibrary.browser.mjs')], base_path());
    $process->setInput(json_encode(['pages' => $pages, 'detailPath' => parse_url($detailRoute, PHP_URL_PATH)], JSON_THROW_ON_ERROR));
    $process->setTimeout(75)->run();
    expect($process->isSuccessful())->toBeTrue($process->getOutput().$process->getErrorOutput());
});
