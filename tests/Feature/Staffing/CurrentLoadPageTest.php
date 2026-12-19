<?php

use App\Modules\Academic\Enums\RequiredSpace;
use App\Modules\Academic\Models\Department;
use App\Modules\Core\Actions\UpdateSetting;
use App\Modules\Core\Authorization\AcademicLoadVisibility;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Links\EntityLinkUrls;
use App\Modules\Core\Models\RoleAssignment;
use App\Modules\Core\Models\User;
use App\Modules\Core\Navigation\Navigation;
use App\Modules\Core\Settings\SettingRegistry;
use App\Modules\Core\Support\AssignedSurface;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\Room;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Scheduling\Models\ScheduleConflict;
use App\Modules\Staffing\Queries\CurrentLoadQuery;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Staffing\AssignmentWorld;

/*
| «Carga actual» (tarea 1.57, SEL-18): la lista de los grupos del departamento agrupada por materia; el jefe cambia ahí
| el tipo de espacio de la materia (SEL-17) y el cupo de cada grupo; el JPD y los demás la ven de solo lectura.
*/

beforeEach(function () {
    departmentHeadFocus(false);

    $this->world = AssignmentWorld::create();
    $this->isc = $this->world->career('ISC');
    $this->poo = $this->world->subject('SCC-1013', 'Programación Orientada a Objetos');
    $this->redes = $this->world->subject('SCD-1021', 'Redes de Computadoras');
    $this->room = Room::factory()->for(Building::factory()->create(['campus_id' => $this->world->campus->id]))->create(['code' => '703']);

    $this->d = $this->world->group($this->poo, $this->isc, 'D', 2, [[1, '10:00', '11:00'], [2, '10:00', '11:00'], [3, '10:00', '11:00']], ['capacity' => 25]);
    $this->g = $this->world->group($this->poo, $this->isc, 'G', 2, [[2, '13:00', '15:00']], ['capacity' => 30]);
    $this->h = $this->world->group($this->redes, $this->isc, 'H', 5, [[5, '16:00', '18:00']], ['capacity' => 20]);
    $this->d->sessions()->update(['room_id' => $this->room->id]);
    $this->teacher = $this->world->teacher('Ana Ruiz');
    $this->g->update(['teacher_id' => $this->teacher->id]);

    $this->jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();
    $this->proyecto = User::factory()->withRole(Role::JefeProyectoDocente, ['campus_id' => $this->world->campus->id, 'department_id' => $this->world->department->id])->create();
});

/**
 * @param  array<string, string>  $query
 */
function currentLoadPage(User $user, array $query = []): Testable
{
    onCampusPage(test()->world->campus);

    return Livewire::withQueryParams($query)->actingAs($user)->test('staffing::pages.current-load');
}

describe('lista', function () {
    it('SEL-18: muestra los grupos agrupados por materia con sus fichas de sesión y salón, docente y avance', function () {
        currentLoadPage($this->jefe)
            ->assertOk()
            ->assertSeeInOrder(['Carga actual', 'Sistemas y Computación', 'Presencial', 'Ene-Jun 2027'])
            ->assertSeeText('1 de 3 con docente')
            ->assertSeeInOrder(['Programación Orientada a Objetos', 'SCC-1013', 'Redes de Computadoras', 'SCD-1021'])
            ->assertSeeText(['Lu–Mi 10–11 · 703', 'Ma 13–15', 'Ana Ruiz', 'Vi 16–18'])
            ->assertSeeText('Sin salón')
            ->assertSeeText('Sin docente')
            ->assertSeeHtml('data-subject="SCC-1013"');
    });

    it('SEL-18: cada grupo abre su cajón en lugar de los enlaces provisionales a Horarios y Asignación', function () {
        currentLoadPage($this->jefe)
            ->assertSeeHtml('data-testid="open-group"')
            ->assertSeeHtml('current-load-drawer')
            ->assertDontSeeHtml(e(route('scheduling.editor', ['modalidad' => 'PRES', 'campus' => 'C2', 'grupo' => $this->d->id])))
            ->assertDontSeeHtml(e(route('staffing.assign', ['modalidad' => 'PRES', 'depto' => 'SC', 'grupo' => $this->d->id])));
    });

    it('los filtros rápidos cuentan y filtran: sin docente, sin salón, con choque y espacio sin marcar', function () {
        ScheduleConflict::factory()->forGroup($this->d)->create(['rule' => 'HC-01', 'message' => 'Docente ocupado.']);
        $this->poo->update(['required_space' => RequiredSpace::Aula]);

        currentLoadPage($this->jefe)
            ->assertSeeHtml('data-testid="chip-sin_docente"')
            ->set('state', 'sin_docente')->assertSeeHtml('data-group="'.$this->d->id.'"')->assertDontSeeHtml('data-group="'.$this->g->id.'"')
            ->set('state', 'sin_salon')->assertSeeHtml('data-group="'.$this->g->id.'"')->assertDontSeeHtml('data-group="'.$this->d->id.'"')
            ->set('state', 'choque')->assertSeeHtml('data-group="'.$this->d->id.'"')->assertDontSeeHtml('data-group="'.$this->g->id.'"')->assertSeeText('HC-01')
            ->set('state', 'sin_espacio')->assertSeeHtml('data-group="'.$this->h->id.'"')->assertDontSeeHtml('data-group="'.$this->d->id.'"');
    });

    it('busca por grupo, materia o docente sin importar acentos', function () {
        currentLoadPage($this->jefe)
            ->set('search', 'programacion')->assertSeeHtml('data-subject="SCC-1013"')->assertDontSeeHtml('data-subject="SCD-1021"')
            ->set('search', 'ana ruiz')->assertSeeHtml('data-group="'.$this->g->id.'"')->assertDontSeeHtml('data-group="'.$this->d->id.'"');
    });

    it('con un volumen de grupos las consultas no crecen con ellos', function () {
        $count = fn () => (function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(CurrentLoadQuery::class)->board($this->world->term->id, modalityOf('PRES')->id, $this->world->department->id);

            return count(DB::getQueryLog());
        })->call($this);

        $count(); // calienta RuleConfig (HC-23), que carga sus reglas una sola vez por solicitud
        $small = $count();

        foreach (range(1, 40) as $n) {
            $subject = $this->world->subject("VOL-{$n}", "Materia {$n}");
            $group = $this->world->group($subject, $this->isc, 'A', 3, [[1, '07:00', '08:00'], [3, '07:00', '08:00']]);
            ScheduleConflict::factory()->forGroup($group)->create();
        }

        expect($count())->toBe($small);
    });
});

describe('edición', function () {
    it('SEL-17: el jefe cambia el tipo de espacio de la materia y aplica a todos sus grupos', function () {
        $page = currentLoadPage($this->jefe)->call('setSpace', $this->poo->id, 'sala_computo');

        expect($this->poo->fresh()->required_space)->toBe(RequiredSpace::SalaComputo)
            ->and(lastToastOf($page))->type->toBe('success');
        $page->assertSeeHtml('data-testid="space-SCC-1013"');
    });

    it('VC-05: el JPD cambia el tipo de espacio de la materia y aplica a todos sus grupos', function () {
        $page = currentLoadPage($this->proyecto)->call('setSpace', $this->poo->id, 'laboratorio');

        expect($this->poo->fresh()->required_space)->toBe(RequiredSpace::Laboratorio)
            ->and(lastToastOf($page))->type->toBe('success');
    });

    it('SEL-18: el jefe edita el cupo de un grupo y queda guardado', function () {
        $page = currentLoadPage($this->jefe)
            ->set("capacities.{$this->d->id}", '28')
            ->call('saveCapacity', $this->d->id)
            ->assertHasNoErrors();

        expect($this->d->fresh()->capacity)->toBe(28)
            ->and(lastToastOf($page))->type->toBe('success');
    });

    it('un cupo inválido o que SetGroupCapacity rechaza se ve junto al campo y no cambia nada', function () {
        $page = currentLoadPage($this->jefe)
            ->set("capacities.{$this->d->id}", 'abc')->call('saveCapacity', $this->d->id)
            ->assertHasErrors(["capacities.{$this->d->id}"])
            ->set("capacities.{$this->d->id}", '5000')->call('saveCapacity', $this->d->id)
            ->assertHasErrors(["capacities.{$this->d->id}"]);

        expect($this->d->fresh()->capacity)->toBe(25);
    });

    it('HC-05: un cupo que no cabe en el salón se rechaza con su mensaje', function () {
        $this->room->update(['capacity' => 26]);

        currentLoadPage($this->jefe)
            ->set("capacities.{$this->d->id}", '40')->call('saveCapacity', $this->d->id)
            ->assertHasErrors(["capacities.{$this->d->id}"])
            ->assertSeeText('HC-05');

        expect($this->d->fresh()->capacity)->toBe(25);
    });

    it('VC-05: el JPD edita el cupo de un grupo de su departamento y queda guardado', function () {
        $page = currentLoadPage($this->proyecto)
            ->set("capacities.{$this->d->id}", '28')
            ->call('saveCapacity', $this->d->id)
            ->assertHasNoErrors();

        expect($this->d->fresh()->capacity)->toBe(28)
            ->and(lastToastOf($page))->type->toBe('success');
    });
});

describe('alcance', function () {
    beforeEach(function () {
        $this->cb = Department::factory()->create(['code' => 'CB', 'name' => 'Ciencias Básicas']);
    });

    it('HC-23: el aviso «Salones distintos» lo ve quien ve la carga y no el jefe de otro departamento', function () {
        $other = Room::factory()->for($this->room->building)->create(['code' => '705']);
        $this->g->sessions()->update(['room_id' => $this->room->id]);
        GroupSession::factory()->for($this->g)->inRoom($other)->on(4, '13:00', '15:00')->create();
        $jefeCb = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->cb->id])->create();

        currentLoadPage($this->jefe)->assertSeeHtml('data-testid="mixed-rooms"')->assertSeeText('Salones distintos');
        currentLoadPage($this->proyecto)->assertSeeHtml('data-testid="mixed-rooms"');
        currentLoadPage($jefeCb)->assertDontSeeHtml('data-testid="mixed-rooms"')->assertDontSeeHtml('data-subject="SCC-1013"');
        currentLoadPage($jefeCb, ['depto' => 'SC'])->assertForbidden();
    });

    it('el jefe de otro departamento no ve ni edita la carga de este', function () {
        $jefeCb = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->cb->id])->create();

        currentLoadPage($jefeCb, ['depto' => 'SC'])->assertForbidden();

        currentLoadPage($jefeCb)
            ->assertSee('Ciencias Básicas')
            ->assertDontSeeHtml('data-subject="SCC-1013"')
            ->call('saveCapacity', $this->d->id)->assertNotFound();

        currentLoadPage($jefeCb)->call('setSpace', $this->poo->id, 'aula')->assertNotFound();

        expect($this->d->fresh()->capacity)->toBe(25)
            ->and($this->poo->fresh()->required_space)->toBeNull();
    });

    it('el coordinador y el docente no abren la pantalla', function () {
        $coordinador = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->world->campus->id, 'career_id' => $this->isc->id])->create();
        $docente = User::factory()->withRole(Role::Docente)->create();

        currentLoadPage($coordinador)->assertForbidden();
        currentLoadPage($docente)->assertForbidden();
    });

    it('Subdirección y directivo la ven de solo lectura y el admin edita', function () {
        $page = fn (User $user) => currentLoadPage($user, ['depto' => 'SC']);

        // Subdirección, directivo y admin la ven; solo el admin edita (SEL-17: el jefe del departamento y el admin).
        foreach ([Role::Subdireccion, Role::Directivo] as $role) {
            $user = User::factory()->withRole($role)->create();
            $page($user)->assertOk()->assertSeeHtml('data-subject="SCC-1013"')->assertSeeHtml('disabled');
            $page($user)->call('saveCapacity', $this->d->id)->assertForbidden();
            $page($user)->call('setSpace', $this->poo->id, 'aula')->assertForbidden();
        }

        $page(User::factory()->admin()->create())->assertOk()->call('setSpace', $this->poo->id, 'aula');
        expect($this->poo->fresh()->required_space)->toBe(RequiredSpace::Aula);
    });
});

describe('menú y visibilidad', function () {
    $labels = function (User $user): array {
        test()->actingAs($user);

        return array_map(fn ($item) => $item->label, app(Navigation::class)->visibleTo(app(Actor::class)->forUser($user)));
    };

    it('«Carga actual» sale al jefe, al JPD, a Subdirección y al admin; no al coordinador ni al docente', function () use ($labels) {
        expect($labels($this->jefe))->toContain('Carga actual')
            ->and($labels($this->proyecto))->toContain('Carga actual')
            ->and($labels(User::factory()->withRole(Role::Subdireccion)->create()))->toContain('Carga actual')
            ->and($labels(User::factory()->admin()->create()))->toContain('Carga actual')
            ->and($labels(User::factory()->withRole(Role::Docente)->create()))->not->toContain('Carga actual');
    });

    it('MN-06: con la carga oculta, el jefe la sigue abriendo (es de todas las etapas) salvo que el admin apague las de su etapa; el admin siempre', function () {
        app(UpdateSetting::class)->handle(app(SettingRegistry::class)->get(AcademicLoadVisibility::SETTING), false);

        $this->actingAs($this->jefe)->get(route('staffing.current-load'))->assertOk();

        app(UpdateSetting::class)->handle(app(SettingRegistry::class)->get(AcademicLoadVisibility::HEADS_SETTING), false);
        app(AcademicLoadVisibility::class)->forget();

        $this->actingAs($this->jefe)->get(route('staffing.current-load'))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get(route('staffing.current-load'))->assertOk();
    });
});

describe('revisión del riel', function () {
    it('el cajón se vuelve a montar al cambiar de periodo, modalidad o departamento: su llave los lleva', function () {
        currentLoadPage($this->jefe)
            ->assertSeeHtml('wire:key="drawer-'.$this->world->term->id.'-'.modalityOf('PRES')->id.'-'.$this->world->department->id.'"');
    });

    it('SEL-18: cada petición vuelve a autorizar la carga del departamento: si su nombramiento pasa a otro departamento, 403', function () {
        $page = currentLoadPage($this->jefe)->assertOk();

        RoleAssignment::query()->where('user_id', $this->jefe->id)->update(['org_unit_id' => Department::factory()->create(['code' => 'CB'])->id]);
        app(Actor::class)->refresh();

        $page->call('refreshed')->assertForbidden();
    });
});

describe('lenguaje de la carga (tarea 1.121)', function () {
    it('LV-01: el grupo con docente va en la superficie «asignado» y su clave en lila; el que no tiene, no', function () {
        $dom = domOf(currentLoadPage($this->jefe));
        $assigned = $dom->querySelector('[data-group="'.$this->g->id.'"]');
        $free = $dom->querySelector('[data-group="'.$this->d->id.'"]');

        expect($assigned->getAttribute('class'))->toContain(AssignedSurface::SURFACE)
            ->and($assigned->hasAttribute('data-assigned'))->toBeTrue()
            ->and($assigned->querySelector('[data-group-key]')->getAttribute('class'))->toContain(AssignedSurface::KEY)
            ->and(textOf($assigned->querySelector('[data-group-key]')))->toBe('SCC-1013 · grupo G')
            ->and($free->getAttribute('class'))->not->toContain('bg-assigned')
            ->and($free->hasAttribute('data-assigned'))->toBeFalse();
    });

    it('LV-02 y LV-03: el docente es la ficha enlazada a su ficha, la materia enlaza al catálogo y lo que falta va en el faltante único', function () {
        // El jefe solo ve en el catálogo las materias de retículas activas (SEL-19); solo esas enlazan.
        placeInActivePlan($this->poo);
        $dom = domOf(currentLoadPage($this->jefe));
        $teacher = $dom->querySelector('[data-group="'.$this->g->id.'"] a[data-entity="teacher"]');

        expect($teacher->getAttribute('href'))->toBe(route('faculty.teachers.show', $this->teacher->id))
            ->and(textOf($teacher))->toBe('Ana Ruiz')
            ->and(textOf($dom->querySelector('[data-group="'.$this->d->id.'"] [data-testid="no-teacher"]')))->toBe('Sin docente')
            ->and($dom->querySelector('[data-group="'.$this->d->id.'"] [data-testid="no-teacher"]')->hasAttribute('data-missing'))->toBeTrue()
            ->and(textOf($dom->querySelector('[data-group="'.$this->g->id.'"] [data-missing]')))->toBe('Sin salón')
            ->and($dom->querySelector('[data-subject="SCC-1013"] a[data-entity="subject"]')?->getAttribute('href'))->toBe(route('academic.subjects', ['q' => 'SCC-1013']))
            ->and($dom->querySelector('[data-testid="space-SCC-1013"] ~ [data-testid="space-unmarked"]')?->hasAttribute('data-missing'))->toBeTrue()
            ->and(app(EntityLinkUrls::class)->unprimed())->toBe(0);
    });

    it('LV-02: el salón que está en el mapa enlaza a Inicio con el salón abierto', function () {
        $this->room->building->update(['map_key' => 'edificio-7']);
        $this->room->update(['map_key' => 'aula-703']);

        $room = domOf(currentLoadPage($this->jefe))->querySelector('[data-group="'.$this->d->id.'"] a[data-entity="room"]');

        expect($room->getAttribute('href'))->toBe(route('home', ['lugar' => 's:aula-703']))
            ->and(textOf($room))->toBe('703');
    });

    it('LV-02, alcance: el jefe ve como texto al docente de otro departamento (no puede abrir su ficha); el de otro departamento no ve la carga', function () {
        $outsider = Teacher::factory()->adscribedTo(Department::factory()->create(['code' => 'CB2']))->create(['name' => 'Luis Paz']);
        $this->d->update(['teacher_id' => $outsider->id]);

        $dom = domOf(currentLoadPage($this->jefe));
        $chip = $dom->querySelector('[data-group="'.$this->d->id.'"] [data-entity="teacher"]');

        expect($chip->tagName)->toBe('SPAN')
            ->and(textOf($chip))->toBe('Luis Paz')
            ->and($dom->querySelector('[data-group="'.$this->d->id.'"] a[data-entity="teacher"]'))->toBeNull();

        $jefeOtro = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => Department::factory()->create(['code' => 'OT'])->id])->create();
        currentLoadPage($jefeOtro, ['depto' => 'SC'])->assertForbidden();
    });
});

describe('créditos y vista «Por profesor»', function () {
    beforeEach(function () {
        $this->poo->update(['credits' => 5, 'theory_hours' => 3, 'practice_hours' => 2]);
        $this->redes->update(['credits' => 1, 'theory_hours' => 1, 'practice_hours' => 0]);
        $this->bea = $this->world->teacher('Beatriz Ávila');
        $this->h->update(['teacher_id' => $this->bea->id]);
    });

    it('muestra los créditos junto a la clave de la materia', function () {
        currentLoadPage($this->jefe)
            ->assertSeeInOrder(['SCC-1013', '5 créditos', 'SCD-1021', '1 crédito'])
            ->assertDontSeeText('1 créditos');
    });

    it('abre «Por materia» por omisión y cambia a «Por profesor» con ?vista=profesor', function () {
        currentLoadPage($this->jefe)
            ->assertDontSeeHtml('data-teacher-section')
            ->assertSeeHtml('data-testid="view-subject"');

        $page = currentLoadPage($this->jefe, ['vista' => 'profesor'])
            ->assertSeeHtml('data-teacher-section')
            ->assertSeeText('2 docentes con carga')
            ->assertSeeText('1 grupo sin docente')
            ->assertSeeInOrder(['Ana Ruiz', 'Beatriz Ávila', 'Sin docente'])
            ->assertSeeText(['1 grupo', '5 créditos', '5 horas a la semana', '1 crédito', '1 hora a la semana']);

        $dom = domOf($page);

        expect($dom->querySelectorAll('[data-teacher-section]'))->toHaveCount(3)
            ->and($dom->querySelector('[data-testid="view-teacher"]')->getAttribute('aria-pressed'))->toBe('true')
            ->and($dom->querySelector('[data-testid="view-subject"]')->getAttribute('aria-pressed'))->toBe('false');
    });

    it('una vista desconocida cae en «Por materia»', function () {
        $dom = domOf(currentLoadPage($this->jefe, ['vista' => 'otra']));

        expect($dom->querySelectorAll('[data-teacher-section]'))->toHaveCount(0)
            ->and($dom->querySelector('[data-testid="view-subject"]')->getAttribute('aria-pressed'))->toBe('true');
    });

    it('cambiar de vista conserva el filtro rápido y la búsqueda, y un valor desconocido cae en «Por materia»', function () {
        $page = currentLoadPage($this->jefe)
            ->set('state', 'sin_docente')->set('search', 'programacion')
            ->set('view', 'profesor')
            ->assertSet('view', 'profesor')->assertSet('state', 'sin_docente')->assertSet('search', 'programacion')
            ->assertSeeHtml('data-teacher-section');

        $page->set('view', 'otra')->assertSet('view', 'materia')->assertSet('state', 'sin_docente')->assertDontSeeHtml('data-teacher-section');
    });

    it('«Por profesor» respeta los filtros y la búsqueda, y las cuentas de los filtros no cambian', function () {
        $chips = fn (Testable $page) => textOf(domOf($page)->querySelector('[data-testid="current-load-chips"]'));
        $bySubject = currentLoadPage($this->jefe, ['estado' => 'sin_docente', 'q' => 'programacion']);
        $page = currentLoadPage($this->jefe, ['vista' => 'profesor', 'estado' => 'sin_docente', 'q' => 'programacion']);

        $page->assertSeeHtml('data-group="'.$this->d->id.'"')
            ->assertDontSeeHtml('data-group="'.$this->g->id.'"')
            ->assertDontSeeHtml('data-group="'.$this->h->id.'"')
            ->assertSeeText('0 docentes con carga')
            ->assertSeeText('1 grupo sin docente');

        expect($chips($page))->toBe($chips($bySubject));
    });

    it('en «Por profesor» «Editar grupo» abre el mismo cajón y el cupo es solo texto', function () {
        $page = currentLoadPage($this->jefe, ['vista' => 'profesor'])
            ->assertSeeHtml('data-testid="open-group"')
            ->assertSeeHtml("open-load-group', { id: '{$this->g->id}' }")
            ->assertSeeText('Cupo 30')
            ->assertDontSeeHtml('data-testid="capacity-G"')
            ->assertDontSeeHtml('type="number"');

        expect(domOf($page)->querySelectorAll('[data-teacher-section] input'))->toHaveCount(0);
    });

    it('LV-01: en «Por profesor» el grupo con docente va en la superficie «asignado» y el que no, no', function () {
        $dom = domOf(currentLoadPage($this->jefe, ['vista' => 'profesor']));

        expect($dom->querySelector('[data-group="'.$this->g->id.'"]')->hasAttribute('data-assigned'))->toBeTrue()
            ->and($dom->querySelector('[data-group="'.$this->d->id.'"]')->hasAttribute('data-assigned'))->toBeFalse()
            ->and($dom->querySelector('[data-teacher-section="sin-docente"] [data-missing]')->textContent)->toContain('Sin docente');
    });

    it('«Por profesor» no agrega consultas a la página', function () {
        $count = function (array $query) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            currentLoadPage($this->jefe, $query);

            return count(DB::getQueryLog());
        };

        $count(['vista' => 'profesor']); // calienta lo que se guarda entre cargas

        foreach (range(1, 40) as $n) {
            $subject = $this->world->subject("VOL-{$n}", "Materia {$n}");
            $teacher = $this->world->teacher("Docente {$n}");
            $this->world->group($subject, $this->isc, 'A', 3, [[1, '07:00', '08:00']], ['teacher_id' => $teacher->id]);
        }

        // Cada docente aporta lo suyo al resolver sus enlaces, igual que en la lista por materia: la cota es la de esa vista.
        expect($count(['vista' => 'profesor']))->toBe($count([]));
    });

    it('«Por profesor»: el jefe de otro departamento, el coordinador y el docente no la abren; Subdirección la ve sin controles que escriban', function () {
        $cb = Department::factory()->create(['code' => 'CB', 'name' => 'Ciencias Básicas']);
        $jefeCb = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $cb->id])->create();
        $coordinador = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->world->campus->id, 'career_id' => $this->isc->id])->create();
        $docente = User::factory()->withRole(Role::Docente)->create();

        currentLoadPage($jefeCb, ['vista' => 'profesor', 'depto' => 'SC'])->assertForbidden();
        currentLoadPage($jefeCb, ['vista' => 'profesor'])->assertDontSeeHtml('data-group="'.$this->d->id.'"');
        currentLoadPage($coordinador, ['vista' => 'profesor'])->assertForbidden();
        currentLoadPage($docente, ['vista' => 'profesor'])->assertForbidden();

        $page = currentLoadPage(User::factory()->withRole(Role::Subdireccion)->create(), ['vista' => 'profesor', 'depto' => 'SC'])
            ->assertOk()->assertSeeHtml('data-teacher-section');

        expect(domOf($page)->querySelectorAll('[data-teacher-section] input, [data-teacher-section] [wire\\:click^="setSpace"], [data-teacher-section] [wire\\:change]'))->toHaveCount(0);
    });
});
