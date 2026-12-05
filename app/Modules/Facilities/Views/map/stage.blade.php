{{--
    El marco del mapa del campus (ADR-0030): lo comparten el Inicio (pages.map), el selector de salón (components.map-picker) y el
    editor del mapa (facilities::pages.map-editor, con la clase `ut-editor` y el borrador en `data-map`). El visor 3D y su panel los
    arma resources/js/ubicatec con los datos de #ubicatec-data; wire:ignore evita que Livewire los vuelva a pintar. En el editor,
    cada guardado (`map-editor-reload`, resources/js/ubicatec/main.js) suelta el visor y devuelve este marco al `innerHTML` y las
    clases con que llegó antes de armar otro: lo que se ponga aquí debe poder insertarse otra vez tal cual.
    Recibe `$map` (CampusMapQuery), `$mapUrl` (dirección de la publicación del mapa, que va en `data-map`), `$lugar` (lugar
    inicial), `$class` (clases del contenedor) y `$testid`.
--}}
<div id="ubicatec-root" wire:ignore data-map="{{ $mapUrl }}" data-initial="{{ $lugar }}" data-testid="{{ $testid }}" class="{{ $class }}">
    <script type="application/json" id="ubicatec-data">@json($map)</script>
    <three-d-stage name="ubicatec-campus" background="#E9E4DC"></three-d-stage>
    <div id="ut-loading" role="status"><span class="ut-wait">Cargando el mapa…</span><div class="ut-fail"><b>No se pudo mostrar el mapa en 3D en este navegador.</b><p class="ut-why"></p><p>Cierra todas las ventanas del navegador y vuelve a abrirlo, o prueba con otro navegador. En Chrome o Edge, revisa en Configuración → Sistema que esté activa «Usar aceleración de gráficos cuando esté disponible». Si sigue igual, toma una captura de este aviso y compártela con el equipo de Nexus.</p><p class="ut-detail ut-mono"></p></div></div>
    <div id="labels"></div>
    <div id="tip"></div>
    <aside id="panel">
      <div class="ut-ph">
        <div class="ut-grab" id="grab"></div><div class="ut-brand"><img class="ut-mk" src="{{ asset('ubicatec/img/logo_itcj.webp') }}" alt="ITCJ"><div><h1>Mapa del campus</h1><p>{{ collect([$map['campus'] ?? null, isset($map['term']['name']) ? (($map['classes'] ?? []) === [] ? (($map['scope'] ?? null) === 'student' ? 'sin clases inscritas en ' : 'sin clases publicadas en ') : ($map['time'] === 'past' ? 'clases que se impartieron en ' : ($map['time'] === 'future' ? 'clases que se impartirán en ' : 'clases de '))).$map['term']['name'] : null])->filter()->implode(' · ') }}</p></div></div>
        @if (($map['time'] ?? 'current') !== 'current')
          <p class="ut-timenote" role="note" data-testid="map-time-note"><b>{{ $map['time'] === 'past' ? 'Periodo terminado' : 'Periodo por empezar' }}</b> La ocupación por hora y «En clase ahora» solo existen en el periodo en curso.</p>
        @endif
        <div class="ut-search" id="sbox">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-3.5-3.5"></path></svg>
          <input id="q" placeholder="Buscar en el mapa…" autocomplete="off" aria-label="Buscar en el mapa">
          <span class="ut-kbd">/</span><button class="ut-clr" id="clr" aria-label="Limpiar búsqueda">✕</button>
        </div>
        <div class="ut-chips" id="chips"></div>
      </div>
      <div class="ut-pb" id="pb"></div>
    </aside>
    <section id="drawer">
      <div class="ut-dwh"><h2 id="dwt">Horario</h2><button class="ut-x" id="dwx" aria-label="Cerrar horario">✕</button></div>
      <div class="ut-legend" id="dwl"></div>
      <div class="ut-grid"><div class="ut-sched" id="sched"></div></div>
    </section>
    <div id="ctl">
      <div id="occbar"><span>Ocupación</span><select id="oday" aria-label="Día"></select><input id="ohour" type="range" min="7" max="20" step="1" aria-label="Hora"><span id="ohl" class="ut-mono">10:00</span><span class="ut-rampl">0 %</span><div class="ut-ramp" aria-hidden="true"></div><span class="ut-rampl">100 %</span></div>
      <div class="ut-seg"><button type="button" id="v3" class="ut-on" aria-pressed="true">3D</button><button type="button" id="v2" aria-pressed="false">2D</button></div>
      <div class="ut-seg"><button type="button" id="vocc" aria-pressed="false">Ocupación</button><button type="button" id="vnight" aria-pressed="false">Noche</button><button type="button" id="vreset">Centrar</button></div>
    </div>
    <div id="floors"><span class="ut-fl-t" id="fl-name">Edificio</span><div class="ut-seg" id="fl-seg"></div><button class="ut-fl-x" id="fl-x" title="Cerrar planta" aria-label="Cerrar planta">✕</button></div>
    <div id="kindlg"></div>
    <div id="pickhint">Toca el mapa para fijar tu punto de partida</div>
    <button type="button" id="compass" aria-label="Orientar al norte" title="Orientar al norte"><span class="ut-nd"></span><span class="ut-nl">N</span></button>
</div>
