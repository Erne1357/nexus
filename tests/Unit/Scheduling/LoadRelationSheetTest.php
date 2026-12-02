<?php

use App\Modules\Scheduling\Support\LoadRelationSheet;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/*
| LoadRelationSheet (1.40, R-PRY-1): lector del csv de la «Relación de materias». Fixtures sintéticos.
*/

function relationCsv(string $content): string
{
    $path = sys_get_temp_dir().'/'.uniqid('nexus-relation-', true).'.csv';
    register_shutdown_function(fn () => @unlink($path));
    file_put_contents($path, $content);

    return $path;
}

it('lee igual el csv en latin1 y en UTF-8 y reconoce que es una relación', function () {
    $latin = __DIR__.'/../../Fixtures/imports/relacion-materias-latin1.csv';
    $utf8 = __DIR__.'/../../Fixtures/imports/relacion-materias-utf8.csv';

    expect(LoadRelationSheet::isRelation($latin))->toBeTrue()
        ->and(LoadRelationSheet::isRelation($utf8))->toBeTrue()
        ->and(LoadRelationSheet::read($latin))->toEqual(LoadRelationSheet::read($utf8))
        ->and(LoadRelationSheet::read($utf8)[0]->subjectName)->toBe('FUNDAMENTOS DE PROGRAMACIÓN');
});

it('toma la clave del plan del inicio de CLAVE CARRERA y las columnas por nombre', function () {
    [$first] = LoadRelationSheet::read(__DIR__.'/../../Fixtures/imports/relacion-materias-utf8.csv');

    expect($first->line)->toBe(3)
        ->and($first->teacherName)->toBe('LUNA ANA')
        ->and($first->subjectKey)->toBe('AID-2501')
        ->and($first->letter)->toBe('C')
        ->and($first->hourRange)->toBe('9 - 10')
        ->and($first->semester)->toBe(1)
        ->and($first->planCode)->toBe('ISIC-2010-224')
        ->and($first->credits)->toBe(5)
        ->and($first->roomCode)->toBe('703')
        ->and($first->students)->toBe(30)
        ->and($first->space)->toBe('LABORATORIO')
        ->and($first->hasFixedSchedule())->toBeTrue();
});

it('marca GL y el rango #N/D como sin horario fijo, y deja nulos los vacíos', function () {
    $rows = LoadRelationSheet::read(__DIR__.'/../../Fixtures/imports/relacion-materias-utf8.csv');

    expect($rows)->toHaveCount(3)
        ->and($rows[1]->semester)->toBeNull()
        ->and($rows[1]->teacherName)->toBeNull()
        ->and($rows[1]->roomCode)->toBeNull()
        ->and($rows[1]->space)->toBe('SALON')
        ->and($rows[2]->letter)->toBe('GL')
        ->and($rows[2]->hourRange)->toBeNull()
        ->and($rows[2]->subjectName)->toBe('REDES')
        ->and($rows[2]->hasFixedSchedule())->toBeFalse();
});

it('entiende los tipos de espacio de la columna LABORATORIO / SALÓN y deja nulo lo desconocido', function () {
    $path = relationCsv("CLAVE DE MATERIA;HORA;;CLAVE CARRERA;ALUMNOS;LABORATORIO / SALÓN\nA-1;B;8 - 9;ISIC-2010-224. X;20;Sala de cómputo\nA-2;B;8 - 9;ISIC-2010-224. X;20;laboratorio  de redes\nA-3;B;8 - 9;ISIC-2010-224. X;20;Aula\nA-4;B;8 - 9;ISIC-2010-224. X;20;Salón\nA-5;B;8 - 9;ISIC-2010-224. X;20;Taller\n");

    expect(array_map(fn ($row) => $row->space, LoadRelationSheet::read($path)))
        ->toBe(['SALA DE COMPUTO', 'LABORATORIO DE REDES', 'AULA', 'SALON', null]);
});

it('ignora el título, los renglones vacíos y encuentra las columnas aunque cambie su orden', function () {
    $path = relationCsv("TITULO;;;\n;;;\nALUMNOS;CLAVE DE MATERIA;SALÓN;HORA;;CLAVE CARRERA\n20;AAA-1;A1;B;8 - 9;ISIC-2010-224. X\n;;;;;\n");
    $rows = LoadRelationSheet::read($path);

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->line)->toBe(4)
        ->and($rows[0]->students)->toBe(20)
        ->and($rows[0]->subjectKey)->toBe('AAA-1')
        ->and($rows[0]->roomCode)->toBe('A1')
        ->and($rows[0]->hourRange)->toBe('8 - 9')
        ->and($rows[0]->planCode)->toBe('ISIC-2010-224');
});

it('no reconoce como relación un csv sin el encabezado ni un xlsx', function () {
    expect(LoadRelationSheet::isRelation(relationCsv("A;B\n1;2\n")))->toBeFalse()
        ->and(LoadRelationSheet::isRelation('/no/existe.csv'))->toBeFalse();
});

it('1.91: lee el xlsx de la relación igual que el csv, con «CLAVE DE LA HORA» y el encabezado en el primer renglón', function () {
    $xlsx = __DIR__.'/../../Fixtures/imports/relacion-materias.xlsx';
    $csv = LoadRelationSheet::read(__DIR__.'/../../Fixtures/imports/relacion-materias-utf8.csv');
    $rows = LoadRelationSheet::read($xlsx);

    expect(LoadRelationSheet::isRelation($xlsx))->toBeTrue()
        ->and($rows)->toHaveCount(3)
        ->and($rows[0]->line)->toBe(2)
        ->and($rows[0]->teacherName)->toBe('LUNA ANA')
        ->and($rows[0]->subjectKey)->toBe('AID-2501')
        ->and($rows[0]->letter)->toBe('C')
        ->and($rows[0]->hourRange)->toBe('9 - 10')
        ->and($rows[0]->semester)->toBe(1)
        ->and($rows[0]->planCode)->toBe('ISIC-2010-224')
        ->and($rows[0]->credits)->toBe(5)
        ->and($rows[0]->roomCode)->toBe('703')
        ->and($rows[0]->students)->toBe(30)
        ->and($rows[0]->space)->toBe('LABORATORIO')
        ->and($rows[1]->semester)->toBeNull()
        ->and($rows[2]->letter)->toBe('GL')
        ->and($rows[2]->hourRange)->toBeNull()
        ->and($rows[2]->hasFixedSchedule())->toBeFalse();

    foreach ($rows as $index => $row) {
        expect([...(array) $row, 'line' => 0])->toEqual([...(array) $csv[$index], 'line' => 0]);
    }
});

it('1.91: «CLAVE DE LA HORA» es sinónimo de «HORA» también en el csv', function () {
    $path = relationCsv("CLAVE DE MATERIA;CLAVE DE LA HORA;;CLAVE CARRERA;ALUMNOS\nA-1;B;8 - 9;ISIC-2010-224. X;20\n");

    expect(LoadRelationSheet::isRelation($path))->toBeTrue()
        ->and(LoadRelationSheet::read($path)[0]->letter)->toBe('B')
        ->and(LoadRelationSheet::read($path)[0]->hourRange)->toBe('8 - 9');
});

it('1.91: la hoja «formato proyecto docente» y un xlsx cualquiera no son la relación', function () {
    $path = sys_get_temp_dir().'/'.uniqid('nexus-projection-', true).'.xlsx';
    register_shutdown_function(fn () => @unlink($path));
    $writer = new Writer;
    $writer->openToFile($path);
    $writer->addRow(Row::fromValues(['PLAN DE ESTUDIOS', 'SEMESTRE', 'MATERIA', 'CLAVE DE MATERIA', 'CREDITOS', 'CLAVE DEL GRUPO', 'CANTIDAD DE ALUMNOS', 'HORA']));
    $writer->close();

    expect(LoadRelationSheet::isRelation($path))->toBeFalse()
        ->and(fn () => LoadRelationSheet::read($path))->toThrow(RuntimeException::class);
});
