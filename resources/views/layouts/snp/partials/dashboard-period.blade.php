<label for="{{ $periodId }}">Periode Dewas</label>
<select id="{{ $periodId }}" name="periode_dewas">
    <option value="">Semua periode</option>
    @foreach ($periods as $value => $label)
        <option value="{{ $value }}" @selected($period === $value)>{{ $label }}</option>
    @endforeach
</select>
<button type="submit">Terapkan</button>
