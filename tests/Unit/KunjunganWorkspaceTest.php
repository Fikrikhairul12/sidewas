<?php

use App\Enums\VisitReportStatus;
use App\Enums\VisitStatus;
use App\Models\Kunjungan\Unit;
use App\Models\Kunjungan\Visit;
use App\Models\Role;
use App\Models\RoleType;
use App\Models\Type;
use App\Models\User;
use App\Services\Identity\CurrentEmployeeResolver;
use App\Services\Kunjungan\MonevHistory;
use App\Services\Kunjungan\VisitWorkflowService;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    Storage::fake('local');
    $connection = [...config('database.connections.sqlite'), 'url' => null, 'database' => ':memory:'];
    config([
        'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
        'database.default' => 'mysql',
        'database.connections.mysql' => $connection,
        'database.connections.mysql_kunjungan' => $connection,
    ]);
    DB::connection('sqlite')->setPdo(DB::connection('mysql')->getPdo());

    foreach ([
        '0001_01_01_000000_create_users_table.php',
        '2026_05_07_000000_create_main_custom_tables.php',
        '2026_08_24_000100_create_kunjungan_tables.php',
        '2026_09_04_000200_add_letter_number_and_visit_destinations.php',
        '2026_09_07_000300_link_employees_to_sidewas_users.php',
        '2026_09_07_000400_replace_visit_pic_employee_with_sidewas_unit.php',
        '2026_09_25_151347_add_report_review_workflow_to_visit_reports_table.php',
        '2026_09_25_151351_add_changes_to_visit_status_logs_table.php',
        '2026_10_01_092656_add_status_to_direktorat_and_unit_kerja_tables.php',
        '2026_11_30_185309_add_monev_history_to_visits_table.php',
    ] as $migration) {
        (require database_path('migrations/'.$migration))->up();
    }
});

function kunjunganUser(string $roleName): User
{
    $user = User::factory()->create(['status' => 'active']);
    $role = Role::query()->firstOrCreate(['name' => $roleName], ['display_name' => $roleName]);
    $type = Type::query()->firstOrCreate(['code' => 'kunjungan'], ['name' => 'Kunjungan Kerja']);
    $roleType = RoleType::query()->firstOrCreate([
        'role_id' => $role->id,
        'type_id' => $type->id,
    ], ['name' => $roleName.'_kunjungan']);
    $user->roleTypes()->attach($roleType, ['status' => 'active']);

    return $user;
}

function kunjunganHtml(TestResponse $response): DOMXPath
{
    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);

    return new DOMXPath($document);
}

function kunjunganProps(TestResponse $response): array
{
    $json = kunjunganHtml($response)->evaluate('string(//script[@id="kunjungan-data"])');

    return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
}

test('the workspace has one visit module link and the React navbar follows the page and role', function () {
    $viewer = kunjunganUser('viewer');
    $moderator = kunjunganUser('moderator');
    $this->actingAs($moderator);

    foreach ([
        'kunjungan.dashboard' => ['Dashboard', 'dashboard'],
        'kunjungan.visits.index' => ['Daftar', 'visits'],
        'kunjungan.visits.create' => ['Ajukan', 'visit-form'],
        'kunjungan.calendar' => ['Kalender', 'calendar'],
        'kunjungan.map' => ['Peta', 'map'],
        'kunjungan.approvals.index' => ['Persetujuan', 'approvals'],
    ] as $route => [$label, $page]) {
        $response = $this->get(route($route))->assertOk();
        $html = kunjunganHtml($response);
        $props = kunjunganProps($response);
        $navigation = collect($props['workspace']['navigation']);

        expect($html->evaluate('count(//div[@id="kunjungan-app"])'))->toBe(1.0)
            ->and($html->evaluate('count(//dialog[@id="workspace-dialog" and not(@open)])'))->toBe(1.0)
            ->and($html->evaluate('count(//dialog[@id="workspace-dialog"]//a[contains(@href, "/kunjungan")])'))->toBe(1.0)
            ->and($html->evaluate('string(//h2[@id="workspace-drawer-title"])'))->toBe('Workspace')
            ->and($props['page'])->toBe($page)
            ->and($navigation)->toHaveCount(6)
            ->and($navigation->where('active', true)->sole()['label'])->toBe($label);
    }

    $viewerPage = $this->actingAs($viewer)->get(route('kunjungan.dashboard'))->assertOk();
    expect(array_column(kunjunganProps($viewerPage)['workspace']['navigation'], 'label'))->not->toContain('Persetujuan');
    $viewerSidebar = kunjunganHtml($viewerPage);
    $categories = $viewerSidebar->query('//dialog[@id="workspace-dialog"]//h3');
    expect(array_map(fn (DOMElement $heading): string => $heading->textContent, iterator_to_array($categories)))
        ->toBe(['Ringkasan', 'Kegiatan & Referensi'])
        ->and($viewerSidebar->evaluate('count(//dialog[@id="workspace-dialog"]//details)'))->toBe(0.0);
    $this->get(route('kunjungan.approvals.index'))->assertForbidden();
    $this->get(route('kunjungan.employees.index'))->assertForbidden();
    $this->get(route('profile.edit'))->assertOk()
        ->assertSee('id="workspace-dialog"', false)
        ->assertDontSee('id="kunjungan-app"', false)
        ->assertSee(route('kunjungan.dashboard'), false);

    $directory = $this->actingAs(kunjunganUser('admin'))->get(route('kunjungan.employees.index'))->assertOk();
    expect(kunjunganProps($directory)['page'])->toBe('employees');
});

test('the React pages keep the visit and report workflow and the dashboard map is scoped', function () {
    Storage::fake('local');
    $this->freezeTime();

    $viewer = kunjunganUser('viewer');
    $moderator = kunjunganUser('moderator');
    $participant = app(CurrentEmployeeResolver::class)->resolve($viewer);
    $pic = DB::table('tb_unit_kerja')->insertGetId(['nama_unit' => 'Unit Pengawasan', 'kode_unit' => 'PWS']);
    $destination = Unit::query()->create([
        'kode_wil' => 'JKT', 'kode_unit' => '001', 'nama_unit_kerja' => 'Kantor Jakarta',
        'provinsi' => 'DKI Jakarta', 'latitude' => -6.21, 'longitude' => 106.84,
    ]);
    Unit::query()->create([
        'kode_wil' => 'JBR', 'kode_unit' => '002', 'nama_unit_kerja' => 'Kantor Bandung',
        'provinsi' => 'Jawa Barat', 'latitude' => -6.91, 'longitude' => 107.61,
    ]);

    $plan = [
        'title' => 'Koordinasi Kunjungan',
        'letter_number' => 'TEST/01',
        'purpose' => 'Membahas tindak lanjut hasil evaluasi.',
        'start_at' => today()->toDateString(),
        'end_at' => today()->toDateString(),
        'pic_unit_kerja_id' => $pic,
        'destination_unit_ids' => [$destination->id],
        'participant_ids' => [$participant->id],
    ];

    $this->actingAs($viewer);
    $create = kunjunganProps($this->get(route('kunjungan.visits.create'))->assertOk())['data'];
    expect($create['action'])->toBe(route('kunjungan.visits.store'))
        ->and($create['values']['participant_ids'])->toBe([(string) $participant->id])
        ->and(array_column($create['units'], 'value'))->toContain((string) $destination->id);
    $this->from(route('kunjungan.visits.create'))->post(route('kunjungan.visits.store'), [
        ...$plan, 'purpose' => '',
    ])->assertSessionHasErrors('purpose');
    $retry = kunjunganProps($this->get(route('kunjungan.visits.create'))->assertOk());
    expect($retry['data']['values']['title'])->toBe($plan['title'])
        ->and($retry['data']['values']['destination_unit_ids'])->toBe([(string) $destination->id])
        ->and($retry['errors'])->toHaveKey('purpose');

    $created = $this->post(route('kunjungan.visits.store'), $plan);
    $visit = Visit::query()->sole();
    $created->assertRedirect(route('kunjungan.visits.show', $visit));

    $this->actingAs($moderator);
    $queue = kunjunganProps($this->get(route('kunjungan.approvals.index'))->assertOk())['data'];
    expect($queue['plans'][0]['reject'])->toBe(route('kunjungan.approvals.reject', $visit));
    $this->post(route('kunjungan.approvals.reject', $visit), ['notes' => 'Perjelas keperluan kunjungan.'])->assertRedirect();

    $visit->destinations()->detach();
    $this->actingAs($viewer);
    $edit = kunjunganProps($this->get(route('kunjungan.visits.edit', $visit))->assertOk())['data'];
    expect($edit['rejection'])->toBe('Perjelas keperluan kunjungan.')
        ->and($edit['values']['destination_unit_ids'])->toBe([(string) $destination->id]);
    $this->put(route('kunjungan.visits.update', $visit), [...$plan, 'purpose' => 'Membahas evaluasi dan agenda koordinasi.'])
        ->assertRedirect(route('kunjungan.visits.show', $visit));
    $this->post(route('kunjungan.visits.resubmit', $visit))->assertRedirect();
    expect($visit->refresh()->status)->toBe(VisitStatus::PENDING);

    $this->actingAs($moderator)->post(route('kunjungan.approvals.approve', $visit))->assertRedirect();
    expect($visit->refresh()->status)->toBe(VisitStatus::APPROVED);
    app(VisitWorkflowService::class)->startDueVisits();

    $this->actingAs($viewer);
    $this->post(route('kunjungan.visits.finish', $visit))->assertRedirect();
    $detail = kunjunganProps($this->get(route('kunjungan.visits.show', $visit))->assertOk())['data'];
    expect($detail['actions']['upload'])->toBe(route('kunjungan.reports.store', $visit));
    $this->post(route('kunjungan.reports.store', $visit), [
        'report' => UploadedFile::fake()->create('laporan.pdf', 10, 'application/pdf'),
    ])->assertRedirect();
    $report = $visit->currentReport()->firstOrFail();

    $this->actingAs($moderator);
    $queue = kunjunganProps($this->get(route('kunjungan.approvals.index'))->assertOk())['data'];
    expect($queue['reports'][0]['approve'])->toBe(route('kunjungan.reports.approve', [$visit, $report]));
    $this->post(route('kunjungan.reports.reject', [$visit, $report]), ['notes' => 'Lengkapi hasil koordinasi.'])->assertRedirect();
    expect($report->refresh()->status)->toBe(VisitReportStatus::Rejected);

    $this->actingAs($viewer);
    $detail = kunjunganProps($this->get(route('kunjungan.visits.show', $visit))->assertOk())['data'];
    expect($detail['uploadLabel'])->toBe('Unggah perbaikan laporan')
        ->and($detail['reports'][0]['approve'])->toBeNull();
    $this->post(route('kunjungan.reports.store', $visit), [
        'report' => UploadedFile::fake()->create('laporan-revisi.pdf', 12, 'application/pdf'),
    ])->assertRedirect();
    $replacement = $visit->currentReport()->firstOrFail();
    expect($replacement->version)->toBe(2);

    $this->actingAs($moderator)->post(route('kunjungan.reports.approve', [$visit, $replacement]))->assertRedirect();
    expect($visit->refresh()->status)->toBe(VisitStatus::COMPLETED);
    $detail = kunjunganProps($this->get(route('kunjungan.visits.show', $visit))->assertOk())['data'];
    expect($detail['reports'][0]['name'])->toBe('laporan-revisi.pdf');

    $dashboard = $this->actingAs($viewer)->get(route('kunjungan.dashboard'))->assertOk();
    expect(array_column(kunjunganProps($dashboard)['data']['markers'], 'name'))->toBe(['Kantor Jakarta']);
    $map = $this->get(route('kunjungan.map'))->assertOk();
    expect(array_column(kunjunganProps($map)['data']['markers'], 'name'))->toContain('Kantor Bandung');
    $dashboard = $this->actingAs(kunjunganUser('viewer'))->get(route('kunjungan.dashboard'))->assertOk();
    expect(kunjunganProps($dashboard)['data']['markers'])->toBe([])
        ->and(kunjunganProps($dashboard)['data']['recent'])->toBe([]);
});

test('the monthly drawer previews the newest visits from the same year, statuses and role scope as the chart', function () {
    $this->travelTo(now()->setDate(2026, 7, 15));

    $viewer = kunjunganUser('viewer');
    $moderator = kunjunganUser('moderator');
    $participant = app(CurrentEmployeeResolver::class)->resolve($viewer);
    $pic = DB::table('tb_unit_kerja')->insertGetId(['nama_unit' => 'Unit Pengawasan', 'kode_unit' => 'PWS']);
    $destination = Unit::query()->create([
        'kode_wil' => 'JKT', 'kode_unit' => '001', 'nama_unit_kerja' => 'Kantor Jakarta',
    ]);

    $records = [
        ['2026-04-01', VisitStatus::PENDING, true],
        ['2026-04-03', VisitStatus::APPROVED, true],
        ['2026-04-04', VisitStatus::APPROVED, true],
        ['2026-04-08', VisitStatus::REJECTED, true],
        ['2026-04-15', VisitStatus::WAITING_REPORT, true],
        ['2026-04-25', VisitStatus::COMPLETED, true],
        ['2026-04-27', VisitStatus::APPROVED, false],
        ['2026-04-30', VisitStatus::CANCELLED, true],
        ['2025-04-30', VisitStatus::COMPLETED, true],
    ];
    $visits = collect($records)->map(function (array $record, int $index) use ($viewer, $participant, $pic, $destination): Visit {
        [$date, $status, $personal] = $record;
        $visit = Visit::query()->create([
            'visit_number' => 'CHART/'.($index + 1),
            'title' => 'Kunjungan '.$date,
            'letter_number' => 'TEST/01',
            'destination_unit_id' => $destination->id,
            'pic_unit_kerja_id' => $pic,
            'created_by_user_id' => $viewer->id,
            'start_at' => $date,
            'end_at' => $date,
            'status' => $status,
            'purpose' => 'Meninjau hasil evaluasi.',
        ]);
        if ($personal) {
            $visit->participants()->attach($participant);
        }

        return $visit;
    });

    $personal = kunjunganProps($this->actingAs($viewer)->get(route('kunjungan.dashboard'))->assertOk())['data'];
    expect($personal['chartYear'])->toBe(2026)
        ->and($personal['stats']['total'])->toBe(7)
        ->and($personal['months'])->toHaveCount(12)
        ->and($personal['months'][3]['count'])->toBe(6)
        ->and($personal['months'][3]['url'])->toBe(route('kunjungan.visits.index', ['date_from' => '2026-04-01', 'date_to' => '2026-04-30']))
        ->and(array_column($personal['months'][3]['visits'], 'id'))->toBe($visits->slice(1, 5)->reverse()->pluck('id')->values()->all())
        ->and($personal['months'][3]['visits'][0]['destination'])->toBe('Kantor Jakarta')
        ->and($personal['months'][4]['count'])->toBe(0)
        ->and($personal['months'][4]['visits'])->toBe([]);

    $all = kunjunganProps($this->actingAs($moderator)->get(route('kunjungan.dashboard'))->assertOk())['data']['months'][3];
    expect($all['count'])->toBe(7)
        ->and(array_column($all['visits'], 'id'))->toBe($visits->slice(2, 5)->reverse()->pluck('id')->values()->all());
});

test('the employee directory filters active and inactive users and resets to the full list', function () {
    $active = kunjunganUser('viewer');
    $inactive = kunjunganUser('viewer');
    $inactive->update(['status' => 'blocked']);
    $admin = kunjunganUser('admin');
    $employees = function (array $filter = []) use ($admin): array {
        $response = $this->actingAs($admin)->get(route('kunjungan.employees.index', $filter))->assertOk();

        return array_column(kunjunganProps($response)['data']['rows'], 'userId');
    };

    expect($employees(['status' => 'active']))->toContain($active->id, $admin->id)->not->toContain($inactive->id)
        ->and($employees(['status' => 'inactive']))->toBe([$inactive->id])
        ->and($employees())->toContain($active->id, $inactive->id, $admin->id);
});

test('dashboard motion, map zoom and the responsive workspace work in the browser', function () {
    $this->withoutVite();
    $moderator = kunjunganUser('moderator');
    $moderator->update(['email' => 'workspace-moderator.responsive-test@example.test']);
    $superAdmin = Role::query()->create(['name' => 'super_admin', 'display_name' => 'Super Admin', 'is_universal' => true]);
    $superAdminType = RoleType::query()->create([
        'role_id' => $superAdmin->id,
        'type_id' => Type::query()->where('code', 'kunjungan')->value('id'),
        'name' => 'super_admin_workspace',
    ]);
    $moderator->roleTypes()->attach($superAdminType, ['status' => 'active']);
    $pic = DB::table('tb_unit_kerja')->insertGetId(['nama_unit' => 'Unit Pengawasan', 'kode_unit' => 'PWS']);
    $destination = Unit::query()->create([
        'kode_wil' => '903', 'kode_unit' => '001', 'nama_unit_kerja' => 'Kantor Jakarta',
        'provinsi' => 'DKI Jakarta', 'latitude' => -6.21, 'longitude' => 106.84,
    ]);

    $visit = Visit::query()->create([
        'visit_number' => 'MOTION/01',
        'title' => 'Koordinasi Kunjungan',
        'letter_number' => 'TEST/01',
        'destination_unit_id' => $destination->id,
        'pic_unit_kerja_id' => $pic,
        'created_by_user_id' => $moderator->id,
        'start_at' => today(),
        'end_at' => today(),
        'status' => VisitStatus::COMPLETED,
        'purpose' => 'Meninjau hasil evaluasi.',
    ]);
    $visit->destinations()->attach($destination);

    $this->actingAs($moderator);
    $pages = [];
    foreach (['kunjungan.dashboard', 'kunjungan.map'] as $name) {
        $url = route($name, absolute: false);
        $pages[$url] = $this->get($url)->assertOk()->getContent();
    }

    app(MonevHistory::class)->import([
        'year' => 2026,
        'members' => [['id' => 'member', 'name' => 'Dewas Contoh', 'role' => 'Anggota Dewan Pengawas', 'committee' => null]],
        'offices' => [['id' => 'Kanwil Jawa Barat', 'name' => 'Kantor Wilayah Jawa Barat', 'type' => 'kw', 'region' => 'Jawa Barat']],
        'trips' => [[
            'id' => 'jadwal-1', 'date' => '2026-07-01', 'endDate' => '2026-07-01', 'dateLabel' => '1 Jul 2026',
            'scheduledDate' => '2026-07-01', 'semester' => 2, 'officeIds' => ['Kanwil Jawa Barat'],
            'memberIds' => ['member'], 'reportComplete' => false, 'reportId' => null,
        ]],
        'reports' => [],
    ]);
    $monevUrl = route('kunjungan.dashboard', ['fixture' => 'monev'], absolute: false);
    $pages[$monevUrl] = $this->get($monevUrl)->assertOk()->getContent();
    $profileUrl = route('profile.edit', absolute: false);
    $pages[$profileUrl] = $this->get($profileUrl)->assertOk()->assertSee('Manajemen Cluster')->getContent();

    $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true, flags: JSON_THROW_ON_ERROR);
    $assets = array_map(fn (string $entry): string => $manifest[$entry]['file'], [
        'resources/css/app.css', 'resources/css/kunjungan.css', 'resources/js/app.js', 'resources/js/kunjungan.js',
    ]);
    $process = new Process(['node', base_path('tests/Unit/KunjunganDashboardMotion.browser.mjs')], base_path());
    $process->setInput(json_encode(['pages' => $pages, 'assets' => $assets], JSON_THROW_ON_ERROR));
    $process->setTimeout(60)->run();
    expect($process->isSuccessful())->toBeTrue($process->getOutput().$process->getErrorOutput());
});

test('imported Monev trips are native visits with one dashboard and keep the operational activity separate from Monev KPIs', function () {
    $schema = Schema::connection('mysql_kunjungan');
    $schema->table('visits', function (Blueprint $table): void {
        $table->unsignedBigInteger('pic_unit_kerja_id')->nullable(false)->change();
    });

    $admin = kunjunganUser('admin');
    $viewer = kunjunganUser('viewer');
    $pic = DB::table('tb_unit_kerja')->insertGetId(['nama_unit' => 'Unit Pengawasan', 'kode_unit' => 'PWS']);
    $unit = Unit::query()->create([
        'kode_wil' => 'T',
        'kode_unit' => 'T01',
        'nama_unit_kerja' => 'Contoh (Kelas 1)',
        'latitude' => -6.21,
        'longitude' => 106.84,
    ]);
    foreach (range(1, 2) as $number) {
        Visit::query()->create([
            'visit_number' => 'OPS/'.$number,
            'title' => 'Kunjungan operasional '.$number,
            'destination_unit_id' => $unit->id,
            'pic_unit_kerja_id' => $pic,
            'created_by_user_id' => $admin->id,
            'start_at' => '2026-09-08 00:00:00',
            'end_at' => '2026-09-08 23:59:59',
            'purpose' => 'Agenda operasional',
            'status' => VisitStatus::PENDING,
        ]);
    }

    $archive = [
        'year' => 2026,
        'members' => [['id' => 'member', 'name' => 'Dewas Contoh', 'role' => 'Anggota Dewan Pengawas', 'committee' => null]],
        'offices' => [
            ['id' => 'mapped', 'name' => 'Kantor Cabang Contoh', 'type' => 'kc', 'region' => 'Wilayah Contoh'],
            ['id' => 'unmapped', 'name' => 'Kantor Cabang Sumber', 'type' => 'kc', 'region' => 'Wilayah Contoh'],
        ],
        'trips' => [
            [
                'id' => 'jadwal-2', 'date' => '2026-07-01', 'endDate' => '2026-07-02', 'dateLabel' => '1–2 Jul 2026',
                'scheduledDate' => '2026-06-30', 'semester' => 2, 'officeIds' => ['mapped', 'unmapped'],
                'memberIds' => ['member'], 'reportComplete' => true, 'reportId' => 'memo',
            ],
            [
                'id' => 'jadwal-3', 'date' => '2026-07-03', 'endDate' => '2026-07-03', 'dateLabel' => '3 Jul 2026',
                'scheduledDate' => '2026-07-03', 'semester' => 2, 'officeIds' => ['unmapped'],
                'memberIds' => ['member'], 'reportComplete' => false, 'reportId' => null,
            ],
        ],
        'reports' => [[
            'id' => 'memo', 'agenda' => 'Agenda dari sumber', 'memo' => 'Memo hasil perjalanan',
            'memoUrl' => 'https://drive.google.com/file/d/contoh/view',
            'findings' => ['Temuan sumber'], 'recommendations' => ['Rekomendasi sumber'],
        ]],
    ];

    $history = app(MonevHistory::class);
    expect(fn () => $history->import($archive))->toThrow(QueryException::class, 'pic_unit_kerja_id');
    expect(Visit::count())->toBe(2);

    $repair = require database_path('migrations/2026_11_30_185310_restore_nullable_pic_unit_kerja_on_visits.php');
    $repair->up();
    $repair->up();
    $brokenArchive = $archive;
    $brokenArchive['trips'][1]['officeIds'] = ['unknown'];
    expect(fn () => $history->import($brokenArchive))->toThrow(UnexpectedValueException::class);
    expect(Visit::count())->toBe(2);

    $history->import($archive);
    $history->import($archive);
    expect(Visit::count())->toBe(4)
        ->and(Visit::query()->where('visit_number', 'like', 'OPS/%')->pluck('pic_unit_kerja_id')->all())->toBe([$pic, $pic]);

    $visit = Visit::query()->where('visit_number', 'MONEV-2026-002')->firstOrFail();
    expect($visit->destination_unit_id)->toBe($unit->id)
        ->and($visit->destinations->modelKeys())->toBe([$unit->id])
        ->and($visit->created_by_user_id)->toBeNull()
        ->and($visit->pic_unit_kerja_id)->toBeNull()
        ->and($visit->status)->toBe(VisitStatus::HISTORICAL_MONEV)
        ->and($visit->reports()->count())->toBe(0)
        ->and(Visit::query()->where('visit_number', 'MONEV-2026-003')->firstOrFail()->destination_unit_id)->toBeNull();

    $this->actingAs($admin);
    $detailUrl = route('kunjungan.visits.show', $visit);
    $dashboard = kunjunganProps($this->get(route('kunjungan.dashboard'))->assertOk())['data'];
    expect($dashboard['monev']['trips'][1])->toMatchArray([...$archive['trips'][0], 'url' => $detailUrl])
        ->and($dashboard['monev']['reports'])->toBe($archive['reports'])
        ->and(collect($dashboard['recent'])->pluck('number')->sort()->values()->all())->toBe(['OPS/1', 'OPS/2'])
        ->and($dashboard['stats']['total'])->toBe(2)
        ->and($dashboard)->not->toHaveKeys(['operationalUrl', 'monevAvailable']);
    $legacyUrl = route('kunjungan.dashboard', ['view' => 'operasional']);
    expect(kunjunganProps($this->get($legacyUrl)->assertOk())['data'])->toBe($dashboard);

    $listing = kunjunganProps($this->get(route('kunjungan.visits.index'))->assertOk())['data'];
    expect($listing['pagination']['total'])->toBe(4);
    foreach (['Dewas Contoh', 'Kantor Cabang Sumber'] as $search) {
        $filteredUrl = route('kunjungan.visits.index', ['search' => $search]);
        expect(kunjunganProps($this->get($filteredUrl)->assertOk())['data']['pagination']['total'])->toBe(2);
    }

    $detail = kunjunganProps($this->get($detailUrl)->assertOk())['data'];
    expect($detail['participants'][0]['name'])->toBe('Dewas Contoh')
        ->and(array_column($detail['destinations'], 'name'))->toBe(['Kantor Cabang Contoh', 'Kantor Cabang Sumber'])
        ->and($detail['monev'])->toBe(['reportComplete' => true, 'report' => $archive['reports'][0]])
        ->and(array_filter($detail['actions']))->toBe([]);

    $calendarUrl = route('kunjungan.calendar', ['month' => '2026-07']);
    expect(kunjunganProps($this->get($calendarUrl)->assertOk())['data']['summary']['total'])->toBe(2);

    $personal = kunjunganProps($this->actingAs($viewer)->get(route('kunjungan.dashboard'))->assertOk())['data'];
    expect($personal['monev'])->toBeNull();
    expect(kunjunganProps($this->get(route('kunjungan.visits.index'))->assertOk())['data']['pagination']['total'])->toBe(0);
    $this->get($detailUrl)->assertForbidden();
});
