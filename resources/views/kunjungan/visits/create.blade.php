<x-kunjungan.layout title="Ajukan Kunjungan" page="visit-form" :payload="app(\App\View\KunjunganWorkspaceData::class)->form(
    $units, $employees, $picUnitKerjas, $currentEmployee,
)" />
