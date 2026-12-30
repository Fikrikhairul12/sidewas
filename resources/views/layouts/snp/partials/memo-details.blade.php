<dl x-show="{{ $memo }}?.nomor_surat_direksi || {{ $memo }}?.tanggal_surat_direksi || {{ $memo }}?.perihal_memo"
    class="mt-3 space-y-2 text-sm">
    <div x-show="{{ $memo }}?.nomor_surat_direksi">
        <dt class="font-semibold text-slate-600">Nomor Memo</dt>
        <dd class="break-words" x-text="{{ $memo }}?.nomor_surat_direksi"></dd>
    </div>
    <div x-show="{{ $memo }}?.tanggal_surat_direksi">
        <dt class="font-semibold text-slate-600">Tanggal Memo dari Direksi</dt>
        <dd><time :datetime="{{ $memo }}?.tanggal_surat_direksi?.slice(0, 10)" x-text="{{ $memo }}?.tanggal_surat_direksi?.slice(0, 10).split('-').reverse().join('/')"></time></dd>
    </div>
    <div x-show="{{ $memo }}?.perihal_memo">
        <dt class="font-semibold text-slate-600">Perihal Memo</dt>
        <dd class="break-words" x-text="{{ $memo }}?.perihal_memo"></dd>
    </div>
</dl>
