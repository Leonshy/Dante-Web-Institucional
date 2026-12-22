<?php

namespace App\Http\Middleware;

use App\Models\Redirect as RedirectModel;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware de redirecciones 301 — no existe en IPG (docs/01 §A.4), crítico
 * para Dante por la migración desde WordPress. Va antes del catch-all de
 * páginas públicas (docs/05-backend-modelo-datos.md §3).
 */
class HandleRedirects
{
    public function handle(Request $request, Closure $next): Response
    {
        $path = '/'.trim($request->path(), '/');

        $redirect = RedirectModel::activeMap()[$path] ?? null;

        // Nunca redirigir una ruta a sí misma — algunas filas del mapa 301
        // importado en la Fase 3 quedaron con from_path === to_path (URLs que
        // no cambiaron de verdad), lo que sin esta guarda produce un loop de
        // redirección infinito (encontrado en /contacto y /noticias al migrar
        // contenido real en la Fase 5).
        if ($redirect && $redirect['to'] === $path) {
            $redirect = null;
        }

        if ($redirect) {
            RedirectModel::query()->find($redirect['id'])?->registerHit();

            return redirect($redirect['to'], $redirect['status']);
        }

        // Barra final (`/historia/`): antes la resolvía el `.htaccess` con un 301
        // propio y después este middleware encadenaba otro (2 saltos). Ahora la
        // regla vive acá: si la ruta con barra no tiene redirección propia, se
        // manda a la misma ruta sin barra en un solo salto.
        $rawPath = $request->getPathInfo();

        if ($request->isMethod('GET') && strlen($rawPath) > 1 && str_ends_with($rawPath, '/')) {
            $query = $request->getQueryString();

            return redirect($path.($query ? '?'.$query : ''), 301);
        }

        return $next($request);
    }
}
