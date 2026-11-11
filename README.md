# PlaniFix

Aplicación web para planificar las sesiones de entrenamiento de un centro deportivo.

Los entrenadores preparan las sesiones de sus alumnos a partir de un **catálogo común de ejercicios**, que solo mantiene
el coordinador. Los alumnos se obtienen de las carpetas de **kDrive** (Infomaniak kSuite) donde el centro ya guarda el
Excel de cada uno.

> Proyecto final del ciclo de Desarrollo de Aplicaciones Web (DAW).

## Funcionalidades

| Módulo | Quién | Qué permite |
|---|---|---|
| Acceso | Todos | Inicio de sesión. No hay registro público: las cuentas las crea el coordinador. |
| Mi perfil | Todos | Cambiar el nombre, el email y la contraseña. |
| Ejercicios | Todos | Consultar el catálogo con búsqueda en directo y filtros por categoría y tipo de trabajo. |
| | Coordinador | Crear, editar y eliminar ejercicios, e importarlos desde Excel. |
| Alumnos | Todos | Ver los alumnos de cada entrenador (activos y los que ya no entrenan) y sincronizarlos con kDrive. |
| Entrenadores | Coordinador | Dar de alta entrenadores y vincular cada uno a su carpeta de kDrive. |

En desarrollo: **planificación de sesiones** y escritura en el Excel de cada alumno.

## Tecnologías

- **Backend:** PHP 8.2, Laravel 12, PhpSpreadsheet.
- **Base de datos:** MariaDB / MySQL.
- **Frontend:** Blade, Bootstrap 5.3 (Sass), Vite.
- **Tests:** Pest. **Estilo de código:** Laravel Pint.
- **Gestor de paquetes JavaScript:** pnpm (**no se usa npm**).

## Requisitos

- [XAMPP](https://www.apachefriends.org/) (Apache + MariaDB + PHP 8.2 o superior) u otro servidor equivalente.
- [Composer](https://getcomposer.org/) 2.
- [Node.js](https://nodejs.org/) 20 o superior y [pnpm](https://pnpm.io/).
- Extensiones de PHP: además de las habituales de Laravel, **`gd`** y **`zip`** (las necesita PhpSpreadsheet).
  Puedes ver cuáles tienes con `php -m`.
- Para sincronizar alumnos: una cuenta de kDrive y un **token de su API**.

## Instalación (Windows + XAMPP)

### 1. Activar las extensiones de PHP

En el `php.ini` de XAMPP (`xampp\php\php.ini`), quita el `;` del principio de estas líneas si lo tienen:

```ini
extension=gd
extension=zip
```

Reinicia Apache desde el panel de XAMPP.

### 2. Descargar el proyecto e instalar las dependencias

```bash
git clone <url-del-repositorio> PlaniFix
cd PlaniFix
composer install
pnpm install
```

### 3. Crear las bases de datos

En phpMyAdmin (o desde la consola de MariaDB) crea dos bases de datos con el cotejamiento `utf8mb4_unicode_ci`:

```sql
CREATE DATABASE planifix CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE planifix_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

- `planifix` es la base de datos de la aplicación.
- `planifix_test` es solo para los tests, que **la vacían en cada ejecución**. No la uses para otra cosa.

### 4. Configurar el archivo `.env`

```bash
copy .env.example .env
php artisan key:generate
```

Edita el `.env` y rellena:

| Variable | Qué poner |
|---|---|
| `APP_URL` | La dirección de la aplicación, por ejemplo `http://planifix.localhost` (ver paso 7). |
| `DB_*` | Los datos de conexión a MariaDB. Con XAMPP suele bastar con `DB_USERNAME=root` y `DB_PASSWORD` vacío. |
| `ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD` | Los datos de la cuenta del coordinador, que se crea en el paso 5. |
| `KDRIVE_*` | La conexión con kDrive (ver [Conexión con kDrive](#conexión-con-kdrive)). |

> El `.env` contiene contraseñas y el token de kDrive: **nunca** se sube al repositorio (ya está en `.gitignore`).

### 5. Crear las tablas y los datos iniciales

```bash
php artisan migrate --seed
```

Crea las tablas, las categorías de ejercicios y la cuenta del coordinador con los datos `ADMIN_*` del `.env`.

### 6. Compilar los estilos y el JavaScript

```bash
pnpm build
```

Genera los archivos en `public/build`. Hay que repetirlo cada vez que cambie el color de la marca (ver más abajo).

### 7. Configurar Apache

Añade un *virtual host* al final de `xampp\apache\conf\extra\httpd-vhosts.conf`, cambiando la ruta por la de tu equipo:

```apache
<VirtualHost *:80>
    ServerName planifix.localhost
    DocumentRoot "C:/ruta/a/PlaniFix/public"

    <Directory "C:/ruta/a/PlaniFix/public">
        Options FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

> ⚠️ **Seguridad:** `DocumentRoot` debe apuntar a la carpeta **`public`**, nunca a la raíz del proyecto.
> Si apunta a la raíz, cualquiera puede descargar el `.env` (con las contraseñas y el token de kDrive) desde el navegador.
> Por la misma razón, no se pone `Indexes` en `Options`: así Apache no muestra el listado de archivos de las carpetas.

Reinicia Apache y abre `http://planifix.localhost`. Los navegadores actuales llevan las direcciones `*.localhost` al propio
equipo. Si el tuyo no lo hace, añade `127.0.0.1 planifix.localhost` al archivo
`C:\Windows\System32\drivers\etc\hosts`.

Entra con el email y la contraseña del coordinador (`ADMIN_EMAIL` y `ADMIN_PASSWORD`).

## Conexión con kDrive

PlaniFix **lee** la estructura de carpetas de kDrive para conocer los alumnos de cada entrenador:

```
Carpeta raíz de sesiones          ← KDRIVE_ALUMNOS_FOLDER_ID
├── SESIONES ANA                  ← carpeta de un entrenador (su nombre contiene "SESIONES")
│   ├── Alumno 1                  ← carpeta de un alumno (activo)
│   ├── Alumno 2
│   └── _YA NO ENTRENAN           ← alumnos archivados
│       └── Alumno 3
├── SESIONES LUIS
│   └── ...
└── OTRA CARPETA                  ← se ignora (no contiene "SESIONES")
```

| Variable | Dónde se obtiene |
|---|---|
| `KDRIVE_API_TOKEN` | En el Manager de Infomaniak, en el apartado de **tokens de API**: crea uno con acceso a **kDrive**. |
| `KDRIVE_ID` | El número que aparece en la dirección de kDrive en el navegador: `.../app/drive/<KDRIVE_ID>/files/...` |
| `KDRIVE_ALUMNOS_FOLDER_ID` | Abre la carpeta raíz de sesiones en kDrive: es el último número de la dirección. |

El texto que identifica las carpetas de los entrenadores (`SESIONES`) y los nombres de las carpetas de archivados se
configuran en `config/services.php` (bloque `kdrive`).

Una vez configurado:

1. En **Entrenadores**, da de alta a cada entrenador y elige su carpeta de kDrive.
2. En **Alumnos**, pulsa **Sincronizar con kDrive**. La sincronización solo se hace cuando se pulsa el botón, nunca de forma automática.

## Imagen del centro (opcional)

Sin configurar nada, PlaniFix usa su propio logo y un color neutro. Para usar los del centro:

1. Crea la carpeta `public/marca/` y copia en ella las imágenes. Esta carpeta **no se sube al repositorio**.
2. Indica en el `.env` el nombre y las rutas, relativas a `public/`:

   ```ini
   MARCA_NOMBRE="Nombre del centro"
   MARCA_LOGO=marca/logo.png              # barra de navegación
   MARCA_LOGO_ACCESO=marca/logo-acceso.png # pantalla de inicio de sesión
   MARCA_FAVICON=marca/favicon-32.png      # icono de la pestaña (32×32)
   MARCA_ICONO_APP=marca/icono-180.png     # icono al añadirla a la pantalla de inicio (180×180)
   VITE_MARCA_COLOR_PRIMARIO="#1a73e8"
   ```

3. Ejecuta `pnpm build` para aplicar el color.

> El color tiene que ir **entre comillas**. Sin ellas, el `.env` toma todo lo que va detrás de `#` como un comentario,
> y el color se ignora.
> Si una imagen no existe, se usa la de PlaniFix en su lugar. Si el color no es un hexadecimal válido, se usa el neutro.

## Importar el catálogo de ejercicios

El coordinador puede cargar muchos ejercicios de una vez desde un Excel:

```bash
php artisan ejercicios:importar ruta/al/archivo.xlsx --simular   # comprueba el archivo sin guardar nada
php artisan ejercicios:importar ruta/al/archivo.xlsx             # importa
```

El archivo debe tener dos hojas, con los títulos en la fila 1:

| Hoja | Columnas |
|---|---|
| `Ejercicios` | A Nº · B Nombre original · C Nombre final · D ¿Incluir? (Sí/No) |
| `Clasificación` | A Nº · B Ejercicio · C Categoría · D Tipo de trabajo |

- Se comprueba **todo el archivo antes de guardar**: si hay algún error, no se importa nada y se muestran todos los errores juntos.
- Los ejercicios que ya existen (con el mismo nombre) se saltan.

## Desarrollo

```bash
pnpm dev          # Vite con recarga automática al cambiar estilos o vistas
php artisan test  # tests (usan la base de datos planifix_test)
vendor/bin/pint   # formatea el código PHP
```

Con `pnpm dev` en marcha, la primera carga de cada página tarda unos segundos mientras se compila Bootstrap.
Si no vas a tocar estilos, usa `pnpm build`.

## Puesta en producción

En el equipo del centro:

```ini
APP_ENV=production
APP_DEBUG=false
```

```bash
composer install --no-dev --optimize-autoloader
pnpm build
php artisan migrate --force
php artisan optimize
```

- `APP_DEBUG=false` evita que los errores muestren datos internos.
- `php artisan optimize` guarda en caché la configuración, las rutas y las vistas. Hay que repetirlo tras cada actualización del código o del `.env`.
