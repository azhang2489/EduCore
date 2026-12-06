# EduCore

Prototipo PHP/MySQL de gestión académica con inicio y cierre de sesión, autorización por rol, gestión de estudiantes/cursos y calificaciones.

## Requisitos

- PHP 8.1 o superior con las extensiones `pdo` y `pdo_mysql` habilitadas.
- MySQL 8 o MariaDB 10.4 o superior.
- Apache (incluido en XAMPP/LAMPP).

## Instalación en XAMPP/LAMPP

1. Inicia Apache y MySQL.
2. Importa `database/schema.sql` desde phpMyAdmin o desde la terminal MySQL. **El script recrea las tablas EduCore y borra los datos previos de esas tablas.**
3. Si el usuario/contraseña MySQL no son `root`/vacío, configura las variables `EDUCORE_DB_HOST`, `EDUCORE_DB_NAME`, `EDUCORE_DB_USER` y `EDUCORE_DB_PASSWORD`, o modifica los valores predeterminados en `config/database.php`.
4. Desde la carpeta del proyecto, ejecuta `php database/rehash_demo_passwords.php` para asignar un hash bcrypt único a cada cuenta de demostración. La contraseña de acceso compartida no cambia.
5. Abre `http://localhost/EduCore/`.

Para recrear o actualizar la base de datos, respalda primero los datos que quieras conservar, vuelve a importar `database/schema.sql` y ejecuta nuevamente el script de hashes. No hace falta importar archivos SQL adicionales: el esquema contiene tablas, facultades, carreras válidas, materias por año y requisitos curriculares.

Si ya tienes una base instalada y quieres conservar sus datos, aplica una sola vez `database/migrations/20261203_lock_enrollments_per_period.sql`; añade el control de confirmación de matrículas sin borrar información.

El catálogo contiene 61 materias de Ingeniería de Sistemas, 55 de Ingeniería de Software, 63 de Ingeniería Civil y 49 de Saneamiento y Ambiente, ordenadas por año y período. Los cursos ofertados siguen siendo secciones con docente y cupo: se vinculan a materias del plan desde **Cursos**. Una materia vinculada exige prerrequisitos completados y correquisitos matriculados simultáneamente; los requisitos externos requieren verificación administrativa.

Las matrículas están en la sección **Matrículas**, separadas de las fichas de estudiantes. El período inicia cerrado y solo el Administrador de Sistema puede abrirlo o cerrarlo; el servidor impide guardar matrículas mientras esté cerrado. Cada estudiante puede añadir hasta seis cursos por período, de forma individual o por bloque semestral. Antes de guardar se pide confirmación; tras confirmar, no se puede cambiar ni retirar la matrícula durante ese período. Al abrirse un nuevo período, las matrículas anteriores se conservan y no se pueden retirar. Los bloques se ofrecen solo si todas las materias pendientes tienen una oferta con cupo en el turno elegido y se cumplen los requisitos; en Ingeniería de Software, Ingeniería de Sistemas e Ingeniería Civil se consideran las primeras seis materias del semestre. Cada oferta indica su jornada **Diurna** o **Nocturna**, que se configura desde **Cursos**.

El código de cada estudiante se genera automáticamente a partir de su identificador, con el formato `EST-00000001`; no se solicita ni se modifica manualmente.

## Cuentas de demostración

El esquema crea cuentas de demostración para varios perfiles. Para probar el acceso administrativo, usa `maria.cedeno@educore.edu` con la contraseña `EduCore2026!`. Las demás cuentas se encuentran en los datos de demostración de `database/schema.sql`; no se enumeran aquí.

Los datos de demostración incluyen cuentas para Ingeniería de Software e Ingeniería de Sistemas; Ingeniería Civil y Saneamiento y Ambiente quedan con sus planes cargados, sin docentes ni cursos ofertados inventados.

## Facultades y carreras

El catálogo incluye **Facultad de Sistemas y Computación** (Ingeniería de Software e Ingeniería de Sistemas) y **Facultad de Ingeniería Civil** (Ingeniería Civil y Licenciatura en Saneamiento y Ambiente). El módulo **Facultades**, visible únicamente para el Administrador de Sistema y la Secretaria, muestra las carreras registradas y sus cantidades de cursos y estudiantes activos.

## Horarios y calificaciones

- Docentes y estudiantes tienen el módulo **Mi horario**, que ordena las clases por día y hora; para estudiantes se limita a sus matrículas y muestra docente, aula y enlace a notas.
- Docentes y estudiantes consultan las calificaciones agrupadas primero por materia.
- Docentes y Administradores de Sistema gestionan calificaciones en una tabla por materia: pueden añadir evaluaciones para los estudiantes matriculados, renombrarlas o eliminarlas con sus notas, y actualizar las notas. Las matrículas nuevas reciben las evaluaciones vigentes de la materia.
- Coordinadores y Secretarias consultan las calificaciones agrupadas primero por estudiante y luego por materia, sin modificarlas.

## Permisos

- **Administrador de Sistema:** acceso total; puede crear, modificar, desactivar y eliminar usuarios; consultar roles, aprobar solicitudes, abrir o cerrar el período de matrícula y gestionar todas las calificaciones.
- **Secretaria:** lectura de los módulos permitidos, incluida la vista de facultades; no puede realizar acciones de escritura.
- **Coordinador de Carrera:** CRUD de estudiantes y cursos limitados a su carrera y consulta las matrículas de su carrera; no tiene acceso a **Usuarios y roles**.
- **Docente:** consulta únicamente los cursos que imparte y gestiona las evaluaciones y notas solo de sus cursos; no puede crear estudiantes ni editar cursos.
- **Estudiante:** consulta sus cursos y calificaciones; puede gestionar sus matrículas desde **Matrículas** únicamente mientras el Administrador de Sistema mantenga abierto el período.

El registro de cuentas está cerrado al público. Las solicitudes de coordinadores no crean credenciales: un Administrador de Sistema debe aprobarlas y registrar la cuenta con una contraseña temporal.

Los roles se consultan desde el directorio, pero no se pueden crear ni modificar en la aplicación. Se puede eliminar un rol personalizado únicamente si no tiene usuarios asignados; los roles base no se pueden eliminar.

## Notas de seguridad implementadas

PDO con consultas preparadas, `password_hash()`/`password_verify()`, regeneración y expiración por inactividad de sesión, aviso de intentos restantes y bloqueo temporal tras cinco intentos de acceso por correo o IP, tokens CSRF en las operaciones POST, escape HTML, validación de propiedad/alcance por carrera, auditoría de cambios y cabeceras CSP/X-Frame-Options/X-Content-Type-Options/no-store. HSTS solo se envía bajo HTTPS. Para uso fuera de una máquina local, activa HTTPS y establece credenciales de base de datos seguras mediante variables de entorno. Las cuentas incluidas para demostración usan una contraseña común y deben cambiarse antes de publicar la aplicación.
