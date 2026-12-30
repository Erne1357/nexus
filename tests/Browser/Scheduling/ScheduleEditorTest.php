<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\CareerCampus;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\Subject;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupSession;

/*
| Editor de horarios en el navegador (tarea 3.5, maqueta A): el coordinador entra por el menú, elige el semestre,
| acomoda las horas de tres grupos tocando una celda donde caben, que los coloca en los días de su patrón (D3; el
| último con el teclado: flechas, Enter y Esc) y queda con «0 choques»; al pasar sobre una celda ve los fantasmas de su
| hora en los días marcados; recorre la bandeja con las flechas (una sola parada; con Ctrl son del navegador) y salta a
| la semana con «Ir a la semana»; toca una sesión, que abre el cajón de su grupo con su día en «Cambiar un día» (D4),
| pasa de ahí al cajón de la sesión, cambia la hora y la descarta sin ir al servidor, vuelve al grupo y, al cerrarlo,
| el foco regresa a la sesión; a 1280×720 el cajón del grupo deja ver el horario, el salón y «Guardar»; en celular
| cambia de día y recorre la tira de la bandeja con izquierda y derecha.
*/

beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'C2', 'name' => 'Campus II']);
    $this->term = Term::factory()->current()->create(['code' => '20271', 'name' => 'Ene-Jun 2027']);
    $department = Department::factory()->create(['code' => 'SC', 'name' => 'Sistemas y Computación']);
    $this->career = Career::factory()->create(['code' => 'ISC', 'name' => 'Ingeniería en Sistemas Computacionales', 'department_id' => $department->id]);
    CareerCampus::factory()->create(['career_id' => $this->career->id, 'campus_id' => $this->campus->id]);
    $this->plan = StudyPlan::factory()->create(['career_id' => $this->career->id, 'code' => 'ISIC-2010-224', 'is_current' => true]);
    AcademicLoad::factory()->inStatus(LoadStatus::Proposed)->create(['term_id' => $this->term->id, 'modality_id' => modalityOf('PRES')->id, 'department_id' => $department->id]);

    $this->groups = [];

    foreach ([['ACF-0904', 'Cálculo Vectorial', 3], ['AED-1026', 'Estructura de Datos', 3], ['SCC-1005', 'Cultura Empresarial', 3], ['ACF-0901', 'Cálculo Diferencial', 1]] as [$code, $name, $semester]) {
        $subject = Subject::factory()->create(['code' => $code, 'name' => $name, 'department_id' => $department->id, 'theory_hours' => 2, 'practice_hours' => 0]);
        placeInPlan($this->plan, $subject, $semester);
        $this->groups[$code] = Group::factory()->create([
            'term_id' => $this->term->id, 'campus_id' => $this->campus->id, 'subject_id' => $subject->id, 'owner_career_id' => $this->career->id,
            'study_plan_id' => $this->plan->id, 'semester' => $semester, 'code' => 'A',
        ]);
    }

    // Dos grupos de una materia a la misma hora del lunes: el lunes lleva dos carriles.
    $physics = Subject::factory()->create(['code' => 'SCD-1018', 'name' => 'Física General', 'department_id' => $department->id, 'theory_hours' => 1, 'practice_hours' => 0]);
    placeInPlan($this->plan, $physics, 3);

    foreach (['A', 'B'] as $code) {
        $group = Group::factory()->create([
            'term_id' => $this->term->id, 'campus_id' => $this->campus->id, 'subject_id' => $physics->id, 'owner_career_id' => $this->career->id,
            'study_plan_id' => $this->plan->id, 'semester' => 3, 'code' => $code,
        ]);
        GroupSession::factory()->for($group)->on(1, '13:00', '14:00')->create();
    }

    User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => $this->career->id])->create(['username' => '19110005']);
});

it('el coordinador entra por el menú, acomoda las horas de tres grupos del semestre sin choques', function () {
    $page = visit(route('login', absolute: false))
        ->fill('username', '19110005')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/mi-puesto')
        // Con 72rem o más de área, la bandeja va en su columna (a 1280 se abre encima de la semana: ver la prueba de D5).
        ->resize(1600, 900)
        ->click('@hare')
        ->click('#nexus-menu a[href$="/editor-de-horarios"]')
        ->waitForText('Grupos del semestre')
        ->assertSee('ACF-0901 · A')
        ->select('@editor-semester', '3')
        ->waitForText('AED-1026 · A');

    // Grupos de 2 h: el patrón marca lunes y martes, y un clic coloca los dos a esa hora.
    foreach ([['ACF-0904', '1|07:00'], ['AED-1026', '1|09:00']] as [$code, $cell]) {
        $page->click('[data-group="'.$this->groups[$code]->id.'"]')
            ->assertSeeIn('@selection-bar', "{$code} · A")
            ->assertAttribute('[data-testid=pattern-days] button[aria-label="Lunes"]', 'aria-pressed', 'true')
            ->click('[data-testid=week] [data-cell="'.$cell.'"]')
            ->assertSeeIn('@selection-bar', '2 de 2 h');
    }

    // Las flechas no caen en las sesiones que quedan bajo las celdas (el lunes de dos carriles); Enter coloca en los
    // días marcados y el foco queda en la sesión que resultó en el día de la celda (keep()).
    $page->click('[data-group="'.$this->groups['SCC-1005']->id.'"]')
        ->assertSeeIn('@selection-bar', 'SCC-1005 · A')
        ->keys('[data-testid=week] [data-cell="1|07:00"]', 'ArrowRight')
        ->assertScript('document.activeElement.dataset.cell', '2|07:00')
        ->keys('[data-testid=week] [data-cell="2|07:00"]', 'ArrowDown')
        ->assertScript('document.activeElement.dataset.cell', '2|08:00')
        ->keys('[data-testid=week] [data-cell="2|08:00"]', 'Enter')
        ->assertSeeIn('@selection-bar', '2 de 2 h');

    $placed = GroupSession::query()->where('group_id', $this->groups['SCC-1005']->id)->where('day', 2)->value('id');

    $page->assertScript('document.activeElement?.dataset.session', $placed)
        ->keys('[data-testid=week] [data-session="'.$placed.'"]', 'Escape')
        ->assertMissing('@selection-bar')
        ->assertSeeIn('@hard-count', '0 choques')
        ->assertSee('Sin choques en este semestre');

    // La bandeja es una sola parada: abajo cambia de grupo, Enter lo elige y la derecha va al botón de su cajón;
    // «Ir a la semana» salta a la parada de la semana.
    $stop = '[data-testid=tray] [data-group][tabindex="0"]';
    $first = $this->groups['ACF-0904']->id;

    $page->assertScript("document.querySelectorAll('[data-testid=tray] [tabindex=\"0\"]').length", 1)
        ->keys('[data-group="'.$first.'"]', 'ArrowDown')
        ->assertScript("document.activeElement.hasAttribute('data-group') && document.activeElement.dataset.group !== '{$first}'", true)
        ->keys($stop, 'Enter')
        ->assertScript("document.querySelector('[data-testid=selection-bar]')?.textContent.includes(document.querySelector('{$stop} b').textContent.trim())", true)
        ->keys($stop, 'ArrowRight')
        ->assertScript("document.activeElement.hasAttribute('data-group-drawer')", true)
        ->keys('[data-testid=tray] [data-group-drawer][tabindex="0"]', 'Control+ArrowDown')
        ->assertScript("document.activeElement.hasAttribute('data-group-drawer')", true)
        ->keys('@skip-to-week', 'Enter')
        ->assertScript("!! document.activeElement.closest('[data-testid=week]')", true)
        ->keys('[data-testid=week] [data-nav][tabindex="0"]', 'Escape')
        ->assertMissing('@selection-bar');

    // Los cajones (D4): el bloque abre el cajón de su grupo con su día en «Cambiar un día»; de ahí, el de la sesión para
    // la excepción y de regreso al grupo, sin que el foco regrese a la semana; al cerrar con Esc el último, regresa a la
    // sesión que abrió el primero.
    $opener = GroupSession::query()->where('group_id', $this->groups['ACF-0904']->id)->orderBy('day')->value('id');

    // El horario sin guardar es del navegador: el salón cede su lugar a su motivo y «Descartar cambios» lo regresa.
    $page->click('[data-testid=week] [data-session="'.$opener.'"]')
        ->assertSeeIn('@group-drawer', 'Cambiar solo el lunes')
        ->assertScript("document.querySelector('[data-testid=change-day]').open", true)
        ->assertScript("document.querySelector('[data-testid=group-schedule-save]').disabled", true)
        ->click('[data-testid=change-day-open]')
        ->assertSeeIn('@session-drawer', 'Sesión de ACF-0904 · A')
        ->assertScript('document.activeElement?.dataset.session ?? null', null)
        ->assertScript("document.querySelector('[data-testid=save-session]').disabled", true)
        ->select('[data-testid=session-drawer] select[wire\\:model="startsAt"]', '08:00')
        ->assertVisible('@room-gate')
        ->assertScript("document.querySelector('[data-testid=save-session]').disabled", false)
        ->click('Descartar cambios')
        ->assertMissing('@room-gate')
        ->assertScript("document.querySelector('[data-testid=session-drawer] select[wire\\\\:model=\\\"startsAt\\\"]').value", '07:00')
        ->click('Ver el grupo')
        ->assertSeeIn('@group-drawer', 'Cupos por carrera')
        ->assertScript('document.activeElement?.dataset.session ?? null', null)
        ->keys('[data-testid=group-drawer] h2', 'Escape')
        ->assertScript('document.activeElement?.dataset.session', $opener);

    // En celular, cambiar de día es del navegador.
    $page->resize(390, 900)
        ->click('[data-testid=day-list] button[aria-label^="Martes"]')
        // La clave del grupo sigue a su hora (8:00 → B), así que solo se busca la materia.
        ->assertSeeIn('[data-testid=day-list] [data-day="2"]', 'SCC-1005 · ')
        ->assertVisible('[data-group="'.$first.'"]')
        ->keys('[data-group="'.$first.'"]', 'ArrowRight')
        ->assertScript("document.activeElement.hasAttribute('data-group') && document.activeElement.dataset.group !== '{$first}'", true)
        ->keys($stop, 'ArrowDown')
        ->assertScript("document.activeElement.hasAttribute('data-group-drawer')", true)
        ->assertNoJavaScriptErrors();

    $sessions = fn (string $code): array => GroupSession::query()->where('group_id', $this->groups[$code]->id)->get()
        ->map(fn (GroupSession $session): string => $session->day.' '.substr($session->starts_at, 0, 5).'-'.substr($session->ends_at, 0, 5))->all();

    expect($sessions('ACF-0904'))->toBe(['1 07:00-08:00', '2 07:00-08:00'])
        ->and($sessions('AED-1026'))->toBe(['1 09:00-10:00', '2 09:00-10:00'])
        ->and($sessions('SCC-1005'))->toBe(['1 08:00-09:00', '2 08:00-09:00']);
});

it('D3: al pasar sobre una celda ve los fantasmas de su hora en los días marcados y Enter coloca el patrón', function () {
    $subject = Subject::factory()->create(['code' => 'SCD-1021', 'name' => 'Redes de Computadoras', 'department_id' => $this->career->department_id, 'theory_hours' => 4, 'practice_hours' => 0]);
    placeInPlan($this->plan, $subject, 3);
    $networks = Group::factory()->create([
        'term_id' => $this->term->id, 'campus_id' => $this->campus->id, 'subject_id' => $subject->id, 'owner_career_id' => $this->career->id,
        'study_plan_id' => $this->plan->id, 'semester' => 3, 'code' => 'C',
    ]);
    $ghosts = "[...document.querySelectorAll('#editor-week [data-ghost]')].filter((ghost) => ghost.offsetParent !== null).map((ghost) => ghost.closest('[data-cell]').dataset.cell).join(' ')";

    $page = visit('/login')
        ->fill('username', '19110005')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/mi-puesto')
        ->resize(1600, 900)
        ->navigate(route('scheduling.editor', ['semestre' => 3, 'grupo' => $networks->id], absolute: false))
        ->waitForText('Horas colocadas')
        ->assertSeeIn('@selection-bar', 'SCD-1021 · C')
        ->assertAttribute('[data-testid=pattern-days] button[aria-label="Jueves"]', 'aria-pressed', 'true')
        ->assertAttribute('[data-testid=pattern-days] button[aria-label="Viernes"]', 'aria-pressed', 'false')
        ->assertScript($ghosts, '')
        ->hover('[data-testid=week] [data-cell="1|10:00"]')
        ->assertScript($ghosts, '1|10:00 2|10:00 3|10:00 4|10:00')
        ->assertScript("document.querySelector('#editor-week [data-hour=\"10:00\"]').hasAttribute('data-lit')", true)
        // Con el viernes marcado, el fantasma también va el viernes; el chip lo dice con aria-pressed.
        ->click('[data-testid=pattern-days] button[aria-label="Viernes"]')
        ->assertAttribute('[data-testid=pattern-days] button[aria-label="Viernes"]', 'aria-pressed', 'true')
        ->hover('[data-testid=week] [data-cell="2|10:00"]')
        ->assertScript($ghosts, '1|10:00 2|10:00 3|10:00 4|10:00 5|10:00')
        ->click('[data-testid=pattern-days] button[aria-label="Viernes"]')
        ->assertAttribute('[data-testid=pattern-days] button[aria-label="Viernes"]', 'aria-pressed', 'false')
        // Con el teclado: el foco en una celda ilumina su hora y Enter coloca en los días marcados.
        ->keys('[data-testid=week] [data-cell="3|09:00"]', 'ArrowDown')
        ->assertScript('document.activeElement.dataset.cell', '3|10:00')
        ->assertScript($ghosts, '1|10:00 2|10:00 3|10:00 4|10:00')
        ->keys('[data-testid=week] [data-cell="3|10:00"]', 'Enter')
        ->assertSeeIn('@selection-bar', '4 de 4 h')
        ->assertNoJavaScriptErrors();

    expect($networks->sessions()->orderBy('day')->get()->map(fn (GroupSession $session): string => $session->day.' '.substr($session->starts_at, 0, 5))->all())
        ->toBe(['1 10:00', '2 10:00', '3 10:00', '4 10:00']);
});

it('muestra lunes a viernes sin scroll horizontal a 1280 con tres grupos a la misma hora (D5, D6)', function () {
    // Tres grupos de Física a las 13:00 de lunes a viernes: cada día lleva tres carriles.
    $physics = Group::query()->where('subject_id', Subject::query()->where('code', 'SCD-1018')->value('id'))->get();
    $physics->push(Group::factory()->create([
        'term_id' => $this->term->id, 'campus_id' => $this->campus->id, 'subject_id' => $physics[0]->subject_id, 'owner_career_id' => $this->career->id,
        'study_plan_id' => $this->plan->id, 'semester' => 3, 'code' => 'C',
    ]));

    foreach ($physics as $group) {
        foreach (range($group->code === 'C' ? 1 : 2, 5) as $day) {
            GroupSession::factory()->for($group)->on($day, '13:00', '14:00')->create();
        }
    }

    $third = $physics[2]->sessions()->where('day', 1)->value('id');

    $page = visit('/login')
        ->fill('username', '19110005')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/mi-puesto')
        ->navigate(route('scheduling.editor', ['semestre' => 3], absolute: false))
        ->waitForText('Horas colocadas');

    $fits = "(() => { const week = document.getElementById('editor-week'); return week.scrollWidth <= week.clientWidth; })()";
    $friday = "document.querySelector('#editor-week [data-day-head=\"5\"]').getBoundingClientRect().right <= Math.min(window.innerWidth, document.getElementById('editor-week').getBoundingClientRect().right)";
    // El carril estrecho no muestra la clave completa: queda la corta y lo demás va en su motivo (data-why).
    $short = "(() => { const session = document.querySelector('#editor-week [data-session=\"{$third}\"]'); return getComputedStyle(session.querySelector('[data-title=full]')).display === 'none' && session.dataset.why.startsWith('SCD-1018 · C'); })()";

    foreach ([[1280, 720], [1366, 768], [1440, 900], [1536, 864], [1920, 1080]] as [$width, $height]) {
        $page->resize($width, $height)
            ->wait(0.5)
            ->assertScript($fits, true)
            ->assertScript($friday, true);
    }

    // A 1280 el área del editor mide menos de 72rem: la bandeja empieza en su tira y se abre encima de la semana hasta
    // elegir un grupo.
    $page->resize(1280, 720)
        ->wait(0.5)
        ->assertScript($short, true)
        ->assertVisible('@tray-strip')
        ->assertMissing('@tray')
        ->click('[data-tray-unfold]')
        ->assertVisible('@tray')
        ->assertScript("document.activeElement.hasAttribute('data-tray-fold')", true)
        ->assertScript($fits, true)
        ->click('[data-group="'.$this->groups['ACF-0904']->id.'"]')
        ->assertSeeIn('@selection-bar', 'ACF-0904 · A')
        ->assertMissing('@tray')
        ->assertScript($fits, true)
        // Con un grupo elegido, las celdas llevan su marca en el canal de la derecha de cada día, que no tapa la clave (D6).
        ->assertScript("(() => { const session = document.querySelector('#editor-week [data-session=\"{$third}\"]').getBoundingClientRect(); const mark = document.querySelector('#editor-week [data-cell=\"1|13:00\"] [data-mark]').getBoundingClientRect(); return mark.left >= session.right; })()", true)
        ->click('[data-tray-unfold]')
        ->assertVisible('@tray')
        ->keys('[data-tray-fold]', 'Escape')
        ->assertMissing('@tray')
        ->assertScript("document.activeElement.hasAttribute('data-tray-unfold')", true)
        ->assertPresent('@selection-bar');

    // Con 72rem o más, la bandeja va en su columna; plegarla le da su ancho a la semana y se recuerda.
    $width = "document.getElementById('editor-week').clientWidth";
    $page->resize(1920, 1080)->wait(0.5)->assertVisible('@tray')->assertMissing('@tray-strip');
    $before = $page->script($width);

    $page->click('[data-tray-fold]')
        ->assertVisible('@tray-strip')
        ->assertMissing('@tray')
        ->assertScript("document.activeElement.hasAttribute('data-tray-unfold')", true)
        ->assertScript("{$width} > {$before} + 200", true)
        ->navigate(route('scheduling.editor', ['semestre' => 3], absolute: false))
        ->waitForText('Horas colocadas')
        ->assertVisible('@tray-strip')
        ->click('[data-tray-unfold]')
        ->assertVisible('@tray')
        ->assertMissing('@tray-strip')
        ->assertScript("document.activeElement.hasAttribute('data-tray-fold')", true)
        ->assertNoJavaScriptErrors();
});

it('AZ-02: quien trabaja en varios campus elige el campus en la página y la URL lo lleva', function () {
    Campus::factory()->create(['code' => 'C3', 'name' => 'Campus III']);
    User::factory()->admin()->create(['username' => '19110099']);

    visit(route('login', absolute: false))
        ->fill('username', '19110099')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/')
        ->navigate(route('scheduling.editor', absolute: false))
        ->waitForText('Editor de horarios')
        ->assertPresent('@campus-filter-C2')
        ->click('@campus-filter-C3')
        ->wait(1)
        ->assertQueryStringHas('campus', 'C3')
        ->assertAttribute('@campus-filter-C3', 'aria-pressed', 'true');
});

it('con cinco retículas el segmentado se desplaza dentro de su caja: la página no desborda a 1024, 1440 ni 1920 px', function () {
    foreach (['ISIC-2005-001', 'ISIC-2006-002', 'ISIC-2007-003', 'ISIC-2008-004'] as $code) {
        $old = StudyPlan::factory()->create(['career_id' => $this->career->id, 'code' => $code, 'is_current' => false]);
        $subject = Subject::factory()->create(['code' => 'X'.substr($code, -3), 'name' => 'Materia '.$code, 'department_id' => $this->career->department_id, 'theory_hours' => 2, 'practice_hours' => 0]);
        placeInPlan($old, $subject, 1);
        Group::factory()->create(['term_id' => $this->term->id, 'campus_id' => $this->campus->id, 'subject_id' => $subject->id, 'owner_career_id' => $this->career->id, 'study_plan_id' => $old->id, 'semester' => 1, 'code' => 'A']);
    }

    $page = visit(route('login', absolute: false))
        ->fill('username', '19110005')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/mi-puesto')
        ->navigate(route('scheduling.editor', absolute: false))
        ->waitForText('Grupos del semestre')
        ->assertPresent('@plan-strip');

    foreach ([[1920, 1000], [1440, 900], [1024, 800]] as [$width, $height]) {
        $page->resize($width, $height)
            ->wait(0.5)
            ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
            ->assertScript("document.querySelector('[data-testid=plan-strip]').getBoundingClientRect().right <= window.innerWidth", true);
    }

    $page->assertNoJavaScriptErrors();
});

it('D4: a 1280×720 el cajón del grupo deja ver su horario, el salón y «Guardar» sin desplazarse, y Esc lo cierra', function () {
    $session = GroupSession::query()->where('group_id', Group::query()->where('subject_id', Subject::query()->where('code', 'SCD-1018')->value('id'))->where('code', 'A')->value('id'))->value('id');
    $inView = fn (string $selector): string => "(() => { const box = document.querySelector('{$selector}').getBoundingClientRect(); return box.top >= 0 && box.bottom <= window.innerHeight; })()";

    visit('/login')
        ->fill('username', '19110005')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/mi-puesto')
        ->resize(1280, 720)
        ->navigate(route('scheduling.editor', ['semestre' => 3], absolute: false))
        ->waitForText('Horas colocadas')
        ->click('[data-testid=week] [data-session="'.$session.'"]')
        ->assertSeeIn('@group-drawer', 'Salón para todas las sesiones')
        ->assertScript($inView('[data-testid=schedule-row]'), true)
        ->assertScript($inView('#group-room-title'), true)
        ->assertScript($inView('[data-testid=group-schedule-save]'), true)
        ->keys('[data-testid=group-drawer] h2', 'Escape')
        ->assertScript('document.activeElement?.dataset.session', $session)
        ->assertNoJavaScriptErrors();
});
