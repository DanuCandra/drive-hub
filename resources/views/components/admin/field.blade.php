@props(['id', 'label', 'type' => 'text'])
<div>
    <label class="form-label" for="{{ $id }}">{{ $label }}</label>
    <input id="{{ $id }}" type="{{ $type }}" {{ $attributes->merge(['class' => 'form-control']) }}>
    @isset($error)<div class="invalid-feedback d-block" role="alert">{{ $error }}</div>@endisset
</div>
