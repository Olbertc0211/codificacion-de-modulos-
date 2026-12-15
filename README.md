# Suplementor

Aplicación web académica para consultar suplementos deportivos, calcular una referencia general de IMC para adultos, explorar productos y realizar ventas. Los administradores pueden gestionar productos, existencias, usuarios y reportes. La página se conecta a una API Laravel 13 protegida con Sanctum.

> **Para ejecutar el proyecto:** Laravel necesita PHP 8.3+ y Composer 2. En este equipo se configuró PHP 8.5 por separado y se conservó XAMPP para Apache y MySQL. El instalador guiado prepara dependencias, configuración, base de datos y cuenta administradora; consulta [`laravel-backend/README.md`](laravel-backend/README.md).

## Tecnologías

- HTML5, CSS3 y JavaScript.
- PHP con extensión MySQLi.
- MySQL/MariaDB.
- XAMPP para desarrollo local.
- Git para control de versiones.
- Laravel 13 / Sanctum para el backend nuevo (PHP 8.3+ y Composer).

## Requisitos

- XAMPP con Apache, MySQL y PHP.
- MySQL Workbench para administrar las bases de datos (no se requiere phpMyAdmin).
- Un navegador web.
- Git, si se requiere trabajar con historial de versiones.
- Para el backend Laravel conectado al front-end: PHP 8.3+ y Composer 2. El PHP 8.0 incluido en este XAMPP no cumple ese requisito.

## Backend PHP nativo anterior

El backend PHP nativo de la raíz (`api.php`, `conexion.php` y `app/`) se conserva como referencia histórica. La página actual **no lo usa**; utiliza `laravel-backend/`.

## Preparar y ejecutar Laravel

Sigue [`laravel-backend/README.md`](laravel-backend/README.md): instala PHP 8.3+ y Composer, crea `suplementor_laravel` desde MySQL Workbench, ejecuta `scripts/Install-Suplementor.ps1` y arranca Laravel con `php artisan serve`. Inicia Apache y MySQL desde XAMPP y abre `http://localhost/suplementor/index.html`. La base original `suplementor` no se modifica. No se necesita phpMyAdmin.

## Estructura actual

```text
suplementor/
├── api.php                 # Punto de entrada de la API
├── conexion.php            # Conexión MySQLi
├── login.php               # Inicio de sesión del backend PHP histórico
├── cerrar_sesion.php       # Cierre de sesión del backend PHP histórico
├── crear_usuario.php       # Alta inicial del backend PHP histórico
├── panel.php               # Panel del backend PHP histórico
├── index.html              # Interfaz pública
├── script.js               # Interacciones del front-end
├── estilo.css              # Estilos y diseño responsive
├── base_de_datos.sql       # Esquema de la base de datos original
├── laravel-backend/        # API Laravel 13 consumida por la página
│   ├── app/                # Controladores, middleware y modelos Eloquent
│   ├── routes/api.php      # Rutas protegidas con Sanctum y permisos
│   ├── database/migrations/# Esquema para suplementor_laravel
│   └── scripts/            # Instalador guiado para Windows
└── docs/
    ├── API.md              # Referencia de endpoints
    ├── ARQUITECTURA.md     # Estructura actual y propuesta de evolución
    ├── ENTREGA-PROFESOR.md # Síntesis formal del trabajo
    ├── PRUEBAS-FRONTEND.md # Casos de prueba y ambiente de ejecución
    └── suplementor-front-end.side # Suite importable en Selenium IDE
```

## API

La API Laravel ofrece rutas `/api/...` y autenticación bearer Sanctum. El front-end permite registro de clientes, perfil editable, checkout en sandbox de Mercado Pago, cálculo local del costo de envío y seguimiento manual del pedido. La calculadora IMC muestra una referencia general solo para adultos y usa su categoría para orientar una meta inicial: subir masa muscular si está bajo, explorar si está en rango o consultar orientación profesional si está alto y se busca bajar grasa. Si se elige subir masa muscular, muestra proteína Whey/creatina disponibles como opciones para explorar, no como tratamiento. El resultado no diagnostica ni determina la necesidad de suplementos; no hay sugerencia de producto para bajar de peso. El cliente decide si agrega algo al carrito o solo consulta, sin obligación de compra. Consulta [`docs/API.md`](docs/API.md) y [`laravel-backend/README.md`](laravel-backend/README.md).

## Seguridad y límites conocidos

- Las consultas de la API usan sentencias preparadas en las operaciones con parámetros.
- Las contraseñas de usuarios se almacenan con `password_hash()` y se verifican con `password_verify()`.
- El backend PHP histórico autentica con sesiones. La página actual usa tokens Sanctum guardados temporalmente por pestaña en `sessionStorage`.
- La configuración incluida es solo para el entorno de desarrollo local. El instalador genera una contraseña aleatoria; no se incluyen credenciales de administrador fijas.
- El registro público crea exclusivamente cuentas de cliente y limita los intentos por minuto. Solo un administrador autenticado puede crear cuentas con otros roles; el primer administrador se configura con el instalador de Laravel.
- Cada usuario puede cambiar su contraseña desde **Mi cuenta**; al hacerlo, se revocan sus sesiones activas y debe iniciar sesión nuevamente.
- Desde **Mi cuenta**, los clientes pueden editar su nombre y teléfono. Los cambios de correo exigen contraseña actual, confirmación por enlace en SMTP y revocan los tokens antiguos al verificarse.
- La calculadora IMC realiza el cálculo local para adultos y no guarda los datos ingresados. La categoría orienta una meta inicial, pero no es diagnóstico ni basta para recomendar un suplemento. Para subir masa muscular muestra proteína/creatina disponibles como opciones; para bajar grasa no promociona suplementos para adelgazar y sugiere orientación profesional. No se agrega nada al carrito sin acción del cliente. Los menores de 18 años deben recibir una evaluación distinta.
- El administrador puede bloquear/reactivar clientes (se revocan sus sesiones) y eliminar solo cuentas sin pedidos; el historial de ventas se conserva.
- El pago real de prueba se inicia en el checkout hospedado de Mercado Pago sandbox y se verifica del lado del servidor. Para una presentación local sin credenciales, `SUPLEMENTOR_DEMO_PAYMENTS=true` habilita simulaciones claramente identificadas, sin cobro ni cambio neto de inventario; solo funciona con Laravel en `local` o `testing` y está apagado por defecto. Consulta [`laravel-backend/README.md`](laravel-backend/README.md) para usar cada modo.
- El costo de envío se configura mediante `SUPLEMENTOR_DELIVERY_FEE`. Los estados de preparación, envío y entrega los actualiza un administrador; no hay integración con transportadora ni rastreo real.
- Los pedidos reservan stock al iniciar el pago. Los pedidos pendientes que el cliente abandone deben cancelarse desde Reportes para liberar existencias. Este flujo sandbox no sustituye webhooks, expiración automática de reservas ni conciliación requeridos en producción.
- Las recomendaciones por correo son manuales y requieren consentimiento revocable y SMTP configurado. No se envían campañas automáticas.
- Para trabajar localmente se deben iniciar Apache y MySQL en XAMPP y Laravel con `php artisan serve`. Sin Laravel activo, la interfaz no puede consultar ni modificar los datos.

## Control de versiones

El proyecto está versionado con Git. Revisa los cambios antes de publicarlos y agrega solo los archivos de la tarea; no incluyas `.env`, `vendor/`, archivos locales ni datos de prueba:

```powershell
git status --short
git add index.html script.js estilo.css README.md docs/API.md docs/ENTREGA-PROFESOR.md laravel-backend/tests/Feature/ApiTest.php
git diff --cached --check
```

Cada integrante debe registrar únicamente los cambios que haya realizado. No se deben atribuir aportes a otras personas ni compartir credenciales reales en el repositorio.

## Pruebas

Para ejecutar las pruebas de la API, desde `laravel-backend/` ejecuta `php artisan test`. PHPUnit usa SQLite en memoria según `phpunit.xml`. Para recorrer la interfaz, importa `docs/suplementor-front-end.side` en Selenium IDE con Apache y Laravel activos; los casos administrativos pendientes requieren una cuenta y datos de prueba aislados. Los resultados y precondiciones están en [`docs/PRUEBAS-FRONTEND.md`](docs/PRUEBAS-FRONTEND.md).

## Fotos de productos

Inicia sesión con una cuenta administradora y abre **Productos** → **Ver catálogo**. En **Agregar producto**, selecciona una imagen JPG, PNG o WEBP de hasta 5 MB; se mostrará una vista previa antes de guardar. Para cambiar una foto, selecciona una nueva en el formulario del producto y pulsa **Actualizar**. También puedes marcar **Quitar imagen actual** para eliminarla. El backend valida tipo y tamaño, guarda la imagen en `laravel-backend/storage/app/public/productos` y la publica mediante el enlace `laravel-backend/public/storage`; crea ese enlace una vez con `php artisan storage:link` si aún no existe. Solo administradores pueden cargar, reemplazar o quitar imágenes.
