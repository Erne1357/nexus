/*
| El recorrido de los tutoriales (TU-02 a TU-04; diseño de tutoriales del 7 de diciembre de 2026, estilo B «Guía
| acoplada» con foco). Lo monta core::components.tutorial-guide en la pantalla de un tutorial abierta con `?tutorial=`.
|
| - En computadora (desde lg, 1024 px) la guía va acoplada a la derecha, bajo la franja «Modo tutorial»; en celular y
|   tableta, una hoja abajo que se pliega. <body> lleva `data-tutorial="docked|sheet"` y `--tut-sheet-h`, que app.css usa
|   para recorrer el contenido, los drawers, los modales y los avisos (lo de la página nunca queda debajo de la guía).
| - Cada paso le pide a la página su escena (`tutorialScene`, en el componente con `data-tutorial-page`), abre el menú o
|   la tarjeta de la cuenta si lo pide (`shell`), busca su elemento (`target`, `targetPhone`), lo trae al área libre
|   (debajo de la banda y de las barras pegadas con `data-tour-sticky`, arriba de la hoja) y lo resalta: un filete de dos
|   tonos (claro por dentro, el primario por fuera) que se ve sobre la banda, las tarjetas o los iconos, con el número del
|   paso y un velo suave alrededor (salvo dentro de un drawer o un modal, que ya oscurecen lo demás).
| - Un paso con `await` espera que el usuario toque algo (o «Hazlo por mí»); después resalta `then`.
| - `?paso=` guarda el paso en la dirección, para volver al mismo si se recarga.
| Sin dependencias: Alpine y lo que trae el navegador.
*/
const SHEET_QUERY = '(width < 64rem)';
const PAD = 6;

const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/** Si el elemento se ve: conectado, fuera de lo inerte (un drawer cerrado) y con tamaño. */
const shown = (element) => {
    if (!element || !element.isConnected || element.closest('[inert]')) {
        return false;
    }

    const rect = element.getBoundingClientRect();
    const style = getComputedStyle(element);

    return (rect.width > 0 || rect.height > 0) && style.visibility !== 'hidden' && style.display !== 'none';
};

/** Si el elemento o alguno de sus padres está fijo en la pantalla (la banda, el menú): no se desplaza la página por él. */
const pinned = (element) => {
    for (let node = element; node && node !== document.body; node = node.parentElement) {
        if (getComputedStyle(node).position === 'fixed') {
            return true;
        }
    }

    return false;
};

const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/**
 * Dónde termina lo fijo de arriba: la banda y, en computadora, la franja del modo tutorial. Se mide en la página
 * porque --shell-top en modo acoplado es un calc() que getPropertyValue no resuelve.
 */
const chromeBottom = () => {
    let bottom = document.querySelector('[data-shell-band]')?.getBoundingClientRect().bottom ?? 0;
    const strip = document.querySelector('[data-testid=tutorial-strip]');

    if (strip && getComputedStyle(strip).display !== 'none') {
        bottom = Math.max(bottom, strip.getBoundingClientRect().bottom);
    }

    return bottom;
};

/**
 * El primer elemento visible de un selector; `a || b` prueba `a` y, si no hay ninguno visible, `b` (la entrada del menú
 * en computadora o, si el menú está plegado, la liebre).
 */
const findShown = (selector) => {
    for (const option of selector.split('||').map((part) => part.trim()).filter(Boolean)) {
        const element = [...document.querySelectorAll(option)].find(shown);

        if (element) {
            return element;
        }
    }

    return null;
};

document.addEventListener('alpine:init', () => {
    window.Alpine.data('nexusTutorial', (config) => ({
        steps: config.steps,
        title: config.title,
        real: config.real,
        index: 0,
        sheet: window.matchMedia(SHEET_QUERY).matches,
        collapsed: false,
        listOpen: false,
        awaited: false,
        hasTarget: false,
        veil: true,
        inModal: false,
        target: null,
        clip: null,
        token: 0,
        raf: 0,
        frameCount: 0,
        lastRect: '',
        opened: { menu: false, card: false },

        init() {
            const fromUrl = Number.parseInt(new URL(window.location.href).searchParams.get('paso') ?? '', 10);
            this.index = Number.isInteger(fromUrl) ? Math.min(Math.max(fromUrl, 1), this.steps.length) - 1 : 0;

            this.media = window.matchMedia(SHEET_QUERY);
            this.onMedia = () => {
                this.sheet = this.media.matches;
                this.paintBody();
                this.$nextTick(() => this.locate(this.token));
            };
            this.media.addEventListener('change', this.onMedia);

            this.onClick = (event) => this.checkAwait(event);
            document.addEventListener('click', this.onClick, true);

            this.onNavigating = () => this.cleanup();
            document.addEventListener('livewire:navigating', this.onNavigating);

            this.resize = new ResizeObserver(() => this.paintBody());
            this.$nextTick(() => {
                if (this.$refs.sheet) {
                    this.resize.observe(this.$refs.sheet);
                }
                this.paintBody();
            });

            this.frame();
            this.$wire.record('started', this.index + 1);
            this.enter();
        },

        destroy() {
            this.cleanup();
        },

        cleanup() {
            cancelAnimationFrame(this.raf);
            this.media?.removeEventListener('change', this.onMedia);
            document.removeEventListener('click', this.onClick, true);
            document.removeEventListener('livewire:navigating', this.onNavigating);
            this.resize?.disconnect();
            delete document.body.dataset.tutorial;
            delete document.body.dataset.tutorialFree;
            document.body.style.removeProperty('--tut-sheet-h');
        },

        get step() {
            return this.steps[this.index];
        },

        get last() {
            return this.index === this.steps.length - 1;
        },

        get pending() {
            return Boolean(this.step.await) && !this.awaited;
        },

        get body() {
            return (this.sheet && this.step.bodyPhone) || this.step.body;
        },

        get actionLabel() {
            return (this.sheet && this.step.await?.labelPhone) || this.step.await?.label || '';
        },

        /** Los pasos por capítulo, para la lista: [{ chapter, steps: [{ n, title }] }]. */
        get chapters() {
            const groups = [];

            this.steps.forEach((step, i) => {
                const name = step.chapter ?? '';

                if (groups.length === 0 || groups[groups.length - 1].chapter !== name) {
                    groups.push({ chapter: name, steps: [] });
                }

                groups[groups.length - 1].steps.push({ n: i + 1, title: step.title });
            });

            return groups;
        },

        paintBody() {
            document.body.dataset.tutorial = this.sheet ? 'sheet' : 'docked';
            const height = this.sheet && this.$refs.sheet ? this.$refs.sheet.offsetHeight : 0;
            document.body.style.setProperty('--tut-sheet-h', `${height}px`);
        },

        go(i) {
            if (i < 0 || i >= this.steps.length) {
                return;
            }

            this.index = i;
            this.listOpen = false;
            this.enter();
        },

        next() {
            if (!this.pending) {
                this.go(this.index + 1);
            }
        },

        previous() {
            this.go(this.index - 1);
        },

        async finish() {
            try {
                await this.$wire.record('completed', this.steps.length);
            } finally {
                this.exit();
            }
        },

        exit() {
            this.cleanup();
            window.location.assign(config.exit);
        },

        /** El componente de la página en modo tutorial, o null. */
        page() {
            const root = document.querySelector('[data-tutorial-page]')?.closest('[wire\\:id]');

            return root ? window.Livewire.find(root.getAttribute('wire:id')) : null;
        },

        async enter() {
            const token = ++this.token;
            const step = this.step;
            this.awaited = false;
            this.target = null;
            this.hasTarget = false;
            this.lastRect = '';

            const url = new URL(window.location.href);
            url.searchParams.set('paso', String(this.index + 1));
            window.history.replaceState(window.history.state, '', url);

            // Después del clic que cambió de paso: si no, el «clic afuera» de la tarjeta de la cuenta la cerraría enseguida.
            await wait(0);

            if (token !== this.token) {
                return;
            }

            this.shell(step.shell ?? {});

            if (step.scene !== undefined) {
                try {
                    await this.page()?.$call('tutorialScene', step.scene);
                } catch {
                    // La escena es de apoyo: si falla, el paso se lee igual.
                }
            }

            // `menuAuto`: el elemento es una entrada del menú; si no se ve (celular, menú plegado), se abre el menú.
            if (step.shell?.menuAuto && token === this.token && !findShown(this.selector() ?? '')) {
                const shell = window.Alpine.$data(document.body);

                if (shell && typeof shell.setMenu === 'function' && !shell.intendedOpen()) {
                    shell.setMenu(true);
                }

                this.opened.menu = true;
            }

            if (token === this.token) {
                await this.locate(token);
            }
        },

        /** Abre o cierra el menú y la tarjeta de la cuenta (nexusShell) según el paso; solo cierra lo que pidió un paso. */
        shell(wanted) {
            const shell = window.Alpine.$data(document.body);

            if (!shell || typeof shell.setMenu !== 'function') {
                return;
            }

            if (wanted.menu || (wanted.menuAuto && this.opened.menu)) {
                // Abierto por el paso o ya abierto (la liebre del paso anterior): desde aquí el recorrido lo cierra.
                if (!shell.intendedOpen()) {
                    shell.setMenu(true);
                }

                this.opened.menu = true;
            } else if (this.opened.menu) {
                shell.setMenu(false);
                this.opened.menu = false;
            }

            if (wanted.card) {
                shell.cardOpen = true;
                this.opened.card = true;
            } else if (this.opened.card) {
                shell.cardOpen = false;
                this.opened.card = false;
            }
        },

        selector() {
            const step = this.step;

            if (this.awaited && step.await?.then) {
                return step.await.then;
            }

            return (this.sheet && step.targetPhone) || step.target || null;
        },

        /** Busca el elemento del paso hasta 3 s (la escena o un drawer pueden tardar), lo trae a la vista y lo resalta. */
        async locate(token) {
            const selector = this.selector();

            if (!selector) {
                this.target = null;
                this.hasTarget = false;

                return;
            }

            let element = null;

            for (let tries = 0; tries < 50 && token === this.token; tries++) {
                element = findShown(selector);

                if (element) {
                    break;
                }

                await wait(60);
            }

            if (token !== this.token) {
                return;
            }

            // En la hoja (celular y tableta) las barras pegadas (la del turno) dejan de pegarse mientras el paso señala
            // otra cosa: arriba de la hoja no cabrían las dos.
            if (this.sheet && element && !element.closest('[data-tour-sticky]')) {
                document.body.dataset.tutorialFree = '';
            } else {
                delete document.body.dataset.tutorialFree;
            }

            this.target = element;
            this.clip = element?.closest('.drawer-side') ?? null;
            this.inModal = Boolean(element?.closest('.modal'));
            this.veil = Boolean(element) && !this.clip && !this.inModal;
            this.hasTarget = Boolean(element);
            this.lastRect = '';

            if (element) {
                // Deja que termine de abrir un drawer antes de medir.
                await wait(this.clip ? 320 : 0);

                if (token === this.token) {
                    this.reveal(element);
                }
            }
        },

        /** El área donde un elemento se ve completo: bajo la banda y las barras pegadas; arriba de la hoja. */
        freeArea(element) {
            const shellTop = chromeBottom();
            let top = shellTop;

            document.querySelectorAll('[data-tour-sticky]').forEach((sticky) => {
                if (!sticky.contains(element) && getComputedStyle(sticky).position === 'sticky') {
                    top = Math.max(top, shellTop + 10 + sticky.getBoundingClientRect().height);
                }
            });

            const sheet = this.sheet && this.$refs.sheet ? this.$refs.sheet.offsetHeight : 0;

            return { top: top + 12, bottom: window.innerHeight - sheet - 12 };
        },

        reveal(element) {
            const behavior = reducedMotion() ? 'instant' : 'smooth';

            if (this.clip || this.inModal) {
                // Dentro de un drawer o un modal se desplaza solo él, nunca la página: lo alto (la lista del orden) desde
                // su principio y lo demás al centro, sin quedar bajo su pie pegado. Lo del pie ya se ve.
                const scroller = this.clip ?? element.closest('.modal-box');

                if (!scroller || element.closest('footer, .modal-action')) {
                    return;
                }

                const box = scroller.getBoundingClientRect();
                const footer = scroller.querySelector('footer');
                const top = box.top + 12;
                const bottom = box.bottom - (footer ? footer.getBoundingClientRect().height : 0) - 12;
                const rect = element.getBoundingClientRect();

                if (rect.top >= top && rect.bottom <= bottom) {
                    return;
                }

                const room = bottom - top;
                scroller.scrollBy({ top: rect.height >= room * 0.7 ? rect.top - top : rect.top - top - (room - rect.height) / 2, behavior });

                return;
            }

            const { top, bottom } = this.freeArea(element);
            const rect = element.getBoundingClientRect();

            if ((rect.top >= top && rect.bottom <= bottom) || pinned(element)) {
                return;
            }

            const room = bottom - top;
            const delta = rect.height >= room ? rect.top - top : rect.top - top - (room - rect.height) / 3;
            window.scrollBy({ top: delta, behavior });
        },

        /** Sigue al elemento en cada cuadro (desplazamientos, drawers que se abren, la página que se repinta). */
        frame() {
            this.raf = requestAnimationFrame(() => this.frame());
            const focus = this.$refs.focus;

            if (!this.target || !focus) {
                return;
            }

            if (!this.target.isConnected) {
                const again = this.selector() ? findShown(this.selector()) : null;
                this.target = again ?? null;
                this.hasTarget = Boolean(again);

                if (!again) {
                    return;
                }
            }

            let { left, top, right, bottom } = this.target.getBoundingClientRect();

            if (this.clip) {
                const box = this.clip.getBoundingClientRect();
                left = Math.max(left, box.left);
                top = Math.max(top, box.top);
                right = Math.min(right, box.right);
                bottom = Math.min(bottom, box.bottom);
            }

            // Si algo de la página tapa el elemento (un drawer que se abrió encima), el foco se esconde en vez de flotar
            // sobre el drawer. Se revisa cada pocos cuadros: elementFromPoint no es gratis.
            this.frameCount = (this.frameCount ?? 0) + 1;

            if (this.frameCount % 6 === 0) {
                const hit = document.elementFromPoint((left + right) / 2, (top + bottom) / 2);
                const covered = hit !== null && !this.target.contains(hit) && !hit.contains(this.target) && !hit.closest('[data-tutorial-root]');
                focus.style.opacity = covered ? '0' : '';
            }

            const key = `${Math.round(left)},${Math.round(top)},${Math.round(right)},${Math.round(bottom)}`;

            // Un repintado de Livewire puede quitarle el estilo: entonces se vuelve a poner aunque no se haya movido.
            if (key === this.lastRect && focus.style.width !== '') {
                return;
            }

            this.lastRect = key;
            focus.style.left = `${left - PAD}px`;
            focus.style.top = `${top - PAD}px`;
            focus.style.width = `${Math.max(0, right - left) + PAD * 2}px`;
            focus.style.height = `${Math.max(0, bottom - top) + PAD * 2}px`;

            // El número del paso nunca queda bajo la banda, la franja o el borde de la ventana: se recorre hacia dentro.
            const badge = this.$refs.badge;

            if (badge) {
                // Lo de la banda vive arriba de la franja: su límite es el borde de la ventana, no el final de la franja.
                const limit = this.target.closest('[data-shell-band]') ? 2 : chromeBottom() + 4;
                const clampedTop = Math.max(-14, limit - (top - PAD));
                badge.style.top = `${clampedTop}px`;
                // Recorrido hacia abajo, se sale del todo a la izquierda (si hay lugar) para no tapar el texto del elemento.
                badge.style.left = `${clampedTop > -14 && left - PAD > 30 ? -26 : Math.max(-14, 4 - (left - PAD))}px`;
            }
        },

        /** El clic que espera el paso, sobre su elemento o dentro de él. */
        checkAwait(event) {
            // En la guía acoplada la banda queda arriba de los drawers y los modales: abrir la cuenta o la campana los cierra
            // primero (con Escape, como harían ellos), porque su trampa de foco cerraría la tarjeta al instante (QA: «Oscuro»
            // no respondía con el drawer de un grupo abierto).
            if (event.target instanceof Element && event.target.closest('#nexus-credential-toggle, #nexus-bell')
                && document.querySelector('.drawer-toggle:checked, .modal.modal-open')) {
                window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
            }

            const awaiting = this.step.await;

            if (!awaiting || this.awaited || !(event.target instanceof Element) || !event.target.closest(awaiting.selector)) {
                return;
            }

            this.awaited = true;
            const token = this.token;
            setTimeout(() => this.locate(token), 120);
        },

        /** «Hazlo por mí»: toca el elemento que espera el paso. */
        doIt() {
            const awaiting = this.step.await;
            const element = awaiting ? findShown(awaiting.selector) : null;

            if (element) {
                element.click();
            }
        },
    }));
});
