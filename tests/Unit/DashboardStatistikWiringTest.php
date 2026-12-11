<?php

use App\Http\Controllers\DashboardController;
use App\Models\LogActivity;
use App\Models\SnpButir;
use App\Models\SuratTahap;
use App\Models\User;
use App\View\Components\AppLayout;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Vite;
use Illuminate\View\Component;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

require_once __DIR__.'/WorkflowTestSetup.php';

beforeEach(function (): void {
    Component::resolveComponentsUsing(function (string $component, array $data): Component {
        if ($component === AppLayout::class) {
            return new class extends Component
            {
                public function render(): string
                {
                    return '{{ $slot }}';
                }
            };
        }

        return new $component(...$data);
    });
});

afterEach(function (): void {
    Component::forgetComponentsResolver();
});

function setUpDashboardMeetingDatabase(string $module): void
{
    $connection = 'mysql_'.$module;
    config(['database.connections.'.$connection => ['driver' => 'sqlite', 'database' => ':memory:']]);
    DB::purge($connection);
    $schema = Schema::connection($connection);

    $schema->create('tb_record', function (Blueprint $table) use ($module): void {
        $table->id();
        $table->string('id_'.$module)->unique();
        $table->string('nomor_surat')->nullable();
        $table->string('perihal_surat')->nullable();
        $table->date('tanggal_surat')->nullable();
        $table->date('jth_tempo')->nullable();
        $table->string('status')->default('dalam_proses');
        $table->timestamps();
    });
    $schema->create('tb_butir_'.$module, function (Blueprint $table) use ($module): void {
        $table->id();
        $table->string('id_'.$module);
        $table->string('id_butir_'.$module)->unique();
        $table->string('status');
        $table->timestamps();
    });
    $schema->create('tb_butir_pic', function (Blueprint $table) use ($module): void {
        $table->id();
        $table->string('id_butir_'.$module);
        $table->foreignId('unit_kerja_id')->nullable();
        $table->foreignId('komite_id')->nullable();
    });
}

function seedDashboardMeeting(string $module, string $date, string $deadline, array $statuses): string
{
    $connection = DB::connection('mysql_'.$module);
    $id = 'SURAT-'.strtoupper($module);
    $connection->table('tb_record')->insert([
        'id_'.$module => $id,
        'perihal_surat' => 'Perihal '.$module,
        'tanggal_surat' => $date,
        'jth_tempo' => $deadline,
    ]);
    foreach ($statuses as $index => $status) {
        $connection->table('tb_butir_'.$module)->insert([
            'id_'.$module => $id,
            'id_butir_'.$module => $id.'.'.($index + 1),
            'status' => $status,
            'created_at' => $date,
        ]);
    }

    return $id;
}

function seedDashboardActivity(User $actor, string $module): void
{
    LogActivity::forceCreate([
        'user_id' => $actor->id,
        'type_code' => $module,
        'database_name' => 'sidewas_'.$module,
        'table_name' => 'tb_record',
        'action' => 'create',
        'description' => 'Aktivitas untuk '.$module,
        'created_at' => now()->subMinute(),
    ]);
}

test('dashboard route uses statistik controller', function (): void {
    $route = Route::getRoutes()->getByName('dashboard');

    expect($route)->not->toBeNull()
        ->and($route->getActionName())->toBe(DashboardController::class.'@index');
});

test('dashboard displays both workflows and shares status counts between cards charts and tables', function (): void {
    setUpWorkflowTestDatabase();
    $this->travelTo(Carbon::parse('2026-12-10 09:30', 'Asia/Jakarta'));
    $actor = workflowUser('super_admin');
    $actor->update(['email' => 'dashboard-test@bpjsketenagakerjaan.go.id']);
    $snp = workflowButir('snp');
    SnpButir::create(['id_snp' => $snp->id_snp, 'butir_snp' => 'Butir kedua untuk surat yang sama']);
    workflowButir('djsn');

    foreach (['rawas', 'ragab', 'eksternal'] as $module) {
        setUpDashboardMeetingDatabase($module);
        seedDashboardActivity($actor, $module);
    }
    seedDashboardActivity($actor, 'snp');
    seedDashboardActivity($actor, 'djsn');
    $rawas = seedDashboardMeeting('rawas', '2026-11-05', '2026-12-05', ['diusulkan_tuntas', 'selesai_tuntas']);
    $ragab = seedDashboardMeeting('ragab', '2026-11-15', '2026-12-15', ['dalam_proses']);
    seedDashboardMeeting('eksternal', '2026-03-21', '2026-12-28', ['terbit']);
    DB::connection('mysql_rawas')->table('tb_butir_pic')->insert(['id_butir_rawas' => $rawas.'.1', 'unit_kerja_id' => 1]);

    $this->post(route('login'), ['email' => $actor->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));

    $response = $this->get(route('dashboard'))
        ->assertOk()
        ->assertSeeInOrder([
            'SISTEM INFORMASI DEWAN PENGAWAS', 'Selamat Datang',
            'Pantau perkembangan surat, tindak lanjut, dan aktivitas pengawasan dalam satu sistem yang terintegrasi.',
            'Kamis, 10 Desember 2026', 'Statistik Pengawasan', 'Ringkasan perkembangan aktivitas pengawasan.',
            'Pembaruan surat dan butir terakhir', 'Perbarui', 'Filter statistik',
            'Pengawasan SNP dan DJSN', 'Distribusi Status Surat',
            'Pengawasan Rawas, Ragab, dan Rapat Eksternal', 'Distribusi Status Butir',
            'Tindak Lanjut yang Perlu Perhatian', 'Aktivitas Terbaru',
        ])
        ->assertSee('<h1>Selamat Datang</h1>', false)
        ->assertSee('<h2>Statistik Pengawasan</h2>', false)
        ->assertSee('<time datetime="2026-12-10">Kamis, 10 Desember 2026</time>', false)
        ->assertDontSee('aria-label="Alur pengawasan"', false)
        ->assertSee('aria-label="Jumlah surat menurut status dan modul"', false)
        ->assertSee('aria-label="Jumlah butir menurut status dan modul"', false)
        ->assertSee('data-statistics-number="surat:secondary" data-statistics-value="3"', false)
        ->assertSee('Aktivitas untuk snp')
        ->assertSee('Aktivitas untuk djsn')
        ->assertSee('Aktivitas untuk rawas')
        ->assertSee('Aktivitas untuk ragab')
        ->assertSee('Aktivitas untuk eksternal')
        ->assertSee('Lewat tenggat')
        ->assertSee('Mendekati tenggat')
        ->assertSee('Belum ada email PIC aktif untuk butir ini.')
        ->assertSee('href="https://mail.google.com/mail/?view=cm', false);

    $sections = $response->viewData('sections');
    expect($sections->keys()->all())->toBe(['surat', 'butir'])
        ->and($sections['surat']['modules']->keys()->all())->toBe(['snp', 'djsn'])
        ->and($sections['surat']['total'])->toBe(2)
        ->and($sections['surat']['items'])->toBe(3)
        ->and($sections['butir']['modules']->keys()->all())->toBe(['rawas', 'ragab', 'eksternal'])
        ->and($sections['butir']['total'])->toBe(4)
        ->and($sections['butir']['complete'])->toBe(1)
        ->and($sections['butir']['progress'])->toBe(25.0)
        ->and($sections['butir']['overdue_items'])->toBe(1)
        ->and($response->viewData('attentionRows')->firstWhere('id', $rawas)['deadline_state'])->toBe('overdue')
        ->and($response->viewData('attentionRows')->firstWhere('id', $ragab)['deadline_state'])->toBe('soon');

    $document = new DOMDocument;
    $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    foreach ($sections as $workflow => $summary) {
        $node = $xpath->query('//section[@data-statistics-workflow="'.$workflow.'"]')->item(0);
        $chart = json_decode($xpath->query('.//script[@data-statistics-chart-data]', $node)->item(0)->textContent, true);
        $tableTotals = array_map(fn (DOMNode $cell): int => (int) trim($cell->textContent), iterator_to_array($xpath->query('.//tfoot//td', $node)));
        expect(array_column($chart['rows'], 'total'))->toBe($tableTotals)
            ->and(array_sum(array_column($chart['statuses'], 'count')))->toBe($summary['total'])
            ->and($chart['statuses'])->toBe($summary['distribution']->all());
    }
});

test('dashboard filters each status independently and applies the shared filters to stats and attention', function (): void {
    setUpWorkflowTestDatabase();
    $this->travelTo(Carbon::parse('2026-12-10 09:30', 'Asia/Jakarta'));
    $actor = workflowUser('super_admin');
    $letter = workflowButir('snp')->record;
    DB::connection('mysql_snp')->table('tb_record')->where('id', $letter->id)->update(['status' => 'tuntas']);
    workflowButir('djsn');
    foreach (['rawas', 'ragab', 'eksternal'] as $module) {
        setUpDashboardMeetingDatabase($module);
        seedDashboardActivity($actor, $module);
    }

    $rawas = seedDashboardMeeting('rawas', '2026-11-05', '2026-12-05', ['diusulkan_tuntas', 'selesai_tuntas']);
    seedDashboardMeeting('ragab', '2026-11-15', '2026-12-15', ['dalam_proses']);
    seedDashboardMeeting('eksternal', '2026-03-21', '2026-04-20', ['terbit']);
    DB::connection('mysql_rawas')->table('tb_butir_pic')->insert(['id_butir_rawas' => $rawas.'.1', 'unit_kerja_id' => 1]);

    $both = $this->actingAs($actor)->get(route('dashboard', [
        'interval_bulan' => '10-12', 'status_surat' => 'tuntas', 'status_butir' => 'diusulkan_tuntas', 'unit_kerja_id' => 1,
    ]))->assertOk();

    expect($both->viewData('sections')['surat']['total'])->toBe(1)
        ->and($both->viewData('sections')['surat']['progress'])->toBe(100.0)
        ->and($both->viewData('sections')['butir']['total'])->toBe(1)
        ->and($both->viewData('sections')['butir']['modules']['eksternal']['total_surat'])->toBe(0)
        ->and($both->viewData('attentionRows')->pluck('id')->all())->toBe([$rawas]);

    $onlyLetterStatus = $this->get(route('dashboard', ['status_surat' => 'tuntas']))->assertOk();
    expect($onlyLetterStatus->viewData('sections')['surat']['total'])->toBe(1)
        ->and($onlyLetterStatus->viewData('sections')['butir']['total'])->toBe(4);

    $onlyItemStatus = $this->get(route('dashboard', ['status_butir' => 'diusulkan_tuntas']))->assertOk();
    expect($onlyItemStatus->viewData('sections')['surat']['total'])->toBe(2)
        ->and($onlyItemStatus->viewData('sections')['butir']['total'])->toBe(1);

    $filtered = $this->get(route('dashboard', [
        'jenis_rapat' => 'rawas', 'interval_bulan' => '10-12', 'status' => 'diusulkan_tuntas', 'unit_kerja_id' => 1,
    ]))->assertOk()
        ->assertSee('Pengawasan SNP dan DJSN')
        ->assertSee('Tidak ada modul dalam bagian ini yang cocok dengan pilihan modul.')
        ->assertSee('Aktivitas untuk rawas')
        ->assertDontSee('Aktivitas untuk ragab');

    expect($filtered->viewData('sections')['surat']['modules'])->toBeEmpty()
        ->and($filtered->viewData('attentionRows')->pluck('id')->all())->toBe([$rawas]);

    $document = new DOMDocument;
    $document->loadHTML('<?xml encoding="UTF-8">'.$filtered->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $refresh = parse_url($xpath->query('//a[@data-statistics-action="refresh"]')->item(0)->getAttribute('href'), PHP_URL_QUERY);
    parse_str($refresh, $refreshFilters);
    expect($refreshFilters)->toBe([
        'jenis_rapat' => 'rawas', 'interval_bulan' => '10-12', 'unit_kerja_id' => '1', 'status_butir' => 'diusulkan_tuntas',
    ]);

    $empty = $this->get(route('dashboard', ['jenis_rapat' => 'rawas', 'status_butir' => 'selesai_tuntas', 'unit_kerja_id' => 1]))
        ->assertOk()
        ->assertSee('Belum ada data')
        ->assertSee('Belum ada butir yang cocok dengan filter.')
        ->assertSee('Belum ada data yang perlu perhatian.')
        ->assertDontSee('NaN')
        ->assertDontSee('Infinity');
    expect($empty->viewData('moduleStats')['rawas']['total_surat'])->toBe(0)
        ->and($empty->viewData('moduleStats')['rawas']['total_butir'])->toBe(0)
        ->and($empty->viewData('sections')['butir']['progress'])->toBeNull();
});

test('dashboard exposes only modules covered by active permissions', function (): void {
    setUpWorkflowTestDatabase();
    setUpDashboardMeetingDatabase('rawas');
    $actor = workflowUser('viewer_rawas');
    $type = DB::table('tb_type')->insertGetId(['code' => 'rawas', 'name' => 'Rawas']);
    DB::table('tb_role_type')->where('name', 'viewer_rawas')->update(['type_id' => $type]);
    seedDashboardActivity($actor, 'snp');

    $response = $this->actingAs($actor)->get(route('dashboard', [
        'alur' => 'surat', 'jenis_rapat' => 'snp', 'status_surat' => 'draft',
    ]))->assertOk()
        ->assertSee('Pengawasan Rawas')
        ->assertSee('Distribusi Status Butir')
        ->assertSee('Belum ada aktivitas terbaru.')
        ->assertDontSee('SNP')
        ->assertDontSee('Rapat Eksternal')
        ->assertDontSee('name="status_surat"', false);

    expect($response->viewData('sections')->keys()->all())->toBe(['butir'])
        ->and($response->viewData('moduleStats')->keys()->all())->toBe(['rawas'])
        ->and($response->viewData('filterQuery'))->toBe([]);

    $this->travelTo(Carbon::parse('2026-12-11 00:01', 'Asia/Jakarta'));
    $this->actingAs(workflowUser('viewer_kunjungan'))->get(route('dashboard'))
        ->assertOk()
        ->assertSee('<time datetime="2026-12-11">Jumat, 11 Desember 2026</time>', false)
        ->assertSee('Belum ada modul yang dapat Anda akses.')
        ->assertDontSee('data-statistics-action="refresh"', false)
        ->assertDontSee('Filter statistik');
});

test('dashboard menunjukkan pengisi dan kode butir untuk setiap jenis aktivitas SNP', function (): void {
    setUpWorkflowTestDatabase();
    $actor = workflowUser('super_admin');
    $butir = workflowButir('snp');
    $followUp = SuratTahap::factory()->forSurat($butir->record)->tindakLanjut(1)->create();
    $oldDescription = 'User menyimpan isian unit sesuai tahap dan putaran BRD 1.4.';
    $logAttributes = [
        'user_id' => $actor->id,
        'type_code' => 'snp',
        'database_name' => 'sidewas_snp',
        'record_key' => $butir->id_butir_snp,
        'description' => $oldDescription,
    ];
    $activities = [
        ['tb_tanggapan', 'create_isian_tahap', [], 'mengisi tanggapan'],
        ['tb_kompilasi', 'kompilasi_salinan_bahan', [], 'mengisi kompilasi'],
        ['tb_review', 'buka_tahap_tindak_lanjut', [], 'mengisi reviu'],
        ['tb_tindak_lanjut', 'create_isian_tahap', [], 'mengisi tindak lanjut'],
        ['tb_tanggapan', 'update_isian_tahap', ['tahap_id' => $followUp->id], 'memperbarui tindak lanjut'],
    ];

    $expected = [];
    foreach ($activities as $index => [$table, $action, $newValues, $phrase]) {
        LogActivity::forceCreate($logAttributes + [
            'table_name' => $table,
            'action' => $action,
            'new_values' => $newValues,
            'created_at' => Carbon::parse('2026-12-09 16:23')->subMinutes($index),
        ]);
        $expected[] = "{$actor->name} {$phrase} untuk surat {$butir->id_butir_snp}";
    }

    $this->actingAs($actor)->get(route('dashboard', ['jenis_rapat' => 'snp']))
        ->assertOk()->assertSeeInOrder($expected)
        ->assertSee('09/12/2026 16:23')
        ->assertDontSee($oldDescription)->assertDontSee('Oleh '.$actor->name);
    expect(LogActivity::where('description', $oldDescription)->count())->toBe(5);
});

test('dashboard motion preserves actual values through filtering and reduced motion', function (): void {
    setUpWorkflowTestDatabase();
    Component::forgetComponentsResolver();
    Vite::useHotFile(storage_path('framework/testing/statistics-motion.hot'));
    $this->travelTo(Carbon::parse('2026-12-10 09:30', 'Asia/Jakarta'));
    $actor = workflowUser('super_admin');
    $this->actingAs($actor);

    foreach (['rawas', 'ragab', 'eksternal'] as $module) {
        setUpDashboardMeetingDatabase($module);
        seedDashboardActivity($actor, $module);
    }
    seedDashboardMeeting('rawas', '2026-11-05', '2026-12-05', ['terbit', 'dalam_proses', 'selesai_tuntas']);
    seedDashboardMeeting('ragab', '2026-11-15', '2026-12-15', ['diusulkan_tuntas', 'selesai_tuntas']);
    seedDashboardMeeting('eksternal', '2026-11-21', '2026-12-20', ['terbit']);
    for ($index = 0; $index < 12; $index++) {
        $letter = workflowButir('snp')->record;
        if ($index < 5) {
            DB::connection('mysql_snp')->table('tb_record')->where('id', $letter->id)->update(['status' => 'tuntas']);
        }
    }
    for ($index = 0; $index < 4; $index++) {
        workflowButir('djsn');
    }
    seedDashboardActivity($actor, 'snp');
    seedDashboardActivity($actor, 'djsn');

    $pages = [
        'all' => $this->get(route('dashboard'))->assertOk()->getContent(),
        'closed' => $this->get(route('dashboard', ['status_surat' => 'tuntas']))->assertOk()->getContent(),
        'items' => $this->get(route('dashboard', ['status_butir' => 'selesai_tuntas']))->assertOk()->getContent(),
    ];
    $browser = new Process(['node', base_path('tests/Unit/StatisticsDashboardMotion.browser.mjs')], base_path());
    $browser->setInput(json_encode($pages, JSON_THROW_ON_ERROR));
    $browser->setTimeout(60)->run();

    expect($browser->isSuccessful())->toBeTrue($browser->getOutput().$browser->getErrorOutput());
});
