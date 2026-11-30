<x-kunjungan.layout title="Peta Kunjungan" page="map" :payload="app(\App\View\KunjunganWorkspaceData::class)->map($markers, $sections)" />
