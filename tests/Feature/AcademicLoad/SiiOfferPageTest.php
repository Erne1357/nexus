<?php

use App\Modules\AcademicLoad\Enums\OfferUploadStatus;
use App\Modules\AcademicLoad\Models\OfferUpload;
use App\Modules\AcademicLoad\Queries\OfferSchedule;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use Illuminate\Http\UploadedFile;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Livewire;

/*
| «Oferta del SII» (tarea 1.231): el administrador sube grupos y horarios, revisa qué cambia y aplica o descarta. Los
| procedimientos de mentira, los archivos y sus nombres están en tests/Feature/AcademicLoad/OfferTestHelpers.php.
*/

require_once __DIR__.'/OfferTestHelpers.php';

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->term = Term::factory()->create(['code' => '20271', 'name' => 'Ene-Jun 2027']);
});

/** Una subida ya revisada, con el resumen que se quiera sobre el de una sin novedades. */
function reviewedOffer(array $summary = [], array $attributes = []): OfferUpload
{
    return OfferUpload::query()->create([
        'term_id' => test()->term->id,
        'user_id' => test()->admin->id,
        'groups_file' => 'grupos.csv',
        'groups_sha256' => str_repeat('a', 64),
        'sessions_file' => 'horarios.csv',
        'sessions_sha256' => str_repeat('b', 64),
        'status' => OfferUploadStatus::Reviewed,
        'summary' => array_replace_recursive([
            'counts' => ['groups' => 900, 'current_groups' => 1827],
            'changes' => ['added' => 0, 'removed' => 0, 'schedule' => 0, 'teacher' => 0, 'rows' => []],
            'errors' => [],
            'warnings' => [],
            'needs_confirmation' => false,
        ], $summary),
        ...$attributes,
    ]);
}

it('solo entra el administrador', function (Role $role) {
    $this->actingAs(User::factory()->withRole($role)->create())->get(route('academic-load.sii-offer'))->assertForbidden();
})->with([Role::Subdireccion, Role::Directivo, Role::Docente]);

it('el administrador sube los dos archivos, ve la revisión y la aplica', function () {
    offerProcedures();
    $page = Livewire::actingAs($this->admin)->test('academic-load::pages.sii-offer')
        ->assertSet('term', '20271')
        ->assertSee('Todavía no se ha subido la oferta de este periodo.')
        ->call('openUpload')
        ->set('groups', UploadedFile::fake()->createWithContent('grupos.csv', offerGroupsCsv()))
        ->set('sessions', UploadedFile::fake()->createWithContent('horarios.csv', offerSessionsCsv()))
        ->call('review')
        ->assertHasNoErrors()
        ->assertSee('Aplicar a la oferta')
        ->assertSee('Física de Prueba')
        ->assertSee('Lun a mié 14:00–15:00, salón 303');

    expect(OfferUpload::query()->sole()->status)->toBe(OfferUploadStatus::Reviewed);
    $page->call('apply')->assertHasNoErrors()->assertSet('showPanel', false)->assertSee('Aplicada');
    expect(OfferUpload::query()->sole()->status)->toBe(OfferUploadStatus::Applied);
});

it('pide los dos archivos y dice en su campo cuál no es', function () {
    offerProcedures();
    Livewire::actingAs($this->admin)->test('academic-load::pages.sii-offer')
        ->call('openUpload')
        ->set('groups', UploadedFile::fake()->createWithContent('grupos.csv', offerSessionsCsv()))
        ->call('review')
        ->assertHasErrors(['sessions' => 'required'])
        ->set('sessions', UploadedFile::fake()->createWithContent('horarios.csv', offerSessionsCsv()))
        ->call('review')
        ->assertSee('No es el archivo grupos del SII')
        ->assertSet('groups', null)
        ->assertSet('sessions', null);

    expect(OfferUpload::query()->count())->toBe(0)
        ->and(array_filter(FileUploadConfiguration::storage()->allFiles(FileUploadConfiguration::path()), fn (string $file): bool => str_ends_with($file, '.csv')))->toBe([]);
});

it('con errores no ofrece aplicar y los explica', function () {
    $upload = reviewedOffer(['errors' => [['code' => 'duplicate_group', 'count' => 1, 'sample' => ['1AA A']]]]);

    Livewire::actingAs($this->admin)->test('academic-load::pages.sii-offer')
        ->assertSee('Con errores')
        ->call('open', $upload->id)
        ->assertSee('Esta subida no se puede aplicar. La oferta no cambió.')
        ->assertSee('Grupos repetidos en el archivo')
        ->assertDontSee('Aplicar a la oferta');
});

it('si quita muchos grupos, abre en los quitados y pide confirmarlo', function () {
    $upload = reviewedOffer(['needs_confirmation' => true, 'changes' => ['added' => 1, 'removed' => 927]]);

    Livewire::actingAs($this->admin)->test('academic-load::pages.sii-offer')
        ->call('open', $upload->id)
        ->assertSet('change', 'removed')
        ->assertSee('Esta subida quita 927 de 1,827 grupos.')
        ->assertSeeHtmlInOrder(['data-testid="many-removals"', 'data-testid="confirm-removals"']);
});

it('el motivo con que el procedimiento se niega sale en el panel', function () {
    offerProcedures(reject: 'Se aplicó otra subida después de revisar esta. Suba los archivos otra vez.');
    $upload = reviewedOffer();

    Livewire::actingAs($this->admin)->test('academic-load::pages.sii-offer')
        ->call('open', $upload->id)
        ->call('apply')
        ->assertSet('showPanel', true)
        ->assertSee('Se aplicó otra subida después de revisar esta.');
});

it('descarta la subida y no abre la de otro periodo', function () {
    $upload = reviewedOffer();
    $other = reviewedOffer(attributes: ['term_id' => Term::factory()->create(['code' => '20263'])->id]);
    $page = Livewire::actingAs($this->admin)->withQueryParams(['periodo' => '20271'])->test('academic-load::pages.sii-offer');

    $page->call('open', $upload->id)->call('discard')->assertSee('Descartada');
    expect($upload->fresh()->status)->toBe(OfferUploadStatus::Discarded);
    $page->call('open', $other->id)->assertNotFound();
});

it('escribe el horario en palabras', function (?string $schedule, string $text) {
    expect(OfferSchedule::describe($schedule))->toBe($text);
})->with([
    'días seguidos' => ['1/07:00:00/08:00:00/203,2/07:00:00/08:00:00/203,3/07:00:00/08:00:00/203', 'Lun a mié 7:00–8:00, salón 203'],
    'días salteados y otro bloque' => ['1/07:00:00/08:00:00/203,3/07:00:00/08:00:00/203,5/10:00:00/12:00:00/-', 'Lun y mié 7:00–8:00, salón 203; vie 10:00–12:00, sin salón'],
    'sin horario' => [null, 'Sin horario'],
]);
