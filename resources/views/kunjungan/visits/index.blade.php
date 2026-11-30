<x-kunjungan.layout title="Daftar Kunjungan" page="visits" :payload="app(\App\View\KunjunganWorkspaceData::class)->listing(
    $visits, $statuses, $units, $provinces, $employees, $picUnitKerjas,
)" />
