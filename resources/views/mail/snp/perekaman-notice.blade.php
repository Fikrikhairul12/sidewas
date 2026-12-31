<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Pemberitahuan Surat SNP</title>
</head>
<body>
    <p>Yth. Bapak/Ibu,</p>

    <p>Surat SNP Dewan Pengawas berikut telah direkam di SIDEWAS.</p>

    <p>
        <strong>Nomor surat</strong> {{ $number }}<br>
        <strong>Tanggal surat</strong> {{ $letterDate }}<br>
        <strong>Perihal</strong> {{ $letterSubject }}<br>
        <strong>Batas tanggapan awal</strong> {{ $deadline }} pukul 23.59 WIB
    </p>

    <p>Silakan buka <a href="{{ $sidewasUrl }}">SIDEWAS</a> untuk melihat surat. Rincian butir dan penugasan PIC dapat dilihat setelah dicatat di SIDEWAS.</p>

    <p>Terima kasih.<br>
        <strong>Sekretariat Dewan Pengawas</strong><br>
        BPJS Ketenagakerjaan
    </p>
</body>
</html>
