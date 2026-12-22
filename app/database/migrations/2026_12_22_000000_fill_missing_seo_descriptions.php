<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/**
 * Carga las meta descriptions aprobadas de docs/03-copywriting.md §3 en las
 * páginas migradas que hoy no tienen una propia (vacía o con el texto genérico
 * del sitio, que se repetía en 13 de 22 páginas). Nunca pisa una descripción
 * escrita por el cliente. Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        $descriptions = json_decode(<<<'JSON'
{
    "institucion/sociedad-dante-alighieri": "El Colegio Dante Alighieri está afiliado a la Società Dante Alighieri de Roma. Conozca qué implica esa afiliación.",
    "institucion/administracion": "Conozca la administración del Colegio Dante Alighieri, colegio bilingüe en Asunción.",
    "institucion/autoridades": "Conozca las autoridades del Colegio Dante Alighieri, colegio bilingüe afiliado a la Società Dante Alighieri.",
    "vida-escolar/biblioteca": "Conozca la biblioteca \"Irene Borello de Amodei\" del Colegio Dante Alighieri en Asunción.",
    "institucion/certificacion-internacional": "El Colegio Dante Alighieri ofrece la certificación internacional PLIDA de italiano.",
    "oferta-educativa/cursos-de-italiano": "Cursos de italiano con certificación internacional PLIDA en el Colegio Dante Alighieri.",
    "vida-escolar/enlaces-de-interes": "Enlaces y recursos externos de interés para las familias del Colegio Dante Alighieri.",
    "institucion/estatutos-sociales": "Descargue los estatutos sociales del Colegio Dante Alighieri en formato PDF.",
    "admisiones/pre-inscripcion": "Complete la pre-inscripción de su hijo/a en el Colegio Dante Alighieri, sede Asunción.",
    "institucion/historia": "La historia del Colegio Dante Alighieri: 129 años de trayectoria y la visita del presidente de Italia en 2024.",
    "admisiones": "Cómo inscribir a su hijo en el Colegio Dante Alighieri. Requisitos y formulario de pre-inscripción.",
    "oferta-educativa/instituto-de-lengua-y-cultura": "El Instituto de Lengua y Cultura del Colegio Dante Alighieri ofrece cursos de italiano para todas las edades.",
    "institucion/mision-vision-valores": "Misión, visión y valores del Colegio Dante Alighieri, colegio bilingüe en Asunción.",
    "institucion/quienes-somos": "Conozca la identidad del Colegio Dante Alighieri: bilingüe, afiliado a la Società Dante Alighieri, 129 años de trayectoria."
}
JSON, true, flags: JSON_THROW_ON_ERROR);

        foreach ($descriptions as $slug => $description) {
            $page = Page::query()->where('slug', $slug)->first();

            if (! $page) {
                continue;
            }

            $current = trim((string) $page->getTranslation('seo_description', 'es', false));

            if ($current === '' || $current === config('dante.seo.default_description')) {
                $page->setTranslation('seo_description', 'es', $description)->save();
            }
        }
    }

    public function down(): void
    {
        // Sin retorno: no se sabe qué descripción tenía cada página antes.
    }
};
