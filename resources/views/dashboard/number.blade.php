@php
    $precision = $precision ?? 0;
    $label = $precision ? $percent($value) : $number($value);
@endphp
<span class="statistics-dashboard__number" data-statistics-number="{{ $counter }}" data-statistics-value="{{ $value }}" data-statistics-label="{{ $label }}" data-statistics-precision="{{ $precision }}"><span data-statistics-number-text aria-hidden="true">{{ $label }}</span><span class="sr-only">{{ $label }}</span></span>
