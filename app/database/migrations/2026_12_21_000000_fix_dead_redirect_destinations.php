<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Verificación SEO de dic-2026: 12 redirecciones 301 cargadas en producción
 * apuntaban a destinos que dan 404. Se reapuntan a páginas vivas.
 * Idempotente. Solo actualiza filas existentes (no crea ninguna).
 */
return new class extends Migration
{
    /** @var array<string, string> origen => destino nuevo */
    private function map(): array
    {
        return [
            '/eventos' => '/vida-escolar/calendario',
            '/invitaciones' => '/vida-escolar/calendario',
            '/comunicado-05052020' => '/vida-escolar/comunicados',
            '/convenio-con-la-asociacion-de-ex-alumnos-del-colegio-dante-alighieri' => '/institucion/quienes-somos',
            '/domenica-di-sapori-italiani-feria-familiar-de-la-gastronomia-italiana' => '/noticias',
            '/concierto-de-piano-de-mateo-servian-sforza' => '/noticias',
            '/semana-de-la-juventud-y-fiesta-de-la-primavera-tematica-hippiechic' => '/noticias',
            '/invitacion' => '/noticias',
            '/festejo-del-dia-del-folklore-nivel-inicial' => '/noticias',
            '/noticia-de-prueba-1' => '/noticias',
            '/noticia-de-prueba-2' => '/noticias',
            '/noticia-de-prueba-3' => '/noticias',
        ];
    }

    public function up(): void
    {
        foreach ($this->map() as $from => $to) {
            DB::table('redirects')->where('from_path', $from)->update(['to_path' => $to]);
        }
    }

    public function down(): void
    {
        // Sin retorno: los destinos anteriores daban 404.
    }
};
