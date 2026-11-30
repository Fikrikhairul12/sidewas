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
use App\Services\Kunjungan\VisitWorkflowService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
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

test('the overlay has one workspace link and the React navbar follows the page and role', function () {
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
            ->and($props['page'])->toBe($page)
            ->and($navigation)->toHaveCount(6)
            ->and($navigation->where('active', true)->sole()['label'])->toBe($label);
    }

    $viewerPage = $this->actingAs($viewer)->get(route('kunjungan.dashboard'))->assertOk();
    expect(array_column(kunjunganProps($viewerPage)['workspace']['navigation'], 'label'))->not->toContain('Persetujuan');
    $this->get(route('kunjungan.approvals.index'))->assertForbidden();
    $this->get(route('kunjungan.employees.index'))->assertForbidden();
    $this->get(route('profile.edit'))->assertOk()
        ->assertDontSee('id="workspace-dialog"', false)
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
