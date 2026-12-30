<?php

use App\Modules\AcademicLoad\Models\OfferUpload;
use App\Modules\AcademicLoad\Queries\OfferUploadsQuery;
use App\Modules\Scheduling\Enums\SiiDifference;
use App\Modules\Scheduling\Queries\SiiComparisonQuery;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * «Carga contra el SII» (tarea 1.233; variante A «Por tipo de diferencia», elegida por el usuario el 29 de diciembre de
 * 2026): en qué se distingue la carga de un departamento en Nexus de la oferta vigente del SII. Solo lee; lo que esté mal
 * se corrige en Nexus o en el SII.
 *
 * Entra quien ve «Oferta del SII» (OfferUploadPolicy): el administrador (supuesto por confirmar).
 */
new #[Title('Carga contra el SII')] class extends Component
{
    /** La clave del periodo. */
    #[Url(as: 'periodo', except: '')]
    public string $term = '';

    /** La clave del departamento. */
    #[Url(as: 'departamento', except: '')]
    public string $department = '';

    /** Un valor de SiiDifference; '' abre en el primero que trae algo. */
    #[Url(as: 'tipo', except: '')]
    public string $difference = '';

    public function mount(OfferUploadsQuery $offer): void
    {
        $this->authorize('viewAny', OfferUpload::class);

        $this->term = $offer->chosenTerm($offer->terms(), $this->term)->code ?? '';
    }

    public function updatedTerm(): void
    {
        $this->reset('department', 'difference');
    }

    public function updatedDepartment(): void
    {
        $this->reset('difference');
    }

    /**
     * @return array<string, mixed>
     */
    public function with(OfferUploadsQuery $offer, SiiComparisonQuery $query): array
    {
        $this->authorize('viewAny', OfferUpload::class);

        $terms = $offer->terms();
        $term = $terms->firstWhere('code', $this->term);
        $departments = $term === null ? collect() : $query->departments($term);
        $department = $departments->firstWhere('code', $this->department) ?? $departments->first();
        $last = $term === null ? null : $offer->current($term)['last'];
        $comparison = $department === null || $last === null ? null : $query->compare($term, $department);
        $chosen = SiiDifference::tryFrom($this->difference) ?? $comparison?->first();

        return [
            'terms' => $terms,
            'chosenTerm' => $term,
            'departments' => $departments,
            'chosenDepartment' => $department,
            'last' => $last,
            'comparison' => $comparison,
            'chosen' => $chosen,
            'rows' => $comparison === null ? [] : $comparison->rows[$chosen->value],
        ];
    }
};
