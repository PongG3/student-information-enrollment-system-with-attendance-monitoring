@props(['name', 'type' => 'text', 'value' => null, 'suffix' => null, 'id' => null, 'width' => 'short', 'help' => false])
{{-- The box for a settings row. "short" fits a number (with its unit), "wide" a name, email or address. --}}
@php($id = $id ?? $name)
<div @class(['input-group' => $suffix, 'setting-input', 'is-' . $width])>
    <input id="{{ $id }}" type="{{ $type }}" name="{{ $name }}" value="{{ old($name, $value) }}"
        @if ($help) aria-describedby="{{ $id }}-help" @endif
        {{ $attributes->class(['form-control', 'is-invalid' => $errors->has($name)]) }}>
    @if ($suffix)<span class="input-group-text">{{ $suffix }}</span>@endif
</div>
