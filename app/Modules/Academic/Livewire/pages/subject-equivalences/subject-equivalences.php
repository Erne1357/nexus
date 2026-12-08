<?php

use App\Modules\Academic\Actions\DeclareSubjectEquivalence;
use App\Modules\Academic\Actions\RevokeSubjectEquivalence;
use App\Modules\Academic\Enums\SubjectEquivalenceKind;
use App\Modules\Academic\Models\SubjectEquivalence;
use App\Modules\Academic\Queries\SubjectEquivalencesQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Session;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Mary\Traits\Toast;

/**
 * «Equivalencias de materias» (tarea 1.118, EXP-02 a EXP-04): por ahora solo el admin (SubjectEquivalencePolicy). Tres
 * vistas: «Por nombre» (las familias que casan solas; su drawer veta un par), «Sugerencias» (pares parecidos por
 * palabras: «Aceptar» los declara equivalentes y «Descartar» los veta, para no sugerirlos otra vez) y «Declaradas»
 * (equivalencias y vetos vigentes, con «Quitar»). «Declarar equivalencia» abre el drawer con dos buscadores.
 *
 * Lee con SubjectEquivalencesQuery, autoriza en mount() y en cada acción, y escribe con DeclareSubjectEquivalence y
 * RevokeSubjectEquivalence.
 */
new #[Title('Equivalencias de materias')] class extends Component
{
    use Toast, WithPagination;

    public const array VIEWS = ['name', 'suggestions', 'declared'];

    #[Session]
    public string $view = 'name';

    #[Session]
    public string $search = '';

    public bool $showDrawer = false;

    /** 'family' o 'declare'. */
    #[Locked]
    public ?string $panel = null;

    #[Locked]
    public ?string $familyKey = null;

    public string $vetoA = '';

    public string $vetoB = '';

    public string $searchA = '';

    public string $searchB = '';

    #[Locked]
    public ?string $subjectA = null;

    #[Locked]
    public ?string $subjectB = null;

    public string $kind = 'equivalent';

    public string $notes = '';

    public function mount(): void
    {
        $this->authorize('viewAny', SubjectEquivalence::class);

        if (! in_array($this->view, self::VIEWS, true)) {
            $this->view = 'name';
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function with(SubjectEquivalencesQuery $equivalences): array
    {
        return [
            'rows' => match ($this->view) {
                'suggestions' => $equivalences->suggestions($this->search),
                'declared' => $equivalences->declared($this->search),
                default => $equivalences->families($this->search),
            },
            'family' => $this->panel === 'family' && $this->familyKey !== null ? $equivalences->family($this->familyKey) : null,
            'optionsA' => $this->panel === 'declare' && $this->subjectA === null ? $equivalences->searchSubjects($this->searchA) : [],
            'optionsB' => $this->panel === 'declare' && $this->subjectB === null ? $equivalences->searchSubjects($this->searchB) : [],
            'pickedA' => $this->picked($equivalences, $this->subjectA),
            'pickedB' => $this->picked($equivalences, $this->subjectB),
            'kinds' => array_map(fn (SubjectEquivalenceKind $kind): array => ['id' => $kind->value, 'name' => $kind->label()], SubjectEquivalenceKind::cases()),
        ];
    }

    public function updated(string $property): void
    {
        if ($property === 'search') {
            $this->resetPage();
        }
    }

    public function setView(string $view): void
    {
        $this->view = in_array($view, self::VIEWS, true) ? $view : 'name';
        $this->resetPage();
    }

    public function openFamily(string $key): void
    {
        $this->authorize('manage', SubjectEquivalence::class);

        $this->resetValidation();
        $this->reset('vetoA', 'vetoB');
        $this->panel = 'family';
        $this->familyKey = $key;
        $this->showDrawer = true;
    }

    public function openDeclare(): void
    {
        $this->authorize('manage', SubjectEquivalence::class);

        $this->resetValidation();
        $this->reset('searchA', 'searchB', 'subjectA', 'subjectB', 'kind', 'notes');
        $this->panel = 'declare';
        $this->showDrawer = true;
    }

    /** Elige la materia de un lado del drawer «Declarar» (`a` o `b`); null la quita. */
    public function pick(string $side, ?string $id, SubjectEquivalencesQuery $equivalences): void
    {
        $this->authorize('manage', SubjectEquivalence::class);

        $id = $id === null ? null : $equivalences->subjectOrFail($id)->id;

        if ($side === 'a') {
            $this->subjectA = $id;
        } else {
            $this->subjectB = $id;
        }
    }

    /** EXP-04: veta un par de la familia abierta. */
    public function veto(SubjectEquivalencesQuery $equivalences, DeclareSubjectEquivalence $declare): void
    {
        $this->authorize('manage', SubjectEquivalence::class);

        $ids = array_column($equivalences->family((string) $this->familyKey)['subjects'] ?? [], 'id');
        $this->validate([
            'vetoA' => ['required', Rule::in($ids)],
            'vetoB' => ['required', Rule::in($ids), 'different:vetoA'],
        ], [
            'vetoB.different' => 'Elige dos materias distintas.',
            'in' => 'Elige una materia de esta familia.',
        ]);

        $declare->handle($equivalences->familySubjectOrFail($this->vetoA), $equivalences->familySubjectOrFail($this->vetoB), SubjectEquivalenceKind::NotEquivalent, auth()->user());
        $this->reset('vetoA', 'vetoB');
        $this->success('Marcadas como no equivalentes');
    }

    /** EXP-03: acepta una sugerencia: declara equivalentes las materias de un lado con las del otro. */
    public function accept(string $left, string $right, SubjectEquivalencesQuery $equivalences, DeclareSubjectEquivalence $declare): void
    {
        $this->decide($left, $right, SubjectEquivalenceKind::Equivalent, 'Aceptada de las sugerencias por parecido', $equivalences, $declare);
        $this->success('Sugerencia aceptada', 'Las materias cuentan como equivalentes para la experiencia académica.');
    }

    /** EXP-03: descarta una sugerencia: la veta para que no se sugiera otra vez. */
    public function dismiss(string $left, string $right, SubjectEquivalencesQuery $equivalences, DeclareSubjectEquivalence $declare): void
    {
        $this->decide($left, $right, SubjectEquivalenceKind::NotEquivalent, 'Descartada de las sugerencias por parecido', $equivalences, $declare);
        $this->success('Sugerencia descartada');
    }

    public function declare(SubjectEquivalencesQuery $equivalences, DeclareSubjectEquivalence $declare): void
    {
        $this->authorize('manage', SubjectEquivalence::class);

        $this->validate([
            'subjectA' => ['required'],
            'subjectB' => ['required', 'different:subjectA'],
            'kind' => ['required', Rule::enum(SubjectEquivalenceKind::class)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'subjectA.required' => 'Elige la primera materia.',
            'subjectB.required' => 'Elige la segunda materia.',
            'subjectB.different' => 'Elige dos materias distintas.',
        ]);

        $declare->handle($equivalences->subjectOrFail((string) $this->subjectA), $equivalences->subjectOrFail((string) $this->subjectB), SubjectEquivalenceKind::from($this->kind), auth()->user(), $this->notes);
        $this->showDrawer = false;
        $this->success($this->kind === SubjectEquivalenceKind::Equivalent->value ? 'Equivalencia declarada' : 'Marcadas como no equivalentes');
    }

    public function revoke(string $id, SubjectEquivalencesQuery $equivalences, RevokeSubjectEquivalence $revoke): void
    {
        $this->authorize('manage', SubjectEquivalence::class);

        $equivalence = $revoke->handle($equivalences->findOrFail($id));
        $this->success($equivalence->kind === SubjectEquivalenceKind::Equivalent ? 'Equivalencia quitada' : 'Veto quitado');
    }

    private function decide(string $left, string $right, SubjectEquivalenceKind $kind, string $note, SubjectEquivalencesQuery $equivalences, DeclareSubjectEquivalence $declare): void
    {
        $this->authorize('manage', SubjectEquivalence::class);

        // Todo o nada: si falla un par, no queda la sugerencia aceptada o descartada a medias. Las transacciones de la
        // Action quedan como savepoints y SubjectEquivalenceChanged sale una vez, al confirmar esta.
        DB::transaction(function () use ($left, $right, $kind, $note, $equivalences, $declare): void {
            foreach ($equivalences->idsWithKey($left) as $a) {
                foreach ($equivalences->idsWithKey($right) as $b) {
                    if ($a !== $b) {
                        $declare->handle($equivalences->subjectOrFail($a), $equivalences->subjectOrFail($b), $kind, auth()->user(), $note);
                    }
                }
            }
        });
    }

    /**
     * @return ?array{id: string, code: string, name: string}
     */
    private function picked(SubjectEquivalencesQuery $equivalences, ?string $id): ?array
    {
        if ($id === null) {
            return null;
        }

        $subject = $equivalences->subjectOrFail($id);

        return ['id' => $subject->id, 'code' => $subject->code, 'name' => $subject->name];
    }
};
