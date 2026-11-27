<form class="card filter-card" method="GET" action="{{ route('kunjungan.visits.index') }}" aria-label="Filter daftar kunjungan">
    <div class="filter-primary">
        <div class="field">
            <label for="search">Cari kunjungan</label>
            <div class="input-with-icon">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <circle cx="11" cy="11" r="6.5"/><path d="m16 16 4 4" stroke-linecap="round"/>
                </svg>
                <input class="input" id="search" name="search" type="search" value="{{ request('search') }}" placeholder="Nomor, agenda, keperluan, unit, PIC, atau peserta">
            </div>
        </div>
        <div class="field">
            <label for="status">Status</label>
            <select class="select" id="status" name="status">
                <option value="">Semua status</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-actions">
            <button class="btn btn-primary" type="submit">Terapkan</button>
            <a class="btn btn-light" href="{{ route('kunjungan.visits.index') }}">Reset</a>
        </div>
    </div>

    <details class="filter-details" @if (request()->anyFilled(['province', 'unit_id', 'pic_unit_kerja_id', 'employee_id', 'date_from', 'date_to'])) open @endif>
        <summary>Filter lanjutan</summary>
        <div class="filter-grid">
            <div class="field">
                <label for="province">Provinsi</label>
                <select class="select" id="province" name="province">
                    <option value="">Semua provinsi</option>
                    @foreach ($provinces as $province)
                        <option value="{{ $province }}" @selected(request('province') === $province)>{{ $province }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="unit_id">Unit tujuan</label>
                <select class="select" id="unit_id" name="unit_id">
                    <option value="">Semua unit tujuan</option>
                    @foreach ($units as $unit)
                        <option value="{{ $unit->id }}" @selected((string) request('unit_id') === (string) $unit->id)>{{ $unit->nama_unit_kerja }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="pic_unit_kerja_id">PIC unit kerja</label>
                <select class="select" id="pic_unit_kerja_id" name="pic_unit_kerja_id">
                    <option value="">Semua PIC</option>
                    @foreach ($picUnitKerjas as $unit)
                        <option value="{{ $unit->id }}" @selected((string) request('pic_unit_kerja_id') === (string) $unit->id)>{{ $unit->kode_unit }} · {{ $unit->nama_unit }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="employee_id">Peserta</label>
                <select class="select" id="employee_id" name="employee_id">
                    <option value="">Semua peserta</option>
                    @foreach ($employees as $employee)
                        <option value="{{ $employee->id }}" @selected((string) request('employee_id') === (string) $employee->id)>{{ $employee->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="date_from">Tanggal mulai</label>
                <input class="input" type="date" id="date_from" name="date_from" value="{{ request('date_from') }}">
            </div>
            <div class="field">
                <label for="date_to">Tanggal akhir</label>
                <input class="input" type="date" id="date_to" name="date_to" value="{{ request('date_to') }}">
            </div>
        </div>
    </details>
</form>
