<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\Subject;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Links\EntityLinks;
use App\Modules\Core\Links\EntityLinkUrls;
use App\Modules\Core\Links\EntityType;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\Room;
use App\Modules\Faculty\Models\Teacher;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
| Los enlaces de entidad (LV-02, tarea 1.121): el registro de Core donde cada módulo dice a dónde lleva un id y quién lo
| puede abrir, la memoria de la petición que resuelve cada (tipo, id, usuario) una sola vez, y las funciones de Faculty
| (la ficha del docente), Scheduling (el salón en el mapa) y Academic (la materia en el catálogo).
*/

/**
 * Un registro nuevo con una función de docentes que cuenta sus llamadas y enlaza los ids que empiezan con «ok».
 *
 * @return ArrayObject<int, list<string>> las llamadas, cada una con sus ids
 */
function countingEntityLinks(): ArrayObject
{
    $calls = new ArrayObject;
    $links = new EntityLinks;
    $links->register(EntityType::Teacher, function (array $ids) use ($calls): array {
        $calls[] = $ids;

        return array_combine($ids, array_map(fn (string $id): ?string => str_starts_with($id, 'ok') ? "/docentes/{$id}" : null, $ids));
    });
    app()->instance(EntityLinks::class, $links);
    app()->forgetScopedInstances();

    return $calls;
}

describe('registro', function () {
    it('LV-02: devuelve solo las URL de lo que se puede abrir; un tipo sin función no enlaza nada', function () {
        $links = new EntityLinks;
        $links->register(EntityType::Teacher, fn (array $ids): array => ['a' => '/a', 'b' => null, 'c' => '']);
        $user = User::factory()->make();

        expect($links->resolve(EntityType::Teacher, ['a', 'b', 'c'], $user))->toBe(['a' => '/a'])
            ->and($links->resolve(EntityType::Room, ['a'], $user))->toBe([])
            ->and($links->has(EntityType::Teacher))->toBeTrue()
            ->and($links->has(EntityType::Room))->toBeFalse();
    });

    it('no deja registrar dos veces el mismo tipo', function () {
        $links = new EntityLinks;
        $links->register(EntityType::Teacher, fn (array $ids): array => []);

        expect(fn () => $links->register(EntityType::Teacher, fn (array $ids): array => []))->toThrow(LogicException::class);
    });

    it('los módulos registran el docente, el salón y la materia al arrancar', function () {
        $links = app(EntityLinks::class);

        foreach (EntityType::cases() as $type) {
            expect($links->has($type))->toBeTrue("Falta la función de «{$type->value}».");
        }
    });

    it('la memoria es por petición (scoped) y el registro es uno por proceso', function () {
        expect(app(EntityLinkUrls::class))->toBe(app(EntityLinkUrls::class))
            ->and(app(EntityLinks::class))->toBe(app(EntityLinks::class));

        $before = app(EntityLinkUrls::class);
        app()->forgetScopedInstances();

        expect(app(EntityLinkUrls::class))->not->toBe($before);
    });
});

describe('memoria de la petición', function () {
    it('LV-02: resuelve cada id una sola vez: prime() junta los pendientes en una llamada y url() ya no pregunta', function () {
        $calls = countingEntityLinks();
        $this->actingAs(User::factory()->create());
        $urls = app(EntityLinkUrls::class);

        $urls->prime(EntityType::Teacher, ['ok-1', 'no-2', 'ok-1', null, '']);

        expect($urls->url(EntityType::Teacher, 'ok-1'))->toBe('/docentes/ok-1')
            ->and($urls->url(EntityType::Teacher, 'no-2'))->toBeNull()
            ->and($urls->url(EntityType::Teacher, 'ok-1'))->toBe('/docentes/ok-1')
            ->and($calls->getArrayCopy())->toBe([['ok-1', 'no-2']]);

        $urls->prime(EntityType::Teacher, ['ok-1', 'ok-3']);
        $urls->url(EntityType::Teacher, 'ok-4');

        expect($calls->getArrayCopy())->toBe([['ok-1', 'no-2'], ['ok-3'], ['ok-4']]);
    });

    it('LV-02: cuenta los ids que url() tuvo que resolver sin prime(), para que una lista sin preparar se note en sus pruebas', function () {
        countingEntityLinks();
        $this->actingAs(User::factory()->create());
        $urls = app(EntityLinkUrls::class);

        $urls->prime(EntityType::Teacher, ['ok-1']);
        $urls->url(EntityType::Teacher, 'ok-1');

        expect($urls->unprimed())->toBe(0);

        $urls->url(EntityType::Teacher, 'ok-2');
        $urls->url(EntityType::Teacher, 'ok-2');
        $urls->url(EntityType::Teacher, 'no-3');

        expect($urls->unprimed())->toBe(2);
    });

    it('LV-02: lo resuelto para un usuario no vale para otro, y sin sesión nada enlaza', function () {
        $calls = countingEntityLinks();
        $urls = app(EntityLinkUrls::class);

        expect($urls->url(EntityType::Teacher, 'ok-1'))->toBeNull()
            ->and($calls)->toHaveCount(0);

        $this->actingAs(User::factory()->create());
        $urls->url(EntityType::Teacher, 'ok-1');
        $this->actingAs(User::factory()->create());
        $urls->url(EntityType::Teacher, 'ok-1');

        expect($calls)->toHaveCount(2);
    });

    it('LV-02: una lista de componentes con el mismo docente pregunta una sola vez', function () {
        $calls = countingEntityLinks();
        $this->actingAs(User::factory()->create());

        $html = (string) $this->blade(str_repeat('<x-core::teacher-link id="ok-1" name="Ana Ruiz" />', 3).'<x-core::teacher-link id="no-2" name="Luis Paz" />');

        expect(substr_count($html, 'href="/docentes/ok-1"'))->toBe(3)
            ->and($calls->getArrayCopy())->toBe([['ok-1'], ['no-2']]);
    });
});

describe('docente (Faculty)', function () {
    beforeEach(function () {
        $this->sc = Department::factory()->create(['code' => 'SC']);
        $this->ii = Department::factory()->create(['code' => 'II']);
        $this->inSc = Teacher::factory()->adscribedTo($this->sc)->create();
        $this->onlyIi = Teacher::factory()->adscribedTo($this->ii)->create();
        $this->jefeSc = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sc->id])->create();
    });

    it('LV-02: enlaza a la ficha solo a los docentes que quien mira puede ver (TeacherPolicy view)', function () {
        $this->actingAs($this->jefeSc);
        $urls = app(EntityLinkUrls::class);

        expect($urls->url(EntityType::Teacher, $this->inSc->id))->toBe(route('faculty.teachers.show', $this->inSc->id))
            ->and($urls->url(EntityType::Teacher, $this->onlyIi->id))->toBeNull()
            ->and($urls->url(EntityType::Teacher, 'no-es-uuid'))->toBeNull();
    });

    it('LV-02: el docente no ve fichas de nadie: su nombre es texto, nunca un enlace que da 403', function () {
        $docente = User::factory()->withRole(Role::Docente)->create();
        $this->actingAs($docente);

        expect(app(EntityLinkUrls::class)->url(EntityType::Teacher, $this->inSc->id))->toBeNull();
        $this->get(route('faculty.teachers.show', $this->inSc->id))->assertForbidden();
    });

    it('LV-02: revisa muchos docentes con las mismas consultas que uno (sin una por renglón)', function () {
        $this->actingAs($this->jefeSc);
        $many = Teacher::factory()->count(6)->adscribedTo($this->sc)->create()->modelKeys();
        $count = function (array $ids): int {
            app()->forgetScopedInstances();
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(EntityLinkUrls::class)->prime(EntityType::Teacher, $ids);
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $count([$this->inSc->id]);

        expect($count($many))->toBe($count([$this->inSc->id]));
    });
});

describe('salón (Scheduling)', function () {
    it('LV-02: enlaza al mapa con el salón abierto solo si está en el mapa del campus (activo, como lo pinta el mapa)', function () {
        $c2 = Campus::factory()->create(['code' => 'C2']);
        $c1 = Campus::factory()->create(['code' => 'C1']);
        $building = Building::factory()->create(['campus_id' => $c2->id, 'map_key' => 'edificio-a']);
        $onMap = Room::factory()->for($building)->create(['campus_id' => $c2->id, 'code' => '703', 'map_key' => 'aula-703']);
        $offMap = Room::factory()->for($building)->create(['campus_id' => $c2->id, 'code' => '704', 'map_key' => null]);
        $inactive = Room::factory()->for($building)->create(['campus_id' => $c2->id, 'code' => '705', 'map_key' => 'aula-705', 'is_active' => false]);
        $otherCampus = Room::factory()->for(Building::factory()->create(['campus_id' => $c1->id]))->create(['campus_id' => $c1->id, 'code' => 'LC-1', 'map_key' => 'lc-1']);
        $this->actingAs(User::factory()->withRole(Role::Docente)->create());
        $urls = app(EntityLinkUrls::class);

        expect($urls->url(EntityType::Room, $onMap->id))->toBe(route('home', ['lugar' => 's:aula-703']))
            ->and($urls->url(EntityType::Room, $offMap->id))->toBeNull()
            ->and($urls->url(EntityType::Room, $inactive->id))->toBeNull()
            ->and($urls->url(EntityType::Room, $otherCampus->id))->toBeNull();
    });
});

describe('materia (Academic)', function () {
    beforeEach(function () {
        $this->sc = Department::factory()->create(['code' => 'SC']);
        $this->ii = Department::factory()->create(['code' => 'II']);
        $this->poo = Subject::factory()->create(['code' => 'SCC-1013', 'name' => 'Programación Orientada a Objetos', 'department_id' => $this->sc->id]);
        $this->calidad = Subject::factory()->create(['code' => 'INC-1009', 'name' => 'Control Estadístico de la Calidad', 'department_id' => $this->ii->id]);
    });

    it('LV-02: el catálogo completo enlaza toda materia al catálogo buscado por su clave', function () {
        $this->actingAs(User::factory()->admin()->create());
        $urls = app(EntityLinkUrls::class);

        expect($urls->url(EntityType::Subject, $this->poo->id))->toBe(route('academic.subjects', ['q' => 'SCC-1013']))
            ->and($urls->url(EntityType::Subject, $this->calidad->id))->toBe(route('academic.subjects', ['q' => 'INC-1009']));
    });

    it('LV-02: el jefe solo enlaza las materias de su departamento (las que ve en el catálogo); el docente, ninguna', function () {
        placeInActivePlan($this->poo);
        placeInActivePlan($this->calidad);
        $this->actingAs(User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sc->id])->create());
        $urls = app(EntityLinkUrls::class);

        expect($urls->url(EntityType::Subject, $this->poo->id))->toBe(route('academic.subjects', ['q' => 'SCC-1013']))
            ->and($urls->url(EntityType::Subject, $this->calidad->id))->toBeNull();

        $this->actingAs(User::factory()->withRole(Role::Docente)->create());

        expect(app(EntityLinkUrls::class)->url(EntityType::Subject, $this->poo->id))->toBeNull();
    });

    it('LV-02 y SEL-19: el jefe no enlaza una materia de su departamento que no está en una retícula activa (su catálogo no la lista)', function () {
        $fueraDePlan = Subject::factory()->create(['code' => 'SCD-1027', 'department_id' => $this->sc->id]);
        placeInActivePlan($this->poo);
        $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sc->id])->create();
        $this->actingAs($jefe);
        $urls = app(EntityLinkUrls::class);

        expect($urls->url(EntityType::Subject, $this->poo->id))->toBe(route('academic.subjects', ['q' => 'SCC-1013']))
            ->and($urls->url(EntityType::Subject, $fueraDePlan->id))->toBeNull();

        Livewire::withQueryParams(['q' => 'SCD-1027'])->actingAs($jefe)->test('academic::pages.subjects')->assertDontSee('SCD-1027');
    });

    it('LV-02: el enlace muestra la materia aunque el catálogo recuerde otros filtros (departamento, tipo, estado y espacio)', function () {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)->test('academic::pages.subjects')
            ->set('departmentFilter', $this->ii->id)
            ->set('kindFilter', 'none')
            ->set('status', 'inactive')
            ->set('spaceFilter', 'none');

        Livewire::withQueryParams(['q' => 'SCC-1013'])->actingAs($admin)->test('academic::pages.subjects')
            ->assertSet('departmentFilter', '')
            ->assertSet('kindFilter', '')
            ->assertSet('status', '')
            ->assertSet('spaceFilter', '')
            ->assertSee('Programación Orientada a Objetos');
    });

    it('LV-02: el catálogo de Materias abre con la búsqueda de la clave que trae el enlace, aunque recuerde otra', function () {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)->test('academic::pages.subjects')->set('search', 'otra cosa');

        Livewire::withQueryParams(['q' => 'SCC-1013'])->actingAs($admin)->test('academic::pages.subjects')
            ->assertSet('search', 'SCC-1013')
            ->assertSee('Programación Orientada a Objetos')
            ->assertDontSee('Control Estadístico de la Calidad');
    });
});
