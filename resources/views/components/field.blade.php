@props(['name', 'label', 'type' => 'text', 'value' => null, 'options' => null, 'col' => 4, 'required' => false, 'placeholder' => null, 'help' => null])
@php
    $id = $attributes->get('id') ?? 'f_'.str_replace(['[', ']'], '_', $name);
    $attributes = $attributes->except('id');
    $current = old($name, $value instanceof \Carbon\CarbonInterface ? $value->format($type === 'time' ? 'H:i' : 'Y-m-d') : $value);
@endphp
<div class="col-md-{{ $col }}">
    @if ($type === 'checkbox')
        <div class="form-check form-switch mt-md-4">
            <input type="hidden" name="{{ $name }}" value="0">
            <input class="form-check-input" type="checkbox" name="{{ $name }}" value="1" id="{{ $id }}" @checked($current)>
            <label class="form-check-label" for="{{ $id }}">{{ $label }}</label>
        </div>
    @else
        <label class="form-label small fw-medium" for="{{ $id }}">{{ $label }} @if ($required)<span class="text-danger">*</span>@endif</label>
        @if ($options !== null)
            <select name="{{ $name }}" id="{{ $id }}" {{ $attributes->class(['form-select', 'is-invalid' => $errors->has($name)]) }} @required($required)>
                <option value="">-- Select --</option>
                @foreach ($options as $v => $l)<option value="{{ $v }}" @selected((string) $current === (string) $v)>{{ $l }}</option>@endforeach
            </select>
        @elseif ($type === 'textarea')
            <textarea name="{{ $name }}" id="{{ $id }}" rows="2" {{ $attributes->class(['form-control', 'is-invalid' => $errors->has($name)]) }}>{{ $current }}</textarea>
        @else
            <input type="{{ $type }}" name="{{ $name }}" id="{{ $id }}" value="{{ $type === 'password' || $type === 'file' ? '' : $current }}"
                   placeholder="{{ $placeholder }}" {{ $attributes->class(['form-control', 'is-invalid' => $errors->has($name)]) }} @required($required)>
        @endif
        @error($name)<div class="invalid-feedback">{{ $message }}</div>@enderror
        @if ($help)<div class="form-text">{{ $help }}</div>@endif
    @endif
</div>
