<?php

namespace App\Http\Resources;

use App\Enums\SuratStatus;
use App\Models\SnpRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SnpRecord */
class SnpSuratResource extends JsonResource
{
    /** @var list<string> */
    public const COLUMNS = ['id', 'id_snp', 'nomor_surat', 'tanggal_surat', 'perihal_surat', 'cluster_id', 'sub_cluster_id', 'status'];

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'id_snp' => $this->id_snp,
            'nomor_surat' => $this->nomor_surat,
            'tanggal_surat' => $this->tanggal_surat?->toDateString(),
            'perihal_surat' => $this->perihal_surat,
            'cluster_id' => $this->cluster_id,
            'sub_cluster_id' => $this->sub_cluster_id,
            'status' => $this->status,
            'label_status' => SuratStatus::labelFor($this->status),
        ];
    }
}
