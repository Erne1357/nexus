<?php

use App\Modules\Academic\Rules\SubjectNameKey;

/*
| EXP-02: la llave del nombre normalizado con que casan las materias del mismo nombre en otras retículas. Mayúsculas,
| sin acentos ni puntuación, romanos sueltos I–X a dígitos, sin artículos ni preposiciones y sin la «s» final de las
| palabras de 4 letras o más. Y la semejanza por palabras de las sugerencias (Jaccard).
*/

it('EXP-02: quita acentos, mayúsculas, puntuación y espacios de más', function () {
    expect(SubjectNameKey::of('  Introducción   a la Programación. '))->toBe('INTRODUCCION PROGRAMACION')
        ->and(SubjectNameKey::of('INTRODUCCION A LA PROGRAMACION'))->toBe('INTRODUCCION PROGRAMACION')
        ->and(SubjectNameKey::of('Análisis y Gestión de Riesgos (Ciberseguridad)'))->toBe(SubjectNameKey::of('ANALISIS Y GESTION DE RIESGOS DE CIBERSEGURIDAD'));
});

it('EXP-02: el plural y el singular casan («Base de Datos» y «Bases de Datos»)', function () {
    expect(SubjectNameKey::of('Fundamentos de Base de Datos'))->toBe(SubjectNameKey::of('Fundamentos de Bases de Datos'));
});

it('EXP-02: los romanos sueltos pasan a dígitos y casan con el número', function () {
    expect(SubjectNameKey::of('Cálculo II'))->toBe('CALCULO 2')
        ->and(SubjectNameKey::of('Calculo 2'))->toBe('CALCULO 2')
        ->and(SubjectNameKey::of('Inglés IX'))->toBe('INGLE 9')
        ->and(SubjectNameKey::of('Taller X'))->toBe('TALLER 10');
});

it('EXP-02: «Sistemas Operativos» no casa con «Sistemas Operativos II» ni con «Taller de Sistemas Operativos»', function () {
    $base = SubjectNameKey::of('Sistemas Operativos');

    expect($base)->not->toBe(SubjectNameKey::of('Sistemas Operativos II'))
        ->and($base)->not->toBe(SubjectNameKey::of('Taller de Sistemas Operativos'))
        ->and(SubjectNameKey::of('Base de Datos'))->not->toBe(SubjectNameKey::of('Taller de Base de Datos'));
});

it('EXP-02: un nombre sin palabras da la llave vacía', function () {
    expect(SubjectNameKey::of(' - . '))->toBe('')
        ->and(SubjectNameKey::of('de la'))->toBe('');
});

it('EXP-03: la semejanza por palabras es la de Jaccard sobre las llaves', function () {
    expect(SubjectNameKey::similarity('Algoritmos y Lenguajes de Programación', 'Algoritmos y Programación'))->toBe(2 / 3)
        ->and(SubjectNameKey::similarity('Sistemas Operativos', 'Sistemas Operativos'))->toBe(1.0)
        ->and(SubjectNameKey::similarity('Química', 'Física'))->toBe(0.0)
        ->and(SubjectNameKey::similarity('', ''))->toBe(0.0);
});
