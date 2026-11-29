@props(['name', 'label', 'bag', 'type' => 'text', 'required' => true, 'full' => false, 'hint' => null])
@php
    $err = $errors->getBag($bag);
    $val = ($type !== 'password' && $err->any()) ? old($name) : '';
@endphp
<div class="fm-field {{ $full ? 'full' : '' }}">
  <label for="{{ $bag }}-{{ $name }}">{{ $label }}@if ($required) <i>*</i>@endif</label>
  <input id="{{ $bag }}-{{ $name }}" name="{{ $name }}" type="{{ $type }}" value="{{ $val }}" @required($required)
         class="fm-input {{ $err->has($name) ? 'invalid' : '' }}" autocomplete="off">
  @if ($err->has($name))<span class="fm-err">{{ $err->first($name) }}</span>
  @elseif ($hint)<span class="fm-hint">{{ $hint }}</span>@endif
</div>