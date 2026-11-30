<x-kunjungan.layout title="Dashboard Kunjungan" page="dashboard" :payload="['monevAvailable' => $monevAvailable, ...app(\App\View\KunjunganWorkspaceData::class)->dashboard(
    auth()->user(), $stats, $chartYear, $chartData, $monthlyVisits, $reportHealth, $outstandingReports, $upcomingVisit, $recentVisits, $markers,
)]" />
