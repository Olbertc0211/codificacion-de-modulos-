/*
 * Conecta la interfaz de Suplementor con la API Laravel.
 * El token permanece solo en sessionStorage y se elimina al cerrar sesión.
 */
const API_BASE_URL = "http://127.0.0.1:8000/api";
const TOKEN_KEY = "suplementor-api-token";
const CART_KEY = "suplementor-carrito";

const elementos = {
    modal: document.getElementById("modal"),
    tituloModal: document.getElementById("tituloModal"),
    contenidoModal: document.getElementById("contenidoModal"),
    cuentaModal: document.getElementById("cuentaModal"),
    accountDetails: document.getElementById("accountDetails"),
    accountLink: document.getElementById("accountLink"),
    loginModal: document.getElementById("loginModal"),
    compraModal: document.getElementById("compraModal"),
    usuariosModal: document.getElementById("usuariosModal"),
    reportesModal: document.getElementById("reportesModal"),
    inicioModal: document.getElementById("inicioModal"),
    loginMessage: document.getElementById("loginMessage"),
    logoutLink: document.getElementById("logoutLink"),
    usersLink: document.getElementById("usersLink"),
    reportsLink: document.getElementById("reportsLink")
};

let usuarioActual = null;
let carrito = cargarCarrito();

function cargarCarrito() {
    try {
        const guardado = sessionStorage.getItem(CART_KEY);
        const items = guardado ? JSON.parse(guardado) : [];
        return Array.isArray(items) ? items.filter((item) =>
            item &&
            Number.isInteger(item.producto_id) &&
            typeof item.nombre === "string" &&
            Number.isFinite(item.precio) &&
            Number.isInteger(item.cantidad) &&
            item.cantidad > 0
        ) : [];
    } catch (error) {
        console.error("No fue posible recuperar el carrito:", error);
        return [];
    }
}

function guardarCarrito() {
    sessionStorage.setItem(CART_KEY, JSON.stringify(carrito));
    actualizarContadorCarrito();
}

function actualizarContadorCarrito() {
    const contador = document.getElementById("cartCount");
    const cantidad = carrito.reduce((total, item) => total + item.cantidad, 0);

    if (contador) {
        contador.textContent = `${cantidad} ${cantidad === 1 ? "producto" : "productos"}`;
    }
}

function escaparHTML(valor) {
    return String(valor).replace(/[&<>"']/g, (caracter) => ({
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        "\"": "&quot;",
        "'": "&#39;"
    })[caracter]);
}

function mensajeError(error) {
    if (error.status === 0) {
        return "No se pudo conectar con Laravel. Verifica PHP 8.3, ejecuta `php artisan serve` en laravel-backend y revisa que Apache esté abierto.";
    }

    if (error.status === 401) {
        return "Tu sesión venció. Inicia sesión nuevamente.";
    }

    if (error.status === 403) {
        return (error.data && error.data.message) || "Tu usuario no tiene permisos para realizar esta acción.";
    }

    if (error.status === 422 && error.data && error.data.errors) {
        return Object.values(error.data.errors).flat().join(" ");
    }

    return (error.data && error.data.message) || "No fue posible completar la solicitud.";
}

async function apiRequest(ruta, opciones = {}) {
    const token = sessionStorage.getItem(TOKEN_KEY);
    const cuerpoEsFormulario = opciones.body instanceof FormData;
    const encabezados = {
        Accept: "application/json",
        ...(opciones.body && !cuerpoEsFormulario ? { "Content-Type": "application/json" } : {}),
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
        ...opciones.headers
    };

    let respuesta;
    try {
        respuesta = await fetch(`${API_BASE_URL}${ruta}`, {
            ...opciones,
            headers: encabezados
        });
    } catch (error) {
        const errorAPI = new Error("No se pudo establecer conexión con Laravel.");
        errorAPI.status = 0;
        throw errorAPI;
    }

    const texto = await respuesta.text();
    let datos = {};
    if (texto) {
        try {
            datos = JSON.parse(texto);
        } catch (error) {
            console.error("Laravel devolvió una respuesta no JSON:", error);
            throw new Error("La API respondió con un formato inesperado.");
        }
    }

    if (!respuesta.ok) {
        const error = new Error(datos.message || `Error HTTP ${respuesta.status}`);
        error.status = respuesta.status;
        error.data = datos;

        if (respuesta.status === 401 && ruta !== "/auth/login") {
            limpiarSesion();
        }

        throw error;
    }

    return datos;
}

function limpiarSesion() {
    sessionStorage.removeItem(TOKEN_KEY);
    usuarioActual = null;
    actualizarInterfazSesion();
}

function actualizarInterfazSesion() {
    const autenticado = Boolean(usuarioActual);
    const administrador = esAdministrador();

    elementos.logoutLink.classList.toggle("hidden", !autenticado);
    elementos.accountLink.classList.toggle("hidden", !autenticado);
    elementos.usersLink.classList.toggle("hidden", !administrador);
    elementos.reportsLink.classList.toggle("hidden", !administrador);
}

async function restaurarSesion() {
    if (!sessionStorage.getItem(TOKEN_KEY)) {
        return;
    }

    try {
        const respuesta = await apiRequest("/auth/me");
        usuarioActual = respuesta.usuario;
        actualizarInterfazSesion();
    } catch (error) {
        if (error.status !== 401) {
            console.error("No fue posible verificar la sesión:", error);
        }
    }
}

function abrirModal(titulo, contenido) {
    elementos.tituloModal.textContent = titulo;
    elementos.contenidoModal.innerHTML = contenido;
    elementos.modal.classList.remove("hidden");
}

function cerrarModal() {
    elementos.modal.classList.add("hidden");
}

function abrirLogin() {
    mostrarInicioSesion();
    elementos.loginMessage.textContent = "";
    elementos.loginModal.classList.remove("hidden");
    document.getElementById("email").focus();
}

function mostrarRegistroCliente() {
    document.getElementById("tituloLogin").textContent = "Crear cuenta de cliente";
    document.getElementById("loginForm").classList.add("hidden");
    document.getElementById("registerForm").classList.remove("hidden");
    document.getElementById("registerToggle").classList.add("hidden");
    document.getElementById("loginToggle").classList.remove("hidden");
    elementos.loginMessage.textContent = "";
    document.getElementById("registerName").focus();
}

function mostrarInicioSesion() {
    document.getElementById("tituloLogin").textContent = "Iniciar Sesión";
    document.getElementById("loginForm").classList.remove("hidden");
    document.getElementById("registerForm").classList.add("hidden");
    document.getElementById("registerToggle").classList.remove("hidden");
    document.getElementById("loginToggle").classList.add("hidden");
}

function cerrarLogin() {
    elementos.loginModal.classList.add("hidden");
    document.getElementById("registerForm").reset();
}

async function login() {
    const email = document.getElementById("email").value.trim();
    const password = document.getElementById("password").value;
    const boton = document.querySelector("#loginForm button[type='submit']");

    if (!email || !password) {
        elementos.loginMessage.textContent = "Completa el correo y la contraseña.";
        return;
    }

    elementos.loginMessage.textContent = "Conectando con Suplementor...";
    boton.disabled = true;

    try {
        const resultado = await apiRequest("/auth/login", {
            method: "POST",
            body: JSON.stringify({ correo: email, password })
        });

        sessionStorage.setItem(TOKEN_KEY, resultado.token);
        usuarioActual = resultado.usuario;
        actualizarInterfazSesion();
        elementos.loginMessage.textContent = "";
        cerrarLogin();
        alert(`Bienvenido, ${usuarioActual.nombre}.`);
    } catch (error) {
        console.error("No fue posible iniciar sesión:", error);
        elementos.loginMessage.textContent = mensajeError(error);
    } finally {
        boton.disabled = false;
    }
}

async function registrarCliente() {
    const formulario = document.getElementById("registerForm");
    const datos = Object.fromEntries(new FormData(formulario).entries());
    datos.acepta_recomendaciones = document.getElementById("registerRecommendationConsent").checked;
    const boton = formulario.querySelector("button[type='submit']");

    elementos.loginMessage.textContent = "Creando tu cuenta...";
    boton.disabled = true;

    try {
        const resultado = await apiRequest("/auth/register", {
            method: "POST",
            body: JSON.stringify(datos)
        });

        sessionStorage.setItem(TOKEN_KEY, resultado.token);
        usuarioActual = resultado.usuario;
        actualizarInterfazSesion();
        formulario.reset();
        elementos.loginMessage.textContent = "";
        cerrarLogin();
        alert(`Cuenta creada. Bienvenido, ${usuarioActual.nombre}.`);
    } catch (error) {
        console.error("No fue posible crear la cuenta:", error);
        elementos.loginMessage.textContent = mensajeError(error);
    } finally {
        boton.disabled = false;
    }
}

async function cerrarSesion() {
    try {
        await apiRequest("/auth/logout", { method: "POST" });
    } catch (error) {
        console.error("No fue posible cerrar la sesión en Laravel:", error);
    } finally {
        limpiarSesion();
        carrito = [];
        guardarCarrito();
        alert("Sesión cerrada.");
    }
}

function exigirSesionParaCompra() {
    if (usuarioActual) {
        return true;
    }

    abrirLogin();
    elementos.loginMessage.textContent = "Inicia sesión para agregar productos al carrito.";
    return false;
}

function esAdministrador() {
    return usuarioActual && usuarioActual.rol === "Administrador";
}

function imagenProductoHTML(producto, clase = "product-image") {
    if (!producto.image_url) {
        return `<div class="product-image-empty" aria-hidden="true"><i class="fa-solid fa-capsules"></i></div>`;
    }

    return `<img class="${clase}" src="${escaparHTML(producto.image_url)}" alt="${escaparHTML(producto.nombre)}" loading="lazy">`;
}

async function mostrarDestacadosInicio() {
    const contenedor = document.getElementById("featuredProducts");
    try {
        const respuesta = await apiRequest("/productos/destacados");
        const productos = (respuesta.datos || []).filter((producto) => Number(producto.stock) > 0);
        if (!productos.length) {
            contenedor.innerHTML = "<p>Aún no hay productos disponibles. El catálogo aparecerá aquí cuando se agreguen productos.</p>";
            return;
        }

        contenedor.innerHTML = productos.map((producto) => `
            <article class="featured-product">
                ${imagenProductoHTML(producto, "featured-product-image")}
                <div class="featured-product-body">
                    <h3>${escaparHTML(producto.nombre)}</h3>
                    <p>${escaparHTML(producto.descripcion)}</p>
                    <p class="featured-product-price">${formatearPrecio(Number(producto.precio))}</p>
                    <button class="featured-add-button" type="button" onclick="agregarCarrito(${Number(producto.id)})">Agregar al carrito</button>
                </div>
            </article>
        `).join("");
    } catch (error) {
        console.error("No fue posible cargar los destacados:", error);
        contenedor.innerHTML = `<p class="api-message">${escaparHTML(mensajeError(error))}</p>`;
    }
}

function desplazarDestacados(direccion) {
    document.getElementById("featuredProducts").scrollBy({
        left: direccion * 280,
        behavior: "smooth"
    });
}

function datosFormularioProducto(formulario) {
    const datos = new FormData(formulario);
    datos.set("destacado", formulario.elements.destacado.checked ? "1" : "0");
    if (formulario.elements.eliminar_imagen) {
        datos.set("eliminar_imagen", formulario.elements.eliminar_imagen.checked ? "1" : "0");
    }

    return datos;
}

async function mostrarProductos() {
    abrirModal("Catálogo de productos", "<p>Cargando productos...</p>");

    try {
        const respuesta = await apiRequest("/productos");
        const lista = respuesta.datos || [];
        const formulario = esAdministrador() ? `
            <form id="productCreateForm" class="api-form">
                <h3>Agregar producto</h3>
                <label>Nombre<input name="nombre" maxlength="120" required></label>
                <label>Descripción<input name="descripcion" maxlength="255" required></label>
                <label>Precio<input name="precio" type="number" min="0" step="0.01" required></label>
                <label>Stock inicial<input name="stock" type="number" min="0" step="1" required></label>
                <label>Foto del producto (JPG, PNG o WEBP, máximo 5 MB)<input name="imagen" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" data-product-image-input></label>
                <img class="product-image product-image-preview" data-product-image-preview alt="Vista previa de la foto del producto" hidden>
                <label class="consent-field"><input name="destacado" type="checkbox" value="1"> Mostrar en destacados del inicio</label>
                <button type="submit">Guardar producto</button>
                <p class="api-message" role="status"></p>
            </form>` : "";

        elementos.contenidoModal.innerHTML = `
            ${formulario}
            <form id="catalogFilters" class="api-form catalog-filters" role="search">
                <h3>Buscar y filtrar productos</h3>
                <label class="catalog-search-field">Buscar por nombre o descripción
                    <input id="catalogSearch" name="buscar" type="search" maxlength="120" placeholder="Ej.: proteína, creatina...">
                </label>
                <div class="catalog-filter-grid">
                    <label>Precio mínimo
                        <input id="catalogMinPrice" name="precio_minimo" type="number" min="0" step="0.01" inputmode="decimal" placeholder="Sin mínimo">
                    </label>
                    <label>Precio máximo
                        <input id="catalogMaxPrice" name="precio_maximo" type="number" min="0" step="0.01" inputmode="decimal" placeholder="Sin máximo">
                    </label>
                    <label>Disponibilidad
                        <select id="catalogAvailability" name="disponibilidad">
                            <option value="todos">Todos los productos</option>
                            <option value="disponibles">Solo disponibles</option>
                            <option value="agotados">Agotados</option>
                        </select>
                    </label>
                    <label>Ordenar por
                        <select id="catalogSort" name="orden">
                            <option value="recientes">Más recientes</option>
                            <option value="precio-asc">Precio: menor a mayor</option>
                            <option value="precio-desc">Precio: mayor a menor</option>
                            <option value="nombre">Nombre: A a Z</option>
                        </select>
                    </label>
                </div>
                <p id="catalogFilterStatus" class="catalog-filter-status" role="status" aria-live="polite"></p>
            </form>
            <div id="productCatalogGrid" class="cards-grid"></div>
        `;

        const actualizarCatalogo = () => {
            const consulta = normalizarTexto(document.getElementById("catalogSearch").value);
            const minimoTexto = document.getElementById("catalogMinPrice").value;
            const maximoTexto = document.getElementById("catalogMaxPrice").value;
            const minimo = minimoTexto === "" ? null : Number(minimoTexto);
            const maximo = maximoTexto === "" ? null : Number(maximoTexto);
            const disponibilidad = document.getElementById("catalogAvailability").value;
            const orden = document.getElementById("catalogSort").value;
            const estado = document.getElementById("catalogFilterStatus");
            const cuadrícula = document.getElementById("productCatalogGrid");

            if (minimo !== null && maximo !== null && minimo > maximo) {
                estado.textContent = "El precio mínimo no puede superar el precio máximo.";
                estado.classList.add("is-error");
                cuadrícula.innerHTML = "";
                return;
            }

            const filtrados = lista.filter((producto) => {
                const textoProducto = normalizarTexto(`${producto.nombre} ${producto.descripcion}`);
                const precio = Number(producto.precio);
                const stock = Number(producto.stock);

                return (!consulta || textoProducto.includes(consulta))
                    && (minimo === null || precio >= minimo)
                    && (maximo === null || precio <= maximo)
                    && (disponibilidad === "todos"
                        || (disponibilidad === "disponibles" && stock > 0)
                        || (disponibilidad === "agotados" && stock <= 0));
            });

            if (orden === "precio-asc") {
                filtrados.sort((primero, segundo) => Number(primero.precio) - Number(segundo.precio));
            } else if (orden === "precio-desc") {
                filtrados.sort((primero, segundo) => Number(segundo.precio) - Number(primero.precio));
            } else if (orden === "nombre") {
                filtrados.sort((primero, segundo) => primero.nombre.localeCompare(segundo.nombre, "es"));
            } else {
                filtrados.sort((primero, segundo) => Number(segundo.id) - Number(primero.id));
            }

            estado.classList.remove("is-error");
            estado.textContent = `Mostrando ${filtrados.length} de ${lista.length} productos.`;
            cuadrícula.innerHTML = filtrados.length
                ? construirTarjetasCatalogo(filtrados)
                : "<p>No hay productos que coincidan con la búsqueda y los filtros.</p>";
        };

        elementos.contenidoModal.querySelectorAll("#catalogSearch, #catalogMinPrice, #catalogMaxPrice")
            .forEach((control) => control.addEventListener("input", actualizarCatalogo));
        elementos.contenidoModal.querySelectorAll("#catalogAvailability, #catalogSort")
            .forEach((control) => control.addEventListener("change", actualizarCatalogo));
        document.getElementById("catalogFilters").addEventListener("submit", (evento) => evento.preventDefault());
        actualizarCatalogo();
    } catch (error) {
        console.error("No fue posible cargar el catálogo:", error);
        elementos.contenidoModal.innerHTML = `<p class="api-message">${escaparHTML(mensajeError(error))}</p>`;
    }
}

function construirTarjetasCatalogo(lista) {
    return lista.map((producto) => `
            <article class="card">
                ${imagenProductoHTML(producto)}
                ${producto.destacado ? '<p class="featured-badge">Destacado en inicio</p>' : ""}
                <h3>${escaparHTML(producto.nombre)}</h3>
                <p>${escaparHTML(producto.descripcion)}</p>
                <p>${formatearPrecio(Number(producto.precio))} · Stock: ${producto.stock}</p>
                ${esAdministrador() ? `
                    <form class="product-edit-form api-form" data-product-id="${producto.id}">
                        <label>Nombre<input name="nombre" maxlength="120" value="${escaparHTML(producto.nombre)}" required></label>
                        <label>Descripción<input name="descripcion" maxlength="255" value="${escaparHTML(producto.descripcion)}" required></label>
                        <label>Precio<input name="precio" type="number" min="0" step="0.01" value="${producto.precio}" required></label>
                        <label>Stock<input name="stock" type="number" min="0" step="1" value="${producto.stock}" required></label>
                        ${producto.imagen_path ? `${imagenProductoHTML(producto)}<label class="consent-field"><input name="eliminar_imagen" type="checkbox" value="1"> Quitar imagen actual</label>` : ""}
                        <label>Subir nueva imagen (JPG, PNG o WEBP, máximo 5 MB)<input name="imagen" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" data-product-image-input></label>
                        <img class="product-image product-image-preview" data-product-image-preview alt="Vista previa de la nueva foto del producto" hidden>
                        <label class="consent-field"><input name="destacado" type="checkbox" value="1"${producto.destacado ? " checked" : ""}> Mostrar en destacados del inicio</label>
                        <button type="submit">Actualizar</button>
                        <button type="button" class="btn-close" onclick="eliminarProducto(${producto.id})">Eliminar</button>
                    </form>` : ""}
                <button type="button" onclick="agregarCarrito(${producto.id})">Agregar al carrito</button>
            </article>
        `).join("");
}

function normalizarTexto(valor) {
    return String(valor)
        .normalize("NFD")
        .replace(/[\u0300-\u036f]/g, "")
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, " ")
        .trim();
}

function mostrarCalculadoraIMC() {
    abrirModal("Calculadora IMC y guía de suplementos", `
        <p>Calcula una referencia general para adultos y recibe una orientación opcional según el resultado y tu objetivo. Puedes cambiar la meta antes de ver los productos.</p>
        <form id="imcForm" class="api-form">
            <label for="imcAge">Edad (años, solo adultos)</label>
            <input id="imcAge" name="edad" type="number" min="18" max="120" step="1" required>
            <label for="imcWeight">Peso (kg)</label>
            <input id="imcWeight" name="peso" type="number" min="20" max="300" step="0.1" inputmode="decimal" required>
            <label for="imcHeight">Estatura (cm)</label>
            <input id="imcHeight" name="estatura" type="number" min="100" max="250" step="0.1" inputmode="decimal" required>
            <label for="supplementGoal">¿Cuál es tu objetivo?</label>
            <select id="supplementGoal" name="objetivo">
                <option value="segun_imc">Sugerir una meta según mi IMC</option>
                <option value="subir_masa">Subir masa muscular</option>
                <option value="bajar_grasa">Bajar grasa</option>
                <option value="explorar">Solo quiero explorar</option>
            </select>
            <button type="submit">Calcular y ver mi orientación</button>
            <p id="imcMessage" class="api-message" role="status" aria-live="polite"></p>
        </form>
        <div id="imcResults" aria-live="polite"></div>
        <p class="recommendation-disclaimer">La orientación es general, no diagnostica ni reemplaza a un profesional. El IMC por sí solo no determina qué suplemento necesitas. Ningún producto garantiza subir masa muscular o bajar grasa. Las sugerencias son opcionales, no hay obligación de comprar, y puedes revisar ingredientes y advertencias. Para menores de 18 años se requiere una evaluación distinta.</p>
    `);
}

async function calcularIMCYMostrarProductos(formulario) {
    const datos = new FormData(formulario);
    const edad = Number(datos.get("edad"));
    const peso = Number(datos.get("peso"));
    const estatura = Number(datos.get("estatura"));
    const objetivo = String(datos.get("objetivo") || "explorar");
    const mensaje = document.getElementById("imcMessage");
    const resultados = document.getElementById("imcResults");
    const boton = formulario.querySelector("button[type='submit']");
    boton.disabled = true;
    mensaje.textContent = "Calculando y consultando el catálogo...";
    mensaje.classList.remove("is-error");
    resultados.innerHTML = "";

    try {
        if (
            !Number.isInteger(edad) || edad < 18 || edad > 120
            || !Number.isFinite(peso) || peso < 20 || peso > 300
            || !Number.isFinite(estatura) || estatura < 100 || estatura > 250
        ) {
            throw new Error("Verifica la edad adulta, el peso y la estatura ingresados.");
        }

        const imc = peso / ((estatura / 100) ** 2);
        const categoriaIMC = imc < 18.5
            ? "bajo"
            : imc < 25
                ? "rango"
                : "alto";
        const interpretacion = categoriaIMC === "bajo"
            ? "IMC bajo respecto al intervalo de referencia para adultos."
            : categoriaIMC === "rango"
                ? "IMC dentro del intervalo de referencia para adultos."
                : "IMC por encima del intervalo de referencia para adultos.";
        const objetivoFinal = objetivo === "segun_imc"
            ? categoriaIMC === "bajo"
                ? "subir_masa"
                : categoriaIMC === "alto"
                    ? "bajar_grasa"
                    : "explorar"
            : objetivo;
        const orientacionIMC = categoriaIMC === "bajo"
            ? "Este resultado está por debajo del intervalo de referencia. El IMC no indica por sí solo por qué ni qué suplemento necesitas; consulta a un profesional, especialmente si has perdido peso sin proponértelo."
            : categoriaIMC === "alto"
                ? "Este resultado está por encima del intervalo de referencia. El IMC no mide directamente la grasa corporal ni define por sí solo un plan para bajar de peso; si ese es tu objetivo, busca orientación profesional."
                : "Este resultado está dentro del intervalo de referencia para adultos. El IMC no indica que necesites suplementos.";
        const objetivoTexto = {
            subir_masa: "subir masa muscular",
            bajar_grasa: "bajar grasa",
            explorar: "explorar productos"
        }[objetivoFinal] || "explorar productos";

        resultados.innerHTML = `
            <section class="imc-result">
                <h3>El IMC de la persona es ${imc.toFixed(1)}</h3>
                <p class="imc-formula">${peso.toFixed(1)} kg ÷ (${(estatura / 100).toFixed(2)} m × ${(estatura / 100).toFixed(2)} m) = ${imc.toFixed(1)}</p>
                <p>${interpretacion}</p>
                <p>${orientacionIMC}</p>
                <p>Objetivo para esta orientación: <strong>${objetivoTexto}</strong>. La sugerencia es opcional y no hay obligación de comprar.</p>
            </section>
            <section id="imcProductResults" class="imc-products">
                <h3>Sugerencias opcionales</h3>
                <p>Consultando el catálogo...</p>
            </section>
        `;
        mensaje.textContent = "";

        try {
            const respuesta = await apiRequest("/productos");
            const productos = (respuesta.datos || []).filter((producto) => Number(producto.stock) > 0);
            const contenedor = document.getElementById("imcProductResults");
            const sugerencias = objetivoFinal === "subir_masa"
                ? productos
                    .map((producto) => ({
                        producto,
                        texto: normalizarTexto(`${producto.nombre} ${producto.descripcion}`)
                    }))
                    .filter((resultado) =>
                        ["proteina", "whey", "suero", "creatina"].some((termino) =>
                            resultado.texto.includes(termino)
                        )
                    )
                    .slice(0, 3)
                    .map((resultado) => resultado.producto)
                : objetivoFinal === "explorar"
                    ? productos.slice(0, 3)
                    : [];
            const encabezado = objetivoFinal === "bajar_grasa"
                ? "Orientación para bajar grasa"
                : objetivoFinal === "subir_masa"
                    ? "Opciones que puedes explorar para acompañar tu objetivo"
                    : "Productos disponibles para explorar";
            const mensajeSugerencias = objetivoFinal === "bajar_grasa"
                ? "No recomendamos un suplemento para bajar grasa basándonos solo en el IMC. Los productos de esta tienda no son tratamientos para bajar de peso; consulta a un profesional para un plan adecuado."
                : objetivoFinal === "subir_masa"
                    ? sugerencias.length
                        ? "Estas son opciones de suplementos deportivos del catálogo, no un plan para ganar músculo. No producen resultados por sí solas: revisa sus etiquetas y consulta a un profesional para saber si son apropiadas para ti."
                        : "No encontramos opciones relacionadas disponibles en el catálogo. Puedes revisar todos los productos."
                    : "Estas son algunas opciones disponibles. El IMC no indica que debas consumir suplementos.";
            contenedor.innerHTML = `
                <h3>${encabezado}</h3>
                <p>${mensajeSugerencias}</p>
                ${sugerencias.length ? `
                    <div class="cards-grid">
                        ${sugerencias.map((producto) => `
                            <article class="card">
                                ${imagenProductoHTML(producto)}
                                <h4>${escaparHTML(producto.nombre)}</h4>
                                <p>${escaparHTML(producto.descripcion)}</p>
                                <p>${formatearPrecio(Number(producto.precio))}</p>
                                <button type="button" onclick="agregarCarrito(${Number(producto.id)})">Agregar al carrito</button>
                            </article>
                        `).join("")}
                    </div>
                ` : `<p>${productos.length
                    ? "No hay coincidencias para esta selección; puedes revisar todo el catálogo."
                    : "En este momento no hay productos disponibles."}</p>`}
                <button type="button" class="imc-catalog-button" onclick="mostrarProductos()">Ver todo el catálogo sin compromiso</button>
            `;
        } catch (error) {
            console.error("No fue posible consultar productos disponibles:", error);
            document.getElementById("imcProductResults").innerHTML = `
                <h3>Sugerencias de productos</h3>
                <p class="api-message">${escaparHTML(mensajeError(error))}</p>
                <button type="button" class="imc-catalog-button" onclick="mostrarProductos()">Reintentar en el catálogo</button>
            `;
        }
    } catch (error) {
        console.error("No fue posible calcular el IMC:", error);
        mensaje.textContent = mensajeError(error);
        mensaje.classList.add("is-error");
    } finally {
        boton.disabled = false;
    }
}

async function agregarCarrito(productoId) {
    if (!exigirSesionParaCompra()) {
        return;
    }

    try {
        const respuesta = await apiRequest(`/productos/${productoId}`);
        const producto = respuesta.producto;
        if (producto.stock < 1) {
            alert("Este producto no tiene unidades disponibles.");
            return;
        }

        const enCarrito = carrito.find((item) => item.producto_id === producto.id);
        if (enCarrito) {
            if (enCarrito.cantidad >= producto.stock) {
                alert("No hay suficiente stock para agregar otra unidad.");
                return;
            }
            enCarrito.cantidad += 1;
        } else {
            carrito.push({
                producto_id: producto.id,
                nombre: producto.nombre,
                precio: Number(producto.precio),
                cantidad: 1
            });
        }

        guardarCarrito();
        alert(`${producto.nombre} agregado al carrito.`);
    } catch (error) {
        alert(mensajeError(error));
    }
}

async function eliminarProducto(productoId) {
    if (!confirm("¿Deseas eliminar este producto del catálogo?")) {
        return;
    }

    try {
        await apiRequest(`/productos/${productoId}`, { method: "DELETE" });
        carrito = carrito.filter((item) => item.producto_id !== productoId);
        guardarCarrito();
        await mostrarProductos();
        await mostrarDestacadosInicio();
    } catch (error) {
        alert(mensajeError(error));
    }
}

async function mostrarInventario() {
    abrirModal("Inventario", "<p>Cargando inventario...</p>");

    try {
        const respuesta = await apiRequest("/productos");
        const tarjetas = (respuesta.datos || []).map((producto) => `
            <article class="card">
                <i class="fa-solid fa-warehouse" aria-hidden="true"></i>
                <h3>${escaparHTML(producto.nombre)}</h3>
                <p>Unidades disponibles: <strong>${producto.stock}</strong></p>
                ${esAdministrador() ? `
                    <form class="inventory-form api-form" data-product-id="${producto.id}">
                        <label>Actualizar stock<input name="stock" type="number" min="0" step="1" value="${producto.stock}" required></label>
                        <button type="submit">Guardar stock</button>
                        <p class="api-message" role="status"></p>
                    </form>` : ""}
            </article>
        `).join("");

        elementos.contenidoModal.innerHTML = tarjetas || "<p>No hay productos para mostrar.</p>";
    } catch (error) {
        elementos.contenidoModal.innerHTML = `<p class="api-message">${escaparHTML(mensajeError(error))}</p>`;
    }
}

function mostrarVentas() {
    if (!exigirSesionParaCompra()) {
        return;
    }

    if (!carrito.length) {
        abrirModal("Carrito de compras", "<h3>El carrito está vacío.</h3><p>Agrega productos del catálogo para iniciar tu compra.</p>");
        return;
    }

    const tarjetas = carrito.map((producto) => `
        <article class="card">
            <i class="fa-solid fa-bag-shopping" aria-hidden="true"></i>
            <h3>${escaparHTML(producto.nombre)}</h3>
            <p>${formatearPrecio(producto.precio)} × ${producto.cantidad}</p>
            <button type="button" onclick="cambiarCantidad(${producto.producto_id}, -1)">−</button>
            <button type="button" onclick="cambiarCantidad(${producto.producto_id}, 1)">+</button>
            <button type="button" class="btn-close" onclick="quitarDelCarrito(${producto.producto_id})">Quitar</button>
        </article>
    `).join("");
    apiRequest("/configuracion/checkout")
        .then((configuracion) => {
            const subtotal = carrito.reduce((suma, producto) => suma + producto.precio * producto.cantidad, 0);
            const costoEnvio = Number(configuracion.costo_envio);
            const total = subtotal + costoEnvio;

            abrirModal("Carrito de compras", `
                <div class="cards-grid">${tarjetas}</div>
                <p>Productos: ${formatearPrecio(subtotal)}</p>
                <p>Envío: ${formatearPrecio(costoEnvio)}</p>
                <p class="carrito-total">Total: ${formatearPrecio(total)}</p>
                <p>${configuracion.modo_demo
                    ? "<strong>Demostración local:</strong> no se conectará con Mercado Pago, no habrá cobros y el inventario no tendrá cambios netos."
                    : "El pago se procesará en el entorno de prueba de Mercado Pago. El inventario se reserva mientras completas el pago."}</p>
                <form id="checkoutForm" class="api-form">
                    <h3>Datos de envío</h3>
                    <label>Dirección<input name="direccion_envio" maxlength="255" autocomplete="street-address" required></label>
                    <label>Ciudad<input name="ciudad_envio" maxlength="100" autocomplete="address-level2" required></label>
                    <label>Departamento<input name="departamento_envio" maxlength="100" autocomplete="address-level1" required></label>
                    <label>Teléfono de contacto<input name="telefono_envio" type="tel" maxlength="30" autocomplete="tel" required></label>
                    <p class="api-message" role="status" id="saleMessage"></p>
                    <button type="submit">${configuracion.modo_demo ? "Crear pedido de demostración" : "Continuar a Mercado Pago"}</button>
                </form>
            `);
        })
        .catch((error) => {
            abrirModal("Carrito de compras", `
                <div class="cards-grid">${tarjetas}</div>
                <p class="api-message">${escaparHTML(mensajeError(error))}</p>
            `);
        });
}

function cambiarCantidad(productoId, cambio) {
    const producto = carrito.find((item) => item.producto_id === productoId);
    if (!producto) {
        return;
    }

    producto.cantidad += cambio;
    if (producto.cantidad <= 0) {
        carrito = carrito.filter((item) => item.producto_id !== productoId);
    }

    guardarCarrito();
    mostrarVentas();
}

function quitarDelCarrito(productoId) {
    carrito = carrito.filter((item) => item.producto_id !== productoId);
    guardarCarrito();
    mostrarVentas();
}

async function comprar(formulario) {
    const mensaje = document.getElementById("saleMessage");
    const boton = formulario.querySelector("button[type='submit']");
    const datosEnvio = Object.fromEntries(new FormData(formulario).entries());
    boton.disabled = true;

    try {
        const resultado = await apiRequest("/ventas", {
            method: "POST",
            body: JSON.stringify({
                ...datosEnvio,
                productos: carrito.map(({ producto_id, cantidad }) => ({
                    producto_id,
                    cantidad
                }))
            })
        });

        if (resultado.modo_demo === true) {
            const aprobado = window.confirm(
                "MODO DEMOSTRACIÓN LOCAL\n\nAceptar: simular pago aprobado.\nCancelar: simular pago rechazado.\n\nNo se realizará ningún cobro real."
            );
            const simulacion = await apiRequest(`/ventas/${resultado.venta.id}/pago/demo`, {
                method: "POST",
                body: JSON.stringify({ resultado: aprobado ? "aprobado" : "rechazado" })
            });

            if (aprobado) {
                carrito = [];
                guardarCarrito();
                mensaje.textContent = `Pedido #${simulacion.venta.id}: pago aprobado solo para demostración. No hubo cobro y el inventario no cambió.`;
            } else {
                mensaje.textContent = `Pedido #${simulacion.venta.id}: rechazo simulado. No hubo cobro y el inventario no cambió. Puedes intentar nuevamente.`;
            }
            boton.disabled = false;
            return;
        }

        const urlPago = new URL(resultado.url_pago);
        if (
            urlPago.protocol !== "https:"
            || !["mercadopago.com", "mercadopago.com.co"].some((dominio) =>
                urlPago.hostname === dominio || urlPago.hostname.endsWith(`.${dominio}`)
            )
        ) {
            throw new Error("Mercado Pago devolvió una URL de pago no válida.");
        }

        window.location.assign(urlPago.href);
    } catch (error) {
        console.error("No fue posible registrar la venta:", error);
        if (mensaje) {
            mensaje.textContent = mensajeError(error);
        } else {
            alert(mensajeError(error));
        }
        boton.disabled = false;
    }
}

function cerrarCompra() {
    elementos.compraModal.classList.add("hidden");
}

function formatearPrecio(valor) {
    return new Intl.NumberFormat("es-CO", {
        style: "currency",
        currency: "COP",
        maximumFractionDigits: 0
    }).format(valor);
}

function formatearFecha(valor) {
    const fecha = new Date(valor);
    if (Number.isNaN(fecha.getTime())) {
        return "Fecha no disponible";
    }

    return new Intl.DateTimeFormat("es-CO", {
        dateStyle: "medium",
        timeStyle: "short"
    }).format(fecha);
}

function detalleProductosVentaHTML(venta) {
    const productos = Array.isArray(venta.details) ? venta.details : [];
    if (!productos.length) {
        return "<p>Este pedido no tiene productos detallados.</p>";
    }

    return `
        <ul class="order-product-list">
            ${productos.map((detalle) => {
                const nombre = detalle.product?.nombre || "Producto no disponible";
                const cantidad = Number(detalle.cantidad);
                const precio = Number(detalle.precio_unitario);

                return `<li>${escaparHTML(nombre)} × ${cantidad} · ${formatearPrecio(precio * cantidad)}</li>`;
            }).join("")}
        </ul>
    `;
}

async function mostrarMisPedidos() {
    const lista = document.getElementById("myOrdersList");
    lista.innerHTML = "<p>Cargando pedidos...</p>";
    try {
        const respuesta = await apiRequest("/mis-ventas");
        const ventas = respuesta.datos || [];
        lista.innerHTML = ventas.length ? ventas.map((venta) => `
            <article class="item order-history-item">
                <div class="order-history-heading">
                    <strong>Pedido #${Number(venta.id)}</strong>
                    <span>${escaparHTML(formatearFecha(venta.creado_en))}</span>
                </div>
                ${detalleProductosVentaHTML(venta)}
                <p>Envío: ${formatearPrecio(Number(venta.costo_envio || 0))}</p>
                <p>Pago: <strong>${escaparHTML(venta.estado_pago)}</strong> · Envío: <strong>${escaparHTML(venta.estado_envio)}</strong></p>
                <p class="order-history-total">Total: ${formatearPrecio(Number(venta.total))}</p>
                <p>Dirección: ${escaparHTML(venta.direccion_envio)}, ${escaparHTML(venta.ciudad_envio)}, ${escaparHTML(venta.departamento_envio)}</p>
                ${venta.estado_pago === "pendiente" && venta.pago_id ? `
                    <button type="button" onclick="actualizarPago(${Number(venta.id)})">Actualizar estado del pago</button>
                ` : ""}
            </article>
        `).join("") : "<p>Aún no tienes pedidos.</p>";
    } catch (error) {
        lista.innerHTML = `<p class="api-message">${escaparHTML(mensajeError(error))}</p>`;
    }
}

async function actualizarPago(ventaId) {
    try {
        const respuesta = await apiRequest(`/ventas/${ventaId}/pago/actualizar`, { method: "POST" });
        alert(`Pedido #${ventaId}: pago ${respuesta.venta.estado_pago}.`);
        await mostrarMisPedidos();
    } catch (error) {
        alert(mensajeError(error));
    }
}

async function actualizarEstadoEnvio(ventaId, estado) {
    try {
        await apiRequest(`/ventas/${ventaId}/envio`, {
            method: "PUT",
            body: JSON.stringify({ estado_envio: estado })
        });
        await mostrarReportes();
    } catch (error) {
        alert(mensajeError(error));
    }
}

async function cancelarPedido(ventaId, esDemo = false) {
    const mensajeConfirmacion = esDemo
        ? `¿Retirar el pedido de demostración #${ventaId}? No hubo cobro ni cambio de inventario.`
        : `Verifica primero en Mercado Pago que el pedido #${ventaId} no se haya pagado. ¿Cancelar y liberar el inventario reservado?`;
    if (!confirm(mensajeConfirmacion)) {
        return;
    }
    try {
        await apiRequest(`/ventas/${ventaId}/cancelar`, { method: "POST" });
        await mostrarReportes();
    } catch (error) {
        alert(mensajeError(error));
    }
}

async function verificarRetornoPago() {
    const parametros = new URLSearchParams(window.location.search);
    const ventaId = parametros.get("venta");
    const pagoId = parametros.get("payment_id") || parametros.get("collection_id");
    if (!ventaId) {
        return;
    }

    try {
        if (!/^\d+$/.test(ventaId) || !sessionStorage.getItem(TOKEN_KEY)) {
            throw new Error("Inicia sesión con la cuenta que realizó el pedido para consultar su pago.");
        }

        if (!pagoId) {
            throw new Error("Mercado Pago no devolvió un identificador de pago. El pedido conserva el estado pendiente.");
        }

        const respuesta = await apiRequest(`/ventas/${ventaId}/pago/confirmar`, {
            method: "POST",
            body: JSON.stringify({ payment_id: pagoId })
        });
        alert(`Pedido #${ventaId}: pago ${respuesta.venta.estado_pago}.`);
        if (usuarioActual) {
            await mostrarMisPedidos();
        }
    } catch (error) {
        console.error("No fue posible verificar el retorno del pago:", error);
        alert(mensajeError(error));
    } finally {
        ["venta", "pago", "payment_id", "collection_id", "status", "collection_status"].forEach((clave) => {
            parametros.delete(clave);
        });
        const url = new URL(window.location.href);
        url.search = parametros.toString();
        window.history.replaceState({}, "", url);
    }
}

async function mostrarRecomendacionesCorreo() {
    const contenedor = document.getElementById("recommendationRecipients");
    try {
        const respuesta = await apiRequest("/usuarios/recomendaciones");
        const clientes = respuesta.datos || [];
        contenedor.innerHTML = clientes.length ? clientes.map((cliente) => `
            <form class="api-form recommendation-email-form" data-user-id="${Number(cliente.id)}">
                <h4>${escaparHTML(cliente.nombre)} · ${escaparHTML(cliente.correo)}</h4>
                <label>Asunto<input name="asunto" maxlength="120" value="Recomendaciones para ti en Suplementor" required></label>
                <label>Mensaje<textarea name="mensaje" minlength="20" maxlength="4000" required></textarea></label>
                <button type="submit">Enviar recomendación</button>
                <p class="api-message" role="status"></p>
            </form>
        `).join("") : "<p>No hay clientes que hayan aceptado recibir recomendaciones.</p>";
    } catch (error) {
        contenedor.innerHTML = `<p class="api-message">${escaparHTML(mensajeError(error))}</p>`;
    }
}

async function mostrarUsuarios() {
    elementos.usuariosModal.classList.remove("hidden");
    const lista = elementos.usuariosModal.querySelector(".lista");

    if (!esAdministrador()) {
        lista.innerHTML = "<p>La gestión de usuarios está disponible solo para administradores.</p>";
        return;
    }

    lista.innerHTML = "<p>Cargando usuarios...</p>";
    try {
        const respuesta = await apiRequest("/usuarios");
        const usuarios = respuesta.datos || [];
        const administradores = usuarios.filter((usuario) => usuario.rol === "Administrador").length;
        const filas = usuarios.map((usuario) => `
            <div class="item usuario-item">
                <i class="fa-solid ${usuario.rol === "Administrador" ? "fa-user-shield" : "fa-user"}" aria-hidden="true"></i>
                <span class="usuario-identidad"><strong>${escaparHTML(usuario.nombre)}</strong><br>${escaparHTML(usuario.correo)}</span>
                <span class="role-badge${usuario.rol === "Administrador" ? " role-badge-admin" : ""}">${escaparHTML(usuario.rol)}</span>
                ${usuario.rol === "Cliente" ? `
                    <span class="role-badge${usuario.bloqueado_en ? " role-badge-blocked" : ""}">${usuario.bloqueado_en ? "Bloqueado" : "Activo"}</span>
                    <div class="user-actions">
                        <button type="button" class="user-action-button" onclick="actualizarBloqueoCliente(${Number(usuario.id)}, ${!usuario.bloqueado_en})">${usuario.bloqueado_en ? "Reactivar" : "Bloquear"}</button>
                        <button type="button" class="user-action-button user-delete-button" onclick="eliminarCuentaCliente(${Number(usuario.id)})">Borrar</button>
                    </div>
                ` : ""}
            </div>
        `).join("");

        lista.innerHTML = `
            <form id="userCreateForm" class="api-form">
                <h3>Crear cuenta de usuario o administrador</h3>
                <p>Solo un administrador con sesión iniciada puede crear cuentas y asignar roles.</p>
                <label>Nombre<input name="nombre" maxlength="100" required></label>
                <label>Correo<input name="correo" type="email" maxlength="150" required></label>
                <label>Contraseña inicial (mínimo 8 caracteres)<input name="password" type="password" minlength="8" autocomplete="new-password" required></label>
                <label>Rol
                    <select name="rol" required>
                        <option value="Cliente">Cliente</option>
                        <option value="Empleado">Empleado</option>
                        <option value="Supervisor">Supervisor</option>
                        <option value="Administrador">Administrador</option>
                    </select>
                </label>
                <p class="role-help">Administradores registrados: <strong>${administradores}</strong>. Comparte la contraseña inicial por un canal privado y pídele actualizarla en <strong>Mi cuenta</strong>.</p>
                <button type="submit">Crear cuenta</button>
                <p class="api-message" role="status"></p>
            </form>
            <section class="api-form">
                <h3>Recomendaciones por correo</h3>
                <p>Solo se muestran clientes que dieron su consentimiento. Configura SMTP antes de enviar y usa recomendaciones informativas, no médicas.</p>
                <div id="recommendationRecipients"><p>Cargando clientes...</p></div>
            </section>
            <section class="api-form">
                <h3>Cuentas registradas</h3>
                <p>Bloquear impide iniciar sesión y conserva los pedidos. Solo se pueden borrar clientes sin pedidos asociados.</p>
                <div class="lista">${filas || "<p>No hay usuarios.</p>"}</div>
            </section>
        `;
        await mostrarRecomendacionesCorreo();
    } catch (error) {
        lista.innerHTML = `<p class="api-message">${escaparHTML(mensajeError(error))}</p>`;
    }
}

function cerrarUsuarios() {
    elementos.usuariosModal.classList.add("hidden");
}

async function actualizarBloqueoCliente(usuarioId, bloquear) {
    const accion = bloquear ? "bloquear" : "reactivar";
    if (!confirm(`¿Deseas ${accion} esta cuenta de cliente?`)) {
        return;
    }

    try {
        await apiRequest(`/usuarios/${usuarioId}/bloqueo`, {
            method: "PUT",
            body: JSON.stringify({ bloqueado: bloquear })
        });
        await mostrarUsuarios();
    } catch (error) {
        alert(mensajeError(error));
    }
}

async function eliminarCuentaCliente(usuarioId) {
    if (!confirm("¿Borrar definitivamente esta cuenta? Solo se permite si el cliente no tiene pedidos.")) {
        return;
    }

    try {
        const respuesta = await apiRequest(`/usuarios/${usuarioId}`, { method: "DELETE" });
        alert(respuesta.mensaje);
        await mostrarUsuarios();
    } catch (error) {
        alert(mensajeError(error));
    }
}

async function mostrarReportes() {
    elementos.reportesModal.classList.remove("hidden");
    const lista = elementos.reportesModal.querySelector(".lista");

    if (!esAdministrador()) {
        lista.innerHTML = "<p>Los reportes de ventas están disponibles solo para administradores.</p>";
        return;
    }

    lista.innerHTML = "<p>Cargando ventas...</p>";
    try {
        const respuesta = await apiRequest("/ventas");
        const ventas = respuesta.datos || [];
        const totalAprobado = ventas
            .filter((venta) => venta.estado_pago === "aprobado")
            .reduce((suma, venta) => suma + Number(venta.total), 0);
        const filas = ventas.map((venta) => `
            <article class="item order-history-item">
                <i class="fa-solid fa-receipt" aria-hidden="true"></i>
                <div class="order-history-content">
                    <div class="order-history-heading">
                        <strong>Pedido #${Number(venta.id)} · ${escaparHTML(venta.user.nombre)}</strong>
                        <span>${escaparHTML(venta.user.correo)} · ${escaparHTML(formatearFecha(venta.creado_en))}</span>
                    </div>
                    ${detalleProductosVentaHTML(venta)}
                    <p>Envío: ${formatearPrecio(Number(venta.costo_envio || 0))}</p>
                    <p>Pago: <strong>${escaparHTML(venta.estado_pago)}</strong> · Envío: <strong>${escaparHTML(venta.estado_envio)}</strong></p>
                    <p class="order-history-total">Total: ${formatearPrecio(Number(venta.total))}</p>
                    <p>${escaparHTML(venta.direccion_envio)}, ${escaparHTML(venta.ciudad_envio)}, ${escaparHTML(venta.departamento_envio)} · ${escaparHTML(venta.telefono_envio)}</p>
                    ${venta.estado_pago === "aprobado" ? `
                        <label>Estado del envío
                            <select onchange="actualizarEstadoEnvio(${Number(venta.id)}, this.value)">
                                ${venta.estado_envio === "pendiente" ? '<option value="pendiente" selected disabled>Pendiente</option>' : ""}
                                <option value="preparando"${venta.estado_envio === "preparando" ? " selected" : ""}>Preparando</option>
                                <option value="enviado"${venta.estado_envio === "enviado" ? " selected" : ""}>Enviado</option>
                                <option value="entregado"${venta.estado_envio === "entregado" ? " selected" : ""}>Entregado</option>
                            </select>
                        </label>
                    ` : venta.estado_pago === "pendiente" ? `
                        <button type="button" onclick="cancelarPedido(${Number(venta.id)})">Cancelar y liberar inventario</button>
                    ` : ["demo_aprobado", "demo_rechazado"].includes(venta.estado_pago) ? `
                        <button type="button" onclick="cancelarPedido(${Number(venta.id)}, true)">Retirar pedido de demostración</button>
                    ` : ""}
                </div>
            </article>
        `).join("");

        lista.innerHTML = `
            <p>Pedidos registrados: <strong>${ventas.length}</strong></p>
            <p>Total de pagos aprobados: <strong>${formatearPrecio(totalAprobado)}</strong></p>
            <p>Antes de cancelar un pedido pendiente, verifica en Mercado Pago que no haya sido pagado. Los pedidos de demostración están identificados y no cambian el inventario.</p>
            ${filas || "<p>Aún no hay ventas registradas.</p>"}
        `;
    } catch (error) {
        lista.innerHTML = `<p class="api-message">${escaparHTML(mensajeError(error))}</p>`;
    }
}

function cerrarReportes() {
    elementos.reportesModal.classList.add("hidden");
}

function mostrarInicio() {
    elementos.inicioModal.classList.remove("hidden");
}

function cerrarInicio() {
    elementos.inicioModal.classList.add("hidden");
}

function abrirModuloDesdeInicio(modulo) {
    cerrarInicio();

    switch (modulo) {
        case "productos":
            mostrarProductos();
            break;
        case "inventario":
            mostrarInventario();
            break;
        case "ventas":
            mostrarVentas();
            break;
        case "usuarios":
            mostrarUsuarios();
            break;
        case "reportes":
            mostrarReportes();
            break;
        default:
            console.error("Módulo de inicio no reconocido:", modulo);
    }
}

function mostrarCuenta() {
    if (!usuarioActual) {
        abrirLogin();
        elementos.loginMessage.textContent = "Inicia sesión para consultar tu cuenta.";
        return;
    }

    elementos.accountDetails.innerHTML = `
        <p><strong>Nombre:</strong> ${escaparHTML(usuarioActual.nombre)}</p>
        <p><strong>Correo:</strong> ${escaparHTML(usuarioActual.correo)}</p>
        <p><strong>Teléfono:</strong> ${escaparHTML(usuarioActual.telefono || "No registrado")}</p>
        <p><strong>Rol:</strong> ${escaparHTML(usuarioActual.rol)}</p>
    `;
    document.getElementById("profileName").value = usuarioActual.nombre || "";
    document.getElementById("profileEmail").value = usuarioActual.correo || "";
    document.getElementById("profilePhone").value = usuarioActual.telefono || "";
    document.getElementById("profileCurrentPassword").value = "";
    document.getElementById("pendingEmailMessage").textContent = usuarioActual.correo_pendiente
        ? `Esperando confirmación en ${usuarioActual.correo_pendiente}. El correo actual sigue activo hasta verificar el enlace.`
        : "";
    document.getElementById("profileForm").querySelector(".api-message").textContent = "";
    document.getElementById("recommendationConsent").checked = Boolean(usuarioActual.acepta_recomendaciones);
    document.getElementById("changePasswordForm").reset();
    elementos.cuentaModal.classList.remove("hidden");
    mostrarMisPedidos();
}

function cerrarCuenta() {
    elementos.cuentaModal.classList.add("hidden");
}

function cerrarModalActivo() {
    cerrarModal();
    cerrarCuenta();
    cerrarLogin();
    cerrarCompra();
    cerrarUsuarios();
    cerrarReportes();
    cerrarInicio();
}

function abrirRedSocial(nombre, url) {
    const salir = confirm(
        `Estás a punto de salir de Suplementor para visitar ${nombre}.\n\n¿Deseas continuar?`
    );

    if (salir) {
        window.open(url, "_blank", "noopener,noreferrer");
    }
}

async function manejarFormularioAPI(evento) {
    const formulario = evento.target;
    if (!(formulario instanceof HTMLFormElement)) {
        return;
    }
    if (formulario.id === "loginForm" || formulario.id === "registerForm") {
        return;
    }

    if (formulario.id === "imcForm") {
        evento.preventDefault();
        await calcularIMCYMostrarProductos(formulario);
        return;
    }

    if (formulario.id === "checkoutForm") {
        evento.preventDefault();
        await comprar(formulario);
        return;
    }

    evento.preventDefault();
    const datos = Object.fromEntries(new FormData(formulario).entries());
    const mensaje = formulario.querySelector(".api-message");
    const boton = formulario.querySelector("button[type='submit']");
    if (boton) {
        boton.disabled = true;
    }
    if (mensaje) {
        mensaje.textContent = "Guardando...";
    }

    try {
        if (formulario.id === "profileForm") {
            const respuesta = await apiRequest("/auth/profile", {
                method: "PUT",
                body: JSON.stringify(datos)
            });
            usuarioActual = respuesta.usuario;
            formulario.elements.current_password.value = "";
            document.getElementById("accountDetails").innerHTML = `
                <p><strong>Nombre:</strong> ${escaparHTML(usuarioActual.nombre)}</p>
                <p><strong>Correo:</strong> ${escaparHTML(usuarioActual.correo)}</p>
                <p><strong>Teléfono:</strong> ${escaparHTML(usuarioActual.telefono || "No registrado")}</p>
                <p><strong>Rol:</strong> ${escaparHTML(usuarioActual.rol)}</p>
            `;
            document.getElementById("pendingEmailMessage").textContent = usuarioActual.correo_pendiente
                ? `Esperando confirmación en ${usuarioActual.correo_pendiente}. El correo actual sigue activo hasta verificar el enlace.`
                : "";
            if (mensaje) {
                mensaje.textContent = respuesta.mensaje;
            }
        } else if (formulario.id === "recommendationConsentForm") {
            const respuesta = await apiRequest("/auth/recomendaciones", {
                method: "PUT",
                body: JSON.stringify({
                    acepta_recomendaciones: document.getElementById("recommendationConsent").checked
                })
            });
            usuarioActual = respuesta.usuario;
            if (mensaje) {
                mensaje.textContent = respuesta.mensaje;
            }
        } else if (formulario.classList.contains("recommendation-email-form")) {
            const resultado = await apiRequest(
                `/usuarios/${Number(formulario.dataset.userId)}/recomendaciones`,
                {
                    method: "POST",
                    body: JSON.stringify(datos)
                }
            );
            if (mensaje) {
                mensaje.textContent = resultado.mensaje;
            }
            formulario.reset();
        } else if (formulario.id === "changePasswordForm") {
            const resultado = await apiRequest("/auth/password", {
                method: "PUT",
                body: JSON.stringify(datos)
            });

            cerrarCuenta();
            limpiarSesion();
            document.getElementById("loginForm").reset();
            abrirLogin();
            elementos.loginMessage.textContent = resultado.mensaje;
        } else if (formulario.id === "productCreateForm") {
            await apiRequest("/productos", {
                method: "POST",
                body: datosFormularioProducto(formulario)
            });
            await mostrarProductos();
            await mostrarDestacadosInicio();
        } else if (formulario.classList.contains("product-edit-form")) {
            const datosProducto = datosFormularioProducto(formulario);
            datosProducto.set("_method", "PUT");
            await apiRequest(`/productos/${formulario.dataset.productId}`, {
                method: "POST",
                body: datosProducto
            });
            await mostrarProductos();
            await mostrarDestacadosInicio();
        } else if (formulario.classList.contains("inventory-form")) {
            await apiRequest(`/inventario/${formulario.dataset.productId}`, {
                method: "PUT",
                body: JSON.stringify({ stock: Number(datos.stock) })
            });
            await mostrarInventario();
        } else if (formulario.id === "userCreateForm") {
            await apiRequest("/usuarios", {
                method: "POST",
                body: JSON.stringify(datos)
            });
            await mostrarUsuarios();
        }
    } catch (error) {
        console.error("No fue posible guardar los datos:", error);
        if (mensaje) {
            mensaje.textContent = mensajeError(error);
        } else {
            alert(mensajeError(error));
        }
    } finally {
        if (boton && boton.isConnected) {
            boton.disabled = false;
        }
    }
}

document.addEventListener("keydown", (evento) => {
    if (evento.key === "Escape") {
        cerrarModalActivo();
    }
});

document.addEventListener("change", (evento) => {
    const entrada = evento.target;
    if (!(entrada instanceof HTMLInputElement) || !entrada.matches("[data-product-image-input]")) {
        return;
    }

    const vistaPrevia = entrada.form?.querySelector("[data-product-image-preview]");
    const archivo = entrada.files?.[0];
    if (!vistaPrevia || !archivo) {
        return;
    }

    const urlAnterior = vistaPrevia.dataset.objectUrl;
    if (urlAnterior) {
        URL.revokeObjectURL(urlAnterior);
    }

    const urlNueva = URL.createObjectURL(archivo);
    vistaPrevia.dataset.objectUrl = urlNueva;
    vistaPrevia.src = urlNueva;
    vistaPrevia.hidden = false;
    vistaPrevia.addEventListener("load", () => {
        URL.revokeObjectURL(urlNueva);
        if (vistaPrevia.dataset.objectUrl === urlNueva) {
            delete vistaPrevia.dataset.objectUrl;
        }
    }, { once: true });
});

document.addEventListener("click", (evento) => {
    const enlace = evento.target.closest("a[href='#']");
    if (enlace) {
        evento.preventDefault();
    }

    const modales = [
        elementos.modal,
        elementos.loginModal,
        elementos.compraModal,
        elementos.usuariosModal,
        elementos.reportesModal,
        elementos.inicioModal,
        elementos.cuentaModal
    ];
    if (modales.includes(evento.target)) {
        evento.target.classList.add("hidden");
    }
});

document.addEventListener("submit", manejarFormularioAPI);
document.getElementById("loginForm").addEventListener("submit", (evento) => {
    evento.preventDefault();
    login();
});
document.getElementById("registerForm").addEventListener("submit", (evento) => {
    evento.preventDefault();
    registrarCliente();
});
actualizarContadorCarrito();
mostrarDestacadosInicio();
restaurarSesion().then(verificarRetornoPago);
