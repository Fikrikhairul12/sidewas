<x-kunjungan.layout title="Persetujuan Kunjungan" page="approvals" :payload="app(\App\View\KunjunganWorkspaceData::class)->approvals($visits, $reports, $stats)" />
