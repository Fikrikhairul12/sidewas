<?php

use App\Mail\SnpPerekamanNotice;
use App\Models\SnpRecord;
use App\Models\User;
use App\Services\SnpWorkingDays;
use Illuminate\Mail\Mailer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\TestCase;

uses(TestCase::class);

require_once __DIR__.'/WorkflowTestSetup.php';

beforeEach(function (): void {
    $this->withoutVite();
    setUpWorkflowTestDatabase();
    config([
        'app.url' => 'https://sidewas.example.test',
        'snp_work_calendar.extra_holidays' => [],
        'snp_work_calendar.workdays_during_collective_leave' => [],
    ]);
    DB::connection('mysql_snp')->table('tb_cluster')->insert(['id' => 1, 'nama_cluster' => 'Klaster Uji', 'status' => 'active']);
    DB::connection('mysql_snp')->table('tb_sub_cluster')->insert(['id' => 1, 'cluster_id' => 1, 'nama_sub_cluster' => 'Subklaster Uji', 'status' => 'active']);
});

function snpNoticeLetterInput(): array
{
    return [
        'nomor_surat' => 'SNP/UJI/01',
        'tanggal_surat' => '2027-01-04',
        'perihal_surat' => 'Pemeriksaan & evaluasi',
        'cluster_id' => 1,
        'sub_cluster_id' => 1,
    ];
}

test('tenggat SNP melewati libur nasional cuti bersama dan akhir pekan lintas tahun', function (): void {
    $calendar = app(SnpWorkingDays::class);
    expect($calendar->initialDeadline('2027-01-04')->toDateString())->toBe('2027-01-25')
        ->and($calendar->initialDeadline('2026-12-23')->toDateString())->toBe('2027-01-18');

    config([
        'snp_work_calendar.extra_holidays' => ['2027-01-25'],
        'snp_work_calendar.workdays_during_collective_leave' => ['2026-12-24', '2026-12-25'],
    ]);

    expect($calendar->initialDeadline('2027-01-04')->toDateString())->toBe('2027-01-26')
        ->and($calendar->initialDeadline('2026-12-23')->toDateString())->toBe('2027-01-15')
        ->and(fn () => $calendar->initialDeadline('2027-12-27'))->toThrow(ValidationException::class, 'Kalender kerja tahun 2028');
});

test('Perekaman hanya menawarkan tenggat dan saran email kepada pengguna yang bisa membuat surat', function (): void {
    $writer = workflowUser('moderator_snp');
    $member = User::factory()->create(['name' => 'PIC Aktif', 'status' => 'active', 'email' => 'pic@bpjsketenagakerjaan.go.id']);
    $blocked = User::factory()->create(['status' => 'blocked']);
    $preview = route('snp.perekaman.tenggat', ['tanggal_surat' => '2027-01-04']);
    $emails = route('snp.perekaman.penerima-notifikasi');

    $this->actingAs(workflowUser('viewer_snp'))->getJson($preview)->assertForbidden();
    $this->getJson($emails)->assertForbidden();

    $this->actingAs($writer)->getJson($preview)->assertOk()
        ->assertJsonPath('deadline', 'Senin, 25 Januari 2027 pukul 23.59 WIB');
    $this->getJson($emails)->assertOk()->assertJsonFragment(['name' => $member->name, 'email' => $member->email])
        ->assertJsonMissing(['email' => $blocked->email]);
});

test('opsi notifikasi dapat dimatikan dan validasi penerima tidak menghasilkan surat atau email', function (): void {
    Mail::fake();
    $this->actingAs(workflowUser('moderator_snp'));
    $store = route('snp.perekaman.store');
    $letter = snpNoticeLetterInput();

    $this->postJson($store, $letter + ['kirim_notifikasi' => 1])->assertUnprocessable()
        ->assertJsonValidationErrors('penerima_notifikasi');
    $this->postJson($store, $letter + ['kirim_notifikasi' => 1, 'penerima_notifikasi' => ['bukan alamat email']])
        ->assertUnprocessable()->assertJsonValidationErrors('penerima_notifikasi.0');
    expect(SnpRecord::count())->toBe(0);

    $this->post($store, $letter + ['kirim_notifikasi' => 0, 'penerima_notifikasi' => ['tidak dikirim']])
        ->assertRedirect(route('snp.perekaman'))->assertSessionHasNoErrors();
    expect(SnpRecord::sole()->tenggat_tanggapan_awal->toDateString())->toBe('2027-01-25')
        ->and(DB::connection('mysql_snp')->table('tb_notifikasi_perekaman')->count())->toBe(0);
    Mail::assertNothingOutgoing();
});

test('surat baru mengirim notifikasi ke semua alamat unik saat masih Draft dan mewariskan tenggat ke Tanggapan Awal', function (): void {
    (require database_path('migrations/2026_12_03_114520_add_independent_snp_butir_workflow.php'))->up();
    $this->travelTo(Carbon::parse('2027-01-07 10:00:00', 'Asia/Jakarta'));
    Mail::fake();
    $this->actingAs(workflowUser('super_admin'));
    $store = route('snp.perekaman.store');
    $input = snpNoticeLetterInput() + [
        'kirim_notifikasi' => 1,
        'penerima_notifikasi' => ['PIC.Uji@gmail.com', 'sekretariat@bpjsketenagakerjaan.go.id', 'pic.uji@gmail.com'],
    ];

    $this->post($store, $input)->assertRedirect(route('snp.perekaman'))->assertSessionHasNoErrors()
        ->assertSessionHas('perekaman_notifikasi.0.status', 'sent')->assertSessionHas('perekaman_notifikasi.1.status', 'sent');
    $record = SnpRecord::sole();
    expect($record->status)->toBe('draft')
        ->and($record->butirSnp()->count())->toBe(0)
        ->and($record->tenggat_tanggapan_awal->toDateString())->toBe('2027-01-25');

    Mail::assertSentCount(2);
    Mail::assertSent(SnpPerekamanNotice::class, 'sekretariat@bpjsketenagakerjaan.go.id');
    $notice = Mail::sent(SnpPerekamanNotice::class, fn (SnpPerekamanNotice $mail): bool => $mail->hasTo('PIC.Uji@gmail.com'))->sole();
    expect($notice->envelope()->from->address)->toBe('anugrahags04@gmail.com')
        ->and($notice->envelope()->from->name)->toBe('SIDEWAS');
    $notice->assertHasSubject('Surat SNP SNP/UJI/01 | Batas Tanggapan 25 Januari 2027')
        ->assertSeeInHtml('Senin, 25 Januari 2027 pukul 23.59 WIB')
        ->assertSeeInHtml('Pemeriksaan & evaluasi')
        ->assertSeeInHtml('https://sidewas.example.test/snp/dashboard');

    $this->get(route('snp.perekaman'))->assertOk()->assertSee('PIC.Uji@gmail.com')->assertSee('25/01/2027 23.59 WIB');
    $this->postJson($store, $input)->assertConflict();
    Mail::assertSentCount(2);

    $this->post(route('snp.perekaman.butir.store', $record), [
        'butir_snp' => 'Periksa bukti pelaksanaan.',
        'unit_kerja_utama_id' => 1,
        'komite_id' => 1,
    ])->assertRedirect()->assertSessionHasNoErrors();
    $stage = $record->butirSnp()->sole()->tahapAktif;
    expect($stage->mulai_at->toDateString())->toBe('2027-01-07')
        ->and($stage->jatuh_tempo->toDateString())->toBe('2027-01-25');
    $this->get(route('snp.tanggapan.index'))->assertOk()->assertSee('25/01/2027 23.59 WIB');
    Mail::assertSentCount(2);
});

test('pengiriman memakai pengirim dari konfigurasi setelah commit dan hanya mengulang alamat yang gagal', function (): void {
    config([
        'sidewas.snp_perekaman_mail.from_address' => 'sidewas-test@example.test',
        'sidewas.snp_perekaman_mail.from_name' => 'SIDEWAS Uji',
    ]);

    $transport = new class extends AbstractTransport
    {
        public array $attempts = [];

        public function __toString(): string
        {
            return 'snp-test';
        }

        protected function doSend(SentMessage $message): void
        {
            expect(DB::connection('mysql_snp')->transactionLevel())->toBe(0)
                ->and(SnpRecord::count())->toBe(1);

            $from = $message->getOriginalMessage()->getFrom()[0];
            expect($from->getAddress())->toBe('sidewas-test@example.test')
                ->and($from->getName())->toBe('SIDEWAS Uji');

            $email = $message->getEnvelope()->getRecipients()[0]->getAddress();
            $this->attempts[] = $email;
            if ($email === 'gagal-sementara@example.test' && count($this->attempts) === 1) {
                throw new TransportException('Kegagalan SMTP sintetis.');
            }
        }
    };

    Mail::shouldReceive('mailer')->with('smtp')
        ->andReturn(new Mailer('smtp', app('view'), $transport));
    $writer = workflowUser('moderator_snp');
    $first = 'gagal-sementara@example.test';
    $second = 'berhasil@example.test';
    $store = route('snp.perekaman.store');
    $this->actingAs($writer)->post($store, snpNoticeLetterInput() + [
        'kirim_notifikasi' => 1, 'penerima_notifikasi' => [$first, $second],
    ])->assertRedirect(route('snp.perekaman'))->assertSessionHasNoErrors()
        ->assertSessionHas('perekaman_notifikasi.0.status', 'failed')->assertSessionHas('perekaman_notifikasi.1.status', 'sent');

    $record = SnpRecord::sole();
    $retry = route('snp.perekaman.notifikasi.kirim-ulang', $record);
    $this->actingAs(workflowUser('admin_snp'))->post($retry)->assertForbidden();
    $this->get(route('snp.perekaman'))->assertOk()->assertDontSee($first)->assertDontSee($second);

    $this->actingAs($writer)->post($retry)->assertRedirect()->assertSessionHas('perekaman_notifikasi.0.status', 'sent');
    $this->post($retry)->assertRedirect();
    expect($transport->attempts)->toBe([$first, $second, $first]);
});
