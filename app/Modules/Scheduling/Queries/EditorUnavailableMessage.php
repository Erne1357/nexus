<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\AcademicLoad\Enums\AcademicLoadPermission;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Queries\LoadStagesQuery;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\Stage;
use App\Modules\Core\Models\TermStage;
use Carbon\CarbonImmutable;

/**
 * La ayuda de la página de «no disponible» de Horarios (`scheduling.editor`, MN-06, tarea 1.204; textos de nexus-2 del 16 de
 * diciembre de 2026, supuesto por confirmar): por qué no hay nada que hacer ahí y adónde ir mientras. Solo lee: la modalidad
 * del puesto, los estados de las cargas que ve (LoadStagesQuery) y la ventana de la etapa en `term_stages`.
 */
final class EditorUnavailableMessage
{
    public function __construct(private readonly LoadStagesQuery $stages) {}

    public function __invoke(Actor $context): ?string
    {
        $modalities = $context->modalities();

        if ($modalities->count() === 1 && ! $modalities->first()->profile->usesTimeBlocks) {
            return 'En '.$modalities->first()->name.' la carga no lleva horario por bloques; no hay nada que acomodar aquí.';
        }

        $statuses = $this->stages->statuses($context);

        if ($statuses->isNotEmpty() && $statuses->every(fn (LoadStatus $status): bool => in_array($status, [LoadStatus::Closed, LoadStatus::Approved, LoadStatus::Published], true))) {
            $state = $statuses->contains(LoadStatus::Published) ? 'publicada' : 'cerrada';

            return "La carga de tu departamento ya está {$state}; los horarios se consultan en «Horarios publicados».";
        }

        $opensOn = $this->opensOn($context);

        if ($opensOn === null) {
            return null;
        }

        $own = $context->allowsAny(AcademicLoadPermission::LoadView) ? 'departamento' : 'carrera';

        return 'El editor de horarios abre en la etapa '.Stage::Scheduling->label().', el '.$opensOn->locale('es')->translatedFormat('j \d\e F \d\e Y')
            .". Mientras, revisa la carga de tu {$own} en «Validar la carga».";
    }

    /**
     * El inicio más próximo de la etapa de horarios, de las modalidades del puesto, en el periodo de carga; null si ya empezó o
     * el calendario no la tiene.
     */
    private function opensOn(Actor $context): ?CarbonImmutable
    {
        $term = $context->loadTerm();

        if ($term === null) {
            return null;
        }

        $modalityIds = $context->modalities()->modelKeys();

        $rows = TermStage::query()
            ->where('term_id', $term->getKey())
            ->where('stage', Stage::Scheduling->value)
            ->where(fn ($query) => $query->whereNull('modality_id')->orWhereIn('modality_id', $modalityIds))
            ->get();

        // La ventana propia de la modalidad reemplaza a la general (TermStage); las de otras modalidades no cuentan.
        $starts = collect($modalityIds === [] ? [null] : $modalityIds)
            ->flatMap(function (?string $modalityId) use ($rows) {
                $own = $rows->filter(fn (TermStage $row): bool => $modalityId !== null && $row->modality_id === $modalityId);

                return ($own->isNotEmpty() ? $own : $rows->filter(fn (TermStage $row): bool => $row->modality_id === null))->pluck('starts_on');
            })
            ->map(fn ($day): CarbonImmutable => CarbonImmutable::parse($day))
            ->sort()
            ->values();

        $today = CarbonImmutable::today(config('app.timezone'));

        return $starts->first(fn (CarbonImmutable $day): bool => $day->greaterThan($today));
    }
}
