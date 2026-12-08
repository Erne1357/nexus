<?php

use App\Modules\Academic\Actions\DeclareSubjectEquivalence;
use App\Modules\Academic\Actions\RevokeSubjectEquivalence;
use App\Modules\Academic\Actions\UpdateSubject;
use App\Modules\Academic\Enums\EquivalenceOrigin;
use App\Modules\Academic\Enums\SubjectEquivalenceKind;
use App\Modules\Academic\Events\SubjectEquivalenceChanged;
use App\Modules\Academic\Models\Subject;
use App\Modules\Academic\Models\SubjectEquivalence;
use App\Modules\Academic\Queries\EquivalentSubjectsQuery;
use App\Modules\Core\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
| Experiencia académica entre materias equivalentes (tarea 1.118, EXP-01 a EXP-04): la misma materia, las que se llaman
| igual (nombre normalizado, en `subjects.name_key`) y las que el admin declara; un veto gana sobre el nombre y nada es
| transitivo. Las escrituras pasan por DeclareSubjectEquivalence y RevokeSubjectEquivalence.
*/

beforeEach(function () {
    $this->old = Subject::factory()->create(['code' => 'AEF-1031', 'name' => 'Fundamentos de Bases de Datos']);
    $this->new = Subject::factory()->create(['code' => 'CBD-2416', 'name' => 'Fundamentos de Base de Datos']);
    $this->admin = User::factory()->create();
});

it('EXP-02: la materia guarda la llave de su nombre al darse de alta y al cambiar de nombre, sin registrarla aparte', function () {
    expect($this->old->fresh()->name_key)->toBe('FUNDAMENTO BASE DATO')
        ->and($this->new->fresh()->name_key)->toBe('FUNDAMENTO BASE DATO');

    app(UpdateSubject::class)->handle($this->new, ['name' => 'Taller de Base de Datos']);

    $entry = Activity::query()->where('subject_id', $this->new->id)->latest('id')->first();

    expect($this->new->fresh()->name_key)->toBe('TALLER BASE DATO')
        ->and($entry->attribute_changes['attributes'])->toBe(['name' => 'Taller de Base de Datos']);
});

it('EXP-01 y EXP-02: cada materia cuenta consigo misma y con las de su mismo nombre, aunque estén inactivas o borradas', function () {
    $inactive = Subject::factory()->inactive()->create(['code' => 'AEF-0001', 'name' => 'Fundamentos de bases de datos']);
    $deleted = Subject::factory()->create(['code' => 'AEF-0002', 'name' => 'FUNDAMENTOS DE BASE DE DATOS']);
    $deleted->delete();
    $other = Subject::factory()->create(['name' => 'Fundamentos de Base de Datos II']);

    $map = app(EquivalentSubjectsQuery::class)->for([$this->new->id]);

    expect($map)->toBe([$this->new->id => [
        $this->new->id => EquivalenceOrigin::Same,
        $inactive->id => EquivalenceOrigin::Name,
        $deleted->id => EquivalenceOrigin::Name,
        $this->old->id => EquivalenceOrigin::Name,
    ]])->and($map[$this->new->id])->not->toHaveKey($other->id);
});

it('EXP-02: la experiencia de una materia retirada sigue contando en la nueva de su mismo nombre', function () {
    $this->old->update(['is_active' => false]);

    expect(app(EquivalentSubjectsQuery::class)->for([$this->new->id])[$this->new->id])->toHaveKey($this->old->id)
        ->and(app(EquivalentSubjectsQuery::class)->for([$this->old->id])[$this->old->id])->toHaveKey($this->new->id);
});

it('EXP-04: un veto activo quita la equivalencia por nombre; revocado, vuelve', function () {
    $veto = SubjectEquivalence::factory()->between($this->old, $this->new)->veto()->create();

    expect(app(EquivalentSubjectsQuery::class)->for([$this->new->id])[$this->new->id])->toBe([$this->new->id => EquivalenceOrigin::Same]);

    $veto->update(['is_active' => false]);

    expect(app(EquivalentSubjectsQuery::class)->for([$this->new->id])[$this->new->id])->toHaveKey($this->old->id);
});

it('EXP-03: cuenta la equivalencia declarada en los dos sentidos y no es transitiva', function () {
    $algorithms = Subject::factory()->create(['code' => 'INC-1005', 'name' => 'Algoritmos y Lenguajes de Programación']);
    $programming = Subject::factory()->create(['code' => 'MEA-1001', 'name' => 'Algoritmos y Programación']);
    $third = Subject::factory()->create(['name' => 'Programación Básica']);
    SubjectEquivalence::factory()->between($algorithms, $programming)->create();
    SubjectEquivalence::factory()->between($programming, $third)->create();
    SubjectEquivalence::factory()->between($algorithms, Subject::factory()->create())->inactive()->create();

    $map = app(EquivalentSubjectsQuery::class)->for([$algorithms->id, $programming->id]);

    expect($map[$algorithms->id])->toBe([$algorithms->id => EquivalenceOrigin::Same, $programming->id => EquivalenceOrigin::Declared])
        ->and($map[$programming->id])->toEqualCanonicalizing([$programming->id => EquivalenceOrigin::Same, $algorithms->id => EquivalenceOrigin::Declared, $third->id => EquivalenceOrigin::Declared]);
});

it('EXP-02: sin llave de nombre no casa con nada y la consulta es de un número fijo de lecturas', function () {
    DB::table('subjects')->whereIn('id', [$this->old->id, $this->new->id])->update(['name_key' => null]);
    $many = Subject::factory()->count(5)->create()->pluck('id')->all();

    DB::enableQueryLog();
    $map = app(EquivalentSubjectsQuery::class)->for([$this->new->id, ...$many]);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($map[$this->new->id])->toBe([$this->new->id => EquivalenceOrigin::Same])
        ->and($queries)->toBeLessThanOrEqual(3)
        ->and(app(EquivalentSubjectsQuery::class)->for([]))->toBe([]);
});

it('EXP-03: declarar guarda el par en orden canónico, con quién, bitácora y aviso', function () {
    Event::fake([SubjectEquivalenceChanged::class]);
    [$first, $second] = strcmp($this->old->id, $this->new->id) < 0 ? [$this->old, $this->new] : [$this->new, $this->old];

    $equivalence = app(DeclareSubjectEquivalence::class)->handle($second, $first, SubjectEquivalenceKind::Equivalent, $this->admin, 'Mismo temario');

    expect($equivalence->fresh())
        ->subject_id->toBe($first->id)
        ->equivalent_subject_id->toBe($second->id)
        ->kind->toBe(SubjectEquivalenceKind::Equivalent)
        ->declared_by->toBe($this->admin->id)
        ->notes->toBe('Mismo temario')
        ->is_active->toBeTrue()
        ->and(Activity::query()->where('subject_type', $equivalence->getMorphClass())->where('subject_id', $equivalence->id)->sole()->description)
        ->toBe("Declaró equivalentes {$second->code} y {$first->code}");
    Event::assertDispatched(SubjectEquivalenceChanged::class, fn (SubjectEquivalenceChanged $event): bool => $event->subjectIds === [$first->id, $second->id]);
});

it('EXP-04: vetar un par ya declarado reusa su renglón; revocar lo desactiva con bitácora y aviso', function () {
    Event::fake([SubjectEquivalenceChanged::class]);
    $declare = app(DeclareSubjectEquivalence::class);

    $declared = $declare->handle($this->old, $this->new, SubjectEquivalenceKind::Equivalent, $this->admin);
    $vetoed = $declare->handle($this->new, $this->old, SubjectEquivalenceKind::NotEquivalent, $this->admin);

    expect($vetoed->id)->toBe($declared->id)
        ->and(SubjectEquivalence::query()->count())->toBe(1)
        ->and($vetoed->fresh()->kind)->toBe(SubjectEquivalenceKind::NotEquivalent);

    app(RevokeSubjectEquivalence::class)->handle($vetoed);

    expect($vetoed->fresh()->is_active)->toBeFalse()
        ->and(Activity::query()->where('subject_id', $vetoed->id)->latest('id')->first()->description)->toStartWith('Quitó el veto');
    Event::assertDispatchedTimes(SubjectEquivalenceChanged::class, 3);
});

it('EXP-03: una materia no se declara equivalente de sí misma ni la base guarda un par al revés', function () {
    expect(fn () => app(DeclareSubjectEquivalence::class)->handle($this->old, $this->old, SubjectEquivalenceKind::Equivalent, $this->admin))
        ->toThrow(ValidationException::class);

    [$first, $second] = strcmp($this->old->id, $this->new->id) < 0 ? [$this->old, $this->new] : [$this->new, $this->old];

    expect(fn () => DB::table('subject_equivalences')->insert(['subject_id' => $second->id, 'equivalent_subject_id' => $first->id, 'kind' => 'equivalent']))
        ->toThrow(QueryException::class);
});

it('EXP-02: academic:subject-name-keys llena las llaves que faltan; con --dry-run solo cuenta', function () {
    DB::table('subjects')->update(['name_key' => null]);
    $logged = Activity::query()->count();

    $this->artisan('academic:subject-name-keys', ['--dry-run' => true])
        ->expectsOutputToContain('2 materias')
        ->assertSuccessful();

    expect(DB::table('subjects')->whereNotNull('name_key')->count())->toBe(0);

    $this->artisan('academic:subject-name-keys')->assertSuccessful();

    expect($this->old->fresh()->name_key)->toBe('FUNDAMENTO BASE DATO')
        ->and(Activity::query()->count())->toBe($logged);
});
