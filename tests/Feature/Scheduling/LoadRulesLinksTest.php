<?php

use App\Modules\Core\Enums\CorePermission;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
use App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog;
use Livewire\Livewire;

/*
| Tarea 9b (1.194): enlaces entre las pestañas de «Reglas de la carga». El candado de una regla lleva a su artículo en
| Lineamientos (RC-03) y el chip de regla de un artículo lleva a Choques. Cada salto pide el permiso de su destino.
*/

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

function rulesLinksPage(User $user, array $query = [])
{
    return Livewire::withQueryParams($query)->actingAs($user)->test('scheduling::pages.rules');
}

it('RC-03: el candado de HC-08 enlaza al art. 147 del Reglamento docente en Lineamientos', function () {
    $articleId = ConflictRuleCatalog::get('HC-08')->lock->guidelineArticle;

    rulesLinksPage($this->admin, ['regla' => 'HC-08'])
        ->assertSeeHtml('data-testid="rule-source-chip"')
        ->call('goToArticle', $articleId)
        ->assertSet('tab', 'lineamientos')
        ->assertSet('document', 'reglamento-docente-tecnm')
        ->assertSet('article', 'art-147')
        ->assertSee('Así lo aplica Nexus');
});

it('un chip de regla en un artículo lleva a Choques con la regla elegida y sin filtros que la oculten', function () {
    rulesLinksPage($this->admin, ['doc' => 'reglamento-docente-tecnm', 'art' => 'art-147', 'tab' => 'lineamientos'])
        ->assertSeeHtml('data-testid="article-rule-chip-HC-08"')
        ->set('stateFilter', 'off')->set('search', 'zzz')->set('onlyExceptions', true)
        ->call('goToRule', 'HC-08')
        ->assertSet('tab', 'choques')
        ->assertSet('rule', 'HC-08')
        ->assertSet('stateFilter', '')
        ->assertSet('search', '')
        ->assertSet('onlyExceptions', false);
});

it('quien solo ve Choques no puede ir al artículo: goToArticle responde 403 y el chip queda deshabilitado con motivo', function () {
    positionOnlyWith(Role::JefeDepartamento, [CorePermission::RuleView]);
    $user = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => departmentKey(10)])->create();

    rulesLinksPage($user, ['regla' => 'HC-08'])
        ->assertSeeHtml('data-testid="rule-source-chip-disabled"')
        ->assertSee('Solo la administración ve los lineamientos.')
        ->call('goToArticle', 'reglamento-docente-tecnm#art-147')->assertForbidden();
});

it('quien solo ve Lineamientos no puede ir a la regla: goToRule responde 403 y el chip queda deshabilitado', function () {
    positionOnlyWith(Role::JefeDepartamento, [CorePermission::GuidelineView]);
    $user = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => departmentKey(10)])->create();

    rulesLinksPage($user, ['doc' => 'reglamento-docente-tecnm', 'art' => 'art-147'])
        ->assertSeeHtml('data-testid="article-rule-chip-HC-08"')
        ->assertSee('Solo la administración ve los choques.')
        ->call('goToRule', 'HC-08')->assertForbidden();
});

it('un id desconocido no rompe la página: ni el salto ni el chip fallan', function () {
    rulesLinksPage($this->admin)
        ->call('goToRule', 'HC-99')->assertOk()->assertSet('tab', 'choques')->assertSet('rule', '')
        ->call('goToArticle', 'no-existe#art-1')->assertOk()->assertSet('tab', 'choques');
});

it('un id de regla de otra familia (PL-01) en un artículo se pinta como texto, sin acción', function () {
    rulesLinksPage($this->admin, ['doc' => 'reglamento-docente-tecnm', 'art' => 'art-147', 'tab' => 'lineamientos'])
        ->assertSeeHtml('data-testid="article-rule-text-PL-01"')
        ->assertDontSeeHtml('data-testid="article-rule-chip-PL-01"');
});

it('HC-24 aparece como «Nuevo» con candado del art. 156 y enlaza a los arts. 155 y 156', function () {
    rulesLinksPage($this->admin)->assertSee('Nuevo');

    $page = rulesLinksPage($this->admin, ['regla' => 'HC-24'])
        ->assertSee('Candado de lineamiento')
        ->assertSee('Art. 155')->assertSee('Art. 156');

    $page->call('goToArticle', ConflictRuleCatalog::get('HC-24')->lock->guidelineArticle)
        ->assertSet('document', 'reglamento-docente-tecnm')->assertSet('article', 'art-156');
});
