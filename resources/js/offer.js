/*
| academicOffer: la oferta académica del alumno (tarea 1.232; DESIGN.md, «Oferta académica del alumno»). Blade entrega los
| grupos de un plan y aquí se filtran, se ven por hora o por materia y se arman posibles horarios. Las opciones se guardan
| solo en este dispositivo (localStorage, una llave por periodo y plan): no apartan lugar. Cada materia elegida guarda la
| clave de su grupo y su horario de entonces, para avisar si una carga del SII lo cambió o lo quitó.
|
| Materia: { c clave, n nombre, s semestre, cr créditos, e especialidad, g grupos }. Grupo: { k, t docente, h sesiones }.
| Sesión: [día, minuto de inicio, minuto de fin, salón].
*/

const OPTIONS = 3;
const FIRST_HOUR = 7;
const LAST_HOUR = 22;
const DAYS = ['', 'L', 'M', 'Mi', 'J', 'V', 'S'];

const clock = (minutes) => `${Math.floor(minutes / 60)}:${String(minutes % 60).padStart(2, '0')}`;
const fold = (text) => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
const plural = (count, word) => `${count} ${word}${count === 1 ? '' : 's'}`;
const signature = (group) => JSON.stringify(group.h);
const overlap = (a, b) => a.h.some((x) => b.h.some((y) => x[0] === y[0] && x[1] < y[2] && y[1] < x[2]));
const shorten = (name) => name.split(' ').map((word) => (word.length > 8 ? `${word.slice(0, 5)}.` : word)).join(' ');

function daysText(days) {
    const sorted = [...new Set(days)].sort();
    const run = sorted.length > 2 && sorted.at(-1) - sorted[0] === sorted.length - 1;

    return run ? `${DAYS[sorted[0]]} a ${DAYS[sorted.at(-1)]}` : sorted.map((day) => DAYS[day]).join(', ');
}

/** Las sesiones de un grupo, juntando los días con la misma hora y el mismo salón. */
function linesOf(group) {
    const lines = new Map();

    for (const [day, start, end, room] of group.h) {
        const key = `${start}|${end}|${room}`;
        lines.set(key, { start, end, room, days: [...(lines.get(key)?.days ?? []), day] });
    }

    return [...lines.values()].map((line) => ({
        days: daysText(line.days),
        time: `${clock(line.start)}–${clock(line.end)}`,
        room: line.room ? `Salón ${line.room}` : 'Sin salón',
    }));
}

export function academicOffer(config) {
    const colors = new Map(config.subjects.map((subject, index) => [subject.c, `--c:var(--color-chain-${(index % 12) + 1})`]));
    const semesters = [...new Set(config.subjects.map((subject) => subject.s))].sort((a, b) => a - b);
    const texts = new Map(config.subjects.flatMap((subject) => subject.g.map((group) => [group, linesOf(group)])));

    // Alpine entrega los grupos envueltos en un proxy; el Map los tiene sin envolver.
    const linesFor = (group) => texts.get(window.Alpine.raw(group));

    return {
        semesters,
        chosen: [semesters.includes(config.semester) ? config.semester : semesters[0]],
        view: 'hora',
        from: FIRST_HOUR,
        to: LAST_HOUR,
        search: '',
        filtersOpen: false,
        sheetOpen: false,
        option: 0,
        options: Array.from({ length: OPTIONS }, () => ({})),
        last: null,

        init() {
            try {
                const saved = JSON.parse(localStorage.getItem(config.key) ?? '{}');
                if (Array.isArray(saved.options)) this.options = this.options.map((empty, index) => saved.options[index] ?? empty);
                if (saved.option < OPTIONS) this.option = saved.option;
                if (saved.view === 'materia') this.view = 'materia';
                const known = (saved.chosen ?? []).filter((semester) => semesters.includes(semester));
                if (known.length) this.chosen = known;
            } catch {
                // Sin almacenamiento o con algo ilegible: se empieza en blanco.
            }

            this.$watch('[options, option, view, chosen]', () => this.save());
        },

        save() {
            try {
                localStorage.setItem(config.key, JSON.stringify({ options: this.options, option: this.option, view: this.view, chosen: this.chosen }));
            } catch {
                // El navegador no deja guardar (modo privado): la página sigue sirviendo.
            }
        },

        // ---- La oferta filtrada

        /** Las materias a la vista con los grupos que pasan los filtros. */
        get shown() {
            const needle = fold(this.search.trim());

            return config.subjects
                .filter((subject) => this.chosen.includes(subject.s))
                .map((subject) => ({
                    subject,
                    groups: subject.g.filter((group) => group.h.every(([, start, end]) => start >= this.from * 60 && end <= this.to * 60)
                        && (needle === '' || fold(`${subject.n} ${subject.c} ${group.t ?? ''}`).includes(needle))),
                }))
                .filter((row) => row.groups.length > 0);
        },

        /** La cuadrícula: un renglón por hora de inicio y, en cada uno, los grupos de cada materia a la vista. */
        grid(shown) {
            const hourOf = (group) => Math.floor(Math.min(...group.h.map((session) => session[1])) / 60);
            const hours = [...new Set(shown.flatMap((row) => row.groups.map(hourOf)))].sort((a, b) => a - b);

            return hours.map((hour) => ({
                hour,
                label: clock(hour * 60),
                cells: shown.map((row) => ({ subject: row.subject, groups: row.groups.filter((group) => hourOf(group) === hour) })),
            }));
        },

        get summary() {
            const shown = this.shown;

            return `${plural(shown.reduce((total, row) => total + row.groups.length, 0), 'grupo')} de ${plural(shown.length, 'materia')}`;
        },

        get filtering() {
            return this.search !== '' || this.from > FIRST_HOUR || this.to < LAST_HOUR;
        },

        toggleSemester(semester) {
            if (! this.chosen.includes(semester)) {
                this.chosen = [...this.chosen, semester].sort((a, b) => a - b);
            } else if (this.chosen.length > 1) {
                this.chosen = this.chosen.filter((other) => other !== semester);
            }
        },

        color: (subject) => colors.get(subject.c),
        lines: linesFor,
        short: (subject) => shorten(subject.n),
        semesterName: (semester) => (semester === 0 ? 'Otras' : String(semester)),
        teacher: (group) => group.t ?? 'Docente por asignar',
        place: (group) => (linesFor(group).length > 1 ? 'Varía' : (group.h[0][3] ?? '—')),
        schedule: (group) => linesFor(group).map((line) => `${line.days} ${line.time}, ${line.room}`).join('; '),

        details(subject) {
            return [this.chosen.length > 1 && subject.s > 0 ? `Semestre ${subject.s}` : null, subject.e, plural(subject.cr, 'crédito')].filter(Boolean).join(', ');
        },

        // ---- Los posibles horarios

        /** Lo elegido en la opción actual que sigue en la oferta. */
        get picked() {
            return this.pickedIn(this.option);
        },

        pickedIn(option) {
            return config.subjects.flatMap((subject) => {
                const saved = this.options[option][subject.c];
                const group = saved && subject.g.find((candidate) => candidate.k === saved.k);

                return group ? [{ subject, group, changed: saved.h !== signature(group) }] : [];
            });
        },

        /** Lo elegido que una carga del SII quitó de la oferta. */
        get missing() {
            return Object.entries(this.options[this.option])
                .filter(([code, saved]) => ! config.subjects.some((subject) => subject.c === code && subject.g.some((group) => group.k === saved.k)))
                .map(([code, saved]) => ({ code, name: saved.n, k: saved.k }));
        },

        has(subject, group) {
            return this.options[this.option][subject.c]?.k === group.k;
        },

        /** Con qué materias de la opción se empalma un grupo. */
        clashes(subject, group) {
            return this.picked.filter((pick) => pick.subject.c !== subject.c && overlap(pick.group, group)).map((pick) => pick.subject.n);
        },

        toggle(subject, group) {
            if (this.has(subject, group)) {
                this.remove(subject.c);

                return;
            }

            this.put({ ...this.options[this.option], [subject.c]: { k: group.k, n: subject.n, h: signature(group) } });
            this.last = subject.c;
        },

        remove(code) {
            const { [code]: removed, ...rest } = this.options[this.option];
            this.put(rest);
            if (this.last === code) this.last = null;
        },

        /** Da por visto el cambio de un grupo elegido. */
        accept(pick) {
            this.put({ ...this.options[this.option], [pick.subject.c]: { k: pick.group.k, n: pick.subject.n, h: signature(pick.group) } });
        },

        put(picks) {
            this.options = this.options.map((current, index) => (index === this.option ? picks : current));
        },

        choose(option) {
            this.option = option;
            this.last = null;
        },

        sizeOf(option) {
            const size = Object.keys(this.options[option]).length;

            return size === 0 ? 'Vacía' : plural(size, 'materia');
        },

        /** Otra opción con materias, para copiarla a la actual si está vacía; -1 si no hay. */
        get copyable() {
            return Object.keys(this.options[this.option]).length > 0 ? -1 : this.options.findIndex((picks) => Object.keys(picks).length > 0);
        },

        copy(option) {
            this.put({ ...this.options[option] });
        },

        get credits() {
            return this.picked.reduce((total, pick) => total + pick.subject.cr, 0);
        },

        /**
         * La semana de la opción, por horas. Las horas seguidas sin ninguna clase se juntan en un renglón bajo, y un hueco es
         * una hora libre entre la primera y la última clase de su día (OF-10).
         */
        get week() {
            const sessions = this.picked.flatMap((pick) => pick.group.h.map(([day, start, end]) => ({ day, start, end, subject: pick.subject })));

            if (sessions.length === 0) return null;

            const days = sessions.some((session) => session.day === 6) ? [1, 2, 3, 4, 5, 6] : [1, 2, 3, 4, 5];
            const at = (day, hour) => sessions.filter((session) => session.day === day && session.start < (hour + 1) * 60 && session.end > hour * 60);
            const spans = new Map(days.map((day) => {
                const own = sessions.filter((session) => session.day === day);

                return [day, own.length ? [Math.min(...own.map((session) => session.start)) / 60, Math.max(...own.map((session) => session.end)) / 60] : null];
            }));
            const isGap = (day, hour) => spans.get(day) !== null && hour >= spans.get(day)[0] && hour + 1 <= spans.get(day)[1] && at(day, hour).length === 0;
            const first = Math.floor(Math.min(...sessions.map((session) => session.start)) / 60);
            const last = Math.ceil(Math.max(...sessions.map((session) => session.end)) / 60);
            const gaps = new Map(days.map((day) => [day, 0]));
            const rows = [];

            for (let hour = first; hour < last;) {
                let empty = 0;
                while (hour + empty < last && days.every((day) => at(day, hour + empty).length === 0)) empty++;

                const span = Math.max(empty, 1);
                const cells = days.map((day) => {
                    const classes = empty === 0 ? at(day, hour) : [];
                    const free = Array.from({ length: span }, (_, index) => isGap(day, hour + index)).filter(Boolean).length;
                    gaps.set(day, gaps.get(day) + free);

                    if (classes.some((one, index) => classes.slice(index + 1).some((other) => one.start < other.end && other.start < one.end))) return { day, kind: 'clash', text: 'Empalme', title: classes.map((entry) => entry.subject.n).join(' y ') };
                    if (classes.length > 0) return { day, kind: 'class', text: shorten(classes[0].subject.n.split(' ').find((word) => word.length > 3) ?? classes[0].subject.n), title: classes[0].subject.n, color: colors.get(classes[0].subject.c) };

                    return free > 0 ? { day, kind: 'gap', text: `${free} h`, title: `${plural(free, 'hora')} de hueco` } : { day, kind: 'none', text: '', title: '' };
                });

                rows.push({ key: hour, label: empty > 0 ? `${hour}–${hour + empty}` : clock(hour * 60), low: empty > 0, cells });
                hour += span;
            }

            const total = [...gaps.values()].reduce((sum, hours) => sum + hours, 0);

            return {
                days: days.map((day) => ({ day, name: DAYS[day] })),
                rows,
                gapTotal: total === 0 ? 'Sin horas de hueco' : `${plural(total, 'hora')} de hueco a la semana`,
                gapDays: days.filter((day) => gaps.get(day) > 0).map((day) => `${DAYS[day]} ${gaps.get(day)} h`),
            };
        },

        // ---- La barra y la hoja (menos de 1200 px)

        /** Lo que dice la barra: la opción, y el último grupo elegido o los huecos. */
        get bar() {
            const picked = this.picked;
            const clash = picked.some((pick) => this.clashes(pick.subject, pick.group).length > 0);
            const last = picked.find((pick) => pick.subject.c === this.last);

            return {
                clash,
                title: `Opción ${this.option + 1}: ${clash ? 'hay empalmes' : plural(picked.length, 'materia')}`,
                first: last ? `${last.group.k}: ${this.schedule(last.group)}` : (this.week?.gapTotal ?? 'Toque un grupo para agregarlo'),
                second: last ? this.teacher(last.group) : 'No aparta lugar',
            };
        },

        openSheet() {
            this.sheetOpen = true;
            document.documentElement.style.overflow = 'hidden';
            this.$nextTick(() => this.$refs.closeSheet.focus({ preventScroll: true }));
        },

        closeSheet() {
            if (! this.sheetOpen) return;
            this.sheetOpen = false;
            document.documentElement.style.overflow = '';
            this.$refs.openSheet.focus({ preventScroll: true });
        },

        changePlan(url) {
            window.Livewire?.navigate ? window.Livewire.navigate(url) : window.location.assign(url);
        },
    };
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('academicOffer', academicOffer);
});
