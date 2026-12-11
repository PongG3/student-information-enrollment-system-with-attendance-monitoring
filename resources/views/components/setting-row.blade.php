@props(['label', 'for' => null, 'required' => false, 'help' => null, 'error' => null])
{{-- One setting on one line: its name and help on the left, the (small) control on the right.
     "error" names the field whose validation message shows under the help. --}}
<div {{ $attributes->class(['setting-row']) }}>
    <div class="setting-text">
        @if ($for)
            <label for="{{ $for }}" class="setting-label">{{ $label }}@if ($required) <span class="text-danger">*</span>@endif</label>
        @else
            <span class="setting-label">{{ $label }}</span>
        @endif
        @if ($help)<div class="setting-help" @if ($for) id="{{ $for }}-help" @endif>{{ $help }}</div>@endif
        @if ($error)
            @error($error)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        @endif
    </div>
    <div class="setting-control">{{ $slot }}</div>
</div>
