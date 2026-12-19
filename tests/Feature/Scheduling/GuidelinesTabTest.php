<?php

use App\Modules\Core\Enums\CorePermission;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Guidelines\GuidelineCatalog;
use App\Modules\Core\Guidelines\GuidelineValidity;
use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Queries\GuidelinesTabQuery;
use Livewire\Livewire;

/*
| Tarea 9a (1.194): la pestaña «Lineamientos» de «Reglas de la carga» (scheduling::pages.rules?tab=lineamientos).
| L1 (copias no oficiales), L2 (solo con core.guideline.view), L5 (sustituidos). Usa el catálogo real en código.
*/

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

function guidelinesPage(User $user, array $query = [])
{
    return Livewire::withQueryParams(['tab' => 'lineamientos', ...$query])->actingAs($user)->test('scheduling::pages.rules');
}

it('L2: el admin ve la pestaña Lineamientos con los documentos agrupados por departamento', function () {
    guidelinesPage($this->admin)
        ->assertSee('Recursos Humanos')
        ->assertSee('Reglamento Interior de Trabajo del Personal Docente')
        ->assertSeeHtml('data-testid="guideline-row-reglamento-docente-tecnm"');
});

it('L2: sin core.guideline.view no ve la pestaña ni puede abrir documentos', function () {
    positionOnlyWith(Role::JefeDepartamento, [CorePermission::RuleView]);
    $user = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => departmentKey(10)])->create();

    guidelinesPage($user)->assertSet('tab', 'choques')->assertDontSeeHtml('data-testid="tab-lineamientos"')
        ->assertDontSee('Reglamento Interior de Trabajo del Personal Docente')
        ->call('pickDocument', 'reglamento-docente-tecnm')->assertForbidden();
    guidelinesPage($user)->call('toggleArticle', 'art-147')->assertForbidden();
    guidelinesPage($user)->call('showTab', 'lineamientos')->assertSet('tab', 'choques');

    $nobody = User::factory()->withRole(Role::Docente, [])->create();
    guidelinesPage($nobody)->assertForbidden();
});

it('L2: con solo core.guideline.view ve Lineamientos y no la pestaña Choques; pickRule responde 403', function () {
    positionOnlyWith(Role::JefeDepartamento, [CorePermission::GuidelineView]);
    $user = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => departmentKey(10)])->create();

    guidelinesPage($user)->assertSet('tab', 'lineamientos')->assertDontSeeHtml('data-testid="tab-choques"')
        ->call('showTab', 'choques')->assertSet('tab', 'lineamientos')
        ->call('pickRule', 'HC-08')->assertForbidden();
});

it('L1: una copia no oficial lleva «Copia no oficial · vigencia por confirmar»', function () {
    guidelinesPage($this->admin, ['doc' => 'acuerdo-279-sep-2000'])
        ->assertSee('Copia no oficial · vigencia por confirmar')
        ->assertSeeHtml('data-testid="unofficial-note"')->assertSee('Ojo con esta copia');
});

it('L5: filtra por vigencia: sustituidos solo muestra documentos sustituidos con «Sustituido por»', function () {
    guidelinesPage($this->admin)
        ->assertSee('Reglamento Interior de Trabajo del Personal Docente')
        ->set('validityFilter', 'superseded')
        ->assertDontSee('Reglamento Interior de Trabajo del Personal Docente')
        ->assertSee('Sustituido')
        ->call('pickDocument', 'lineamiento-convalidacion-estudios-2010')
        ->assertSee('Sustituido por')->assertSee('Documento sustituido: sus artículos ya no se aplican.')
        ->assertDontSeeHtml('data-testid="articles"');
});

it('R14: el filtro «Por confirmar» trae solo la vigencia dudosa y toda copia no oficial; la probable va en «Vigentes»', function () {
    guidelinesPage($this->admin)
        ->set('validityFilter', 'to_confirm')
        ->assertDontSeeHtml('data-testid="guideline-row-reglamento-docente-tecnm"')
        ->assertSeeHtml('data-testid="guideline-row-titulo-cedula-tecnm"')
        ->assertSee('Copia no oficial · vigencia por confirmar')
        ->set('validityFilter', 'current')
        ->assertSeeHtml('data-testid="guideline-row-reglamento-docente-tecnm"')
        ->assertSee('Vigencia probable')
        ->assertDontSeeHtml('data-testid="guideline-row-titulo-cedula-tecnm"')
        ->set('validityFilter', 'inexistente')->assertSet('validityFilter', '')->assertSee('Todos');
});

it('busca por artículo, tema o documento sin acentos', function () {
    guidelinesPage($this->admin)
        ->set('guidelineSearch', 'HONORARIOS')
        ->assertSeeHtml('data-testid="guideline-row-reglamento-docente-tecnm"')
        ->set('guidelineSearch', 'zzzz sin coincidencia')
        ->assertSeeHtml('data-testid="guidelines-empty"');
});

it('abre un artículo y muestra «¿Por qué Nexus…?» con sus reglas; abrir otro cierra el primero', function () {
    guidelinesPage($this->admin)
        ->call('pickDocument', 'reglamento-docente-tecnm')->assertSet('document', 'reglamento-docente-tecnm')
        ->call('toggleArticle', 'art. 147')->assertSet('article', 'art-147')
        ->assertSee('Así lo aplica Nexus')->assertSee('HC-08')->assertSee('Excepción aprobada')
        ->tap(fn ($t) => expect(substr_count($t->html(), 'data-testid="article-open"'))->toBe(1))
        ->call('toggleArticle', 'art-13')->assertSet('article', 'art-13')
        ->tap(function ($t) {
            expect(substr_count($t->html(), 'data-testid="article-open"'))->toBe(1)
                ->and(substr_count($t->html(), 'aria-expanded="true"'))->toBe(1);
        })
        ->call('toggleArticle', 'art-13')->assertSet('article', '')
        ->assertDontSeeHtml('data-testid="article-open"');
});

it('un id de documento o de artículo inexistente se limpia', function () {
    guidelinesPage($this->admin, ['doc' => 'no-existe', 'art' => 'art-1'])
        ->assertSet('document', '')->assertSet('article', '');

    guidelinesPage($this->admin, ['doc' => 'reglamento-docente-tecnm', 'art' => 'art-9999'])
        ->assertSet('document', 'reglamento-docente-tecnm')->assertSet('article', '');

    guidelinesPage($this->admin)->call('pickDocument', 'no-existe')->assertSet('document', '')
        ->call('pickDocument', 'reglamento-docente-tecnm')->call('toggleArticle', 'art-9999')->assertSet('article', '');
});

it('R14: el contador de «Por confirmar» cuenta solo dudosas y copias no oficiales, no las oficiales de vigencia probable', function () {
    $counts = app(GuidelinesTabQuery::class)->list()['counts'];
    $documents = collect(GuidelineCatalog::documents());
    $expected = $documents->filter(fn ($d): bool => $d->validity === GuidelineValidity::Doubtful || ! $d->official)->count();

    expect($counts['toConfirm'])->toBe($expected)
        ->and($counts['toConfirm'])->toBeLessThan($documents->filter(fn ($d): bool => $d->validity === GuidelineValidity::Probable)->count() + $expected)
        ->and($counts['current'])->toBe($documents->filter(fn ($d): bool => in_array($d->validity, [GuidelineValidity::Confirmed, GuidelineValidity::Probable], true))->count());
});

it('V3: la verificación de un documento se lee como «14 dic. 2026», no en ISO', function () {
    guidelinesPage($this->admin, ['doc' => 'reglamento-docente-tecnm'])
        ->assertSee('Verificado el')->assertSee('14 dic. 2026')->assertDontSee('2026-12-14');
});

it('1.210: «Solo pendientes» deja los documentos con artículos no cubiertos o por revisar y cuenta cuántos tiene cada uno', function () {
    $pending = app(GuidelinesTabQuery::class)->list('', '', true);

    expect($pending['counts']['pending'])->toBe(29);

    guidelinesPage($this->admin)
        ->assertSeeHtml('data-testid="guideline-row-modelo-educativo-tecnm-2024"')
        ->assertSeeHtml('data-testid="pending-toggle"')
        ->set('onlyPending', true)
        ->assertDontSeeHtml('data-testid="guideline-row-modelo-educativo-tecnm-2024"')
        ->assertSeeHtml('data-testid="guideline-row-reglamento-docente-tecnm"')
        ->assertSee('22 pendientes');
});

it('1.210: con «Solo pendientes» el documento enseña solo sus artículos pendientes y cada uno su issue de seguimiento', function () {
    guidelinesPage($this->admin, ['pendientes' => '1', 'doc' => 'reglamento-docente-tecnm'])
        ->assertSet('onlyPending', true)
        ->assertDontSeeHtml('data-testid="article-art-147"')
        ->assertSeeHtml('data-testid="article-art-14"')
        ->call('toggleArticle', 'art-14')
        ->assertSeeHtml('href="https://github.com/Erne1357/nexus/issues/1248"')
        ->assertSee('Seguimiento: issue #1248')
        ->set('onlyPending', false)
        ->assertSeeHtml('data-testid="article-art-147"');
});
