<?php

use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => Cache::flush());

it('cachea el árbol del menú y lo invalida al editar un ítem', function () {
    $menu = Menu::factory()->create(['key' => 'primary']);
    $item = MenuItem::factory()->create([
        'menu_id' => $menu->id, 'parent_id' => null, 'label' => ['es' => 'Inicio'],
        'url' => '/inicio', 'linkable_type' => null, 'linkable_id' => null, 'is_active' => true,
    ]);

    expect(Menu::renderTree('primary'))->toHaveCount(1);

    DB::enableQueryLog();
    Menu::renderTree('primary');
    expect(DB::getQueryLog())->toBeEmpty();
    DB::disableQueryLog();

    $item->update(['is_active' => false]);

    expect(Menu::renderTree('primary'))->toBeEmpty();
});

it('cachea también las claves de ajustes que no existen y respeta el default', function () {
    expect(SiteSetting::get('no_existe', 'x'))->toBe('x');

    DB::enableQueryLog();
    expect(SiteSetting::get('no_existe', 'otro'))->toBe('otro');
    expect(DB::getQueryLog())->toBeEmpty();
});

it('publica la política de cookies que enlaza el banner', function () {
    config(['dante.seo.block_indexing' => false]);

    $this->get('/institucion/politica-de-cookies')
        ->assertOk()
        ->assertSee('Política de cookies')
        ->assertSee('Qué cookies usamos');
});
