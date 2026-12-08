# API web de Suplementor

## API utilizada por la página

La interfaz web (`index.html` y `script.js`) consume la API Laravel 13 en `http://127.0.0.1:8000/api`. La guía de instalación completa, los requisitos de PHP/Composer y las respuestas están en [`laravel-backend/README.md`](../laravel-backend/README.md).

Las rutas protegidas requieren el token bearer que entrega el inicio de sesión:

```http
Authorization: Bearer <token>
Accept: application/json
Content-Type: application/json
```

### Rutas públicas

| Método | Ruta | Función |
|---|---|---|
| `GET` | `/api/configuracion/checkout` | Consultar costo de envío, moneda y si la demostración local está activa. |
| `GET` | `/api/productos/destacados` | Consultar hasta ocho productos disponibles, primero los elegidos como destacados y luego las novedades. |
| `POST` | `/api/auth/login` | Iniciar sesión con correo y contraseña. Límite: 5 intentos por minuto; responde `403` si la cuenta está bloqueada. |
| `POST` | `/api/auth/register` | Crear una cuenta de cliente e iniciar sesión. Límite: 3 intentos por minuto. |
| `GET` | `/api/auth/email/verify/{user}` | Confirmar un cambio de correo con enlace firmado de un solo uso. Revoca tokens anteriores. |
| `GET` | `/api/productos` | Consultar el catálogo y el inventario disponible. |
| `GET` | `/api/productos/{id}` | Consultar un producto. |

El catálogo web permite buscar sin distinguir mayúsculas ni tildes por nombre y descripción, filtrar por precio y disponibilidad, y ordenar por fecha, precio o nombre. Estos filtros se aplican en el navegador sobre los productos recibidos de la API; no requieren cambios de base de datos.

La calculadora IMC del navegador está destinada a adultos: muestra el valor calculado con peso y estatura, la operación aplicada y una categoría descriptiva (bajo, dentro o por encima del intervalo de referencia). Sugiere inicialmente subir masa muscular si el IMC está bajo, explorar el catálogo si está dentro del intervalo, y orientación profesional si está por encima y se busca bajar grasa. El usuario puede cambiar el objetivo a subir masa muscular, bajar grasa o solo explorar. Para subir masa muscular, muestra proteína Whey/creatina disponibles como opciones del catálogo; no promete resultados. No recomienda un producto para bajar de peso basándose en el IMC. La categoría no es un diagnóstico ni determina qué suplemento necesita una persona. El navegador no guarda el peso, la estatura ni el resultado. Las sugerencias no garantizan idoneidad y no agregan productos al carrito: el cliente decide si desea hacerlo, sin compromiso de compra.

Solicitud de registro:

```json
{
  "nombre": "Nombre de ejemplo",
  "correo": "persona@example.com",
  "password": "minimo-ocho-caracteres",
  "password_confirmation": "minimo-ocho-caracteres",
  "acepta_recomendaciones": false
}
```

El correo debe ser único. La aceptación de recomendaciones por correo es opcional; la ruta siempre asigna el rol `Cliente` e ignora cualquier rol enviado por el usuario. La respuesta `201` contiene `token`, `token_type` y `usuario`; la interfaz inicia la sesión automáticamente.

Solicitud de inicio de sesión:

```json
{
  "correo": "admin@example.com",
  "password": "contraseña-configurada-localmente"
}
```

La respuesta incluye `token`, `token_type` y `usuario`. El navegador conserva el token solo durante la sesión de la pestaña y lo elimina al cerrar sesión o al expirar.

### Rutas para cualquier usuario autenticado

| Método | Ruta | Función |
|---|---|---|
| `POST` | `/api/auth/logout` | Revocar el token actual. |
| `GET` | `/api/auth/me` | Consultar la cuenta autenticada. |
| `PUT` | `/api/auth/profile` | Actualizar nombre/teléfono o solicitar cambio de correo; requiere contraseña actual. El correo nuevo se activa al confirmar el enlace firmado enviado por SMTP. |
| `PUT` | `/api/auth/password` | Cambiar la contraseña; requiere la actual y confirmación de la nueva. Revoca las sesiones y pide iniciar de nuevo. |
| `PUT` | `/api/auth/recomendaciones` | Dar o retirar consentimiento para recomendaciones por correo. |
| `POST` | `/api/ventas` | Crear pedido y reservar inventario; usa Mercado Pago sandbox o la demostración local explícita. |
| `POST` | `/api/ventas/{id}/pago/demo` | Simular aprobación/rechazo sin cobro; solo local/testing con la opción activada. |
| `POST` | `/api/ventas/{id}/pago/confirmar` | Verificar el pago consultando la API de Mercado Pago. |
| `POST` | `/api/ventas/{id}/pago/actualizar` | Volver a consultar un pago pendiente registrado. |
| `GET` | `/api/mis-ventas` | Consultar el historial propio con fecha, productos, cantidades, valores y estados de pago/envío. |

El cuerpo de un pedido requiere:

```json
{
  "direccion_envio": "Calle 10 # 20-30",
  "ciudad_envio": "Bogotá",
  "departamento_envio": "Cundinamarca",
  "telefono_envio": "3001234567",
  "productos": [
    { "producto_id": 1, "cantidad": 2 }
  ]
}
```

El servidor vuelve a consultar precios y stock, calcula el envío desde `SUPLEMENTOR_DELIVERY_FEE`, reserva existencias y crea una preferencia de Checkout Pro. Con credenciales de prueba válidas, la respuesta `201` contiene la venta y `url_pago`; la interfaz redirige al sitio hospedado de Mercado Pago. La tarjeta nunca se captura en Suplementor. Para confirmar un pago, el servidor consulta directamente a Mercado Pago y valida el identificador, referencia, moneda y monto. Los pedidos rechazados o cancelados liberan la reserva; las reservas pendientes pueden cancelarse desde reportes.

Como alternativa para una presentación sin credenciales, se puede activar `SUPLEMENTOR_DEMO_PAYMENTS=true` en `.env`. Solo funciona cuando `APP_ENV` es `local` o `testing`; `/configuracion/checkout` informa `modo_demo: true` y la interfaz permite simular aprobación o rechazo. Los pedidos quedan identificados como `demo_aprobado`/`demo_rechazado` y con un identificador `DEMO-`; no se llama a Mercado Pago, no hay cobro, y el inventario vuelve a su cantidad previa. El modo está apagado por defecto y no puede activarse fuera de esos entornos. Para volver al sandbox real, configura `SUPLEMENTOR_DEMO_PAYMENTS=false`, usa credenciales `TEST-` y `MERCADOPAGO_SANDBOX=true`.

### Rutas exclusivas para administradores

| Método | Ruta | Función |
|---|---|---|
| `GET` | `/api/usuarios` | Consultar cuentas, roles y estado de bloqueo; nunca devuelve contraseñas. |
| `POST` | `/api/usuarios` | Crear una cuenta de cliente, empleado, supervisor o administrador. |
| `PUT` | `/api/usuarios/{id}/bloqueo` | Bloquear o reactivar clientes; al bloquear revoca todas sus sesiones. |
| `DELETE` | `/api/usuarios/{id}` | Borrar clientes sin pedidos. Responde `409` si hay historial; no elimina otros roles. |
| `GET` | `/api/usuarios/recomendaciones` | Listar únicamente clientes con consentimiento vigente. |
| `POST` | `/api/usuarios/{id}/recomendaciones` | Enviar una recomendación manual a un cliente autorizado; requiere SMTP. |
| `GET` | `/api/ventas` | Consultar el historial de todos los clientes con contacto, fecha, productos, cantidades, valores y estados. |
| `PUT` | `/api/ventas/{id}/envio` | Avanzar el pedido por los estados preparando, enviado y entregado, solo tras pago aprobado. |
| `POST` | `/api/ventas/{id}/cancelar` | Cancelar un pago pendiente y liberar inventario reservado. |
| `POST` | `/api/productos` | Crear un producto. |
| `PUT` | `/api/productos/{id}` | Actualizar un producto. |
| `DELETE` | `/api/productos/{id}` | Eliminar un producto que no esté incluido en ventas. |
| `PUT` | `/api/inventario/{id}` | Actualizar existencias. |

La creación y actualización de productos aceptan solicitudes `multipart/form-data` con los campos de catálogo, `destacado` (`0` o `1`) y una imagen opcional JPG/JPEG, PNG o WEBP de máximo 5 MB. En actualización, `eliminar_imagen=1` quita la foto; si se sube una nueva, reemplaza la anterior. La API devuelve `image_url` para la imagen pública.

Para servir las fotos con el backend local, ejecuta una vez `php artisan storage:link` dentro de `laravel-backend`; `APP_URL` debe apuntar a la dirección del servidor Laravel, normalmente `http://127.0.0.1:8000`.

Crear una cuenta:

```json
{
  "nombre": "Nombre de ejemplo",
  "correo": "persona@example.com",
  "password": "minimo-ocho-caracteres",
  "rol": "Cliente"
}
```

El rol se puede omitir; en ese caso se crea como `Cliente`. Solo un administrador autenticado puede crear cuentas o asignar el rol `Administrador`. Las contraseñas se guardan con hash y no aparecen en las respuestas. Para crear el primer administrador usa el instalador guiado; luego los administradores podrán crear las cuentas adicionales desde **Usuarios**.

Las recomendaciones se envían manualmente desde **Usuarios** solo a clientes que dieron consentimiento. Cada cliente puede retirarlo desde **Mi cuenta**. Configura un proveedor SMTP en `.env`; el modo `log` no envía correos y la API lo informa. La aplicación no envía campañas automáticas.

El bloqueo y borrado de cuentas son acciones exclusivas de administrador. Una cuenta bloqueada no puede iniciar sesión y sus tokens actuales se revocan. Si tiene pedidos, solo se puede bloquear; se conserva el historial y no se permite borrarla.

El envío se gestiona internamente con un costo configurable y estados manuales; no hay integración con transportadora, generación de guías ni rastreo externo. El estado de envío solo se puede avanzar tras pago aprobado.

## API PHP anterior

El backend PHP nativo de la raíz (`api.php`) se conserva como referencia y respaldo del proyecto. **No es la API consumida por la página web actual.** Su autenticación y operaciones antiguas pueden diferir de las rutas Laravel documentadas arriba.
