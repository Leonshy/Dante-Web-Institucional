<?php

use App\Models\Menu;
use App\Models\MenuItem;
use Illuminate\Database\Migrations\Migration;

/**
 * El pie de página enlazaba "Convenio con Ex Alumnos", página que no existe en
 * producción (404). Se quita el ítem del menú; la 301 del WordPress viejo ya
 * apunta a /institucion/quienes-somos.
 */
return new class extends Migration
{
    public function up(): void
    {
        MenuItem::query()->where('url', '/institucion/convenio-ex-alumnos')->get()->each->delete();

        Menu::forgetCache();
    }

    public function down(): void
    {
        // Sin retorno: el ítem enlazaba a una página inexistente.
    }
};
