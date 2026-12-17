<?php

use App\Modules\Core\Enums\NavigationArea;
use App\Modules\Core\Enums\NavigationGroup;
use App\Modules\Core\Enums\ScopeKind;
use App\Modules\Core\Enums\WorkSection;
use App\Modules\Core\Navigation\NavigationItem;

/*
| MN-10: cada entrada del menú pertenece a una sección de trabajo, derivada de su área y su grupo (supuesto por confirmar).
*/

it('MN-10: la sección sale del área y el grupo', function (NavigationArea $area, ?NavigationGroup $group, WorkSection $expected) {
    expect(WorkSection::forPlacement($area, $group))->toBe($expected);
})->with([
    'validación' => [NavigationArea::Academico, NavigationGroup::Validacion, WorkSection::Validacion],
    'experiencia' => [NavigationArea::Academico, NavigationGroup::Experiencia, WorkSection::Unidad],
    'horarios' => [NavigationArea::CargaAcademica, NavigationGroup::Horarios, WorkSection::CargaSemestre],
    'servicios escolares' => [NavigationArea::ServiciosEscolares, null, WorkSection::Unidad],
    'recursos humanos' => [NavigationArea::RecursosHumanos, null, WorkSection::Unidad],
    'comunicación' => [NavigationArea::Comunicacion, null, WorkSection::Comunicacion],
    'catálogos' => [NavigationArea::Administracion, NavigationGroup::Catalogos, WorkSection::Unidad],
    'configuración' => [NavigationArea::Administracion, NavigationGroup::Configuracion, WorkSection::Configuracion],
    'mi espacio' => [NavigationArea::MiEspacio, null, WorkSection::Personal],
]);

it('MN-10: la sección declarada gana a la derivada', function () {
    $item = new NavigationItem('Algo', 'home', 'o-home', NavigationArea::MiEspacio, section: WorkSection::Unidad);
    $derived = new NavigationItem('Otro', 'home', 'o-home', NavigationArea::MiEspacio);

    expect($item->section())->toBe(WorkSection::Unidad)->and($derived->section())->toBe(WorkSection::Personal);
});

it('MN-10: Unidad se nombra por el alcance y Personal va sin encabezado', function () {
    expect(WorkSection::Unidad->label(ScopeKind::Unit))->toBe('Mi departamento')
        ->and(WorkSection::Unidad->label(ScopeKind::Career))->toBe('Mi carrera')
        ->and(WorkSection::Unidad->label(ScopeKind::Institution))->toBe('Institución')
        ->and(WorkSection::Personal->label())->toBe('')
        ->and(WorkSection::CargaSemestre->label())->toBe('Carga del semestre');
});

it('parte en la franja las palabras largas con guion suave y nombra «Mi espacio» a la sección personal', function () {
    expect(WorkSection::Unidad->railLabel(ScopeKind::Unit))->toBe("Mi depar\u{00AD}tamento")
        ->and(WorkSection::Unidad->railLabel(ScopeKind::Institution))->toBe("Insti\u{00AD}tución")
        ->and(WorkSection::Validacion->railLabel())->toBe('Validación')
        ->and(WorkSection::Personal->railLabel())->toBe('Mi espacio');
});
