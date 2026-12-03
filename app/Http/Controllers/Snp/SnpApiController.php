<?php

namespace App\Http\Controllers\Snp;

use App\Enums\SuratStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\SnpSuratResource;
use App\Models\DeleteRequest;
use App\Models\SnpCluster;
use App\Models\SnpRecord;
use App\Models\SnpSubCluster;
use App\Services\SnpButirWorkflow;
use App\Services\SnpPerekamanService;
use App\Services\SuratAwalStatusService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SnpApiController extends Controller
{
    private const EDITABLE_FIELDS = ['tanggal_surat', 'perihal_surat', 'cluster_id', 'sub_cluster_id'];

    public function __construct(private SnpPerekamanService $perekaman) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string', Rule::in([...array_keys(SuratStatus::options()), 'dalam_proses', 'tuntas'])],
            'page' => ['sometimes', 'integer', 'min:1', 'max:2147483647'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $records = SnpRecord::query()
            ->select(SnpSuratResource::COLUMNS)
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->orderByDesc('tanggal_surat')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 10))
            ->appends($filters);

        return SnpSuratResource::collection($records);
    }

    public function show(SnpRecord $record): SnpSuratResource
    {
        return new SnpSuratResource($record);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->canCreateSnpPerekaman(), 403, 'Akun ini tidak memiliki izin menambah surat SNP.');
        $this->validateFieldNames($request, ['nomor_surat', ...self::EDITABLE_FIELDS]);

        $request->validate([
            'nomor_surat' => ['required', 'string', 'max:46'],
            'tanggal_surat' => ['required', 'date_format:Y-m-d'],
            'perihal_surat' => ['required', 'string', 'max:16000'],
        ]);

        try {
            $record = $this->perekaman->create($request, $user);
        } catch (UniqueConstraintViolationException $error) {
            if ($error->getConnectionName() !== 'mysql_snp') {
                throw $error;
            }

            abort(409, 'Nomor surat SNP sudah terdaftar.');
        }

        return (new SnpSuratResource($record))->response()
            ->setStatusCode(201)
            ->header('Location', route('api.v1.snp.show', $record));
    }

    public function update(Request $request, SnpRecord $record): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->canCreateSnpPerekaman(), 403, 'Akun ini tidak memiliki izin mengajukan perubahan surat SNP.');
        $this->validateFieldNames($request, self::EDITABLE_FIELDS);

        $fields = $request->validate([
            'tanggal_surat' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'perihal_surat' => ['sometimes', 'required', 'string', 'max:16000'],
            'cluster_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'sub_cluster_id' => ['sometimes', 'required', 'integer', 'min:1'],
        ]);
        if ($fields === []) {
            throw ValidationException::withMessages(['surat' => 'Kirim setidaknya satu kolom surat yang ingin diubah.']);
        }

        $submission = $this->perekaman->requestUpdate($record, $user, $request, ['record' => $fields]);
        abort_if($submission === null, 409, 'Surat ini sudah memiliki pengajuan yang menunggu persetujuan.');

        return $this->submissionResponse($submission, 202);
    }

    public function destroy(Request $request, SnpRecord $record): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->canRequestDeleteSnpPerekaman(), 403, 'Akun ini tidak memiliki izin mengajukan penghapusan surat SNP.');
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $reason = trim('Penghapusan surat melalui API SNP. '.($validated['reason'] ?? ''));

        $submission = $this->perekaman->requestDelete($record, $user, $request, $reason);
        abort_if($submission === null, 409, 'Surat ini sudah memiliki pengajuan yang menunggu persetujuan.');

        return $this->submissionResponse($submission, 202);
    }

    public function requestStatus(Request $request, string $pengajuan): JsonResponse
    {
        $submission = DeleteRequest::query()
            ->where('type_code', 'snp')
            ->where('table_name', 'tb_record')
            ->where('requested_by', $request->user()->id)
            ->findOrFail($pengajuan);

        return $this->submissionResponse($submission);
    }

    public function summary(): JsonResponse
    {
        $counts = SnpRecord::query()
            ->selectRaw('status, COUNT(*) as jumlah')
            ->groupBy('status')
            ->pluck('jumlah', 'status');
        $perStatus = [];
        $options = app(SuratAwalStatusService::class)->options('snp');
        foreach (array_replace(array_fill_keys(array_keys($options), 0), $counts->all()) as $status => $count) {
            $perStatus[] = ['status' => $status, 'label' => $options[$status] ?? SnpButirWorkflow::statusLabel($status), 'jumlah' => (int) $count];
        }

        return response()->json(['data' => ['total_surat' => (int) $counts->sum(), 'per_status' => $perStatus]]);
    }

    public function clusters(): JsonResponse
    {
        $clusters = SnpCluster::query()
            ->where('status', 'active')
            ->with(['subClusters' => fn ($query) => $query->select('id', 'cluster_id', 'nama_sub_cluster')->where('status', 'active')->orderBy('nama_sub_cluster', 'asc')->orderBy('id')])
            ->orderBy('nama_cluster')
            ->orderBy('id')
            ->get(['id', 'nama_cluster'])
            ->map(fn (SnpCluster $cluster): array => [
                'id' => $cluster->id,
                'nama_cluster' => $cluster->nama_cluster,
                'sub_klaster' => $cluster->subClusters->map(fn (SnpSubCluster $subCluster): array => [
                    'id' => $subCluster->id,
                    'nama_sub_cluster' => $subCluster->nama_sub_cluster,
                ]),
            ]);

        return response()->json(['data' => $clusters]);
    }

    private function submissionResponse(DeleteRequest $submission, int $status = 200): JsonResponse
    {
        return response()->json(['data' => ['id' => $submission->id, 'status' => $submission->status]], $status, [
            'Location' => route('api.v1.snp.request-status', $submission),
        ]);
    }

    /** @param list<string> $allowed */
    private function validateFieldNames(Request $request, array $allowed): void
    {
        if (array_diff(array_keys($request->all()), $allowed) !== []) {
            throw ValidationException::withMessages(['surat' => 'Kolom yang dapat dikirim adalah '.implode(', ', $allowed).'.']);
        }
    }
}
