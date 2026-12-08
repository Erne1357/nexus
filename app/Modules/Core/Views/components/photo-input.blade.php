@props(['label', 'hint', 'name' => 'photo', 'maxMb' => 10])

{{-- Selector de foto: el formato se dice antes de elegir, el navegador filtra por tipo y avisa del peso antes de subir, y el error del servidor sale una sola vez. --}}
<div x-data="{ tooBig: false }"
     x-on:change.capture="if ($event.target.type === 'file') { tooBig = ($event.target.files[0]?.size ?? 0) > {{ $maxMb }} * 1024 * 1024; if (tooBig) { $event.stopPropagation(); $event.target.value = ''; } }"
     class="space-y-1.5">
    <x-file :label="$label" :name="$name" :hint="$hint" accept="image/jpeg,image/png,image/webp" omit-error {{ $attributes }} />
    <p x-show="tooBig" x-cloak role="alert" class="text-sm text-error" data-testid="{{ $name }}-size-error">La foto pesa más de {{ $maxMb }} MB.</p>
    @error($name)
        <p role="alert" class="text-sm text-error" data-testid="{{ $name }}-error">{{ $message }}</p>
    @enderror
</div>
