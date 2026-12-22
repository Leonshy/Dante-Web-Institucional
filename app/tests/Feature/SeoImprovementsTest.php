<?php

use App\Models\Page;
use App\Models\Redirect;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * `$this->get()` quita las barras finales de la URL, así que para probar
 * `/historia/` hay que pasar la petición completa por el kernel.
 */
function getRaw(string $uri): TestResponse
{
    $request = Request::create($uri, 'GET');
    $response = app(Kernel::class)->handle($request);

    return TestResponse::fromBaseResponse($response);
}

beforeEach(function () {
    config(['dante.seo.block_indexing' => false]);
});

it('resuelve la barra final con una sola redirección 301', function () {
    Page::factory()->create(['slug' => 'institucion/historia', 'status' => 'published']);

    getRaw('/institucion/historia/')->assertStatus(301)->assertRedirect('/institucion/historia');
    getRaw('/noticias/?page=2')->assertStatus(301)->assertRedirect('/noticias?page=2');
});

it('una URL vieja con barra final va directo al destino, sin pasos intermedios', function () {
    Redirect::query()->create(['from_path' => '/historia', 'to_path' => '/institucion/historia', 'status_code' => 301, 'is_active' => true]);

    getRaw('/historia/')->assertStatus(301)->assertRedirect('/institucion/historia');
});

it('no redirige la raíz', function () {
    getRaw('/')->assertOk();
});

it('marca el panel como noindex y el sitio público no', function () {
    $adminPath = config('dante.admin_path');

    $this->get('/'.$adminPath.'/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    expect($this->get('/')->headers->has('X-Robots-Tag'))->toBeFalse();
});

it('incluye calendario, comunicados y galería en el sitemap', function () {
    $xml = $this->get('/sitemap.xml')->assertOk()->getContent();

    expect($xml)->toContain('/vida-escolar/calendario')
        ->toContain('/vida-escolar/comunicados')
        ->toContain('/vida-escolar/galeria');
});

it('usa la imagen OG de marca cuando la página no tiene una propia', function () {
    $this->get('/')->assertSee('images/og-default.png', false);
});

it('deriva la meta description del texto cuando la página no tiene una propia', function () {
    $texto = 'El Colegio Dante Alighieri nació en 1896 como escuela de la comunidad italiana de Asunción y hoy es bilingüe.';
    $page = Page::factory()->create([
        'slug' => 'institucion/historia',
        'title' => ['es' => 'Historia'],
        'status' => 'published',
        'seo_description' => ['es' => config('dante.seo.default_description')],
        'blocks' => [['type' => 'texto', 'data' => ['content' => ['es' => '<p>'.$texto.'</p>']]]],
    ]);

    expect($page->metaDescription('es'))->toStartWith('El Colegio Dante Alighieri nació en 1896');

    $this->get('/institucion/historia')->assertSee('content="El Colegio Dante Alighieri nació en 1896', false);
});

it('respeta una meta description propia', function () {
    $page = Page::factory()->create([
        'slug' => 'admisiones',
        'status' => 'published',
        'seo_description' => ['es' => 'Cómo inscribir a su hijo: requisitos, fechas y contacto de secretaría.'],
    ]);

    expect($page->metaDescription('es'))->toBe('Cómo inscribir a su hijo: requisitos, fechas y contacto de secretaría.');
});

it('cachea el mapa de redirecciones y lo invalida al editar una', function () {
    Cache::flush();
    $r = Redirect::query()->create(['from_path' => '/viejo', 'to_path' => '/nuevo-a', 'status_code' => 301, 'is_active' => true]);

    $this->get('/viejo')->assertRedirect('/nuevo-a');

    DB::enableQueryLog();
    $this->get('/viejo')->assertRedirect('/nuevo-a');
    $redirectQueries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from "redirects"') && str_contains($q['query'], 'is_active'));
    expect($redirectQueries)->toBeEmpty();
    DB::disableQueryLog();

    // Contar visitas no vacía el caché, pero editar el destino sí.
    expect(Cache::has(Redirect::CACHE_KEY))->toBeTrue();
    $r->update(['to_path' => '/nuevo-b']);
    $this->get('/viejo')->assertRedirect('/nuevo-b');
    expect($r->fresh()->hits)->toBeGreaterThan(0);
});

it('separa los párrafos al derivar la description (sin palabras pegadas)', function () {
    $page = Page::factory()->create([
        'slug' => 'admisiones',
        'status' => 'published',
        'seo_description' => ['es' => ''],
        'blocks' => [['type' => 'texto', 'data' => ['content' => ['es' => '<p>Scuola Dante Alighieri</p><p>Alberdi Nº 787 esq. Humaitá, Asunción y Fernando de la Mora.</p>']]]],
    ]);

    expect($page->metaDescription('es'))->toContain('Alighieri Alberdi');
});

it('la migración de descripciones no pisa una propia y rellena la genérica', function () {
    $genericaVieja = Page::factory()->create(['slug' => 'institucion/historia', 'status' => 'published', 'seo_description' => ['es' => config('dante.seo.default_description')]]);
    $propia = Page::factory()->create(['slug' => 'institucion/autoridades', 'status' => 'published', 'seo_description' => ['es' => 'Descripción escrita por el cliente.']]);

    (require database_path('migrations/2026_12_22_000000_fill_missing_seo_descriptions.php'))->up();

    expect($genericaVieja->fresh()->getTranslation('seo_description', 'es'))->toStartWith('La historia del Colegio Dante Alighieri')
        ->and($propia->fresh()->getTranslation('seo_description', 'es'))->toBe('Descripción escrita por el cliente.');
});
