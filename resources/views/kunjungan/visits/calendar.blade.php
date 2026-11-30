<x-kunjungan.layout title="Kalender Kunjungan" page="calendar" :payload="app(\App\View\KunjunganWorkspaceData::class)->calendar(
    auth()->user(), $month, $days, $eventsByDate, $visits, $selectedEmployee, $employees,
)" />
