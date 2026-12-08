{{--
    La referencia a un grupo (DESIGN.md, «Lenguaje de la carga»): el encabezado único «materia · CLAVE · letra · carrera ·
    Sem. N · campus» que antes cada pantalla armaba a mano. La materia (`subject`, con `subject-id` es `x-core::subject-link`)
    va arriba solo si un encabezado no la dice ya; la clave «AED-1285 · A» en Mono 15 px (20 px con `size="lg"`) abre el
    grupo: con `href` es enlace (`wire:navigate`), con `click` un botón con esa acción de Livewire (el cajón), sin ninguno
    texto. `key-attributes` (un arreglo) agrega atributos a la clave (un `data-testid`, `aria-label`, `data-row-enter` para
    que Enter abra el grupo en una lista con teclado). `assigned` (el grupo tiene docente, LV-01) pinta la clave en el lila de la superficie. La carrera es
    `x-core::career-tag` y el campus `x-core::campus-tag` (un objeto con `code` y `name`; sin campus no se pinta).

    <x-core::group-ref subject-code="AED-1285" group-code="A" career="ISIC" :semester="1" :campus="$group->campus" :assigned="$row->hasTeacher()" />
--}}
@props([
    'subjectCode', 'groupCode', 'subject' => null, 'subjectId' => null, 'career' => null, 'careerName' => null,
    'semester' => null, 'campus' => null, 'assigned' => false, 'href' => null, 'click' => null, 'size' => 'md', 'keyAttributes' => [],
])

@php
    $keyClasses = [
        'whitespace-nowrap rounded font-mono font-bold leading-tight',
        'text-[15px]' => $size !== 'lg',
        'text-xl' => $size === 'lg',
        \App\Modules\Core\Support\AssignedSurface::KEY => $assigned,
        'hover:underline hover:decoration-1 hover:underline-offset-[3px] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary' => $href !== null || $click !== null,
    ];
    $keyBag = new \Illuminate\View\ComponentAttributeBag($keyAttributes);
@endphp
<div {{ $attributes->class('grid min-w-0 content-start gap-0.5') }}>
    @if ($subject !== null)
        <span class="min-w-0 font-semibold leading-snug">@if ($subjectId !== null)<x-core::subject-link :id="$subjectId" :name="$subject" />@else{{ $subject }}@endif</span>
    @endif
    <span class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
        @if ($href !== null)
            <a href="{{ $href }}" wire:navigate @class($keyClasses) {{ $keyBag }} data-group-key>{{ $subjectCode }}<span class="font-normal text-neutral" aria-hidden="true"> · </span><span class="sr-only">grupo </span>{{ $groupCode }}</a>
        @elseif ($click !== null)
            <button type="button" wire:click="{{ $click }}" @class($keyClasses) {{ $keyBag }} data-group-key>{{ $subjectCode }}<span class="font-normal text-neutral" aria-hidden="true"> · </span><span class="sr-only">grupo </span>{{ $groupCode }}</button>
        @else
            <span @class($keyClasses) {{ $keyBag }} data-group-key>{{ $subjectCode }}<span class="font-normal text-neutral" aria-hidden="true"> · </span><span class="sr-only">grupo </span>{{ $groupCode }}</span>
        @endif
        <x-core::career-tag :code="$career" :name="$careerName" />
        @if ($semester !== null)
            <span class="whitespace-nowrap text-[12.5px] text-neutral">Sem. {{ $semester }}</span>
        @endif
        <x-core::campus-tag :campus="$campus" />
    </span>
</div>
