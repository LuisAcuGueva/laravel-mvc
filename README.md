# ipdnsac-back

Base del back de ipdnsac en Laravel 12: web con vistas Blade y API `/api/v1`, con autenticación JWT, roles y
permisos, auditoría y cabeceras de seguridad. El negocio de ejemplo es un CRUD de clientes.

Todavía **no está conectado a las tablas del sistema actual** (`tb_usuario`, clientes, etc.): usa sus propias
tablas en una base de desarrollo.

## Requisitos

- PHP 8.3 o superior, con `pdo_mysql`, y `pdo_sqlite` para los tests
- Composer
- MySQL 8 (en desarrollo, el de Laragon). Más adelante se migrará a PostgreSQL.
- Node solo para `npm audit`: las vistas no necesitan compilar nada

## Inicio rápido

Crea primero una base vacía llamada `ipdnsac`. **No apuntes este proyecto a la base del sistema actual.**

```bash
composer install
cp .env.example .env               # solo la primera vez
php artisan key:generate
openssl rand -base64 48            # pega el resultado en JWT_SECRET del .env

php artisan migrate
php artisan db:seed                # roles; fuera de producción, además datos de prueba
php artisan serve
```

Abre http://localhost:8000. Con los datos de prueba se entra con `test@example.com` / `password` (solo local).

Para crear un administrador real: `php artisan user:create-admin`.

## Roles y permisos

Se definen en `config/access.php`. La matriz es **provisional** hasta revisar las reglas del sistema actual.

| Rol | Ver clientes | Crear y editar | Eliminar | Auditoría |
|---|---|---|---|---|
| admin, gerencia | Sí | Sí | Sí | Sí |
| jefatura, asesor, vendedor | Sí | Sí | No | No |
| contabilidad | Sí | No | No | No |
| auditor | Sí | No | No | Sí |

Después de editar el archivo: `php artisan db:seed --class=RolesAndPermissionsSeeder`. Los roles de un usuario
se cambian con `App\Services\Auth\RoleService`, que lo deja auditado.

## Rutas

| Web | Para qué | Permiso |
|---|---|---|
| `/login`, `POST /logout` | Sesión | — |
| `/clients…` | CRUD de clientes | `clients.view`, `create`, `update`, `delete` |
| `/audit`, `/audit/{id}` | Consulta de auditoría | `audit.view` |
| `/account/password` | Cambiar contraseña | sesión |
| `/account/devices` | Ver y cerrar sesiones propias | sesión |

La API está documentada en [`docs/api/openapi.json`](docs/api/openapi.json) y
[`docs/api/contrato-movil.md`](docs/api/contrato-movil.md). Listado completo: `php artisan route:list`.

## Tablas

| Tabla | Contenido |
|---|---|
| `users` | Usuarios, con `status`, `token_version` y `last_login_at` |
| `auth_sessions`, `refresh_tokens` | Dispositivos con sesión iniciada; del refresh token solo se guarda el hash |
| `sessions` | Sesión HTTP de Laravel (CSRF y mensajes). No autentica. |
| `activity_log` | Auditoría: quién, qué, valores, sesión, IP y petición |
| `roles`, `permissions` y sus pivotes | spatie/laravel-permission |
| `clients` | Clientes de ejemplo, con borrado lógico |
| `cache`, `jobs` y afines | Infraestructura de Laravel |

## Estructura

```
app/
├── Console/Commands/        # user:create-admin, auth:prune
├── Http/
│   ├── Controllers/         # web; Api/V1 para la API
│   ├── Middleware/          # JwtAuthenticate, SecurityHeaders, EnsureRequestId
│   ├── Requests/            # la validación, compartida por web y API
│   └── Resources/           # campos que salen por la API
├── Models/
├── Services/Auth/           # login, tokens, cuenta y roles: la lógica común
└── Support/                 # auditoría, errores de la API, log de seguridad
config/{access,jwt,cors}.php
docs/{api,seguridad}/
public/{css,js}/             # estáticos propios, compatibles con la CSP
```

## Decisiones de seguridad

- **Un núcleo, dos transportes.** La web usa cookies HttpOnly (con CSRF); la API usa cabeceras e ignora las cookies.
- **La renovación ocurre dentro del middleware.** No hay ruta de refresh. Access token de 15 min; la sesión
  caduca a los 7 días sin uso y siempre a los 30.
- **Cada refresh token sirve una vez.** Hay 20 s de margen para peticiones simultáneas; si reaparece después,
  se revoca la sesión entera.
- **El JWT solo identifica.** Roles, permisos y estado de la sesión se comprueban en la base en cada petición.
- **Cambiar la contraseña o desactivar un usuario cierra sus sesiones**, siempre que se guarde a través del modelo.
- **La auditoría no se modifica desde la aplicación** y se conserva 365 días. Quien acceda directamente a la base
  sí puede alterarla.
- **CSP sin `unsafe-inline`:** no añadas estilos ni scripts en línea en las vistas.
- **Límites:** login 5/min por correo e IP, 15/h por correo (permite a un tercero bloquear una cuenta conocida)
  y 30/min por IP; cambio de contraseña 5/min; API 120/min por usuario.

Al escribir código: modifica los datos a través de los modelos (`query()->update()`, `DB::table()` e `insert()`
no se auditan), registra en `enforceMorphMap` cada modelo auditado y protege cada ruta nueva: un test falla si
no tiene `jwt` y `permission:*`.

## Tareas programadas

`auth:prune` (tokens vencidos y sesiones terminadas hace más de 90 días) y `activitylog:clean` corren a diario.
El servidor debe ejecutar `php artisan schedule:run` cada minuto (cron o Programador de tareas).

## Lista de producción

- [ ] `APP_ENV=production` y `APP_DEBUG=false`.
- [ ] HTTPS y `SESSION_SECURE_COOKIE=true`.
- [ ] `JWT_SECRET` propio de ese entorno y distinto de `APP_KEY`.
- [ ] Base de datos propia, con un usuario que no sea `root` y con contraseña, sin acceso desde internet.
- [ ] La raíz web es `public/`, nunca la carpeta del proyecto (quedaría expuesto el `.env`).
- [ ] `expose_php=Off` en PHP y `server_tokens off` en nginx.
- [ ] Si hay proxy o balanceador, `trustProxies` **solo con sus IP reales**, en `bootstrap/app.php`:
      `$middleware->trustProxies(at: ['10.0.0.10']);`. Sin eso no se emite HSTS y la auditoría guarda la IP del
      proxy. Con `'*'`, cualquiera puede falsificar su IP.
- [ ] Cabeceras de seguridad para los archivos de `public/` configuradas en el servidor web: no pasan por Laravel.
- [ ] No añadir `preload` a HSTS sin confirmar que todos los subdominios usan HTTPS: revertirlo tarda meses.
- [ ] `schedule:run` programado.
- [ ] `php artisan migrate --force` y `php artisan db:seed --force` (en producción solo crea roles).
- [ ] Los proxies y registros no guardan `Authorization`, `X-Refresh-Token` ni `X-New-*`.

## Tests y CI

```bash
php artisan test          # SQLite en memoria: no toca la base de desarrollo
vendor/bin/pint --test
composer audit
npm audit
```

GitHub Actions (`.github/workflows/ci.yml`) ejecuta lo mismo en cada cambio y cada lunes.

`docker-compose.yml` levanta PostgreSQL, solo accesible en local. Hoy no se usa.

## Pendiente

- Conectar con las tablas del sistema actual. Hay un primer intento con `tb_usuario` en la rama
  `feature/conexion-tb-usuario`, anterior a las fases 4 a 7.
- Ajustar la matriz de roles y convertir en permisos las validaciones por id de usuario del sistema actual.
- Gestión de usuarios (alta, roles, desactivación y recuperación de contraseña).
