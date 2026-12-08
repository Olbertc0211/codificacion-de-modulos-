# Suplementor API - Laravel

Este es el backend nuevo desarrollado con Laravel 13 y Sanctum. Es un proyecto separado de la aplicación PHP nativa actual: la interfaz web y la API antigua siguen funcionando sin cambios mientras se prepara la actualización de PHP.

## Requisitos

- PHP 8.3 o posterior con `pdo_mysql`, `pdo_sqlite` (para pruebas), `mbstring`, `openssl`, `fileinfo`, `tokenizer`, `xml`, `dom`, `ctype`, `curl` y `zip` habilitados.
- Composer 2.
- MySQL/MariaDB (XAMPP puede usarse como servidor de base de datos).
- MySQL Workbench para conectarse al servidor y crear la base (no se requiere phpMyAdmin).

El XAMPP contiene PHP 8.0.30, que no cumple los requisitos de Laravel. En el equipo de desarrollo se instaló PHP 8.5 aparte en `C:\php85` y se conservó XAMPP para Apache/MySQL. MySQL Workbench es el cliente gráfico; el servicio MySQL de XAMPP debe estar iniciado. No se deben instalar dependencias ignorando los requisitos de PHP.

## Preparar PHP en Windows

1. Descarga PHP 8.3 o posterior, x64 **Non Thread Safe (NTS)**, en formato ZIP desde [Windows PHP Downloads](https://windows.php.net/download/). NTS se usa para ejecutar PHP desde la terminal; Apache/MySQL continúan siendo los de XAMPP.
2. Extrae el ZIP, por ejemplo en `C:\php85`. No sobrescribas ni reemplaces `C:\xampp\php`.
3. En esa carpeta, copia `php.ini-production` a `php.ini`.
4. Edita `php.ini`: configura `extension_dir="C:\php85\ext"` y habilita (quita el `;` inicial) las extensiones `curl`, `fileinfo`, `mbstring`, `openssl`, `pdo_mysql`, `pdo_sqlite` y `zip`. Deja `extension_dir` con una sola definición activa.
5. Agrega `C:\php85` al `Path` de Windows desde **Configuración avanzada del sistema → Variables de entorno**. Cierra y vuelve a abrir PowerShell.
6. Verifica que la terminal esté usando la copia nueva, no la de XAMPP:

   ```powershell
   where.exe php
   php -v
   php -m
   ```

   `php -v` debe indicar 8.3 o superior y `php -m` debe incluir `pdo`, `pdo_mysql`, `pdo_sqlite`, `mbstring`, `openssl`, `dom` y `zip`.
7. Instala Composer 2 desde [getcomposer.org/download](https://getcomposer.org/download/). Durante la instalación, selecciona `C:\php85\php.exe` como ejecutable de PHP. Abre una ventana nueva de PowerShell y valida:

   ```powershell
   composer --version
   ```

Si `where.exe php` muestra `C:\xampp\php\php.exe` antes de `C:\php85\php.exe`, mueve `C:\php85` por encima de XAMPP en el `Path`, o selecciona explícitamente `C:\php85\php.exe` al ejecutar los comandos PHP de Laravel.

## Instalar y ejecutar Laravel

1. Inicia MySQL desde XAMPP. Conserva el backend anterior en la raíz del proyecto; no copies la carpeta pública de Laravel encima de `C:\xampp\htdocs\suplementor`.
2. Inicia el servicio MySQL desde XAMPP. En MySQL Workbench crea una conexión al host `127.0.0.1`, puerto `3306`, usuario `root` y la contraseña local configurada en XAMPP. Abre `database/create-suplementor-laravel.sql` y pulsa el botón del rayo para ejecutarlo. Esto crea la base vacía `suplementor_laravel`; no uses la base antigua `suplementor`, que se conserva sin cambios. El instalador fija `DB_DATABASE=suplementor_laravel`.
3. Abre PowerShell dentro de `C:\xampp\htdocs\suplementor\laravel-backend`.
4. Ejecuta el instalador guiado:

   ```powershell
   .\scripts\Install-Suplementor.ps1
   ```

   Si PowerShell bloquea scripts locales, usa:

   ```powershell
   powershell -ExecutionPolicy Bypass -File .\scripts\Install-Suplementor.ps1
   ```

   El instalador comprueba PHP y extensiones, Composer, instala dependencias, pregunta el correo del administrador y las credenciales locales de MySQL, genera una contraseña administrativa aleatoria y configura `.env`. Luego aplica migraciones y seed, lista rutas y ejecuta pruebas. El seed crea cinco productos de demostración y al administrador. Confirma que `suplementor_laravel` esté vacía antes de continuar.

5. Al finalizar, copia y guarda la contraseña que muestra el instalador. No se puede volver a mostrar y el `.env` no se sube a Git.
6. Crea el enlace público para servir las fotos del catálogo:

   ```powershell
   php artisan storage:link
   ```

   Este paso solo se requiere una vez por instalación.

7. Con XAMPP (Apache y MySQL) iniciado, abre una segunda terminal en `laravel-backend` y ejecuta:

   ```powershell
   php artisan serve
   ```

8. Deja Laravel ejecutándose. La API queda disponible en `http://127.0.0.1:8000/api`. Entra a `http://localhost/suplementor/index.html`: el JavaScript consume la API Laravel para registrar clientes, iniciar sesión, consultar productos, administrar catálogo/inventario/usuarios, pagar en sandbox, consultar pedidos y administrar sus estados. Como Apache y Laravel usan puertos distintos, la API incluye CORS local para `localhost` y `127.0.0.1`.

Para volver a ejecutar el sistema otro día, basta con iniciar Apache y MySQL desde XAMPP y, en `laravel-backend`, ejecutar `php artisan serve`. No vuelvas a correr el instalador si la base ya está configurada. Al actualizar a una versión del proyecto que agregue migraciones, aplica únicamente las pendientes con `php artisan migrate`; nunca uses `migrate:fresh` sobre una base con datos.

Si ya instalaste una versión anterior, guarda una copia de respaldo y ejecuta `php artisan migrate` después de actualizar el código. Las migraciones nuevas agregan campos para pagos, envíos, consentimiento, perfil e imágenes sin borrar las tablas ni los productos existentes.

## Configurar pago de prueba, envío y correo

No compartas estos valores por chat ni los agregues al repositorio. Deben ir únicamente en `laravel-backend/.env`, que está excluido de Git.

### Mercado Pago sandbox

1. Obtén un **Access Token de prueba** desde las credenciales de prueba de tu aplicación en Mercado Pago Developers. No uses credenciales de producción para esta práctica.
2. Edita `.env`:

   ```dotenv
   MERCADOPAGO_ACCESS_TOKEN=TEST-token-de-prueba
   MERCADOPAGO_SANDBOX=true
   FRONTEND_URL=http://localhost/suplementor/index.html
   ```

3. La compra se crea en el backend con precios e inventario consultados desde la base, y abre Checkout Pro hospedado por Mercado Pago. Al regresar, el backend consulta el pago al proveedor y verifica su estado, referencia, moneda y total; no confía únicamente en los parámetros del navegador.

Mercado Pago puede exigir URL de retorno pública/HTTPS según el estado de la cuenta y su configuración. Para probar retornos desde otro equipo o una cuenta restringida, configura `FRONTEND_URL` con una URL HTTPS accesible que sirva esta página. No expongas credenciales de prueba ni de producción.

### Demostración local sin credenciales

Para mostrar el recorrido de compra sin configurar Mercado Pago, activa únicamente en `laravel-backend/.env`:

```dotenv
SUPLEMENTOR_DEMO_PAYMENTS=true
```

El modo requiere `APP_ENV=local` o `APP_ENV=testing`; está apagado por defecto y la API lo rechaza en otros entornos. Al comprar, el navegador ofrece simular aprobación o rechazo. Los pedidos aparecen marcados como `demo_aprobado` o `demo_rechazado`, con referencia `DEMO-`; no se contacta a Mercado Pago, no se cobra y el inventario vuelve a la cantidad previa. Los pedidos simulados no se pueden despachar como pagos reales. Para volver a usar Mercado Pago sandbox, cambia la opción a `false`, configura el token `TEST-` y conserva `MERCADOPAGO_SANDBOX=true`.

### Costo y seguimiento de envío

Configura un valor numérico en pesos colombianos; por ejemplo:

```dotenv
SUPLEMENTOR_DELIVERY_FEE=8000
```

El valor inicial `0` del `.env.example` significa envío gratis; cámbialo si el comercio cobrará domicilio.

El panel permite avanzar manualmente `preparando → enviado → entregado`, y solo después de pago aprobado. No se contrata transportadora ni se generan guías. El inventario se reserva al iniciar el checkout; desde **Reportes** un administrador debe cancelar y liberar pedidos pendientes que no se pagaron.

### Recomendaciones por correo

En `.env`, configura las credenciales SMTP del proveedor que elijas:

```dotenv
MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=servidor-smtp
MAIL_PORT=587
MAIL_USERNAME=usuario-smtp
MAIL_PASSWORD=clave-smtp
MAIL_FROM_ADDRESS=cuenta-verificada@example.com
MAIL_FROM_NAME=Suplementor
```

El modo predeterminado `MAIL_MAILER=log` no envía correos; la API lo bloquea para no confirmar un envío ficticio. Los clientes pueden aceptar o retirar el consentimiento desde **Mi cuenta**. Un administrador puede enviar recomendaciones individuales desde **Usuarios** solo a clientes autorizados. No hay automatización periódica ni integración de pagos por correo.

Después de cambiar `.env`, recarga la configuración y reinicia Laravel:

```powershell
php artisan config:clear
```

Este checkout es para pruebas. Antes de cobros reales se requiere configurar producción de forma deliberada, notificaciones/webhooks firmados, expiración automática de reservas, conciliación y validación del entorno público. No uses esta implementación como confirmación de pago de producción.

## Rutas principales

| Método | Ruta | Acceso |
|---|---|---|
| `GET` | `/api/configuracion/checkout` | Público |
| `POST` | `/api/auth/login` | Público, límite de 5 intentos por minuto |
| `POST` | `/api/auth/register` | Público, crea cliente y límite de 3 intentos por minuto |
| `GET` | `/api/auth/email/verify/{user}` | Enlace firmado enviado al correo nuevo |
| `POST` | `/api/auth/logout` | Token bearer válido |
| `GET` | `/api/auth/me` | Token bearer válido |
| `PUT` | `/api/auth/profile` | Token bearer válido y contraseña actual |
| `PUT` | `/api/auth/recomendaciones` | Token bearer válido |
| `GET` | `/api/productos` | Público |
| `GET` | `/api/productos/destacados` | Público |
| `GET` | `/api/productos/{id}` | Público |
| `POST` | `/api/productos` | Administrador |
| `PUT` | `/api/productos/{id}` | Administrador |
| `DELETE` | `/api/productos/{id}` | Administrador; rechaza productos que aparecen en ventas |
| `PUT` | `/api/inventario/{id}` | Administrador |
| `GET` | `/api/usuarios` | Administrador |
| `POST` | `/api/usuarios` | Administrador |
| `PUT` | `/api/usuarios/{id}/bloqueo` | Administrador; bloquea/reactiva clientes y revoca tokens al bloquear |
| `DELETE` | `/api/usuarios/{id}` | Administrador; solo clientes sin pedidos |
| `GET` | `/api/usuarios/recomendaciones` | Administrador |
| `POST` | `/api/usuarios/{id}/recomendaciones` | Administrador, requiere SMTP y consentimiento |
| `GET` | `/api/ventas` | Administrador |
| `PUT` | `/api/ventas/{id}/envio` | Administrador; pago aprobado |
| `POST` | `/api/ventas/{id}/cancelar` | Administrador; libera inventario pendiente |
| `POST` | `/api/ventas` | Token bearer válido; crea pedido y preferencia de pago |
| `POST` | `/api/ventas/{id}/pago/confirmar` | Cliente propietario o administrador |
| `POST` | `/api/ventas/{id}/pago/actualizar` | Cliente propietario o administrador |
| `GET` | `/api/mis-ventas` | Token bearer válido; solo pedidos propios |

### Ejemplo de autenticación

```http
POST http://127.0.0.1:8000/api/auth/login
Content-Type: application/json
Accept: application/json
```

```json
{
  "correo": "admin@example.com",
  "password": "la-clave-configurada-localmente"
}
```

La respuesta contiene un token Sanctum. El front-end lo conserva solo en `sessionStorage` para la pestaña actual. En las solicitudes protegidas envía:

```http
Authorization: Bearer TOKEN_RECIBIDO
Accept: application/json
```

## Persistencia y compatibilidad de datos

Las migraciones Laravel describen las tablas `usuarios`, `productos`, `ventas` y `detalle_ventas`, además de la tabla de tokens Sanctum administrada por el paquete. Se ejecutan sobre la base vacía `suplementor_laravel`. No modifican ni copian los datos de la base antigua. La migración de información existente debe hacerse como una tarea separada, con respaldo y comprobación de claves y contraseñas.

## Pruebas

Las pruebas de `tests/Feature/ApiTest.php` comprueban registro y consentimiento de clientes, inicio de sesión, permisos, bloqueo y borrado seguro de cuentas, preferencias de pago sandbox, reserva y liberación de inventario y envío de recomendaciones con consentimiento. El seed agrega cinco productos de demostración para que el catálogo no aparezca vacío. Ejecútalas desde `laravel-backend` con `php artisan test`. El repositorio incluye `composer.lock` para instalar las mismas versiones de dependencias con `composer install`.
