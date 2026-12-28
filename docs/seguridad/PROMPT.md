# Prompt: seguridad y auditoría para laravel-mvc

> Copia desde "Tu tarea" hasta el final en tu agente, abierto en la raíz de `laravel-mvc`.
> `nucleo-seguridad.patch` debe estar en `docs/seguridad/`, junto a este archivo.

## Tu tarea

Añade autenticación, autorización, cabeceras de seguridad y auditoría a este proyecto: un CRUD de clientes en Laravel 12 con vistas Blade. Hoy no tiene login y cualquiera puede ver, crear, editar y borrar clientes.

El sistema se convertirá en una API, tendrá una app móvil y más adelante cambiará Blade por Vue. Por eso usa JWT, y por eso la lógica de negocio no debe depender de Blade. Las vistas Blade son temporales: hazlas correctas, pero sencillas.

El núcleo ya está escrito y probado en `docs/seguridad/nucleo-seguridad.patch`. Aplícalo y completa las fases en orden, con un commit por fase y los tests en verde antes de pasar a la siguiente. Lee el parche entero antes de empezar. Conserva el estilo del proyecto: MVC clásico, controladores cortos, validación en Form Requests y textos en español.

## Decisiones tomadas (pregunta antes de cambiarlas)

1. **Un solo núcleo y dos transportes.** `TokenService`, las sesiones y la auditoría son comunes.
   - **Web (`jwt`):** los dos tokens van en cookies HttpOnly. Al navegar entre páginas Blade, el navegador no puede enviar `Authorization: Bearer`. JavaScript nunca ve un token.
   - **API y móvil (`jwt:api`):** `Authorization: Bearer <access>` y `X-Refresh-Token: <refresh>`. Si hubo renovación, la respuesta trae `X-New-Access-Token` y `X-New-Refresh-Token`. Las cookies se ignoran.
2. **La renovación ocurre dentro del middleware `jwt`.** Si el access token (15 min) caducó y el refresh token es válido, la misma petición rota el par, continúa y devuelve los tokens nuevos por el mismo transporte. No existe ni debe existir una ruta `/refresh-token`, y la web no necesita JavaScript para ello.
3. **En la web, el CSRF es el nativo de Laravel (`@csrf`).** Es obligatorio porque las cookies viajan solas. La API no lo necesita porque no acepta cookies: no la cambies para que las lea. La sesión HTTP de Laravel se conserva para CSRF, `old()` y mensajes flash, pero no autentica.
4. **La tabla de dispositivos se llama `auth_sessions`.** `sessions` ya la usa Laravel. No la borres ni la reemplaces.
5. **El JWT no lleva email, nombre, roles ni permisos.** Se autoriza siempre contra la base de datos.
6. **La sesión se comprueba en cada petición.** Cuesta una consulta y permite que cerrar sesión corte el acceso al instante.
7. **Cada refresh token sirve una vez.** Hay 20 s de margen para peticiones simultáneas; si reaparece después, se revoca la sesión entera por posible robo.
8. **La sesión caduca a los 7 días sin uso y, en todo caso, a los 30 días.**

## Fase 1. Dependencias y núcleo

```bash
composer require firebase/php-jwt:^7.2 spatie/laravel-activitylog:^4.12 spatie/laravel-permission:^8.3
composer update            # el lock original tiene 88 avisos de seguridad en 15 paquetes
composer audit             # debe quedar en 0
git apply docs/seguridad/nucleo-seguridad.patch
openssl rand -base64 48    # pega el valor en JWT_SECRET de tu .env
php artisan migrate
php artisan test           # 35 tests; requiere la extensión pdo_sqlite
```

El parche contiene:

| Pieza | Archivo |
|---|---|
| Emisión, rotación, revocación y cookies | `app/Services/Auth/TokenService.php` |
| Autenticación y renovación automática | `app/Http/Middleware/JwtAuthenticate.php` |
| Login y logout comunes | `app/Services/Auth/LoginService.php` |
| Login y logout web | `app/Http/Controllers/AuthController.php` |
| Login, logout y `me` de la API | `app/Http/Controllers/Api/V1/AuthController.php`, `routes/api.php` |
| Cabeceras y `X-Request-Id` | `app/Http/Middleware/{SecurityHeaders,EnsureRequestId}.php` |
| Auditoría inmutable con sesión, IP y petición | `app/Models/Activity.php`, `app/Support/Audit/AuditContext.php` |
| Log de seguridad sin secretos | `app/Support/Security/SecurityLogger.php`, canal `security` |
| Límites de login: 5/min por email e IP, 15/h por email, 30/min por IP | `AppServiceProvider` |
| Tests y ayuda `signIn()` | `tests/Feature/Security`, `tests/Concerns` |

La vista de login del parche es provisional. Las páginas se verán sin estilos hasta terminar la fase 2, porque la CSP bloquea el CSS en línea. Haz las dos fases seguidas.

## Fase 2. Vistas compatibles con la CSP

La CSP solo admite recursos propios. No añadas `'unsafe-inline'` para salir del paso.

- Mueve el `<style>` de `layouts/app.blade.php` a `public/css/app.css` y enlázalo con `asset()`. Así se mantiene la decisión de no compilar con Vite.
- Sustituye cada atributo `style="..."` de `clients/index` y `clients/show` por una clase.
- Sustituye el `onsubmit="return confirm(...)"` de `clients/show` por `data-confirm="..."` y un `public/js/app.js` pequeño, cargado con `defer`. **Si te saltas este paso, el botón borra sin pedir confirmación.**
- Elimina `welcome.blade.php`: usa estilos y fuentes externas, y `/` ya redirige a `/clients`.
- Termina el login: etiquetas, `autocomplete="username"` y `autocomplete="current-password"`, errores con `@error` y `old('email')`.
- Añade a la cabecera el nombre del usuario y un botón de salir (formulario POST con `@csrf`), solo si hay sesión.
- Crea vistas de error 403, 404, 419, 429 y 500 en español, sin detalles técnicos.

## Fase 3. Roles y permisos

- Publica y migra `spatie/laravel-permission`.
- Permisos: `clients.view`, `clients.create`, `clients.update`, `clients.delete`, `audit.view`. Roles: `admin` (todos) y `operador` (`clients.view`, `clients.create`, `clients.update`). Créalos con un seeder que se pueda ejecutar varias veces.
- Protege **cada** ruta con `permission:*` y muestra los botones con `@can`. Ocultar un botón no sustituye la protección de la ruta.
- Añade `PermissionMiddleware` a la lista de prioridad, después de `JwtAuthenticate` y antes de `SubstituteBindings`.
- Escribe un test que recorra `Route::getRoutes()` y falle si una ruta de negocio no lleva `jwt` (o `jwt:api`) y `permission:*`. Las excepciones se nombran una por una: login, logout, cuenta propia, `/` y `/up`.
- Registra en auditoría los cambios de roles de un usuario con `activity()`: son tablas pivote y `LogsActivity` no los detecta.
- Crea `php artisan user:create-admin`, que pide la contraseña sin mostrarla. `DatabaseSeeder` crea `test@example.com` con contraseña `password`: impide que se ejecute en producción.

## Fase 4. Consulta de auditoría

- Rutas de solo lectura `GET /audit` y `GET /audit/{activity}` con `permission:audit.view`.
- Listado paginado, más recientes primero: fecha, usuario, acción, entidad, IP. Filtros por usuario, evento, tipo e id de entidad, sesión y rango de fechas, validados en un Form Request.
- Detalle con una tabla de campo, valor anterior y valor nuevo, más sesión y `request_id`. Muestra los valores con `{{ }}`, nunca con `{!! !!}`: contienen texto escrito por usuarios.
- Enlace "Ver historial" en la ficha del cliente, visible con `audit.view`.
- Añade `LogsActivity` a `User` registrando solo `name`, `email` y `status`. Nunca `password` ni `remember_token`. Escribe un test que lo compruebe.

## Fase 5. Cuenta y sesiones

- **Cambiar contraseña:** pide la actual y exige mínimo 12 caracteres con mayúsculas, minúsculas y números, en una única regla reutilizable (`Password::defaults()`). Al cambiarla, incrementa `token_version`, revoca todas las sesiones, inicia una nueva para el dispositivo actual y registra `password_changed`.
- **Mis dispositivos:** lista las sesiones activas, marca la actual y permite cerrar una o todas las demás. Comprueba que la sesión pertenece al usuario; si es de otro, responde 404.
- Al desactivar un usuario o cambiarle la contraseña, revoca sus sesiones.
- `status` y `token_version` no van en `$fillable`.
- **Limpieza diaria (`auth:prune`):** borra los refresh tokens con `expires_at` vencido y las sesiones terminadas hace más de 90 días. No borres los tokens usados que aún no vencen: sirven para detectar la reutilización.
- Programa `activitylog:clean` con retención de 365 días y prueba que funciona aunque el modelo `Activity` prohíba borrar.

## Fase 6. API v1 y contrato para la app móvil

- `Route::apiResource('clients', ...)` en `/api/v1`, con `jwt:api`, `throttle:api` y los mismos `permission:*` que la web. Usa los mismos Form Requests y un `ClientResource` que enumere los campos: no devuelvas el modelo entero.
- Si una operación hace algo más que guardar, llévala a un servicio usado por ambos controladores. No dupliques reglas.
- Lleva también a la API el cambio de contraseña, que debe devolver el par nuevo, y "Mis dispositivos".
- Errores JSON con la misma forma en 401, 403, 404, 422, 429 y 500, siempre con `request_id` y sin detalles internos.
- Los cambios incompatibles van en `/api/v2`: las apps instaladas no se actualizan a la vez.
- `config/cors.php`: solo orígenes conocidos y `supports_credentials` en `false`. Las apps nativas no necesitan CORS.
- Documenta la API en OpenAPI e incluye este contrato para el cliente móvil:
  1. Guardar los tokens en Keychain (iOS) o Keystore (Android), nunca en almacenamiento sin cifrar ni en logs.
  2. Enviar los dos tokens solo a este dominio y siempre por HTTPS.
  3. **Revisar `X-New-*` en todas las respuestas, también en las de error,** y guardar ambos tokens juntos antes de la siguiente petición.
  4. No sustituir un token por otro más antiguo si las respuestas llegan desordenadas.
  5. Ante un 401, borrar los tokens y pedir login. No reintentar en bucle.

## Fase 7. Configuración y CI

- `.env.example`: añade `JWT_SECRET=` vacío con el comando para generarlo, `SESSION_ENCRYPT=true` y `LOG_LEVEL=info`. Ningún secreto real.
- `docker-compose.yml`: publica PostgreSQL solo en local, `"127.0.0.1:${DB_PORT:-5432}:5432"`. Hoy escucha en todas las interfaces con la contraseña `secret`.
- CI en cada cambio y una vez por semana: `pint --test`, `php artisan test`, `composer audit` y `npm audit`.
- Documenta en el README la lista de producción:
  - `APP_ENV=production`, `APP_DEBUG=false`, HTTPS, `SESSION_SECURE_COOKIE=true`, `JWT_SECRET` propio y distinto de `APP_KEY`.
  - `expose_php=Off` y `server_tokens off`.
  - `trustProxies` solo con las IP reales del proxy. Sin eso, detrás de un balanceador no se emite HSTS y la auditoría guarda la IP del proxy. Con `*`, cualquiera puede falsificar su IP.
  - Las cabeceras de los archivos de `public/` se configuran en el servidor web, porque no pasan por Laravel.
  - No añadas `preload` a HSTS sin confirmar que todos los subdominios usan HTTPS: revertirlo tarda meses.
- Actualiza el README: rutas, tablas, estructura y las decisiones de este documento.

## Después: cambio de Blade a Vue (no lo implementes todavía)

Vue usará las cookies HttpOnly de la web, no las cabeceras del móvil. Así, un XSS no puede leer los tokens, y Vue no necesita código para renovarlos.

- Define las rutas de negocio de la API en un archivo aparte y móntalo dos veces, con los mismos controladores:
  - `/api/v1` con `jwt:api`, para móvil.
  - `/spa/v1` con `web` y `jwt`, para Vue.
- Añade login y logout JSON para `/spa/v1`. Deben usar `LoginService`, escribir o borrar las cookies, regenerar o invalidar la sesión y **no devolver los tokens en el cuerpo**.
- Vue y Laravel se sirven desde el mismo dominio (en desarrollo, con el proxy de Vite). Así no hace falta CORS.
- axios envía solo la cabecera `X-XSRF-TOKEN` a partir de la cookie `XSRF-TOKEN`. Ante un 419, pide una página o ruta GET para renovarla y reintenta una vez. Ante un 401, ve al login.
- `GET /spa/v1/auth/me` debe devolver también los permisos, para mostrar u ocultar botones. La autorización sigue en el servidor.
- La CSP del HTML de Vue se configura donde se sirva (nginx o Laravel). Si se usa Vuetify, necesita un nonce para sus estilos.
- Retira las vistas Blade pantalla por pantalla. Ambas comparten sesión, así que pueden convivir.

Para prepararlo ahora basta con que los controladores de la API no lean cookies ni cabeceras de tokens, y que las reglas vivan en Form Requests y servicios.

## Trampas conocidas

- **Red móvil inestable.** Si la app pierde la respuesta que traía los tokens nuevos y reintenta pasados 20 s, se interpreta como robo y se cierra la sesión. Reintentar enseguida lo evita. Si ocurre a menudo, sube `JWT_GRACE_SECONDS` a 60; a cambio, un token robado sirve durante ese margen.
- **Los proxies y registros no deben guardar `Authorization`, `X-Refresh-Token` ni `X-New-*`.** Revísalo en nginx y en la herramienta de errores.
- **Cuando llegue Vue,** no actives cookies en `jwt:api` ni guardes tokens en `localStorage`. Sigue la sección "Después: cambio de Blade a Vue".
- **Base compartida con `laravel-clean`.** Comparten `users`, `sessions` y `migrations`. Haz solo cambios que añadan, avisa a quien lo mantenga y no ejecutes `migrate:fresh`, `migrate:rollback` ni `docker compose down -v`. Los cambios de clientes hechos desde `laravel-clean` no quedan auditados aquí.
- **PHPUnit no comprueba el CSRF**, porque Laravel lo desactiva en tests. Compruébalo con `curl`: un POST a `/clients` sin `_token` debe redirigir sin crear nada.
- **`Client::query()->update()`, `DB::table()` e `insert()` no disparan auditoría.** Modifica siempre a través del modelo.
- **`WithoutModelEvents` en los seeders** también desactiva la auditoría.
- **`Relation::enforceMorphMap`** obliga a registrar un alias para cada modelo que se audite o reciba roles.
- **No lances `RefreshRejected` dentro de la transacción que revoca la sesión:** se desharía la revocación.
- **Caché compartida:** si hay varios servidores, el lock de rotación necesita `database` o `redis`, no `file` ni `array`.

## Correspondencia con OWASP Top 10 (2021)

| Riesgo | Control |
|---|---|
| A01 Control de acceso | `jwt` + `permission:*` en cada ruta y test que lo vigila |
| A02 Criptografía | Secreto obligatorio, refresh guardado como hash, cookies `__Host-` y `Secure`, HSTS |
| A03 Inyección | Eloquent, validación, `{{ }}` y CSP sin `unsafe-inline` |
| A04 Diseño inseguro | Rotación de un solo uso, detección de reutilización, límite absoluto |
| A05 Configuración | Cabeceras, errores genéricos, sin valores secretos por defecto |
| A06 Componentes vulnerables | `composer audit` y `npm audit` en CI |
| A07 Autenticación | Tres límites de login, mismo mensaje y mismo coste exista o no el usuario |
| A08 Integridad | `composer.lock` y `package-lock.json` versionados |
| A09 Registro | `activity_log` para datos y canal `security` para accesos y abusos |
| A10 SSRF | No aplica: la aplicación no hace peticiones a URL de usuarios |

## Terminado cuando

- [ ] Todos los tests pasan, `pint --test` no marca nada y `composer audit` queda en 0.
- [ ] Con `JWT_ACCESS_TTL=5`, esperas 6 s y envías un formulario: se guarda y no pide login.
- [ ] Por la API, con el access token caducado, la petición funciona y devuelve `X-New-*`; con cookies web y sin cabeceras responde 401.
- [ ] La API aplica los mismos permisos y deja la misma auditoría que la web.
- [ ] Recorres todas las páginas sin violaciones de CSP en la consola, y borrar pide confirmación.
- [ ] `operador` recibe 403 al borrar un cliente y al abrir `/audit`.
- [ ] Crear, editar y borrar un cliente aparece en `/audit` con usuario, valores e IP.
- [ ] Cerrar sesión desde otro dispositivo corta el acceso en la siguiente petición.
- [ ] Ni `security.log` ni `activity_log` contienen contraseñas o tokens.

Al terminar, resume lo hecho por fase, lo que no pudiste comprobar y cualquier desviación de este documento.

## Opcional, en cambios aparte

- **Reutilizar el email de un cliente borrado:** índice único parcial (`WHERE deleted_at IS NULL`) más `withoutTrashed()` en las reglas `unique`. Cambia una tabla compartida: acuérdalo antes con `laravel-clean`.
- **Buscador de clientes** con `ilike` en PostgreSQL y `like` en SQLite, escapando `%`, `_` y `\`.
- **Exportación a CSV** por lotes, anteponiendo `'` a las celdas que empiezan por `=`, `+`, `-`, `@`, tabulador o retorno, para evitar fórmulas inyectadas. Con permiso `clients.export` y registro en auditoría.
- **Análisis estático** con Larastan; empieza en nivel 5 y sube hasta 8.
