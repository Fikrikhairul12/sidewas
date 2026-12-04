<?php

namespace App\Http\Requests;

use App\Enums\ReviuStatus;
use App\Models\SnpArsip;
use App\Models\SnpRecord;
use App\Models\SnpSubCluster;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SimpanArsipSnpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canManageSnpArchive() ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_array($surat = $this->input('surat')) && is_string($surat['nomor_surat'] ?? null)) {
            $nomorSurat = trim($surat['nomor_surat']);
            $surat['nomor_surat'] = $nomorSurat === '' ? null : $nomorSurat;
            $this->merge(['surat' => $surat]);
        }
    }

    public function rules(): array
    {
        $arsip = $this->route('arsip');
        $uniqueNomor = Rule::unique(SnpArsip::class, 'nomor_surat');
        if ($arsip instanceof SnpArsip) {
            $uniqueNomor->ignore($arsip);
        }
        $date = ['nullable', 'date_format:Y-m-d'];
        $unit = ['nullable', 'integer', 'exists:mysql.tb_unit_kerja,id'];
        $text = ['nullable', 'string'];
        $rich = ['nullable', 'string', 'max:500000'];

        return [
            'uuid' => ['required', 'uuid'],
            'versi' => [$arsip ? 'required' : 'nullable', 'integer', 'min:1'],
            'lanjut' => ['nullable', Rule::in(['butir_baru', 'daftar_butir'])],
            'surat' => ['present', 'array:'.implode(',', SnpArsip::SURAT_FIELDS)],
            'surat.nomor_surat' => ['nullable', 'string', 'max:255', $uniqueNomor],
            'surat.tanggal_surat' => $date,
            'surat.periode_dewas' => ['nullable', Rule::in(array_keys(SnpRecord::PERIODE_DEWAS))],
            'surat.perihal_surat' => $text,
            'surat.cluster_id' => ['nullable', 'integer', 'exists:mysql_snp.tb_cluster,id'],
            'surat.sub_cluster_id' => ['nullable', 'integer', 'exists:mysql_snp.tb_sub_cluster,id'],
            'riwayat_belum_lengkap' => ['required', 'boolean'],
            'butir' => ['present', 'array', 'list'],
            'butir.*' => ['array:key,butir_snp,tanggal_terbit,direktorat_id,unit_kerja_utama_id,unit_kerja_pendukung_id,komite_id'],
            'butir.*.key' => ['required', 'uuid', 'distinct:strict'],
            'butir.*.butir_snp' => $rich,
            'butir.*.tanggal_terbit' => $date,
            'butir.*.direktorat_id' => ['nullable', 'integer', 'exists:mysql.tb_direktorat,id'],
            'butir.*.unit_kerja_utama_id' => $unit,
            'butir.*.unit_kerja_pendukung_id' => ['nullable', 'array', 'list'],
            'butir.*.unit_kerja_pendukung_id.*' => $unit,
            'butir.*.komite_id' => ['nullable', 'integer', 'exists:mysql.tb_komite,id'],
            'putaran' => ['present', 'array', 'list'],
            'putaran.*' => ['array:key,butir_key,nomor_putaran,nomor_surat_direksi,mulai,batas,riwayat'],
            'putaran.*.key' => ['required', 'uuid'],
            'putaran.*.butir_key' => ['nullable', 'uuid'],
            'putaran.*.nomor_putaran' => ['nullable', 'integer', 'min:0'],
            'putaran.*.nomor_surat_direksi' => ['nullable', 'string', 'max:255'],
            'putaran.*.mulai' => $date,
            'putaran.*.batas' => $date,
            'putaran.*.riwayat' => ['present', 'array'],
            'putaran.*.riwayat.*' => ['array:isian,kompilasi,reviu'],
            'putaran.*.riwayat.*.isian' => ['nullable', 'array', 'list'],
            'putaran.*.riwayat.*.isian.*' => ['array:key,unit_kerja_id,isi,deliverables,tanggal,tanggal_surat_direksi,nomor_surat_direksi'],
            'putaran.*.riwayat.*.isian.*.key' => ['required', 'uuid', 'distinct:strict'],
            'putaran.*.riwayat.*.isian.*.unit_kerja_id' => ['nullable', 'integer'],
            'putaran.*.riwayat.*.isian.*.isi' => $rich,
            'putaran.*.riwayat.*.isian.*.deliverables' => $text,
            'putaran.*.riwayat.*.isian.*.tanggal' => $date,
            'putaran.*.riwayat.*.isian.*.tanggal_surat_direksi' => $date,
            'putaran.*.riwayat.*.isian.*.nomor_surat_direksi' => ['nullable', 'string', 'max:255'],
            'putaran.*.riwayat.*.kompilasi' => ['nullable', 'array:hasil_kompilasi,deliverables,tanggal'],
            'putaran.*.riwayat.*.kompilasi.hasil_kompilasi' => $rich,
            'putaran.*.riwayat.*.kompilasi.deliverables' => $text,
            'putaran.*.riwayat.*.kompilasi.tanggal' => $date,
            'putaran.*.riwayat.*.reviu' => ['nullable', 'array:hasil_review,deliverables,tanggal_reviu,nomor_surat_dewas,tanggal_surat_dewas,status'],
            'putaran.*.riwayat.*.reviu.hasil_review' => $rich,
            'putaran.*.riwayat.*.reviu.deliverables' => $text,
            'putaran.*.riwayat.*.reviu.tanggal_reviu' => $date,
            'putaran.*.riwayat.*.reviu.nomor_surat_dewas' => ['nullable', 'string', 'max:255'],
            'putaran.*.riwayat.*.reviu.tanggal_surat_dewas' => $date,
            'putaran.*.riwayat.*.reviu.status' => ['nullable', Rule::enum(ReviuStatus::class)],
            'berkas' => ['present', 'array'],
            'berkas.*' => ['required', 'string', 'max:4096'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $surat = $this->input('surat');
            if (filled($surat['cluster_id'] ?? null) && filled($surat['sub_cluster_id'] ?? null)
                && ! SnpSubCluster::query()->whereKey($surat['sub_cluster_id'])->where('cluster_id', $surat['cluster_id'])->exists()) {
                $validator->errors()->add('surat.sub_cluster_id', 'Sub Cluster harus sesuai dengan Cluster yang dipilih.');
            }

            $butirKeys = array_column($this->input('butir'), 'key');
            $roundKeys = [];
            $roundNumbers = [];
            foreach ($this->input('putaran') as $index => $putaran) {
                $owner = $putaran['butir_key'] ?? null;
                $legacy = ! array_key_exists('butir_key', $putaran);
                $allowed = $legacy ? $butirKeys : ($owner === null ? [] : [$owner]);
                if (($owner !== null && ! in_array($owner, $butirKeys, true))
                    || array_diff(array_keys($putaran['riwayat']), $allowed) !== []) {
                    $validator->errors()->add('putaran.'.$index.'.riwayat', 'Riwayat harus terhubung ke butir pemilik tahap pada arsip ini.');
                }

                $scope = $owner ?? 'tanpa-butir';
                $nomor = $putaran['nomor_putaran'] ?? null;
                if (isset($roundKeys[$scope][$putaran['key']])
                    || $nomor !== null && ($owner !== null || $legacy) && isset($roundNumbers[$scope][(int) $nomor])) {
                    $validator->errors()->add('putaran', 'Gunakan satu Tanggapan Awal dan nomor yang berbeda untuk setiap Tindak Lanjut pada butir yang sama.');
                }
                $roundKeys[$scope][$putaran['key']] = true;
                if ($nomor !== null) {
                    $roundNumbers[$scope][(int) $nomor] = true;
                }
            }
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $owned = collect(SnpArsip::pisahkanPutaran($this->input('putaran'), $this->input('butir'), $this->input('berkas')))
                ->whereNotNull('butir_key')->groupBy('butir_key');
            if ($owned->contains(fn ($rounds): bool => $rounds->pluck('key')->duplicates()->isNotEmpty()
                || $rounds->whereNotNull('nomor_putaran')->pluck('nomor_putaran')->map(fn ($number): int => (int) $number)->duplicates()->isNotEmpty())) {
                $validator->errors()->add('putaran', 'Gunakan satu Tanggapan Awal dan nomor yang berbeda untuk setiap Tindak Lanjut pada butir yang sama.');
            }
        }];
    }

    public function attributes(): array
    {
        return [
            'surat.nomor_surat' => 'nomor surat',
            'surat.tanggal_surat' => 'tanggal surat',
            'surat.periode_dewas' => 'periode Dewas',
            'surat.cluster_id' => 'Cluster',
            'surat.sub_cluster_id' => 'Sub Cluster',
            'butir.*.tanggal_terbit' => 'tanggal terbit butir',
            'butir.*.direktorat_id' => 'Direktorat Penanggung Jawab',
            'butir.*.unit_kerja_utama_id' => 'PIC Utama',
            'butir.*.unit_kerja_pendukung_id.*' => 'PIC Pendukung',
            'butir.*.komite_id' => 'Komite Dewas',
            'putaran.*.mulai' => 'tanggal mulai',
            'putaran.*.batas' => 'batas waktu',
            'putaran.*.nomor_surat_direksi' => 'Nomor Surat dari Direksi',
            'putaran.*.riwayat.*.isian.*.unit_kerja_id' => 'Unit Pengisi',
            'putaran.*.riwayat.*.isian.*.tanggal' => 'tanggal isian unit',
            'putaran.*.riwayat.*.isian.*.tanggal_surat_direksi' => 'Tanggal Surat dari Direksi',
            'putaran.*.riwayat.*.isian.*.nomor_surat_direksi' => 'Nomor Surat dari Direksi',
            'putaran.*.riwayat.*.kompilasi.tanggal' => 'tanggal kompilasi',
            'putaran.*.riwayat.*.reviu.tanggal_reviu' => 'tanggal reviu',
            'putaran.*.riwayat.*.reviu.nomor_surat_dewas' => 'Nomor Surat dari Dewas',
            'putaran.*.riwayat.*.reviu.tanggal_surat_dewas' => 'Tanggal Surat dari Dewas',
            'putaran.*.riwayat.*.reviu.status' => 'status reviu',
        ];
    }
}
