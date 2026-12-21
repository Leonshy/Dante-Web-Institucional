<?php

use App\Models\Menu;
use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/**
 * Crea /institucion/politica-de-cookies, enlazada desde el banner de cookies
 * (antes daba 404). El texto es el borrador de docs/03-copywriting.md §5.3:
 * PENDIENTE de revisión legal y de aprobación del cliente. Una vez creada se
 * edita desde el panel; esta migración no la pisa si ya existe.
 */
return new class extends Migration
{
    private const SLUG = 'institucion/politica-de-cookies';

    public function up(): void
    {
        if (Page::withTrashed()->where('slug', self::SLUG)->exists()) {
            return;
        }

        Page::query()->create([
            'slug' => self::SLUG,
            'title' => ['es' => 'Política de cookies'],
            'template' => 'default',
            'site_section' => 'general',
            'blocks' => [[
                'type' => 'texto',
                'data' => ['content' => ['es' => $this->content()]],
            ]],
            'seo_title' => ['es' => 'Política de cookies | Colegio Dante Alighieri'],
            'seo_description' => ['es' => 'Qué cookies usa el sitio del Colegio Dante Alighieri, para qué sirven y cómo aceptarlas, configurarlas o rechazarlas.'],
            'is_indexable' => true,
            'status' => 'published',
            'published_at' => now(),
        ]);

        Menu::forgetCache();
    }

    public function down(): void
    {
        Page::query()->where('slug', self::SLUG)->forceDelete();
    }

    private function content(): string
    {
        return <<<'HTML'
<p>Este sitio usa cookies propias, necesarias para su funcionamiento, y puede usar cookies de terceros para medir el uso del sitio y mostrar publicidad relevante. Usted puede aceptar todas las cookies, configurarlas por categoría o rechazar las no esenciales desde el banner que aparece en su primera visita, o en cualquier momento desde el botón «Cookies» que queda disponible en el sitio.</p>
<h2>Qué cookies usamos</h2>
<ul>
<li><strong>Necesarias.</strong> Recuerdan el idioma elegido, mantienen la sesión y protegen los formularios contra envíos automáticos y contra ataques. No se pueden desactivar, porque el sitio no funcionaría sin ellas.</li>
<li><strong>Analíticas.</strong> Permiten medir visitas y páginas más vistas (Google Analytics). Solo se cargan si usted las acepta.</li>
<li><strong>Publicidad.</strong> Permiten medir campañas (Meta Pixel). Solo se cargan si usted las acepta.</li>
</ul>
<h2>Cómo cambiar su elección</h2>
<p>Puede modificar sus preferencias en cualquier momento con el botón «Cookies» del sitio. También puede borrar las cookies desde la configuración de su navegador; si lo hace, el banner volverá a aparecer en su próxima visita.</p>
<h2>Consultas</h2>
<p>Si tiene dudas sobre el uso de cookies en este sitio, puede escribirnos desde la página de Contacto.</p>
HTML;
    }
};
