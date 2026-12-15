# Evidencia de pruebas del front-end Suplementor

**Evidencia:** GA7-220501096-AA4-EV03
**Proyecto:** Suplementor — aplicación web de gestión de suplementos
**Fecha de actualización y validación:** 2026-12-14
**Autor:** completar con el nombre del estudiante o equipo
**Firma:** pendiente de diligenciar por el responsable

## Ambiente de ejecución

- **Sistema operativo:** Microsoft Windows 11 Pro, versión 10.0.26200.
- **Servidor web:** Apache de XAMPP; front-end abierto en `http://localhost/suplementor/index.html`.
- **API:** Laravel local en `http://127.0.0.1:8000/api`.
- **PHP CLI:** 8.5.11 (`C:\php85\php.exe`).
- **Composer:** 2.10.3.
- **Navegador:** navegador Chromium integrado en el entorno de validación; su versión no fue expuesta.
- **Herramientas:** navegador con Playwright para las comprobaciones exploratorias; PHPUnit para la API; Selenium IDE para ejecutar el archivo `.side` adjunto.
- **Base de datos de pruebas Laravel:** SQLite en memoria (`:memory:`), definido en `laravel-backend/phpunit.xml`. La prueba de interfaz consultó el catálogo de la instalación local; no se modificaron productos ni existencias.
- **Almacenamiento de imágenes:** Laravel guarda fotos en el disco público (`storage/app/public/productos`); Apache/Laravel las sirven a través de `public/storage`. Requiere el enlace creado con `php artisan storage:link`.
- **Precondición para la suite Selenium:** iniciar Apache y Laravel, tener productos disponibles y ejecutar en una sesión de navegador sin autenticación. No se incluyen credenciales en el proyecto.

> La versión de Selenium IDE y del navegador se debe anotar al ejecutar la suite en el equipo de entrega. La suite `.side` se entrega para importación, pero no se afirma que haya sido reproducida en la extensión Selenium IDE.

## Casos ejecutados en la interfaz

Los seis casos siguientes se comprobaron en la aplicación local mediante el navegador integrado el 14 de diciembre de 2026. Cada caso incluye una captura PNG centrada en el resultado observado. Son evidencias de comprobaciones exploratorias y no reemplazan la ejecución de la suite en Selenium IDE.

### FE-001 — Abrir catálogo de productos

- **Descripción y precondición:** abrir “Ver catálogo” con la API disponible.
- **Esperado:** se muestra el modal del catálogo, filtros y productos.
- **Obtenido:** apareció “Catálogo de productos”; se cargaron cinco productos y el estado indicó “Mostrando 5 de 5 productos”.
- **Estado:** Aprobado (exploratorio).
- **Seguimiento:** ninguno para la comprobación; reproducir en Selenium IDE.
- **Severidad:** no aplica; no se reportó defecto.
- **Evidencia:** estado del catálogo con cinco productos.
- **Captura:** ![FE-001: el catálogo muestra cinco productos](./evidencia-FE-001-catalogo.png)
- **Firma:** ______________________________

### FE-002 — Buscar un producto sin coincidencias

- **Descripción y precondición:** en el catálogo, escribir `prueba-sin-coincidencias-xyz` en el campo de búsqueda.
- **Esperado:** cero resultados y mensaje de que ningún producto coincide.
- **Obtenido:** estado “Mostrando 0 de 5 productos”; el catálogo informó que no había productos coincidentes.
- **Estado:** Aprobado (exploratorio).
- **Seguimiento:** ninguno para la comprobación; reproducir en Selenium IDE.
- **Severidad:** no aplica; no se reportó defecto.
- **Evidencia:** estado del catálogo después de una búsqueda sin coincidencias.
- **Captura:** ![FE-002: cero productos coincidentes](./evidencia-FE-002-estado.png)
- **Firma:** ______________________________

### FE-003 — Rechazar un rango de precios inválido

- **Descripción y precondición:** en el catálogo, ingresar precio mínimo `300000` y máximo `100000`.
- **Esperado:** el sistema no aplica el filtro y advierte que el mínimo no puede superar el máximo.
- **Obtenido:** apareció “El precio mínimo no puede superar el precio máximo”.
- **Estado:** Aprobado (exploratorio).
- **Seguimiento:** ninguno para la comprobación; reproducir en Selenium IDE.
- **Severidad:** no aplica; no se reportó defecto.
- **Evidencia:** mensaje de validación del rango de precios.
- **Captura:** ![FE-003: aviso cuando el precio mínimo supera el máximo](./evidencia-FE-003-rango-invalido.png)
- **Firma:** ______________________________

### FE-004 — Consultar existencias del inventario

- **Descripción y precondición:** abrir la opción pública “Inventario” con la API disponible.
- **Esperado:** se presenta el inventario sin controles administrativos de edición.
- **Obtenido:** apareció el modal “Inventario” con cinco productos y sus unidades disponibles; no se modificó ningún valor.
- **Estado:** Aprobado (exploratorio).
- **Seguimiento:** ninguno para la consulta; reproducir en Selenium IDE.
- **Severidad:** no aplica; no se reportó defecto.
- **Evidencia:** tarjeta del inventario con unidades disponibles.
- **Captura:** ![FE-004: producto y unidades disponibles en inventario](./evidencia-FE-004-inventario.png)
- **Firma:** ______________________________

### FE-005 — Solicitar autenticación antes de agregar al carrito

- **Descripción y precondición:** como visitante, seleccionar “Agregar al carrito” en un producto destacado.
- **Esperado:** no se agrega el producto y se solicita iniciar sesión.
- **Obtenido:** se abrió el modal de inicio de sesión con “Inicia sesión para agregar productos al carrito”.
- **Estado:** Aprobado (exploratorio).
- **Seguimiento:** ninguno para la comprobación; reproducir en Selenium IDE.
- **Severidad:** no aplica; no se reportó defecto.
- **Evidencia:** aviso que solicita iniciar sesión para agregar productos al carrito.
- **Captura:** ![FE-005: inicio de sesión solicitado](./evidencia-FE-005-solicitar-login.png)
- **Firma:** ______________________________

### FE-006 — Ocultar reportes a visitantes

- **Descripción y precondición:** consultar la navegación sin iniciar sesión.
- **Esperado:** el acceso a Reportes no está visible para un visitante.
- **Obtenido:** `#reportsLink` no era visible y conservaba la clase `hidden`.
- **Estado:** Aprobado (exploratorio).
- **Seguimiento:** ninguno para la comprobación; reproducir en Selenium IDE.
- **Severidad:** no aplica; no se reportó defecto.
- **Evidencia:** navegación pública visible para el visitante.
- **Captura:** ![FE-006: navegación pública sin acceso a reportes](./evidencia-FE-006-menu-publico.png)
- **Firma:** ______________________________

## Casos administrativos pendientes

Estos casos requieren una cuenta administradora de prueba. Deben ejecutarse en una base local desechable o restaurable, nunca en producción. No se proporcionaron ni almacenaron credenciales; por eso el resultado obtenido permanece pendiente.

### FE-007 — Inicio de sesión de administrador

- **Descripción y precondición:** usar una cuenta administradora de prueba autorizada.
- **Esperado:** inicio de sesión correcto, navegación administrativa visible y acceso a los módulos permitidos.
- **Obtenido:** pendiente de ejecución con cuenta de prueba.
- **Estado:** En seguimiento.
- **Seguimiento:** `SEG-FE-007`; disponer de una cuenta de prueba fuera del repositorio y guardar la evidencia sin mostrar la contraseña.
- **Severidad:** no determinada; no hay defecto reportado.
- **Evidencia:** pendiente.
- **Firma:** ______________________________

### FE-008 — Crear producto como administrador

- **Descripción y precondición:** en entorno aislado, crear un producto con nombre único de prueba, descripción, precio y stock inicial válidos.
- **Esperado:** el producto queda guardado y aparece en el catálogo con sus datos.
- **Obtenido:** pendiente; no se creó ningún registro durante esta validación.
- **Estado:** En seguimiento.
- **Seguimiento:** `SEG-FE-008`; ejecutar con base de pruebas y eliminar el producto temporal al finalizar.
- **Severidad:** no determinada; no hay defecto reportado.
- **Evidencia:** pendiente.
- **Firma:** ______________________________

### FE-009 — Actualizar existencias como administrador

- **Descripción y precondición:** seleccionar un producto de prueba y guardar una cantidad válida distinta a la inicial.
- **Esperado:** el inventario muestra la nueva cantidad y el cambio queda persistido.
- **Obtenido:** pendiente; no se modificó el inventario durante esta validación.
- **Estado:** En seguimiento.
- **Seguimiento:** `SEG-FE-009`; registrar cantidad inicial y final, y restaurar el dato de prueba al terminar.
- **Severidad:** no determinada; no hay defecto reportado.
- **Evidencia:** pendiente.
- **Firma:** ______________________________

### FE-010 — Consultar reportes de ventas como administrador

- **Descripción y precondición:** iniciar sesión como administrador en una base aislada que contenga pedidos de prueba.
- **Esperado:** se muestra el total de pedidos, pagos aprobados y datos de cada venta; las acciones de envío corresponden al estado del pago.
- **Obtenido:** pendiente; no se consultaron reportes con una cuenta administrativa.
- **Estado:** En seguimiento.
- **Seguimiento:** `SEG-FE-010`; usar pedidos ficticios y no cancelar pedidos ni liberar inventario fuera de la base aislada.
- **Severidad:** no determinada; no hay defecto reportado.
- **Evidencia:** pendiente.
- **Firma:** ______________________________

## Carga de imágenes de productos

La cuenta administradora puede seleccionar fotos JPG, PNG o WEBP de hasta 5 MB al crear o editar un producto. La vista previa se muestra en el formulario antes de guardar; el backend vuelve a validar el tipo y el tamaño y guarda el archivo en el almacenamiento público. Al reemplazar una foto, se elimina la anterior después de actualizar el producto. Las cuentas cliente no tienen permiso para cargar imágenes.

La vista previa se comprobó en el navegador usando un archivo PNG de muestra, sin enviar el formulario ni guardar cambios en el catálogo local. La prueba de característica `administrator_can_upload_feature_and_replace_a_product_image` verifica la carga, publicación, reemplazo y eliminación del archivo anterior. El reemplazo usa `POST` con `_method=PUT` para que PHP procese correctamente los archivos multipart.

**Captura de la vista previa:** ![FE-007: vista previa local de la imagen seleccionada](./evidencia-FE-007-vista-previa-imagen.png)

Para realizar la comprobación manual de guardado, inicia sesión como administrador, abre **Productos** → **Ver catálogo**, selecciona una foto menor o igual a 5 MB, confirma la vista previa y guarda. No se ejecutó una carga manual persistente en esta sesión porque no se dispuso de una cuenta administradora de prueba; no se modificaron productos ni archivos del catálogo local.

## Pruebas de API existentes

Se ejecutó `php artisan test` desde `laravel-backend`: **28 pruebas aprobadas y 194 aserciones**. La prueba de imágenes también se ejecutó de forma aislada y aprobó **1 prueba con 16 aserciones**. PHPUnit utiliza SQLite en memoria, por lo que estas ejecuciones no modifican la base MySQL de XAMPP. Estas pruebas respaldan la API y no deben reportarse como ejecución de Selenium IDE.

## Ejecución de la suite Selenium IDE

1. Iniciar Apache desde XAMPP y ejecutar Laravel con `php artisan serve` desde `laravel-backend`.
2. Abrir la URL local en una sesión sin autenticación y comprobar que el catálogo tenga productos.
3. En Selenium IDE, importar [`suplementor-front-end.side`](./suplementor-front-end.side).
4. Ejecutar la suite `Suplementor - pruebas de interfaz`.
5. Guardar capturas del resultado y completar versión del navegador, versión de Selenium IDE, nombre del responsable y firmas.
6. Ejecutar FE-007 a FE-010 manualmente con cuenta y datos de prueba aislados. No grabar credenciales en capturas ni en el repositorio.
