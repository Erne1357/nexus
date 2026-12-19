{{--
    El avatar de una persona: su foto (la miniatura firmada de StaffPhotoUrl) o, sin foto, sus iniciales. Si hay URL pero el
    archivo ya no está en el disco (la ruta responde 404), el navegador mostraría una imagen rota: Alpine lo oye
    (`error`) y cambia a las iniciales. También revisa al iniciar, porque la imagen pudo fallar antes de que Alpine
    arrancara. `class` y los demás atributos (un `data-testid`) van a la imagen; `initials-class`, a las iniciales.
    El contenedor es `contents`: no cambia el diseño de quien lo usa.
    <x-core::avatar :photo="$photo" :initials="$initials" class="size-[34px] ..." initials-class="size-[34px] ..." />
--}}@props(['photo' => null, 'initials' => '', 'initialsClass' => ''])
@if ($photo !== null)
    <span class="contents" x-data="{ broken: false }" x-init="if ($refs.photo?.complete && $refs.photo.naturalWidth === 0) { broken = true }" data-avatar>
        <img x-ref="photo" x-show="! broken" x-on:error="broken = true" src="{{ $photo }}" alt="" {{ $attributes }} />
        <template x-if="broken"><span aria-hidden="true" class="{{ $initialsClass }}" data-avatar-initials>{{ $initials }}</span></template>
    </span>
@else
    <span aria-hidden="true" class="{{ $initialsClass }}" data-avatar-initials>{{ $initials }}</span>
@endif
