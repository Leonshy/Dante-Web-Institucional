# 13 — Verificación SEO técnico y redirecciones 301 en producción (2026-12-21)

> Solo lectura: GET/HEAD contra `https://dante.edu.py`. No se tocó código, base ni servidor.
> Datos crudos: 22 URLs del sitemap, 39 URLs viejas del WordPress (seguidas salto por salto),
> `robots.txt`, certificado TLS, DNS. Regenera `docs/redirecciones-301.csv` (39 filas).

## 0. Resumen

| Área | Estado |
|---|---|
| 301 de las 39 URLs viejas | Las 39 responden 301 (ninguna 404 de origen). **12 terminan en 404** y **37 de 39 hacen 2 saltos** (no 1) |
| www vs no-www | **Roto**: `https://www.dante.edu.py` da error de certificado y no redirige al dominio sin www |
| http a https | Funciona (301), pero suma un salto más a la cadena |
| Certificado | Let's Encrypt `CN=dante.edu.py`, solo SAN `dante.edu.py`, emitido 2026-10-23, **vence 2027-01-21** |
| sitemap.xml | 22 URLs, todas 200, sin noindex. Faltan 4 URLs indexables. `lastmod` de la home es "ahora" |
| robots.txt | Producción abierto (`Disallow:` vacío) y con `Sitemap:`. **No hay protección del panel** (`/panel-dante/login` es 200 y sin noindex) |
| JSON-LD | **`@context` roto en WebSite, BreadcrumbList y FAQPage** (bug de Blade). Solo EducationalOrganization y NewsArticle son válidos |
| Metadatos | Sin noindex accidental. 13 de 22 páginas comparten la misma meta description; 2 la tienen vacía |
| Search Console | **No hay meta ni TXT de verificación visible** (ver §6) |
| Disponibilidad | Durante la verificación el servidor rechazó conexiones al 80/443 de forma intermitente (ver §7) |

## 1. www / no-www y http a https

Medido salto por salto (sin seguir redirecciones automáticamente):

| Petición | Resultado |
|---|---|
| `http://dante.edu.py/` | 301 a `https://dante.edu.py/` (1 salto, correcto) |
| `http://dante.edu.py/historia/` | 301 a `https://dante.edu.py/historia/`, 301 a `https://dante.edu.py/historia`, 301 a `/institucion/historia`: **3 saltos** |
| `https://dante.edu.py/historia/` | 301 a `/historia`, 301 a `/institucion/historia`: **2 saltos** |
| `http://www.dante.edu.py/` | 301 a `https://www.dante.edu.py/` (se queda en www) |
| `https://www.dante.edu.py/...` | **Falla TLS**: el certificado solo cubre `dante.edu.py` (`subjectAltName does not match host name www.dante.edu.py`). Con `-k` responde 301 a sí mismo (`https://www.dante.edu.py/historia`), nunca a la versión sin www |
| `https://dante.edu.py/index.php` | 200 (duplica la home; el canonical lo cubre) |
| `https://dante.edu.py/Historia` | 301 directo a `/institucion/historia` (1 salto) |

DNS: `www.dante.edu.py` es CNAME a `dante.edu.py` y ambos resuelven a `177.251.252.12`. MX a `mail.dante.edu.py` (HostGator), sin tocar.

**Causa del doble salto:** `app/public/.htaccess` trae la regla por defecto de Laravel "Redirect Trailing Slashes" (`RewriteRule ^ %1 [L,R=301]`),
que corre antes de PHP. Todas las URLs de WordPress terminan en `/`, así que primero se les quita la barra y recién después actúa `HandleRedirects`.
Es la violación de "sin cadenas, un solo salto" para 37 de las 39 URLs (las otras 2, `/contacto/` y `/noticias/`, son la misma ruta sin barra).

**Arreglos propuestos (no aplicados):**
1. Plesk, dominio `dante.edu.py`: agregar `www` como alias, reemitir Let's Encrypt incluyendo `www.dante.edu.py` y activar en Hosting y DNS la redirección permanente "www a dominio sin www" (SEO-safe 301). Debe resolver en un solo salto `http(s)://www.dante.edu.py/x` a `https://dante.edu.py/x`.
2. En el mismo vhost, http a https directo al host canónico (para que `http://www.` no pase por `https://www.`).
3. Cadena de barra final: dejar que `HandleRedirects` resuelva primero. Opción simple: quitar del `.htaccess` la regla de barra final y, en `HandleRedirects`, si no hay fila y la ruta termina en `/`, devolver 301 a la ruta sin barra. Así `/historia/` va directo a `/institucion/historia`.

## 2. sitemap.xml y robots.txt

**robots.txt** (producción): `User-agent: *`, `Disallow:` (vacío), `Sitemap: https://dante.edu.py/sitemap.xml`. Correcto: no hereda el `Disallow: /` de staging.
Pendiente: nada impide indexar el panel. `https://dante.edu.py/panel-dante` da 302 a `/panel-dante/login`, que es **200, sin `X-Robots-Tag` ni meta robots** y no está en `Disallow`. Recomendación: `X-Robots-Tag: noindex` en las rutas del panel (preferible a listarlo en robots.txt, que además publicaría la ruta) y, si se quiere, `Disallow: /panel-dante`. `/admin`, `/login` y `/wp-admin` dan 404 con noindex.

**sitemap.xml**: 22 URLs, todas 200, ninguna con noindex ni X-Robots-Tag, todas con canonical igual a su URL. Sin `hreflang`: correcto, el italiano no está activo (no hay selector de idioma ni URLs `/it`).

Observaciones:
- Faltan en el sitemap páginas 200 e indexables: `/vida-escolar/calendario`, `/vida-escolar/comunicados`, `/vida-escolar/galeria`. `SitemapController` solo agrega rutas fijas de noticias, documentos y contacto.
- `lastmod` de la home es la hora de la consulta (`2026-12-21T17:22:35+00:00`), no una fecha real de cambio. 13 URLs tienen `2026-08-24T20:39:26` (fecha de la migración).
- `/buscar` queda fuera del sitemap y con noindex, bien.
- Enlaces internos a páginas 404, visibles en todas las páginas (pie de página y banner de cookies): `/institucion/convenio-ex-alumnos` y `/institucion/politica-de-cookies`. La segunda es la que enlaza el banner de cookies ("Más información").
- La home publica el documento **"[QA E2E] Documento de prueba"** (`/storage/media/qa-e2e/...pdf`) y "Documento 1". Contenido de pruebas en producción.

## 3. Las 39 URLs viejas del WordPress

Pedidas en `https://dante.edu.py<url vieja>`, siguiendo cada salto. "Saltos" = cantidad de 301 antes de la respuesta final. "Destino en prod" es donde termina hoy; "Destino correcto" es el de `docs/redirecciones-301.csv`.

| # | URL vieja | Saltos | Final | Destino en prod | Destino correcto (CSV) | Estado |
|---|---|---|---|---|---|---|
| 1 | `/acerca-de-la-sociedad/` | 2 | 200 | `/institucion/sociedad-dante-alighieri` | `/institucion/sociedad-dante-alighieri` | OK |
| 2 | `/administracion/` | 2 | 200 | `/institucion/administracion` | `/institucion/administracion` | OK |
| 3 | `/autoridades/` | 2 | 200 | `/institucion/autoridades` | `/institucion/autoridades` | OK |
| 4 | `/biblioteca-irene-borello-de-amodei/` | 2 | 200 | `/vida-escolar/biblioteca` | `/vida-escolar/biblioteca` | OK |
| 5 | `/certificacion-internacional/` | 2 | 200 | `/institucion/certificacion-internacional` | `/institucion/certificacion-internacional` | OK |
| 6 | `/contacto/` | 1 | 200 | `/contacto` | `/contacto` | OK |
| 7 | `/cursos-de-italiano/` | 2 | 200 | `/oferta-educativa/cursos-de-italiano` | `/oferta-educativa/cursos-de-italiano` | OK |
| 8 | `/descarga-de-documentos/` | 2 | 200 | `/documentos` | `/documentos` | OK |
| 9 | `/descarga-documentos-fndo-de-la-mora/` | 2 | 200 | `/documentos` | `/documentos` | OK |
| 10 | `/enlaces-de-interes/` | 2 | 200 | `/vida-escolar/enlaces-de-interes` | `/vida-escolar/enlaces-de-interes` | OK |
| 11 | `/estatutos-sociales/` | 2 | 200 | `/institucion/estatutos-sociales` | `/institucion/estatutos-sociales` | OK |
| 12 | `/eventos/` | 2 | 404 | `/vida-escolar/eventos` | `/vida-escolar/calendario` | 404 en destino |
| 13 | `/formulacion-de-pre-inscripcion/` | 2 | 200 | `/admisiones/pre-inscripcion` | `/admisiones/pre-inscripcion` | OK |
| 14 | `/formulario-de-pre-inscripcion-sede-fernando-de-la-mora/` | 2 | 200 | `/admisiones/pre-inscripcion-fernando-de-la-mora` | `/admisiones/pre-inscripcion-fernando-de-la-mora` | OK |
| 15 | `/galeria/` | 2 | 200 | `/vida-escolar/galeria` | `/vida-escolar/galeria` | OK |
| 16 | `/galeria-sede-fndo/` | 2 | 200 | `/vida-escolar/galeria` | `/vida-escolar/galeria` | OK |
| 17 | `/historia/` | 2 | 200 | `/institucion/historia` | `/institucion/historia` | OK |
| 18 | `/inicio/` | 2 | 200 | `/` | `/` | OK |
| 19 | `/inscripciones-2/` | 2 | 200 | `/admisiones` | `/admisiones` | OK |
| 20 | `/instituto-de-lengua-y-cultura/` | 2 | 200 | `/oferta-educativa/instituto-de-lengua-y-cultura` | `/oferta-educativa/instituto-de-lengua-y-cultura` | OK |
| 21 | `/invitaciones/` | 2 | 404 | `/vida-escolar/eventos/invitaciones` | `/vida-escolar/calendario` | 404 en destino |
| 22 | `/mision-vision-objetivos-y-valores/` | 2 | 200 | `/institucion/mision-vision-valores` | `/institucion/mision-vision-valores` | OK |
| 23 | `/noticias/` | 1 | 200 | `/noticias` | `/noticias` | OK |
| 24 | `/novedades/` | 2 | 200 | `/noticias` | `/noticias` | OK |
| 25 | `/pagina-ejemplo/` | 2 | 200 | `/` | `/` | OK |
| 26 | `/quienes-somos/` | 2 | 200 | `/institucion/quienes-somos` | `/institucion/quienes-somos` | OK |
| 27 | `/la-scuola-dante-alighieri-celebra-su-129-aniversario-con-musica-y-arte/` | 2 | 200 | `/noticias/la-scuola-dante-alighieri-celebra-su-129-aniversario-con-musica-y-arte` | `/noticias/la-scuola-dante-alighieri-celebra-su-129-aniversario-con-musica-y-arte` | OK |
| 28 | `/mercado-navideno-a-la-italiana-en-asuncion/` | 2 | 200 | `/noticias/mercado-navideno-a-la-italiana-en-asuncion` | `/noticias/mercado-navideno-a-la-italiana-en-asuncion` | OK |
| 29 | `/historico-presidente-de-italia-sergio-mattarella-visita-colegio-dante-alighieri/` | 2 | 200 | `/noticias/historico-presidente-de-italia-sergio-mattarella-visita-colegio-dante-alighieri` | `/noticias/historico-presidente-de-italia-sergio-mattarella-visita-colegio-dante-alighieri` | OK |
| 30 | `/comunicado-05052020/` | 2 | 404 | `/noticias/comunicado-05052020` | `/vida-escolar/comunicados` | 404 en destino |
| 31 | `/domenica-di-sapori-italiani-feria-familiar-de-la-gastronomia-italiana/` | 2 | 404 | `/noticias/domenica-di-sapori-italiani-feria-familiar-de-la-gastronomia-italiana` | `/noticias` | 404 en destino |
| 32 | `/concierto-de-piano-de-mateo-servian-sforza/` | 2 | 404 | `/noticias/concierto-de-piano-de-mateo-servian-sforza` | `/noticias` | 404 en destino |
| 33 | `/convenio-con-la-asociacion-de-ex-alumnos-del-colegio-dante-alighieri/` | 2 | 404 | `/institucion/convenio-ex-alumnos` | `/institucion/quienes-somos` | 404 en destino |
| 34 | `/semana-de-la-juventud-y-fiesta-de-la-primavera-tematica-hippiechic/` | 2 | 404 | `/noticias/semana-de-la-juventud-y-fiesta-de-la-primavera-tematica-hippiechic` | `/noticias` | 404 en destino |
| 35 | `/invitacion/` | 2 | 404 | `/noticias/invitacion` | `/noticias` | 404 en destino |
| 36 | `/festejo-del-dia-del-folklore-nivel-inicial/` | 2 | 404 | `/noticias/festejo-del-dia-del-folklore-nivel-inicial` | `/noticias` | 404 en destino |
| 37 | `/noticia-de-prueba-3/` | 2 | 404 | `/noticias/noticia-de-prueba-3` | `/noticias` | 404 en destino |
| 38 | `/noticia-de-prueba-2/` | 2 | 404 | `/noticias/noticia-de-prueba-2` | `/noticias` | 404 en destino |
| 39 | `/noticia-de-prueba-1/` | 2 | 404 | `/noticias/noticia-de-prueba-1` | `/noticias` | 404 en destino |

Resultado: **27 llegan a una página equivalente con 200** (todas con 2 saltos salvo las 2 de misma ruta, 1 salto); **12 terminan en 404**.

### Lista exacta de 301 a corregir en producción

Las filas ya existen en la tabla `redirects` (el origen responde 301); lo que hay que **cambiar es `to_path`** de estas 12:

| Origen | Destino actual (404) | Destino nuevo |
|---|---|---|
| `/eventos` | `/vida-escolar/eventos` | `/vida-escolar/calendario` |
| `/invitaciones` | `/vida-escolar/eventos/invitaciones` | `/vida-escolar/calendario` |
| `/comunicado-05052020` | `/noticias/comunicado-05052020` | `/vida-escolar/comunicados` |
| `/domenica-di-sapori-italiani-feria-familiar-de-la-gastronomia-italiana` | `/noticias/domenica-di-sapori-italiani-feria-familiar-de-la-gastronomia-italiana` | `/noticias` |
| `/concierto-de-piano-de-mateo-servian-sforza` | `/noticias/concierto-de-piano-de-mateo-servian-sforza` | `/noticias` |
| `/convenio-con-la-asociacion-de-ex-alumnos-del-colegio-dante-alighieri` | `/institucion/convenio-ex-alumnos` | `/institucion/quienes-somos` |
| `/semana-de-la-juventud-y-fiesta-de-la-primavera-tematica-hippiechic` | `/noticias/semana-de-la-juventud-y-fiesta-de-la-primavera-tematica-hippiechic` | `/noticias` |
| `/invitacion` | `/noticias/invitacion` | `/noticias` |
| `/festejo-del-dia-del-folklore-nivel-inicial` | `/noticias/festejo-del-dia-del-folklore-nivel-inicial` | `/noticias` |
| `/noticia-de-prueba-3` | `/noticias/noticia-de-prueba-3` | `/noticias` |
| `/noticia-de-prueba-2` | `/noticias/noticia-de-prueba-2` | `/noticias` |
| `/noticia-de-prueba-1` | `/noticias/noticia-de-prueba-1` | `/noticias` |

Notas de criterio:
- Los 12 destinos viejos eran contenido "archivado/migrado" que **no existe en producción** (4 noticias en total, 3 publicadas). Se eligió el equivalente funcional vivo (200 verificado). Si el cliente prefiere conservar alguno, hay que publicar la página/noticia y dejar el destino original.
- `/institucion/convenio-ex-alumnos` y `/vida-escolar/eventos` están pensadas como páginas reales (el pie enlaza la primera). Si se publican, cambiar esas dos filas a su destino original y arreglar el enlace roto del pie.
- Las 3 URLs de prueba de WordPress podrían ser 410, pero el test de la Fase 6 exige 301 para las 39.
- Alternativa más completa que lo anterior: resolver el doble salto (§1), con lo que las 37 pasarían a 1 salto.
- Con el CSV reconstruido, `tests/Feature/Redirects301VerificationTest.php` pasa (4 tests, 105 aserciones, con PHP 8.3). Para cargarlo en prod: `php artisan dante:import-redirects` (idempotente, `updateOrCreate` por `from_path`), o editar los 12 registros desde el panel.
- `docs/redirecciones-301.csv` se había perdido porque `.gitignore` línea 16 ignora `docs/*.csv`: nunca llegó al repo. Hay que agregar `!docs/redirecciones-301.csv` y versionarlo.

## 4. Metadatos por página

Revisadas las 22 URLs del sitemap (home, 13 internas, 3 noticias, listados). Sin noindex accidental en ninguna (ni meta robots ni `X-Robots-Tag`); las 404 y `/buscar` sí llevan `noindex, nofollow` (correcto). Un solo `h1` en todas. Canonical presente y autorreferente en todas.

| Página | title | description | canonical | OG | JSON-LD |
|---|---|---|---|---|---|
| Home | "Colegio Dante Alighieri — bilingüe español-italiano, Asunción" (61) | 124 car., propia | `https://dante.edu.py` | title, description, url, type, site_name, locale. **Sin `og:image`**, `twitter:card=summary` | EducationalOrganization OK. WebSite: **sin `@context` válido** |
| `/institucion/historia` | "Historia — Colegio Dante Alighieri" | **vacía** (`content=""`, también `og:description`) | OK | con og:image | EducationalOrganization OK. BreadcrumbList: **sin `@context`**, nivel 2 sin `item`, nivel 3 con `item` relativo (`/institucion/historia`) |
| `/institucion/quienes-somos` | "QUIÉNES SOMOS — ..." (en mayúsculas, viene del WordPress) | descripción por defecto del sitio | OK | completo | igual que arriba |
| Noticia (`/noticias/la-scuola-...`) | título largo (98 car., se corta en Google) | 183 car., propia, termina en "..." | OK | `og:type=article`, `og:image`, `summary_large_image` | NewsArticle OK (datePublished, dateModified, image, publisher); BreadcrumbList con el bug de `@context` |
| `/noticias` | OK | propia | OK | sin og:image | Breadcrumb roto; saltos de encabezado h1 a h3 |

Hallazgos de metadatos:
- 13 de 22 páginas repiten literalmente la misma description ("Colegio bilingüe español-italiano en Asunción, afiliado a la Società D..."): es el valor por defecto de páginas migradas sin descripción propia. Conviene escribir una por página desde el panel.
- Vacías: `/institucion/historia` y `/admisiones`. Debería caer al valor por defecto, hoy emite `content=""`.
- Sin `og:image`: home, `/admisiones`, `/noticias`, `/documentos`, `/contacto`.
- `/noticias`: salta de `h1` a `h3` (tarjetas de noticia) antes del primer `h2`.

### Bug a corregir en JSON-LD (afecta WebSite, BreadcrumbList y FAQPage)

El HTML publicado contiene, por ejemplo en `/institucion/historia`:
`{"<?php $__contextArgs = [];\nif (context()->has($__contextArgs[0])) : ... ?>":"https://schema.org","@type":"BreadcrumbList",...}`

La clave `"@context"` salió convertida en código PHP compilado: Blade interpreta `'@context'` dentro de `{!! json_encode([...]) !!}` como la directiva `@context` de Laravel. Sí funciona dentro de `@php ... @endphp` (por eso NewsArticle y EducationalOrganization están bien).
Archivos: `app/resources/views/home.blade.php:6`, `app/resources/views/components/breadcrumbs.blade.php:22`, `app/resources/views/components/blocks/faq.blade.php:20`.
Arreglo: construir el arreglo en un bloque `@php` y emitir `{!! json_encode($schema, ...) !!}`, o escribir `'@@context'`. Efecto actual: Google ignora esos bloques (sin migas, sin buscador de sitio, sin FAQ). Validar luego con Rich Results Test.

## 5. Cabeceras de seguridad (de paso)

HSTS `max-age=31536000; includeSubDomains; preload`, CSP, X-Frame-Options, nosniff y Referrer-Policy presentes. Las respuestas HTML y XML envían `Set-Cookie` de sesión y XSRF y `Cache-Control: no-cache, private`, también `robots.txt` y `sitemap.xml`. Sin impacto SEO directo, pero impide cachear el sitemap y es mejorable. HSTS con `preload` e `includeSubDomains` obliga a que `www` tenga certificado válido: refuerza la urgencia de §1.

## 6. Search Console

- Ninguna de las 22 páginas contiene `<meta name="google-site-verification">` (ni `msvalidate`).
- DNS TXT de `dante.edu.py` en 8.8.8.8 y 1.1.1.1: solo `v=spf1 include:websitewelcome.com ~all`. No aparece un TXT `google-site-verification=...`. NS: `ns8283/ns8284.hostgator.com`.
- No se puede ver desde afuera si la propiedad quedó verificada por otro método (archivo HTML `google*.html`, GA4/GTM, proveedor de nombre de dominio). Si se eligió "Dominio" con TXT, **el registro no está propagado o no se cargó en HostGator**. Si fue prefijo de URL con HTML o etiqueta, tampoco aparece en el sitio.
- `data-gtm-id` y `data-meta-pixel-id` en `<html>` están vacíos: GA4/GTM/Meta Pixel aún sin configurar en el panel.

## 7. Disponibilidad observada

Durante la verificación (tras ~40 minutos de peticiones espaciadas) el servidor rechazó conexiones TCP al 80 y al 443 de manera intermitente (hasta ~60% de intentos refusados en una ventana de 30 intentos; puerto SSH y 8443 siempre arriba). Al final, 20 de 20 intentos al 80 y 443 pasaron. Puede ser un límite por IP (firewall/Fail2Ban de Plesk) disparado por esta verificación o una inestabilidad real de nginx. Conviene revisar los logs de nginx y la configuración de Fail2Ban/firewall: Googlebot podría toparse con lo mismo.

## 8. Prioridades

1. **Cargar los 12 destinos corregidos** (§3) y resolver el doble salto de la barra final (§1). Es lo que afecta posicionamiento.
2. **www**: certificado con SAN `www`, alias y redirección 301 a sin www. Antes de enviar el sitemap a Search Console.
3. Confirmar la renovación del Let's Encrypt (vence 2027-01-21; la última emisión visible es la del 2026-10-23).
4. Corregir `@context` en WebSite/BreadcrumbList/FAQPage y volver a validar.
5. Páginas 404 enlazadas desde el pie y el banner de cookies (`politica-de-cookies`, `convenio-ex-alumnos`).
6. noindex en `/panel-dante/*`.
7. Descripciones propias, `og:image` por defecto, sitemap con calendario/comunicados/galería y `lastmod` real en la home.
8. Retirar los documentos "[QA E2E]" y "Documento 1" de producción.
9. Verificación de Search Console (§6) y versionar `docs/redirecciones-301.csv`.
