<?php

namespace App\Modules\Core\Authorization;

use App\Modules\Core\Enums\CorePermission;
use App\Modules\Core\Enums\NavigationArea;
use App\Modules\Core\Enums\OrgUnitKind;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Navigation\NavigationItem;
use App\Modules\Core\Settings\SettingDefinition;
use App\Modules\Core\Settings\SettingType;

/**
 * El enfoque del jefe de departamento (MN-08, tarea 1.97): con su perfil activo de jefe de departamento, el menú no le
 * muestra las áreas de Recursos humanos (Docentes) ni de Servicios escolares (Alumnos, Materias por colocar), aunque sean
 * las de su propio departamento (también el jefe de Servicios Escolares y el de Recursos Humanos). Sus otros perfiles y el
 * admin no cambian.
 *
 * Solo oculta: las entradas salen del menú, del buscador (Ctrl K), de la banda, de los atajos de Inicio y de las páginas
 * recientes, todos por NavigationItem::isVisibleTo. Las rutas no se bloquean: la validación de catálogos enlaza a la ficha
 * del docente, a su disponibilidad y a la lista, y abren con su permiso.
 *
 * El jefe enfocado (MN-09, tarea 1.98): con `core.department_heads_focused` encendido (por omisión), el jefe de departamentos académicos ve
 * en el menú solo Mi espacio y las entradas de FOCUS_ROUTES (Validar catálogos y la validación de la carga de su
 * departamento); con el parámetro apagado, ve todo lo de su puesto salvo las áreas de MN-08. Inicio no es una entrada del
 * menú y no se toca.
 *
 * `scoped` (Octane): lee el parámetro una vez por petición; ForgetDepartmentHeadFocus lo olvida si cambia en la misma
 * petición (SettingsUpdated) y al terminar cada una (RequestHandled), también sin Octane.
 */
final class DepartmentHeadFocus
{
    /**
     * Las áreas del menú que no ve el jefe de departamento (MN-08).
     *
     * @var list<NavigationArea>
     */
    public const array HIDDEN_AREAS = [NavigationArea::RecursosHumanos, NavigationArea::ServiciosEscolares];

    /**
     * El parámetro del enfoque (MN-09): sí o no, encendido por omisión.
     */
    public const string SETTING = 'core.department_heads_focused';

    public const bool DEFAULT_FOCUSED = true;

    /**
     * Las rutas fuera de Mi espacio que el jefe enfocado sigue viendo (MN-09, confirmado el 2 de diciembre de 2026): la
     * validación de catálogos y la validación de la carga de su departamento (se enlaza por nombre aunque la ruta llegue
     * en otra tarea).
     *
     * @var list<string>
     */
    public const array FOCUS_ROUTES = ['catalog-validation.review', 'staffing.validation.department'];

    private ?bool $focused = null;

    /**
     * Si las unidades de un jefe son todas departamentos académicos, por llave de unidades (una lectura por petición).
     *
     * @var array<string, bool>
     */
    private array $academicOnly = [];

    /**
     * Si el enfoque oculta la entrada al usuario del contexto: su perfil activo es jefe de departamento y, enfocado y jefe
     * solo de departamentos académicos, la entrada no es de Mi espacio ni de FOCUS_ROUTES (MN-09); si no, es de un área
     * oculta (MN-08).
     */
    public function hides(Actor $context, NavigationItem $item): bool
    {
        if (! $this->appliesTo($context)) {
            return false;
        }

        if ($this->isFocused() && $this->headsOnlyAcademicDepartments($context)) {
            return $item->area !== NavigationArea::MiEspacio && ! in_array($item->route, self::FOCUS_ROUTES, true);
        }

        return in_array($item->area, self::HIDDEN_AREAS, true);
    }

    /**
     * Si el admin lo dejó encendido: el valor guardado si es sí o no; si no hay o no es válido, el de omisión (encendido).
     */
    public function isFocused(): bool
    {
        if ($this->focused === null) {
            $value = Setting::query()
                ->where('scope', SettingScope::Global)->whereNull('scope_id')->where('key', self::SETTING)
                ->value('value');

            $this->focused = is_bool($value) ? $value : self::DEFAULT_FOCUSED;
        }

        return $this->focused;
    }

    /**
     * Olvida lo leído, para que la siguiente pregunta lo vuelva a leer.
     */
    public function forget(): void
    {
        $this->focused = null;
        $this->academicOnly = [];
    }

    /**
     * Si el jefe de departamento del contexto lo es solo de departamentos académicos (`org_units.kind` =
     * `departamento_academico`): el enfoque de MN-09 es para ellos, como lo pidió el usuario («los jefes de departamento
     * académico entren a validar»). El jefe de Servicios Escolares, de Comunicación y Difusión o de otro departamento que
     * no es académico conserva su menú, salvo las áreas de MN-08.
     */
    public function headsOnlyAcademicDepartments(Actor $context): bool
    {
        $units = $context->heldScopes(Role::JefeDepartamento)->pluck('org_unit_id')->filter()->unique()->sort()->values()->all();

        if ($units === []) {
            return false;
        }

        return $this->academicOnly[implode(',', $units)]
            ??= OrgUnit::query()->whereIn('id', $units)->where('kind', OrgUnitKind::DepartamentoAcademico)->count() === count($units);
    }

    /**
     * El parámetro para el catálogo de Core (CF-S7), junto a los de la carga y con su mismo candado.
     */
    public static function definition(): SettingDefinition
    {
        return new SettingDefinition(
            self::SETTING,
            'core',
            'Módulos',
            label: 'Jefes de departamento enfocados en validar',
            help: 'Con Sí, el jefe de un departamento académico ve en el menú solo Inicio, Mi espacio y lo que tiene que validar (Validar catálogos y la validación de la carga de su departamento). Con No, ve todo lo de su puesto salvo Recursos humanos y Servicios escolares (MN-08). Las pantallas siguen abriendo por enlace.',
            type: SettingType::Boolean,
            default: self::DEFAULT_FOCUSED,
            permission: CorePermission::AcademicLoadToggle,
            permissionOnly: true,
        );
    }

    /**
     * Si el enfoque aplica al contexto: su perfil activo es jefe de departamento.
     */
    public function appliesTo(Actor $context): bool
    {
        return $context->activeRole() === Role::JefeDepartamento;
    }
}
