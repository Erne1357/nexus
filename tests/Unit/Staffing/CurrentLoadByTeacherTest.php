<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\Subject;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\Term;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\Queries\CurrentLoad;
use App\Modules\Staffing\Queries\CurrentLoadGroup;
use App\Modules\Staffing\Queries\CurrentLoadSubject;

/*
| «Carga actual» agrupada por docente (propuesta del lienzo): el mismo conjunto visible de la vista por materia,
| reacomodado por docente; sin consultas, así que se prueba con modelos en memoria.
*/

function byTeacherTeacher(string $id, string $name): Teacher
{
    return (new Teacher)->forceFill(['id' => $id, 'name' => $name]);
}

function byTeacherSubjectModel(string $code, string $name, int $credits, int $theory = 3, int $practice = 2, bool $counts = true): Subject
{
    return (new Subject)->forceFill(['id' => "s-{$code}", 'code' => $code, 'name' => $name, 'credits' => $credits, 'theory_hours' => $theory, 'practice_hours' => $practice, 'counts_teacher_hours' => $counts]);
}

function byTeacherRow(Subject $subject, string $code, ?Teacher $teacher): CurrentLoadGroup
{
    $group = (new Group)->forceFill(['id' => "g-{$subject->code}-{$code}", 'code' => $code, 'teacher_id' => $teacher?->id]);
    $group->setRelation('subject', $subject)->setRelation('teacher', $teacher);

    return new CurrentLoadGroup($group, [], false, false, []);
}

/**
 * @param  list<CurrentLoadGroup>  $rows
 * @return list<CurrentLoadSubject>
 */
function byTeacherSubjects(array $rows): array
{
    $out = [];

    foreach ($rows as $row) {
        $subject = $row->group->subject;
        $out[$subject->id] = new CurrentLoadSubject($subject, [...($out[$subject->id]->groups ?? []), $row]);
    }

    return array_values($out);
}

it('agrupa los grupos visibles por docente, en orden alfabético sin acentos, con «Sin docente» al final', function () {
    $a = byTeacherSubjectModel('AAA-1', 'Álgebra', 5);
    $sections = CurrentLoad::byTeacher(byTeacherSubjects([
        byTeacherRow($a, 'A', null),
        byTeacherRow($a, 'B', byTeacherTeacher('t3', 'Zamora')),
        byTeacherRow($a, 'C', byTeacherTeacher('t2', 'Bernal')),
        byTeacherRow($a, 'D', byTeacherTeacher('t1', 'Álvarez')),
    ]));

    expect(array_map(fn ($s) => $s->teacher?->name, $sections))->toBe(['Álvarez', 'Bernal', 'Zamora', null]);
});

it('deja aparte a dos docentes con el mismo nombre', function () {
    $a = byTeacherSubjectModel('AAA-1', 'Álgebra', 5);
    $sections = CurrentLoad::byTeacher(byTeacherSubjects([
        byTeacherRow($a, 'A', byTeacherTeacher('t2', 'Ana Ruiz')),
        byTeacherRow($a, 'B', byTeacherTeacher('t1', 'Ana Ruiz')),
    ]));

    expect($sections)->toHaveCount(2)
        ->and(array_map(fn ($s) => $s->teacher->id, $sections))->toBe(['t1', 't2']);
});

it('ordena los grupos de un docente por materia y luego por clave de grupo', function () {
    $teacher = byTeacherTeacher('t1', 'Ana Ruiz');
    $redes = byTeacherSubjectModel('SCD-1', 'Redes', 5);
    $algebra = byTeacherSubjectModel('AAA-1', 'Álgebra', 5);
    $sections = CurrentLoad::byTeacher(byTeacherSubjects([
        byTeacherRow($redes, 'B', $teacher),
        byTeacherRow($redes, 'A', $teacher),
        byTeacherRow($algebra, 'C', $teacher),
    ]));

    expect(array_map(fn ($row) => "{$row->group->subject->code}-{$row->group->code}", $sections[0]->groups))->toBe(['AAA-1-C', 'SCD-1-A', 'SCD-1-B']);
});

it('suma los créditos y las horas frente a grupo de cada sección', function () {
    $teacher = byTeacherTeacher('t1', 'Ana Ruiz');
    $sections = CurrentLoad::byTeacher(byTeacherSubjects([
        byTeacherRow(byTeacherSubjectModel('AAA-1', 'Álgebra', 5, 3, 2), 'A', $teacher),
        byTeacherRow(byTeacherSubjectModel('BBB-1', 'Biología', 4, 2, 2), 'A', $teacher),
    ]));

    expect($sections[0]->credits)->toBe(9)->and($sections[0]->hours)->toBe(9);

    // PL-02: una materia que no cuenta horas de docente suma sus créditos y 0 horas.
    $sections = CurrentLoad::byTeacher(byTeacherSubjects([
        byTeacherRow(byTeacherSubjectModel('AAA-1', 'Álgebra', 5, 3, 2), 'A', $teacher),
        byTeacherRow(byTeacherSubjectModel('TUT-1', 'Tutoría', 1, 1, 0, false), 'A', $teacher),
    ]));

    expect($sections[0]->credits)->toBe(6)->and($sections[0]->hours)->toBe(5);
});

it('solo agrupa lo que el filtro deja a la vista', function () {
    $a = byTeacherSubjectModel('AAA-1', 'Álgebra', 5);
    $b = byTeacherSubjectModel('BBB-1', 'Biología', 4);
    $load = new CurrentLoad(new Term, new Modality, null, new Department, null, byTeacherSubjects([
        byTeacherRow($a, 'A', byTeacherTeacher('t1', 'Ana Ruiz')),
        byTeacherRow($b, 'A', byTeacherTeacher('t2', 'Luis Paz')),
    ]));

    $sections = CurrentLoad::byTeacher($load->filtered('todos', '', 'biologia'));

    expect($sections)->toHaveCount(1)
        ->and($sections[0]->teacher->name)->toBe('Luis Paz')
        ->and($sections[0]->groups)->toHaveCount(1);
});
