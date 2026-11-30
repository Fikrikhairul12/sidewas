<x-kunjungan.layout title="Edit Kunjungan" page="visit-form" :payload="app(\App\View\KunjunganWorkspaceData::class)->form(
    $units, $employees, $picUnitKerjas, $currentEmployee, $visit,
)" />
