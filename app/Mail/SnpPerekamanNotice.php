<?php

namespace App\Mail;

use App\Models\SnpRecord;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

class SnpPerekamanNotice extends Mailable
{
    public function __construct(private SnpRecord $record) {}

    public function envelope(): Envelope
    {
        $number = Str::squish($this->record->nomor_surat);
        $deadline = $this->record->tenggat_tanggapan_awal->locale('id')->translatedFormat('j F Y');

        return new Envelope(
            from: new Address(
                config('sidewas.snp_perekaman_mail.from_address'),
                config('sidewas.snp_perekaman_mail.from_name'),
            ),
            subject: "Surat SNP {$number} | Batas Tanggapan {$deadline}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.snp.perekaman-notice',
            with: [
                'number' => $this->record->nomor_surat,
                'letterDate' => $this->record->tanggal_surat->locale('id')->translatedFormat('j F Y'),
                'letterSubject' => $this->record->perihal_surat,
                'deadline' => $this->record->tenggat_tanggapan_awal->locale('id')->translatedFormat('l, j F Y'),
                'sidewasUrl' => rtrim(config('app.url'), '/').route('snp.dashboard', absolute: false),
            ],
        );
    }
}
