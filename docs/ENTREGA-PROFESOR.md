# Presentación del proyecto

## Descripción

Suplementor es una aplicación web académica para consultar productos y administrar el catálogo de suplementos deportivos. Integra una interfaz desarrollada con HTML, CSS y JavaScript, una API Laravel y una base de datos MySQL.

## Funcionalidades desarrolladas

- Inicio y cierre de sesión con tokens bearer de Laravel Sanctum.
- Registro público de clientes con correo único, contraseña confirmada e inicio de sesión automático; el formulario no permite asignar roles privilegiados.
- Checkout de prueba con Mercado Pago sandbox y modo de demostración local que permite simular aprobación/rechazo sin credenciales ni cobros; el inventario no cambia en la simulación.
- Historial detallado de compras para clientes y administradores, con productos, cantidades, valores, fecha y estados de pago/envío.
- Recomendaciones de productos por correo enviadas manualmente a clientes que dieron su consentimiento, el cual pueden retirar.
- Calculadora informativa de IMC para adultos que muestra si el valor está bajo, dentro o por encima del intervalo de referencia y propone una meta inicial. Para subir masa muscular permite explorar proteína Whey/creatina del catálogo; para bajar grasa ofrece orientación general sin recomendar productos para adelgazar a partir del IMC. La sugerencia es opcional, no diagnóstica y sin compromiso de compra.
- Administración de cuentas de clientes: bloqueo reversible con revocación de sesiones y eliminación únicamente si no existen pedidos asociados.
- Gestión de cuentas y roles; solo un administrador autenticado puede crear otros administradores.
- Consulta del perfil, actualización de nombre y teléfono, cambio verificado de correo y cambio de contraseña.
- Consulta y mantenimiento de productos.
- Carga y reemplazo de imágenes desde el panel, y selección administrativa de destacados del inicio.
- Actualización del inventario.
- Registro de ventas con detalle de productos y actualización del stock.
- Reporte de ventas registradas para administradores.
- API REST Laravel que recibe solicitudes HTTP y entrega respuestas JSON.

## Persistencia y validaciones

La base de datos Laravel contiene las tablas `usuarios`, `productos`, `ventas` y `detalle_ventas`, relacionadas para conservar cuentas, productos y pedidos, junto con el consentimiento de correo, datos del perfil y estados de pago/envío. El sistema valida los datos, almacena contraseñas con hash y reserva inventario durante el checkout. La calculadora muestra un IMC informativo y sugiere productos solo según el objetivo elegido y las descripciones del catálogo; el resultado del IMC no recomienda suplementos. Estas sugerencias no representan una recomendación médica ni obligan a comprar.

## Tecnologías y alcance

La interfaz utiliza HTML, CSS y JavaScript y consume la API Laravel 13 con Sanctum, controladores, modelos Eloquent, migraciones y pruebas, ubicada en `laravel-backend/`. La base `suplementor_laravel` se mantiene separada de la base del backend PHP nativo histórico. El instalador guiado configura el primer administrador y carga cinco productos de demostración. Para presentar sin credenciales, el modo local simula el resultado y deja los pedidos identificados como demostración; no llama a Mercado Pago, no genera cobros y no modifica el inventario. El Checkout Pro real de sandbox sigue disponible con un token `TEST-`. Los envíos se coordinan manualmente y no hay integración de transportadora. El correo de recomendaciones es manual, sujeto a consentimiento y configuración SMTP. El cambio de correo requiere SMTP para confirmar la dirección nueva. En otro equipo se requiere PHP 8.3+ y Composer; la guía explica la instalación y puesta en marcha.

## Versionamiento y colaboración

El proyecto está versionado con Git. Antes de entregar, se deben registrar los cambios actuales y respaldar los aportes de cada integrante con el historial real de commits, archivos desarrollados y actividades comprobables. Completa la evidencia de equipo y agrega únicamente diagramas, historias de usuario, prototipos o capturas que correspondan al trabajo realmente realizado.

## Texto para presentacion

> Profesor(a): presentamos el módulo Suplementor con interfaz HTML, CSS y JavaScript conectada a una API Laravel 13 y Sanctum. La API permite registrar clientes, administrar productos e inventario, consultar pedidos y actualizar estados de envío. Para esta presentación, el checkout usa una simulación local que permite mostrar una aprobación o un rechazo sin contactar Mercado Pago ni realizar cobros; los pedidos se marcan como demostración y el inventario no cambia. Si se configura un token `TEST-`, también se puede demostrar el Checkout Pro de Mercado Pago sandbox, cuyo pago sí verifica el servidor con la pasarela. Los clientes pueden aceptar o retirar el consentimiento de recomendaciones por correo; el administrador puede enviar mensajes manuales por SMTP. El registro público siempre crea clientes y los roles administrativos solo se asignan desde una cuenta administradora. Laravel usa una base separada llamada `suplementor_laravel`. No hay integración con transportadoras. Para ejecutarlo en otro equipo se requiere PHP 8.3+ y Composer; siga la guía, inicie Apache y MySQL en XAMPP y Laravel con `php artisan serve`.
