// Punto de entrada del mapa del campus (Vite). Registra <three-d-stage> y arranca el mapa cuando existe #ubicatec-root
// en la página; la página puede llegar también por wire:navigate. Al salir libera el renderer (ADR-0030).
import './three-d-stage.js';
import { boot } from './app.js';

function start() {
    const root = document.getElementById('ubicatec-root');
    if (!root || root.dataset.booted) return;
    root.dataset.booted = '1';
    // El marco del editor del mapa se guarda como llegó: `map-editor-reload` lo deja así antes de armar otro visor.
    if (root.classList.contains('ut-editor')) root.__blank ??= [root.innerHTML, root.className];
    const stage = root.querySelector('three-d-stage');
    boot(root)
        .then((api) => {
            if (api) root.__ubicatec = api;
        })
        .catch((err) => {
            // Un arranque que `map-editor-reload` ya reemplazó (su escenario quedó liberado) no avisa su falla sobre el visor nuevo.
            if (stage?._disposed) return;
            console.error('[UbicaTec]', err);
            root.classList.add('ut-failed');
            explain(root, err);
        });
}

// El aviso de falla dice el motivo concreto: qué WebGL ofrece el navegador, su GPU y lo que respondió al negarse.
function explain(root, err) {
    const probe = (type) => document.createElement('canvas').getContext(type);
    const gl2 = probe('webgl2');
    const gl1 = probe('webgl');
    const gpu = gl1?.getExtension('WEBGL_debug_renderer_info');
    const message = String(err?.message ?? err);
    root.querySelector('.ut-why').textContent = !message.startsWith('Error creating WebGL context')
        ? 'No se pudo descargar o arrancar el visor 3D; revise la conexión y recargue la página.'
        : gl2
          ? 'La tarjeta de video no respondió al crear el mapa; recarga la página.'
          : gl1
            ? 'El navegador solo ofrece WebGL 1 y el mapa necesita WebGL 2: el navegador o el controlador de video son muy antiguos.'
            : 'El navegador no permite gráficos 3D (WebGL): la aceleración de gráficos está apagada, el controlador de video está bloqueado o la tarjeta de video falló.';
    root.querySelector('.ut-detail').textContent = [
        message,
        root.querySelector('three-d-stage')?._webglReason,
        `WebGL 2: ${gl2 ? 'sí' : 'no'}, WebGL 1: ${gl1 ? 'sí' : 'no'}`,
        gpu && `GPU: ${gl1.getParameter(gpu.UNMASKED_RENDERER_WEBGL)}`,
        navigator.userAgent,
    ]
        .filter(Boolean)
        .join(' · ');
    [gl1, gl2].forEach((gl) => gl?.getExtension('WEBGL_lose_context')?.loseContext());
}

function stop() {
    const root = document.getElementById('ubicatec-root');
    const api = root && root.__ubicatec;
    if (api) {
        api.destroy();
        root.__ubicatec = null;
    }
}

// El editor del mapa guardó un elemento: el visor se suelta entero (bucle, oyentes, escena y contexto WebGL; también si
// aún estaba arrancando), su marco vuelve a como llegó (con él se van las etiquetas y los oyentes del panel) y arranca
// otro visor con el borrador recién leído.
function reload() {
    const root = document.getElementById('ubicatec-root');
    if (!root?.__blank) return;
    root.querySelector('three-d-stage')?.dispose?.();
    root.__ubicatec = null;
    [root.innerHTML, root.className] = root.__blank;
    root.dataset.map = root.dataset.map.split('?')[0] + '?t=' + Date.now();
    delete root.dataset.booted;
    start();
}

document.addEventListener('DOMContentLoaded', start);
document.addEventListener('livewire:navigated', start);
document.addEventListener('livewire:navigating', stop);
// El selector de salón (scheduling::components.map-picker) monta el mapa dentro de un cajón, después de la carga.
window.addEventListener('ubicatec:mount', start);
window.addEventListener('map-editor-reload', reload);
if (document.readyState !== 'loading') start();
