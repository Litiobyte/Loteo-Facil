# Loteo Fácil

Aplicación Laravel para la administración de comunidades de loteo: propietarios,
lotes y acciones, gastos y distribución, generación de cobros, recaudaciones,
estados de cuenta, comunicaciones por correo e importaciones financieras históricas.

## Stack

- Laravel 13 / PHP 8.3
- Filament 5 (dos paneles: admin y propietario) con Livewire
- Spatie Laravel Permission (roles y permisos)
- Tailwind CSS 4 + Vite
- PHPUnit 12, Pint (formato), Laravel Boost (asistente de desarrollo)
- SQLite por defecto para desarrollo; MySQL en producción
- `Brick\Math` para aritmética decimal exacta en dinero y superficies

## Preparación local

Forma rápida (equivalente a los pasos manuales):

```bash
composer setup
```

Pasos manuales:

1. Instalar dependencias e inicializar entorno:

   ```bash
   composer install
   npm install
   cp .env.example .env
   php artisan key:generate
   ```

2. Ejecutar migraciones y seeders:

   ```bash
   php artisan migrate --seed
   ```

   Instalación limpia desde cero (recrea la base y carga solo catálogos base:
   regiones, categorías de gasto y tipos de documento, sin datos demo):

   ```bash
   php artisan migrate:fresh --seed --seeder=CleanInstallSeeder --force
   ```

   > `CleanInstallSeeder` y `DatabaseSeeder` (datos de demostración) son solo para
   > desarrollo. Nunca ejecutarlos en producción.

## Ejecutar en desarrollo

Levanta servidor, worker de cola, logs en vivo y Vite en una sola terminal:

```bash
composer dev        # Linux/macOS
composer dev:win    # Windows (sin Pail)
```

Alternativa manual:

```bash
php artisan serve
php artisan queue:listen --tries=1 --timeout=0   # worker de cola en otra terminal
npm run dev
```

## Accesos iniciales

- Panel admin: `http://127.0.0.1:8000/admin`
- Panel propietario: `http://127.0.0.1:8000/propietario`
- Endpoint de salud: `http://127.0.0.1:8000/health`

Usuarios de demostración (contraseña `password` en todos los casos):

- Super Admin: `superadmin@loteofacil.cl`
- Admin: `admin@loteofacil.cl`
- Propietario (solo panel propietario): `propietario@loteofacil.cl`

En producción el superadmin se crea con `php artisan app:create-super-admin`
(no usa seeders ni contraseñas de prueba).

## Roles y paneles

| Rol | `/admin` | `/propietario` |
| --- | --- | --- |
| `super_admin` | ✔ (acceso total, incluida gestión de `admin`) | ✖ |
| `admin` | ✔ (gestiona solo usuarios `propietario`) | ✖ |
| `propietario` | ✖ | ✔ (solo lectura, datos propios) |

## Estructura del proyecto

La lógica de negocio vive en servicios de dominio (`app/Domain`), no en
controladores ni recursos Filament:

| Módulo | Responsabilidad |
| --- | --- |
| `app/Domain/Owners` | Comunidad, propietarios, configuración de modalidad, tenencias de acciones |
| `app/Domain/Expenses` | Gastos, distribución, generación de cobros |
| `app/Domain/Charges` | Cobros a propietarios |
| `app/Domain/Collections` | Recaudaciones y aplicación de pagos |
| `app/Domain/Balances` | Saldos por propietario |
| `app/Domain/Statements` | Estados de cuenta |
| `app/Domain/Accounting` | Snapshot contable |
| `app/Domain/Communications` | Comunicados, cobranzas, seguimiento de aperturas |
| `app/Domain/Documents` | Documentos (storage local o Cloudflare R2/S3) |
| `app/Domain/Maps` | Lotes y mapas |
| `app/Domain/Imports` | Importaciones financieras históricas |
| `app/Domain/Users` | Usuarios y roles |

Otros puntos de entrada:

- Paneles Filament: `app/Providers/Filament/{AdminPanelProvider,OwnerPanelProvider}.php`
- Recursos admin: `app/Filament/`
- Comandos: `app/Console/` (`app:create-super-admin`, `communications:prune-tracking`, `communications:recover-jobs`)
- Configuración relevante en `.env.example`: `COMMUNICATIONS_*`, `MAP_*`, `R2_*`/`AWS_*`, `PRIVATE_STORAGE`

### Modalidad de distribución

La comunidad (`CommunitySetting`) soporta tres modalidades: `lots` (predeterminada),
`shares` y `mixed`. Cambiar de modalidad habilita criterios de distribución y ajusta
la navegación; nunca borra datos ni recalcula cobros emitidos. La aritmética usa
decimales exactos y los cobros guardan un snapshot de la base utilizada
(`PartnerCharge.distribution_snapshot`).

## Pruebas

Suite completa:

```bash
composer test
```

Subconjunto enfocado (recomendado durante cambios):

```bash
php artisan test --compact tests/Feature/NombreDeTest.php
```

- Suite completa en SQLite; hay QA adicional sobre MySQL real para migraciones y
  concurrencia (`MysqlConcurrencyQaTest`, se omite fuera de MySQL).
- La integración de comunicaciones usa transportes de correo simulados.

Formato de código tras modificar PHP:

```bash
vendor/bin/pint --dirty
```

## Documentación adicional

- `docs/IMPORTACION_FINANCIERA_PROGRESS.md` — fuente de verdad del módulo de
  importaciones financieras históricas (consultar antes y actualizar después de
  cada bloque de trabajo en ese módulo).
- `docs/ADMINISTRACION_LOTES_ACCIONES.md` — funcionalidad de modalidades
  `lots/shares/mixed`, operación de acciones y criterios de distribución.
- `docs/COMUNICACIONES.md` — comunicados y cobranzas por correo, bienvenida,
  recuperación de contraseña, seguimiento de aperturas y configuración operativa.
- `docs/diagrama-entidad-relacion.md` — modelo de datos.
- `docs/implementacion-capa-servicios-dominio.md` — arquitectura de servicios.
- `docs/design-system.md` — sistema de diseño.
- `docs/DOCUMENT_MANAGEMENT_PLAN.md` — gestión documental.

## Despliegue (Coolify)

El `Dockerfile` compila assets e instala dependencias, pero **no ejecuta
migraciones ni seeders**; esos comandos se ejecutan dentro del contenedor, en
`/var/www`, después del despliegue. Notas clave:

- Base MySQL persistente y externa al contenedor; conservar la misma `APP_KEY`.
- Instalación nueva: `migrate --force`, `db:seed --class=RegionSeeder --force`,
  `app:create-super-admin`, `storage:link`, `optimize`.
- Actualización: hook post-despliegue con
  `cd /var/www && php artisan migrate --force && php artisan storage:link && php artisan optimize`.
- **Nunca** usar `migrate:fresh`, `migrate:refresh`, `db:wipe` ni ejecutar seeders
  de demostración en producción. Respaldar base y archivos antes de actualizar.
- Mantener `QUEUE_CONNECTION=database` con worker activo
  (`php artisan queue:work --sleep=3 --timeout=60`) y `MAIL_MAILER=log` solo para
  desarrollo, no entrega correos reales.
