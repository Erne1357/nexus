<?php

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Links\EntityLinkUrls;
use App\Modules\Core\Links\EntityType;
use App\Modules\Scheduling\Actions\MoveGroupToCampus;
use App\Modules\Scheduling\Actions\Sessions\ReplaceGroupSchedule;
use App\Modules\Scheduling\Livewire\Concerns\EditsGroupSchedule;
use App\Modules\Scheduling\Queries\RoomSuggestionQuery;
use App\Modules\Scheduling\Queries\ScheduleEditorQuery;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * El cajón de un grupo del editor de horarios (D4, «Cajón del grupo», variante A: maqueta
 * `.impeccable/mocks/decision/horarios-tanda1-2026-12/a-cajon.html`; DESIGN.md, "Editor de horarios"): arriba su
 * horario completo, editable de una vez; luego docente de solo lectura, quién imparte, capacidad, campus y «Cupos por
 * carrera» (`scheduling::components.group-quotas`, que avisa con `quotas-saved` y este cajón se vuelve a pintar).
 * Abrirlo (`open-group`, con `day` desde un bloque de la semana) no vuelve a pintar la semana. Pide ver el grupo
 * (ScheduleEditorQuery::sees).
 *
 * «Horario» (`rows`, de ScheduleEditorQuery::scheduleRows al abrir): un renglón por horario con sus días (toggleDay),
 * inicio, fin (al mover el inicio, el fin conserva la duración) y tipo; «Otro horario» (addRow) agrega uno y se quitan
 * con removeRow. «Salón para todas las sesiones» (`roomId`): las sugerencias de RoomSuggestionQuery::forSlots() con los
 * horarios sin guardar, libres en todos sus días; si el grupo ya tiene un solo salón, ese es el elegido; si no, «Cada
 * horario con su salón» ('') deja el que trae cada renglón. Un solo «Guardar» (save) escribe todo con
 * ReplaceGroupSchedule y avisa a la página con `schedule-changed`; dice «Guardar y pedir préstamo» y la nota «el dueño
 * decide día por día» si el salón es de otro departamento (HC-10). «Descartar» regresa a lo guardado. Los errores del
 * validador (HC-01, HC-02, que nombran el día) quedan arriba del pie y nada se guarda.
 *
 * «Cambiar un día» (`focusDay`, el día del bloque que lo abrió): las sesiones de ese día y «Cambiar solo el <día>», que
 * pasa al cajón de esa sesión (`scheduling::components.session-drawer`) para la excepción de un día.
 *
 * Acomoda quien puede GroupPolicy::editSessions con la carga editable; pone el salón quien además puede assignRoom (el
 * jefe o el jefe de proyecto docente). Si no, lo mismo de solo lectura con su motivo (ScheduleEditorQuery::groupEditing).
 * save() vuelve a autorizar: cambiar el salón pide assignRoom, y un renglón solo puede traer un salón que el grupo ya
 * tenía.
 *
 * «Campus» (M8, MS9; mínimo, la pantalla final es de U2): quien gestiona el grupo aquí y en otro campus que ofrece su
 * carrera (GroupPolicy::moveToCampus) lo cambia de campus con confirmación (MoveGroupToCampus). El grupo deja el campus
 * de la página: el cajón se cierra y la semana se vuelve a pintar (`schedule-changed`). Si de antemano se sabe que no se
 * puede (un acuerdo de grupo compartido vivo, MS25), el botón va deshabilitado con el motivo escrito al lado; un campus que
 * no ofrece la carrera de un cupo del grupo (M15) va deshabilitado en la lista con su motivo, y si son todos, también el
 * botón.
 */
new class extends Component
{
    use EditsGroupSchedule;
    use Toast;

    #[Locked]
    public string $termId = '';

    #[Locked]
    public string $campusId = '';

    public bool $show = false;

    #[Locked]
    public ?string $groupId = null;

    /** La clave del campus al que se cambia el grupo. */
    public string $targetCampus = '';

    public function mount(string $termId, string $campusId): void
    {
        $this->termId = $termId;
        $this->campusId = $campusId;
    }

    #[On('open-group')]
    public function open(string $id, ScheduleEditorQuery $editor, Actor $context, ?int $day = null): void
    {
        $term = $editor->term($this->termId);
        $campus = $editor->campus($this->campusId);
        $group = $editor->groupOrFail($term, $campus, $id);
        abort_unless($editor->sees($context, $term, $campus, $group), 403);

        $this->groupId = $group->id;
        $this->targetCampus = '';
        $this->focusDay = $day;
        $this->loadSchedule($group);
        $this->show = true;
    }

    /**
     * El «Guardar» del horario (D4): todo el horario y el salón de una vez; avisa a la página con `schedule-changed`.
     */
    public function save(ReplaceGroupSchedule $replace, ScheduleEditorQuery $editor, Actor $context): void
    {
        abort_if($this->groupId === null, 404);

        $group = $editor->groupOrFail($editor->term($this->termId), $editor->campus($this->campusId), $this->groupId);
        $result = $this->saveSchedule($group, $replace, $context);

        if ($result === null || ! $result->changed) {
            return;
        }

        $this->dispatch('schedule-changed');
        $label = $editor->groupPanel($group)['code'];

        if ($result->loanBlocked) {
            $this->warning('Horario guardado', e("{$label}. Un día no pidió préstamo: otro grupo ya tiene el salón a esa hora."));
        } elseif ($result->loanRequested) {
            $this->success('Horario guardado', e("{$label}. Préstamo pedido a {$this->loanOwner}; el dueño decide día por día."));
        } else {
            $this->success('Horario guardado', e($label));
        }
    }

    /**
     * Cambia el grupo al campus elegido (M8): pide gestionarlo aquí y allá; la Action exige la carga abierta, sin
     * salones en sus sesiones y que el campus ofrezca su carrera (MS9).
     */
    public function moveToCampus(MoveGroupToCampus $move, ScheduleEditorQuery $editor, Actor $context): void
    {
        abort_if($this->groupId === null, 404);

        $term = $editor->term($this->termId);
        $campus = $editor->campus($this->campusId);
        $group = $editor->groupOrFail($term, $campus, $this->groupId);
        $target = $editor->campusOptions($context, $group)->firstWhere('code', $this->targetCampus);
        $this->authorize('moveToCampus', [$group, $target ?? abort(403)]);

        try {
            $move->handle($group, $target);
        } catch (ValidationException $exception) {
            $this->addError('campus', (string) collect($exception->errors())->flatten()->first());

            return;
        }

        $editor->forget();
        $this->show = false;
        $this->groupId = null;
        $this->dispatch('schedule-changed');
        $this->success('Grupo cambiado de campus', e("Ahora es de {$target->name}."));
    }

    /**
     * Los cupos cambiaron: el cajón se vuelve a pintar.
     */
    #[On('quotas-saved')]
    public function quotasSaved(): void {}

    /**
     * @return array<string, mixed>
     */
    public function with(ScheduleEditorQuery $editor, EntityLinkUrls $links, Actor $context): array
    {
        if (! $this->show || $this->groupId === null) {
            return ['panel' => null];
        }

        $campus = $editor->campus($this->campusId);
        $group = $editor->groupOrFail($editor->term($this->termId), $campus, $this->groupId);
        $campuses = $editor->campusOptions(app(Actor::class), $group);
        $shared = $campuses->isEmpty() ? null : $editor->campusMoveBlockedReason($group);
        $blocks = $campuses->isEmpty() || $shared !== null ? [] : $editor->campusMoveBlocks($group, $campuses);
        $panel = $editor->groupPanel($group);
        // LV-02: el docente y la materia enlazan si quien mira puede abrirlos (las sesiones del cajón son botones: su salón va como texto).
        $links->prime(EntityType::Subject, [$panel['subjectId']]);
        $links->prime(EntityType::Teacher, [$panel['teacherId']]);

        return [
            'panel' => $panel,
            'schedule' => $this->scheduleView($group, $panel, $context),
            'campusOptions' => $campuses->map(fn ($option): array => ['id' => $option->code, 'name' => $option->name, 'disabled' => isset($blocks[$option->id])])->values()->all(),
            'currentCampus' => $campus,
            'moveReasons' => $shared !== null ? [$shared] : array_values($blocks),
            'moveBlocked' => $shared !== null || ($blocks !== [] && count($blocks) === $campuses->count()),
        ];
    }
};
