<?php

namespace App\Services;

use App\Models\SnpArsip;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SnpArsipService
{
    public function __construct(private SnpButirContent $content) {}

    public function bukaDraf(Request $request): string
    {
        $uuid = Str::uuid()->toString();
        $request->session()->put('snp_arsip_draf.'.$uuid, $request->user()->id);

        return $uuid;
    }

    public function drafMilikPengguna(Request $request, string $uuid): bool
    {
        return $request->session()->get('snp_arsip_draf.'.$uuid) === $request->user()->id;
    }

    public function bolehAksesBerkas(Request $request, string $uuid): bool
    {
        return ($this->drafMilikPengguna($request, $uuid) && $request->user()->canManageSnpArchive())
            || SnpArsip::query()->where('uuid', $uuid)->exists();
    }

    public function simpan(array $data, User $user, ?SnpArsip $arsip = null): SnpArsip
    {
        $uuid = $arsip?->uuid ?? $data['uuid'];
        $data['putaran'] = $this->nomoriPutaranBaru(SnpArsip::pisahkanPutaran($data['putaran'], $data['butir'], $data['berkas']));
        $data = $this->normalisasiIsi($data, $uuid);
        $values = [
            ...array_replace(array_fill_keys(SnpArsip::SURAT_FIELDS, null), $data['surat']),
            'butir' => $data['butir'],
            'putaran' => $data['putaran'],
            'berkas' => $this->pilihDokumen($data, $uuid),
            'riwayat_belum_lengkap' => $data['riwayat_belum_lengkap'],
        ];
        $connection = (new SnpArsip)->getConnection();
        if ($connection->getSchemaBuilder()->hasColumn('tb_arsip_snp', 'status')) {
            $values['status'] = (new SnpArsip($values))->statusSuratArsip();
        }

        try {
            return $connection->transaction(function () use ($arsip, $uuid, $data, $user, $values, $connection): SnpArsip {
                if ($arsip) {
                    $record = SnpArsip::query()->lockForUpdate()->findOrFail($arsip->id);
                    if ($record->versi !== (int) $data['versi']) {
                        throw ValidationException::withMessages([
                            'versi' => 'Arsip telah diedit oleh pengguna lain. Simpan salinan isianmu sebelum membuka versi terbaru.',
                        ]);
                    }
                    $record->versi++;
                } else {
                    $record = new SnpArsip(['uuid' => $uuid, 'versi' => 1, 'created_by' => $user->id]);
                }

                $record->fill([...$values, 'updated_by' => $user->id])->save();
                $connection->table('tb_arsip_snp_riwayat')->insert([
                    'arsip_id' => $record->id,
                    'versi' => $record->versi,
                    'user_id' => $user->id,
                    'nama_pengubah' => $user->name,
                    'data' => json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'created_at' => now(),
                ]);

                return $record;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['surat.nomor_surat' => 'Arsip dengan identitas ini sudah tersimpan. Periksa daftar Arsip SNP.']);
        }
    }

    public function formData(string $uuid, ?SnpArsip $arsip): array
    {
        $surat = $arsip?->only(SnpArsip::SURAT_FIELDS) ?? array_fill_keys(SnpArsip::SURAT_FIELDS, null);
        $surat['tanggal_surat'] = $arsip?->tanggal_surat?->toDateString();

        return [
            'uuid' => $uuid,
            'versi' => $arsip?->versi,
            'surat' => $surat,
            'butir' => $arsip?->butir ?? [],
            'putaran' => $arsip?->putaranPerButir() ?? [],
            'berkas' => collect($arsip?->berkas ?? [])->map(fn (array $document, string $slot): array => [
                'nama' => $document['nama'],
                'token' => $this->tokenDokumen($uuid, $document),
                'url' => route('snp.arsip.dokumen', ['arsip' => $uuid, 'slot' => $slot]),
            ])->all(),
            'riwayat_belum_lengkap' => $arsip?->riwayat_belum_lengkap ?? false,
        ];
    }

    public function unggahDokumen(string $uuid, UploadedFile $file): array
    {
        $path = $file->store('snp-arsip/'.$uuid.'/dokumen', 'local');
        abort_unless($path, 500, 'Dokumen gagal disimpan. Silakan coba lagi.');
        $document = [
            'path' => $path,
            'nama' => Str::substr(preg_replace('/[\x00-\x1f\x7f]/u', '', $file->getClientOriginalName()) ?: 'Dokumen', 0, 255),
        ];

        return ['nama' => $document['nama'], 'token' => $this->tokenDokumen($uuid, $document)];
    }

    public function unggahGambar(string $uuid, UploadedFile $file): string
    {
        $filename = Str::uuid().($file->getMimeType() === 'image/png' ? '.png' : '.jpg');
        $path = $file->storeAs('snp-arsip/'.$uuid.'/gambar', $filename, 'local');
        abort_unless($path, 500, 'Gambar gagal disimpan. Silakan coba lagi.');

        return route('snp.arsip.gambar', ['archiveKey' => $uuid, 'filename' => $filename], false);
    }

    private function tokenDokumen(string $uuid, array $document): string
    {
        return Crypt::encrypt([...$document, 'uuid' => $uuid]);
    }

    private function nomoriPutaranBaru(array $putaran): array
    {
        $nomorTerakhir = collect($putaran)->whereNotNull('butir_key')->groupBy('butir_key')
            ->map(fn ($rounds): int => (int) $rounds->max('nomor_putaran'))->all();

        foreach ($putaran as &$round) {
            // A stored null records a historical round whose number is unknown.
            if (array_key_exists('nomor_putaran', $round)) {
                continue;
            }
            $key = $round['butir_key'];
            $round['nomor_putaran'] = $key === null ? null : ++$nomorTerakhir[$key];
        }

        return $putaran;
    }

    private function pilihDokumen(array $data, string $uuid): array
    {
        $allowed = ['dokumen-surat' => true, 'dokumen-memo' => true];
        foreach ($data['putaran'] as $putaran) {
            foreach ($putaran['riwayat'] as $butirKey => $riwayat) {
                $prefix = $putaran['key'].'-'.$butirKey;
                foreach (['kompilasi', 'reviu', 'memo-reviu'] as $jenis) {
                    $allowed[$prefix.'-'.$jenis] = true;
                }
                foreach ($riwayat['isian'] ?? [] as $isian) {
                    $allowed[$prefix.'-isian-'.$isian['key']] = true;
                }
            }
        }

        $documents = [];
        foreach ($data['berkas'] as $slot => $token) {
            try {
                $document = Crypt::decrypt($token);
            } catch (DecryptException) {
                $document = null;
            }
            if (! isset($allowed[$slot]) || ($document['uuid'] ?? null) !== $uuid
                || ! str_starts_with($document['path'], 'snp-arsip/'.$uuid.'/dokumen/')
                || ! Storage::disk('local')->exists($document['path'])) {
                throw ValidationException::withMessages(['berkas.'.$slot => 'Dokumen tidak tersedia pada arsip ini. Pilih kembali berkasnya.']);
            }

            $documents[$slot] = Arr::only($document, ['path', 'nama']);
        }

        return $documents;
    }

    private function normalisasiIsi(array $data, string $uuid): array
    {
        foreach ($data['butir'] as $index => &$butir) {
            $butir['butir_snp'] = $this->isi($butir['butir_snp'] ?? null, $uuid, 'butir.'.$index.'.butir_snp', 'Isi Butir SNP');
            $butir['unit_kerja_pendukung_id'] = array_values(array_unique(array_filter($butir['unit_kerja_pendukung_id'] ?? [])));
        }
        unset($butir);

        foreach ($data['putaran'] as $index => &$putaran) {
            foreach ($putaran['riwayat'] as $butirKey => &$riwayat) {
                $field = 'putaran.'.$index.'.riwayat.'.$butirKey;
                foreach ($riwayat['isian'] ?? [] as $isianIndex => $isian) {
                    $label = (int) $putaran['nomor_putaran'] === 0 && $putaran['nomor_putaran'] !== null ? 'Tanggapan Awal' : 'Isi Tindak Lanjut';
                    $riwayat['isian'][$isianIndex]['isi'] = $this->isi($isian['isi'] ?? null, $uuid, $field.'.isian.'.$isianIndex.'.isi', $label);
                }
                $riwayat['kompilasi']['hasil_kompilasi'] = $this->isi($riwayat['kompilasi']['hasil_kompilasi'] ?? null, $uuid, $field.'.kompilasi.hasil_kompilasi', 'Hasil Kompilasi');
                $riwayat['reviu']['hasil_review'] = $this->isi($riwayat['reviu']['hasil_review'] ?? null, $uuid, $field.'.reviu.hasil_review', 'Hasil Reviu');
            }
            unset($riwayat);
        }
        unset($putaran);

        return $data;
    }

    private function isi(?string $value, string $uuid, string $field, string $label): ?string
    {
        return filled($value) ? $this->content->normalize($value, $uuid, 'snp-arsip', $field, $label) : null;
    }
}
