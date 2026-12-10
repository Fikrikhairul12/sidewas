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
use Illuminate\View\Component;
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

test('dashboard separates letter and item counts, activities, attention and status choices by workflow', function (): void {
    setUpWorkflowTestDatabase();
    $this->travelTo(Carbon::parse('2026-12-10 09:30', 'Asia/Jakarta'));
    $actor = workflowUser('super_admin');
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
    seedDashboardMeeting('eksternal', '2026-03-21', '2026-12-18', ['terbit']);
    DB::connection('mysql_rawas')->table('tb_butir_pic')->insert(['id_butir_rawas' => $rawas.'.1', 'unit_kerja_id' => 1]);

    $letters = $this->actingAs($actor)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('SNP dan DJSN')
        ->assertSee('Rawas, Ragab, dan Rapat Eksternal')
        ->assertSee('Distribusi Status Surat')
        ->assertSee('aria-label="Jumlah surat menurut status dan modul"', false)
        ->assertSee('data-chart-module="snp"', false)
        ->assertSee('data-chart-module="djsn"', false)
        ->assertDontSee('data-chart-module="rawas"', false)
        ->assertSee('1 surat')
        ->assertSee('2 butir tercatat')
        ->assertSee('Aktivitas untuk snp')
        ->assertSee('Aktivitas untuk djsn')
        ->assertDontSee('Aktivitas untuk rawas')
        ->assertDontSee('value="diusulkan_tuntas"', false);
    expect($letters->viewData('moduleStats')->keys()->all())->toBe(['snp', 'djsn'])
        ->and($letters->viewData('attentionRows')->pluck('type_code')->unique()->diff(['snp', 'djsn']))->toBeEmpty();

    $meetings = $this->get(route('dashboard', ['alur' => 'butir']))
        ->assertOk()
        ->assertSee('Distribusi Status Butir')
        ->assertSee('aria-label="Jumlah butir menurut status dan modul"', false)
        ->assertSee('Diusulkan Tuntas · 1 butir')
        ->assertSee('Selesai Tuntas · 1 butir')
        ->assertSee('2 butir')
        ->assertSee('50,0% selesai tuntas')
        ->assertSee('Aktivitas untuk rawas')
        ->assertSee('Aktivitas untuk ragab')
        ->assertSee('Aktivitas untuk eksternal')
        ->assertDontSee('Aktivitas untuk snp')
        ->assertSee('value="diusulkan_tuntas"', false)
        ->assertDontSee('value="belum_ditindaklanjuti"', false)
        ->assertSee('Lewat tenggat')
        ->assertSee('Belum ada email PIC aktif untuk butir ini.')
        ->assertSee('href="https://mail.google.com/mail/?view=cm', false);

    expect($meetings->viewData('moduleStats')->keys()->all())->toBe(['rawas', 'ragab', 'eksternal'])
        ->and($meetings->viewData('statusDistribution')->keys()->all())->toBe(['terbit', 'dalam_proses', 'diusulkan_tuntas', 'selesai_tuntas'])
        ->and($meetings->viewData('attentionRows')->firstWhere('id', $rawas)['overdue'])->toBeTrue()
        ->and($meetings->viewData('attentionRows')->firstWhere('id', $ragab)['overdue'])->toBeFalse();

    $filtered = $this->get(route('dashboard', [
        'jenis_rapat' => 'rawas', 'interval_bulan' => '10-12', 'status' => 'diusulkan_tuntas', 'unit_kerja_id' => 1,
    ]))
        ->assertOk()
        ->assertSee('Distribusi Status Butir')
        ->assertSee('Aktivitas untuk rawas')
        ->assertDontSee('Aktivitas untuk ragab')
        ->assertDontSee('data-chart-module="ragab"', false);
    expect($filtered->viewData('attentionRows')->pluck('id')->all())->toBe([$rawas])
        ->and($filtered->viewData('moduleStats')['rawas']['total_butir'])->toBe(1);

    $document = new DOMDocument;
    $document->loadHTML('<?xml encoding="UTF-8">'.$filtered->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    foreach ($filtered->viewData('filters') as $name => $value) {
        expect($xpath->query('//select[@name="'.$name.'"]/option[@selected]')->item(0)->getAttribute('value'))->toBe((string) $value);
    }
    $otherTab = parse_url($xpath->query('//nav/a[1]')->item(0)->getAttribute('href'), PHP_URL_QUERY);
    parse_str($otherTab, $tabQuery);
    expect($tabQuery)->toBe(['alur' => 'surat', 'interval_bulan' => '10-12', 'unit_kerja_id' => '1']);

    $empty = $this->get(route('dashboard', ['jenis_rapat' => 'rawas', 'status' => 'selesai_tuntas', 'unit_kerja_id' => 1]))
        ->assertOk()
        ->assertSee('Belum ada butir yang cocok dengan filter.')
        ->assertSee('Belum ada data yang perlu perhatian.');
    expect($empty->viewData('moduleStats')['rawas']['total_surat'])->toBe(0)
        ->and($empty->viewData('moduleStats')['rawas']['total_butir'])->toBe(0);
});

test('dashboard honors module permissions and picks an accessible workflow', function (): void {
    setUpWorkflowTestDatabase();
    setUpDashboardMeetingDatabase('rawas');
    $actor = workflowUser('viewer_rawas');
    $type = DB::table('tb_type')->insertGetId(['code' => 'rawas', 'name' => 'Rawas']);
    DB::table('tb_role_type')->where('name', 'viewer_rawas')->update(['type_id' => $type]);
    seedDashboardActivity($actor, 'snp');

    $response = $this->actingAs($actor)->get(route('dashboard', ['alur' => 'surat', 'jenis_rapat' => 'snp']))
        ->assertOk()
        ->assertSee('Distribusi Status Butir')
        ->assertSee('Belum ada aktivitas terbaru.')
        ->assertDontSee('SNP')
        ->assertDontSee('Rapat Eksternal');

    expect($response->viewData('workflows')->keys()->all())->toBe(['butir'])
        ->and($response->viewData('moduleStats')->keys()->all())->toBe(['rawas']);

    $this->actingAs(workflowUser('viewer_kunjungan'))->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Belum ada modul yang dapat Anda akses.')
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
