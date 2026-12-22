# 13 — Auditoría de seguridad y rendimiento de producción (2026-12-21)

Sitio: `https://dante.edu.py` (Laravel 13.26.1 + Filament 5.7.6, PHP 8.3, Plesk `177.251.252.12`).
Reemplaza al pentest con Strix previsto en `docs/10-seguridad.md` §10. Autorizada por el dueño del
sitio, **solo lectura y no destructiva**.

## 1. Alcance y método

**Hecho:** peticiones GET/HEAD razonables contra producción; lectura del repo local
(`app/`) y de `docs/09`, `10`, `12`; `composer audit` y `npm audit` locales; una carga real de la
home con Chrome (Playwright) para medir tiempos.

**No se hizo, por alcance:** ningún intento de login, ningún envío de formulario, ningún POST,
ninguna prueba de fuerza bruta ni de carga, ninguna subida de archivos. Por eso no se pudo probar
de punta a punta el rate limit del login, el captcha, el correo ni el límite de tamaño de subida
(ver §9).

**Limitaciones de la medición (importante para interpretar §6):**

- El servidor **bloquea mi IP** (conexión rechazada, `curl` exit 7) a los pocos minutos de unas
  pocas peticiones seguidas, incluidas 404 de sondeo. Cada bloqueo duró varios minutos y el
  acceso volvió solo. Es una defensa activa (fail2ban o el firewall de Plesk). No
  la esquivé: espaciar las peticiones y reutilizar una sola conexión HTTP/2.
- Las mediciones de tiempo se hicieron desde una sola red (RTT al servidor: 6 ms), en la ventana
  de una hora, y con ese control de IP activo. Hay que repetirlas desde otra red y con el servidor
  en reposo antes de dar un número final al cliente.
- No usé Lighthouse: no está instalado y no instalé herramientas nuevas. Los números de Chrome
  real (§6) lo reemplazan parcialmente. Las capturas de Lighthouse de agosto están en
  `docs/rendimiento-capturas/`.
- `composer.lock` es el local. `docs/12` §11 dice que producción corre Laravel 13.26, que coincide
  con el lock (`v13.26.1`), así que asumo el mismo árbol de paquetes. Confirmar en el servidor con
  `composer show laravel/framework filament/filament livewire/livewire`.

## 2. Resumen

| Severidad | Cantidad | Hallazgos |
|---|---|---|
| Crítica | 0 | — |
| Alta | 4 | H1 dependencias PHP con avisos de seguridad · H2 respuesta HTML muy lenta · H3 `www` con certificado inválido · H4 respaldos sin evidencia en producción |
| Media | 10 | M1 a M10 |
| Baja | 12 | B1 a B12 |

**Regla de salida (`docs/10` §10): cero Críticos y Altos abiertos.** Hoy hay 4 Altos abiertos.
Los 4 tienen arreglo concreto y de bajo riesgo (§8).

El aviso Crítico de `composer audit` (CVE-2026-114509, "Token-based API guard Auth Bypass",
arreglado en Laravel 13.27) **no aplica** a este sitio: `config/auth.php` solo define el guard
`web` con driver `session`, no hay guard `token`. Se corrige igual al actualizar (H1).

---

## 3. Hallazgos Altos

### H1 — Dependencias PHP desactualizadas: 133 avisos en 25 paquetes (Alta)

**Evidencia:** `composer audit` (2026-12-21) sobre `app/composer.lock`. Versiones instaladas vs.
primera versión corregida:

| Paquete | Instalado | Corregido en | Avisos | Qué importa acá |
|---|---|---|---|---|
| `laravel/framework` | v13.26.1 | ≥ 13.46.0 | 32 (1 crítico n/a, 2 altos) | Alto: DoS con cuerpo JSON armado (CVE-2026-142612, fix 13.38), alto: validación numérica agota recursos (CVE-2026-142610). Ambos alcanzables sin login en cualquier ruta que valide o lea JSON |
| `filament/filament` + `actions`, `forms`, `tables`, `schemas`, `support`, `notifications` | v5.7.6 | ≥ 5.12.1 | 24 | "Mounted action authorization can be bypassed" (un usuario del panel puede disparar acciones sin permiso), "RichEditor input handling may allow JavaScript execution" y "mention attributes stored XSS", "MFA (email) bypass en multi-panel", "Malformed login input can disclose registered email addresses", "RichEditor attachment authorization bypasses may expose private files", "FileUpload filenames with client-controlled extensions can be used for XSS" |
| `livewire/livewire` | v4.4.1 | ≥ 4.4.9 | 2 | Bypass de `#[Authorize]` con claves reordenadas (≥ 4.3.0, < 4.4.8); cambiar el `Host` evade middleware persistente |
| `symfony/http-foundation` | v7.4.17 | última 7.4.x | 14 (4 altos) | Alto: "Crafted Multipart Requests Make FileBag Create Uploaded Files That Point to Any Server file" (CVE-2026-149603); alto: ReDoS en `Cache-Control` de la petición (CVE-2026-108082); IP spoofing por cabeceras `Forwarded` |
| `symfony/http-kernel`, `mime`, `mailer`, `routing`, `html-sanitizer`, `error-handler`, `dom-crawler` | v7.4.14 a 7.4.17 | ≥ 7.4.27 | 36 | Mime: 4 altos de DoS en el armado de correos (afectan el formulario de contacto si un atacante controla nombre/correo); mailer: STARTTLS y `require_tls` evadibles por MITM |
| `guzzlehttp/guzzle` / `psr7` | 7.15.5 / 2.13.1 | ≥ 7.19.1 / 2.13.4 | 7 | Alto: cabecera proxy usada como proxy HTTP en servidores CLI |
| `enshrined/svg-sanitize` | 0.22.0 | > 0.22.0 | 3 | Stored XSS por colisión de entidades DTD/HTML5 en el sanitizador de SVG, justamente la defensa de la subida de archivos (ver M3) |
| `league/commonmark` | 2.10.0 | ≥ 2.10.9 | 5 | 1 alto (DoS cuadrático en tablas) |
| `league/csv`, `nesbot/carbon`, `masterminds/html5`, `nette/php-generator`, `vlucas/phpdotenv` | varias | ver `composer audit` | 12 | Medios y bajos (DoS) |
| `laravel/pint` (solo dev) | v1.30.5 | ≥ 1.30.7 | 1 | Solo desarrollo, no va a producción |

**Escenario de falla:** un atacante sin cuenta envía un cuerpo JSON armado (o un número con
exponente extremo) a `/buscar` o a cualquier ruta que lea JSON, o a un endpoint de Livewire, y
agota CPU o memoria del PHP-FPM. El sitio ya responde lento (H2), así que el margen es corto.
Con cuenta de editor, "Mounted action authorization bypass" permite ejecutar acciones de tablas y
formularios del panel (borrar, publicar) sin el permiso que da la Policy: rompe justo el modelo de
4 roles de `PermissionSeeder`.

**Arreglo:**

```bash
cd app
composer update laravel/framework filament/filament filament/actions filament/forms \
  filament/tables filament/schemas filament/support filament/notifications \
  livewire/livewire 'symfony/*' guzzlehttp/guzzle guzzlehttp/psr7 enshrined/svg-sanitize \
  league/commonmark league/csv nesbot/carbon masterminds/html5 nette/php-generator \
  vlucas/phpdotenv laravel/pint --with-all-dependencies
composer audit          # objetivo: 0
vendor/bin/pest && vendor/bin/pint --test && vendor/bin/phpstan analyse
```

`composer.json` fija `enshrined/svg-sanitize: ^0.22.0`. En 0.x el `^` solo admite `0.22.x`: si el
parche sale como `0.23.x`, hay que ampliar el constraint. Después, desplegar con el flujo normal
de `docs/12` §4 y volver a correr `composer audit` en el servidor. Antes del deploy, probar a mano
en staging el login con 2FA, subida de medios, editor de bloques y el buscador.

### H2 — Las páginas HTML dinámicas tardan entre 2 y 30 segundos en llegar (Alta)

**Evidencia** (desde una red con 6 ms de RTT al servidor; el handshake TLS tarda 47 ms):

| Petición | TTFB | Total | Bytes |
|---|---|---|---|
| `GET /robots.txt` (ruta trivial) | 0,35 a 2,0 s | 0,35 a 2,0 s | 67 |
| `GET /sitemap.xml` | 0,62 s | 0,62 s | 4,7 KB |
| `GET /` (curl, 6 corridas) | 0,59 a 5,3 s | 1,4 a 10,6 s | 6,3 KB con br (42,6 KB sin comprimir) |
| `GET /institucion/historia` | 2,7 a 4,2 s | 12,7 a 31,7 s | 38 KB |
| `GET /noticias/mercado-navideno-...` | 2,6 s | 6,5 s | 41 KB |
| `GET /buscar?q=matricula` | 7,5 s | 10,9 s | 34 KB |
| `GET /contacto` (3 corridas con distinta codificación) | 2,9 / 7,9 / 15,3 s | 3,3 / 12,0 / 15,3 s | 38 KB |
| `GET /panel-dante/login` | 2,5 s | 2,8 s | 33 KB |
| Estáticos (`/build/*`, fuente, logo SVG) | 0,02 a 0,23 s | igual | pequeño |

Carga real de la home con Chrome 1366×768 (Playwright, sin throttling artificial): TTFB 4,96 s,
FCP 11,3 s, **LCP 18,3 s**, evento `load` 30,7 s, CLS 0,027. En el mismo momento el peso es
bueno (12 peticiones, 247 KB transferidos, 0 errores de consola, 0 respuestas 4xx/5xx). Es decir:
el problema **no es el peso de la página, es el tiempo que tarda el servidor en generar y
entregar el HTML**. Los estáticos que sirve nginx directamente salen rápido. En agosto el mismo
código dio LCP 3,6 s en Lighthouse móvil con 4G simulada (`docs/09` §9).

**Por qué es Alta aunque la medición tenga ruido:** el rango de TTFB (0,35 a 15 s) y la espera
posterior al primer byte (hasta 30 s para 6 KB comprimidos) no se explican por red. Con la red
sana la home debería responder en menos de 600 ms. Si la lentitud fuera solo mi IP bajo
limitación (ver §1), la home de un visitante real igual cae del lado de "lenta" porque ninguna
página de contenido se cachea (M7, M8).

**Posibles causas, para revisar en el servidor** (no pude confirmarlas desde afuera):

1. `config:cache`, `route:cache`, `view:cache`, `event:cache` y `php artisan filament:optimize`
   sin correr en el deploy. Filament registra el panel entero en cada petición.
2. OPcache apagado o con `validate_timestamps` activo y poca memoria en el pool de PHP-FPM de
   Plesk.
3. Carga del servidor compartido: el cron de `schedule:run` cada minuto, el `queue:work` y el
   respaldo de las 02:00 comparten CPU con el web (`docs/12` §11 dice que ambos están
   instalados). Un `backup:run` de 100 MB comprimiendo en horario de oficina lo agravaría.
4. Sesiones, caché y cola en el driver `database` sobre MySQL: cada visita anónima escribe una
   fila de sesión (M8).
5. `Cache-Control: no-cache, private` en todo el HTML.

**Arreglo:** correr en el deploy `php artisan optimize && php artisan filament:optimize &&
php artisan view:cache`; confirmar OPcache (`php -i | grep opcache.enable`); mirar `top`/`uptime`
y el log lento de PHP-FPM y de MySQL durante una carga; y repetir esta tabla con
`curl -w '%{time_starttransfer}'` desde otra red. Meta: TTFB p95 < 800 ms en home, página y
noticia. Si después de optimizar sigue lento, subir a Redis o a caché de páginas públicas
(ver M8).

### H3 — `www.dante.edu.py` no funciona: el certificado no lo incluye (Alta)

**Evidencia:**

```
$ openssl s_client ... -servername www.dante.edu.py | openssl x509 -ext subjectAltName
X509v3 Subject Alternative Name: DNS:dante.edu.py          # solo el apex
$ curl -I https://www.dante.edu.py/
curl: (60) SSL: no alternative certificate subject name matches target host name 'www.dante.edu.py'
$ curl -I http://www.dante.edu.py/
HTTP/1.1 301 Moved Permanently   Location: https://www.dante.edu.py/     # redirige a la URL rota
```

El DNS de `www` ya apunta a la misma IP (`www.dante.edu.py. → 177.251.252.12`), así que el
tráfico llega y se encuentra con un certificado inválido.

**Escenario de falla:** alguien escribe o hace clic en un enlace con `www.dante.edu.py` (firmas
de correo, folletos, enlaces viejos de Google, redes sociales). Como el sitio manda
`Strict-Transport-Security: ... includeSubDomains` desde el apex, un navegador que ya visitó
`dante.edu.py` **no deja saltar la advertencia** en `www`: queda una pantalla de error sin
botón de "continuar". Pérdida de visitas y de posicionamiento.

**Arreglo (Plesk, sin tocar código):**

1. Sitios web y dominios → `dante.edu.py` → SSL/TLS → Let's Encrypt → reemitir marcando
   "Incluir un subdominio www" (SAN `dante.edu.py` + `www.dante.edu.py`).
2. Configuración de alojamiento → "Dominio preferido": `dante.edu.py` (redirección 301 de `www`
   a la raíz, también en HTTPS).
3. Verificar: `curl -sI https://www.dante.edu.py/ | head -3` debe dar `301` con
   `Location: https://dante.edu.py/`.

El certificado actual (Let's Encrypt `YR1`, emitido 2026-10-23) vence el **2027-01-21**, dentro de
31 días. La cadena es válida y solo se aceptan TLS 1.2 y 1.3 (TLS 1.0 y 1.1 rechazados). Como el
vencimiento está cerca, confirmar que la renovación automática de Plesk corra: en SSL/TLS debe
verse la fecha de renovación, y `plesk bin extension --list | grep letsencrypt` debe mostrar la
extensión activa. Poner un monitor externo (UptimeRobot u otro) con alerta de certificado a 14
días.

### H4 — Respaldos sin evidencia verificable en producción (Alta)

**Evidencia (código y documentación, no se puede ver el servidor desde afuera):**

- `app/.env.production.example:79-81` deja vacíos `BACKUP_DESTINATION_DISKS`,
  `BACKUP_ARCHIVE_PASSWORD` y el destino. En `config/backup.php:182` el valor vacío se convierte
  en `explode(',', '')` = `['']`, un disco inexistente, y `backup.password` queda `null`, que
  desactiva el cifrado (`config/backup.php:199`).
- `docs/12` §11 lo lista como pendiente: "Verificar ... backups y 2FA en producción".
- La única prueba de restauración documentada (`docs/10` §7) es del 2026-08-25 en el equipo
  local. No existe una restauración desde un respaldo descargado de producción.
- El correo del servidor no autentica (`docs/12` §11: HostGator rechaza el login SMTP), así que
  los avisos de `backup:monitor` y de fallo de respaldo **no llegan a nadie**.
- El zip incluye el `.env` (con `APP_KEY`, contraseña de la base y SMTP) por diseño
  (`config/backup.php`, comentario de la sección `exclude`).

**Escenario de falla:** el sitio vuelve a comprometerse o se borra la base. Si el respaldo está
en el mismo servidor, el atacante lo borra o lo cifra con el sitio. Si el cron falla en silencio
(mail roto), nadie se entera hasta necesitarlo. Si se guardó sin contraseña, el zip con el
`.env` queda legible para quien lo alcance.

**Arreglo:**

1. Definir un disco off-site (SFTP al servidor de HostGator o S3 compatible) en
   `config/filesystems.php` y poner `BACKUP_DESTINATION_DISKS=<ese disco>` (mantener `local` solo
   como segunda copia).
2. `BACKUP_ARCHIVE_PASSWORD` con 32+ caracteres aleatorios, guardada en el gestor de claves del
   proveedor, **fuera** del propio zip.
3. Ejecutar `php artisan backup:run` en producción y `backup:list`; descargar el zip del destino
   off-site, abrirlo con la contraseña.
4. **Prueba de restauración con fecha** en una base y carpeta nuevas (no sobre producción):
   importar el dump, contar tablas y filas de `pages`, `posts`, `media`, `users`, probar el login.
   Documentarla en `docs/10` §7 con fecha, tiempo y conteos, como se hizo en agosto.
5. Resolver el SMTP (ver M5) para que `backup:monitor` avise. Mientras tanto, revisar
   `storage/logs/laravel.log` a mano cada semana.

---

## 4. Hallazgos Medios

| ID | Hallazgo | Evidencia | Arreglo |
|---|---|---|---|
| M1 | **2FA del panel opcional** (el criterio del proyecto es obligatorio) | `app/app/Providers/Filament/AdminPanelProvider.php:39` `isRequired: false`; ADR-003. Hoy solo protege la contraseña (política de 12 caracteres + HIBP, throttle de login de Filament). Un editor con una contraseña reutilizada entrega el panel, que incluye subida de archivos | Poner `isRequired: true` al menos para el rol `administrador` (por ejemplo con un guard en `canAccessPanel`) y activar el 2FA de las cuentas existentes **después** de arreglar el correo (M5): el 2FA es por email y hoy el correo no sale, se bloquearía a los usuarios |
| M2 | **CSP con `'unsafe-inline'` y `'unsafe-eval'` en `script-src`** | Cabecera real de `/` y `app/app/Http/Middleware/SecurityHeaders.php:47`. Con ambos valores, la CSP no frena un XSS: cualquier `<script>` inyectado corre. Tiene motivo (Alpine evalúa expresiones), pero hoy la defensa en profundidad es nula en el panel y en el sitio | Cambiar a la build `@alpinejs/csp` en el sitio público y agregar nonce por petición (`Vite::useCspNonce()`); quitar `'unsafe-eval'`. El panel de Filament puede conservar una CSP más laxa en su propia ruta. Plan a mediano plazo, no urgente mientras el sanitizador de HTML esté activo |
| M3 | **Los archivos de `/storage/media/*` se sirven por nginx sin `nosniff` ni CSP; y el sanitizador de SVG tiene 3 avisos** | `curl -I` de `/storage/media/...webp` y `/images/logo-dante.svg`: sin `X-Content-Type-Options`, sin `Content-Security-Policy`, sin `Cache-Control`. La CSP y `nosniff` de `SecurityHeaders` solo viajan en respuestas de PHP, no en estáticos. Un SVG subido y con `<script>` que evada `enshrined/svg-sanitize 0.22.0` (CVE-2026-107380) corre como documento en el origen `dante.edu.py` al abrir su URL directa | En Plesk → Apache & nginx → "Directivas nginx adicionales": `location ^~ /storage/media/ { add_header X-Content-Type-Options "nosniff" always; add_header Content-Security-Policy "default-src 'none'; style-src 'unsafe-inline'; sandbox" always; add_header Cache-Control "public, max-age=2592000"; }`. Actualizar el sanitizador (H1) |
| M4 | **La extensión del archivo guardado para docx/xlsx la decide el cliente, y la lista negra es incompleta** | `app/app/Services/Media/MediaUploadService.php:165` `default => $file->getClientOriginalExtension()`; `:124` y `:138` listas de extensiones peligrosas sin `php7`, `php8`, `pht`, `phps`, `inc`, `shtml`. Un zip con MIME de docx (finfo lo acepta) subido como `foto.pht`/`foto.php8` queda guardado como `<uuid>.pht`. **Verificado en producción:** nginx devuelve 403 para `.php`, `.phtml` y `.php7` bajo `/storage/media/` (la regla de `docs/10` §4 parece aplicada); `.pht` no se pudo comprobar porque el servidor cortó la conexión. Requiere cuenta con permiso `media.create` | En `extensionFor()` mapear también `application/vnd.openxmlformats-officedocument.wordprocessingml.document` a `docx` y `...spreadsheetml.sheet` a `xlsx`, y el `default` a una excepción, nunca a la extensión del cliente. Además validar `folder` (`MediaForm.php:24` es texto libre) con `regex:/^[a-z0-9_-]+(\/[a-z0-9_-]+)*$/`. Confirmar en nginx que `~* \.(php\d?|phtml|pht|phps|phar)$` está denegado en todo `/storage/` |
| M5 | **Sin captcha en los formularios y el correo no sale** | `/contacto` en producción: tiene honeypot (campo `my_name_<aleatorio>` + `valid_from` firmado) y token CSRF, pero **no hay widget de Turnstile** en el HTML. `app/app/Rules/Turnstile.php:32-37` deja pasar todo si la integración está apagada. Mail: `docs/12` §11, HostGator rechaza la autenticación SMTP, así que los envíos se guardan en la base pero no se notifican | Cargar las claves de Turnstile desde el panel → Integraciones y activarlas. Dejar `web@dante.edu.py` con su contraseña real en el `.env` (`MAIL_USERNAME`, `MAIL_FROM_ADDRESS`) y probar con `php artisan tinker` → `Mail::raw(...)`. Hasta entonces, revisar los envíos en el panel → Formularios |
| M6 | **El buscador por Livewire no tiene rate limit** | `routes/web.php:60` limita `GET /buscar` a 30/min, pero la caja de búsqueda envía cada tecla por el endpoint de Livewire (`/livewire-3b5c6e4a/update`, POST) a `SearchService`, que hace `LIKE %término%` sobre columnas JSON de páginas, noticias, documentos y comunicados (`app/app/Services/Search/SearchService.php`). Ese POST no pasa por `throttle:search`. Además `q` de 2 caracteres como `%%` no se escapa | Mover el límite al componente con `RateLimiter::hit('search:'.request()->ip(), 60)` dentro de `getResultsProperty()` (o un middleware Livewire), escapar `%` y `_` en `matchTranslatable()`, y subir el mínimo a 3 caracteres |
| M7 | **Sin cabeceras de caché en los estáticos** | `curl -I` de `/build/assets/app-DaDrA7OL.css`, `app-g_wkEF4-.js`, `barlow-400-normal-*.woff2`, y de `/storage/media/legacy-wp/*.webp`: solo `Last-Modified` y `ETag`, sin `Cache-Control` ni `Expires`. Las visitas repetidas revalidan cada archivo (pendiente declarado en `docs/09` §8). Brotli y HTTP/2 **sí** están activos | Directivas nginx adicionales: `location ^~ /build/ { expires 1y; add_header Cache-Control "public, immutable"; }` y 30 días para `/storage/media/` (junto con M3) |
| M8 | **Cada visita anónima abre sesión de base de datos y el HTML es `no-cache, private`** | Respuesta de `/` y de un 404: `Set-Cookie: colegio-dante-alighieri-session=...` + `XSRF-TOKEN=...` + `Cache-Control: no-cache, private`. Con `SESSION_DRIVER=database` cada bot que recorre el sitio inserta una fila en `sessions` y hace una escritura por petición; además se impide cualquier caché de página | Que las rutas públicas de solo lectura no arranquen sesión (grupo de middleware sin `StartSession`, `ShareErrorsFromSession` y CSRF, guardando el idioma en una cookie propia) y dejar la sesión solo en `/contacto`, `/admisiones/*`, el panel y `Livewire`. Después, `Cache-Control: public, max-age=60` en home/páginas/noticias. Alternativa más barata: `SESSION_DRIVER=file` y purga diaria |
| M9 | **Las imágenes subidas con los campos de archivo de los bloques de página no llegan al público** (QA, probable) | `PageBlocks.php:38,54,140,150` usan `FileUpload::make(...)->directory('bloques')` sin `->disk()`. `.env.production.example:48` fija `FILESYSTEM_DISK=local` y `vendor/filament/support/config/filament.php:44` usa ese valor como disco por defecto, así que los archivos van a `storage/app/private/bloques/`. Pero `resources/views/components/blocks/hero.blade.php:5`, `imagen-texto.blade.php:6`, `testimonios.blade.php:11` y `video.blade.php:11-12` leen `Storage::disk('public')->url(...)`. Resultado: imagen rota (404) en los bloques Hero, Imagen+texto, Testimonios y Video. Es un efecto de seguridad favorable (los archivos quedan privados y sin pasar por `MediaUploadService`), pero rompe la función | Cambiar esos campos al `MediaPicker` (que sí pasa por `MediaUploadService`: finfo, UUID, reproceso, SVG sanitizado) en lugar de `FileUpload`. **No** resolverlo poniendo `->disk('public')` en `FileUpload`: se saltaría el reproceso y el sanitizador. Probar en el panel antes de decidir; no pude hacerlo sin login |
| M10 | **Certificado: renovación por confirmar (31 días)** | `notAfter=Jan 21 12:07:57 2027 GMT`. Ver H3 | Confirmar la renovación automática y ponerle monitor |

---

## 5. Hallazgos Bajos

| ID | Hallazgo | Evidencia | Arreglo |
|---|---|---|---|
| B1 | La ruta del panel es deducible (`/panel-dante` = "panel" + nombre del colegio); `docs/10` pide "no adivinable". Responde `302` al login sin autenticar | `GET /panel-dante` → 302 → `/panel-dante/login` (200) | `DANTE_ADMIN_PATH=panel-dante-<8 caracteres aleatorios>` y `php artisan optimize:clear`. Un atacante que la deduzca igual llega al login: el control real es 2FA (M1) y el throttle |
| B2 | El login del panel es indexable | `/panel-dante/login`: sin `<meta name="robots">`, sin `X-Robots-Tag`; `robots.txt` con `Disallow:` vacío | Agregar `X-Robots-Tag: noindex, nofollow` en `SecurityHeaders` para las rutas que empiezan con `config('dante.admin_path')`. No poner la ruta en `robots.txt`: la publicaría |
| B3 | `X-Powered-By: PleskLin` | Cabecera de `/` y `/panel-dante` | `proxy_hide_header`/`fastcgi_hide_header X-Powered-By;` en las directivas nginx, o Plesk → PHP → `expose_php = Off` |
| B4 | `/up` público (health de Laravel) | `GET /up` → 200, 1,8 KB | No expone secretos. Si no se usa para monitoreo, deshabilitar `health:` en `bootstrap/app.php` |
| B5 | Cookies con `Domain=.dante.edu.py` | `Set-Cookie` de sesión y `XSRF-TOKEN`, `.env.production.example:45` `SESSION_DOMAIN=.dante.edu.py`. La sesión (Secure, HttpOnly, SameSite=Lax: bien) viaja a cualquier subdominio, incluidos los de HostGator (`mail`, `webmail`) | Quitar `SESSION_DOMAIN` para dejar una cookie solo del host, salvo que haga falta compartir con subdominios |
| B6 | HSTS con `includeSubDomains; preload` sin estar en la lista de precarga | Cabecera de `/`. `includeSubDomains` obliga a HTTPS en todos los subdominios, incluidos los de correo en otro servidor | Quitar `preload` salvo que se vaya a registrar en hstspreload.org, y confirmar que ningún subdominio sirve HTTP |
| B7 | DMARC en `p=none`; SPF `~all` | `_dmarc.dante.edu.py`: `v=DMARC1; p=none; rua=...`. SPF: `v=spf1 include:websitewelcome.com ~all`. DKIM (`default._domainkey`) no respondió. No hay registro CAA | Subir DMARC a `p=quarantine` cuando los reportes salgan limpios; si el sitio envía con `web@dante.edu.py` por HostGator, el SPF cubre. Agregar CAA `0 issue "letsencrypt.org"` |
| B8 | El servidor bloquea IPs agresivamente | Cortes de conexión de varios minutos tras 4 a 11 peticiones seguidas, algunas a rutas que existen (`robots.txt`) | Bien como defensa, pero revisar el umbral: una oficina del colegio detrás de una sola IP pública cargando varias páginas podría bloquearse. Poner en la lista blanca la IP del colegio y la de uptime |
| B9 | `{!! ... !!}` sobre texto ya sin etiquetas | `resources/views/components/blocks/listado-comunicados.blade.php:12`: `{!! Str::limit(strip_tags($announcement->content), 220) !!}`. El contenido pasó por HTMLPurifier, que codifica `<` como `&lt;`, así que hoy no es explotable | Cambiar a `{{ ... }}` y `html_entity_decode` previo, para no depender del sanitizador de entrada |
| B10 | El HTML se sanitiza solo al guardar, no al mostrar | `app/app/Services/Html/HtmlSanitizer.php` se invoca en `CreatePost`, `EditPost`, `AnnouncementForm` y `SanitizesPageBlocks`. Las vistas imprimen con `{!! !!}` (`posts/show.blade.php:68`, `blocks/texto.blade.php:4`, etc.). Todo lo que entre por otro camino (importar el dump con `DB::unprepared` como en `docs/12` §11, tinker, un aviso de RichEditor de Filament) sale sin limpiar | Aplicar el sanitizador también al leer (accessor con caché) o ejecutar `php artisan` un comando de re-sanitizado tras cada importación |
| B11 | Los 404 renderizan la página completa (31 KB, con consultas a base) | `GET /wp-login.php`, `/xmlrpc.php`, `/.env`, etc. → 404 de 31 KB. Los bots de WordPress que sondean al sitio viejo cuestan CPU a cada hit | Directiva nginx `location ~* ^/(wp-login\.php\|xmlrpc\.php\|wp-admin\|wp-includes) { return 404; }`. **Antes** revisar que ninguna de las 37 redirecciones 301 migradas empiece con esos prefijos (tabla `redirects`) |
| B12 | Dependencias npm con avisos, solo de desarrollo | `npm audit`: 5 (3 críticas, 2 altas). `vite 8.2.0-8.2.4` (vía `launch-editor`), `concurrently 9.2.3-10.0.5` → `shell-quote`, `source-map-js`, `ws`. Todas son `devDependencies` del build; **no** están en `public/build` (que solo contiene el bundle de Alpine) y el servidor no ejecuta npm (los assets se compilan en local y se suben por `scp`, `docs/12` §10). Afectan la máquina de desarrollo mientras corre `vite` | `npm audit fix` (sube Vite a ≥ 8.2.5) y repetir `npm audit`. Mantener `.npmrc` con `ignore-scripts=true` y `audit=true`, que ya están |

---

## 6. Rendimiento: mediciones

**Entrega y compresión (bien):** HTTP/2 activo; Brotli en HTML (42,7 KB → 6,3 KB) y en
CSS/JS; TLS 1.3 con `TLS_AES_256_GCM_SHA384`; `http://` → `301` → `https://` correcto en el
apex.

**Peso de la home (bien):** 12 peticiones, 247 KB transferidos (HTML 6,3 KB, CSS 3 archivos
57,8 KB, imágenes 86 KB, fuentes 2 precargadas). Hero 1200w WebP de 57 KB con
`fetchpriority="high"` y `loading="eager"`; las 6 tarjetas usan `srcset` 400/800/1200/1920 con
`loading="lazy"`, `width` y `height` declarados. Las variantes de 800w pesan entre 9 y 108 KB. Las
fuentes son propias (Barlow, `font-display` por Vite), sin pedidos a terceros: el HTML de home,
página, noticia, contacto y buscador **no carga ningún dominio externo** (solo enlaces `wa.me`).
GTM, Pixel y Turnstile aún no cargan porque no están activados (`data-gtm-id=""`).

**Tiempos:** ver tabla de H2. El cuello de botella es el servidor, no el cliente.

**Buscador:** `GET /buscar?q=...` pide Livewire (`livewire.min.js`, ~126 KB comprimidos según `docs/09`) solo ahí,
como se diseñó. Medido TTFB 7,5 s (H2).

---

## 7. Lo que se verificó y está bien

| Área | Resultado |
|---|---|
| Cabeceras | `Strict-Transport-Security` (1 año), `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, `CSP` presentes en HTML, 404 y panel. `Server: nginx` sin versión |
| TLS | Let's Encrypt `YR1`, cadena válida, solo TLS 1.2/1.3 |
| Exposición | `/.env`, `/.env.production`, `/.env.example`, `/.git/HEAD`, `/.git/config`, `/storage/logs/laravel.log`, `/composer.json`, `/vendor/autoload.php`, `/artisan`, `/xmlrpc.php`, `/wp-login.php` → 404 (de Laravel); `/storage/` → 403 de nginx; `.php`, `.phtml`, `.php7` bajo `/storage/media/` → 403. Sin listado de directorios. El docroot es `httpdocs/public → app/public`, así que `.git`, `vendor`, `.env` quedan fuera por construcción |
| Errores | Los 404 usan la página propia, sin traza ni rutas del servidor: coherente con `APP_DEBUG=false` |
| Cookies | Sesión: `Secure; HttpOnly; SameSite=Lax`. `XSRF-TOKEN`: `Secure; SameSite=Lax` (sin HttpOnly, es el diseño de Laravel) |
| Indexación | `robots.txt` y `sitemap.xml` correctos (22 URLs, todas en `https://dante.edu.py`); `block_indexing=false` en producción como corresponde |
| XSS reflejado | `/buscar?q="><svg onload=alert(1)>zz` sale escapado en el HTML y en el snapshot de Livewire (0 coincidencias de `<svg onload`) |
| Formularios (solo lectura) | `/contacto`: token CSRF, honeypot con nombre aleatorio y marca de tiempo firmada. Rutas de envío con `honeypot` + `throttle:5,60,forms` (`routes/web.php:52`) |
| Código | 17 Policy por permiso (`app/app/Policies/Concerns/AuthorizesViaPermissions.php`), cuenta protegida del proveedor a nivel de modelo, política de contraseñas (12 caracteres, mayúsculas, números, HIBP), sin `DB::raw`/`whereRaw` fuera de la migración, `$fillable` explícito en `User`, HTMLPurifier con lista blanca y sin `style` ni `script`, subida con `finfo`, nombre UUID, reproceso de JPEG/PNG/WebP/AVIF y SVG sanitizado |

---

## 8. Plan de corrección, en orden

1. **H1** — `composer update` de Laravel, Filament, Livewire, Symfony, Guzzle y svg-sanitize; suite
   de Pest en verde; deploy; `composer audit` = 0 (también en el servidor).
2. **H3** — reemitir el certificado con `www` y la redirección preferida; verificar con `curl`.
3. **H2** — `optimize`, `filament:optimize`, OPcache y revisión de carga del servidor; repetir la
   tabla de §3 H2 desde otra red.
4. **H4** — destino off-site, contraseña del archivo, `backup:run` real y prueba de restauración
   documentada con fecha.
5. **M5** — claves de Turnstile y SMTP real (`web@dante.edu.py`); luego **M1** (2FA obligatorio para
   `administrador`).
6. **M3, M7, B3, B11** — un solo bloque de "Directivas nginx adicionales" en Plesk (nosniff + CSP
   y caché en `/storage/media/` y `/build/`, ocultar `X-Powered-By`, 404 estático para rutas de
   WordPress).
7. **M4, M6, M9, B2** — cuatro cambios de código chicos con su test de Pest.
8. **M8, M2, B1, B5, B6, B7, B9, B10, B12** — mejoras programadas, no bloquean el cierre.

**Re-test** al terminar 1 a 4: repetir `composer audit`, los `curl` de §7 y la tabla de §3 H2, y
actualizar `docs/10-seguridad.md` §10 y §11 con la fecha de cierre y la referencia a este informe.

---

## 9. Lo que esta auditoría no cubrió

- **Login, 2FA, bloqueo por intentos y rate limit del panel:** no se probó (prohibido intentar
  login). Se cubre con los tests de Pest existentes y con una prueba en staging.
- **Subida real de archivos, límite de tamaño de nginx/PHP (`client_max_body_size`,
  `upload_max_filesize`) y el reproceso de imágenes en producción:** requieren un POST
  autenticado. Solo se revisó el código.
- **Autorización por rol llamando las rutas del panel directamente:** requiere sesión. Se revisó
  que existan las Policy; falta la prueba funcional con una cuenta de cada rol en staging,
  especialmente después de actualizar Filament (H1).
- **Envío de formularios de punta a punta:** correo recibido, registro guardado, captcha y
  honeypot bloqueando. Ver M5.
- **Redirecciones 301 del WordPress viejo:** no era parte de este informe.
- **Contenido (enlaces rotos, placeholders, datos de contacto):** solo se vio que la home
  contiene teléfonos reales (`+595 21 491622`, `+595 984 464500`, `+595 984 464501`,
  `+595 974 812022`) y no tiene "lorem". Falta un recorrido completo de los 22 URLs del sitemap.
- **Estado del servidor:** `.env`, `php.ini`, OPcache, `APP_DEBUG`, caches de Laravel, cron,
  permisos de archivos. Solo se puede inferir desde afuera.

---

## 10. Estado de los hallazgos (actualizado 2026-12-22)

El detalle por hallazgo está en `docs/10-seguridad.md` §12. Resumen: de los 4 Altos, **H1 y H3 resueltos, H2
mitigado (falta medir), H4 (respaldos) abierto**. M3, M7, M10 y B2 resueltos y verificados en producción; M4, M6 y M9 corregidos y desplegados el 2026-12-22 (M6 verificado en producción; M4 y M9 con tests, falta la prueba manual en el panel); M5 con correo resuelto y captcha a decisión del cliente; M1 a cargo del cliente.
Siguiente en la lista: respaldos (H4). Quedan abiertos M2, M8 y los Bajos B7 y B8.
