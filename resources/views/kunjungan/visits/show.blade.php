<x-kunjungan.layout :title="$visit->visit_number" page="visit-detail" :payload="app(\App\View\KunjunganWorkspaceData::class)->detail(
    $visit, $actorNames,
)" />
