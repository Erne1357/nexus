{{--
    El 403 (MN-02, MN-06; tarea 1.204). Con sesión, una pantalla del menú cerrada por el periodo o por la etapa se explica
    dentro del shell (banda y menú): su nombre, el motivo y, si se sabe, cuándo abre. Cualquier otro 403 (un permiso, un
    invitado) conserva la página de siempre de Laravel y el estado 403.
--}}
@section('title', __('Forbidden'))
@section('code', '403')
@section('message', __($exception->getMessage() ?: 'Forbidden'))
@php($closed = app(\App\Modules\Core\Queries\UnavailablePageQuery::class)->for(request()->route()?->getName(), app(\App\Modules\Core\Authorization\Actor::class)))
@if ($closed)
    <x-layouts::app :title="$closed['title']">
        <div class="mx-auto max-w-xl py-12" data-testid="unavailable-page">
            <x-card :title="$closed['title']" subtitle="No disponible por ahora" shadow separator>
                <p class="text-base" data-testid="unavailable-reason">{{ $closed['reason'] }}</p>
                @if ($closed['hint'])
                    <p class="mt-3 text-base-content/70" data-testid="unavailable-hint">{{ $closed['hint'] }}</p>
                @endif
                <x-slot:actions>
                    <x-button label="Ir a Mi puesto" :link="route('core.my-position')" icon="o-home" class="btn-primary" />
                </x-slot:actions>
            </x-card>
        </div>
    </x-layouts::app>
@else
    @include('errors::minimal')
@endif
