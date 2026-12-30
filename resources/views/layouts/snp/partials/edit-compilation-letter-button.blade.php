@php
    $letter = [
        'action' => route('snp.kompilasi.surat.update', $compilation),
        'butir_id' => $compilation->id_butir_snp,
        'versi_surat' => $compilation->letterVersion(),
        'nomor_surat_direksi' => $compilation->nomor_surat_direksi ?? '',
        'tanggal_surat' => $compilation->tanggal_surat?->toDateString() ?? '',
        'perihal_surat' => $compilation->perihal_surat ?? '',
    ];
@endphp

<button type="button" data-edit-compilation-letter
    @click="$dispatch('snp-edit-compilation-letter', @js($letter))"
    class="snp-workflow-button snp-workflow-button--primary snp-kompilasi__action">Edit Data Surat</button>
