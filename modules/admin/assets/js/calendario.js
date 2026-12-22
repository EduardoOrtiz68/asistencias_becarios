const calendario = document.getElementById("calendario");
const tituloMes = document.getElementById("mesActual");
const tituloFecha = document.getElementById("fechaSeleccionada");
const detalle = document.getElementById("detalleAsistencia");

const hoy = new Date();

let mesVisible = new Date(
    hoy.getFullYear(),
    hoy.getMonth(),
    1
);

let fechaSeleccionada = fechaLocal(hoy);

function fechaLocal(fecha) {
    const y = fecha.getFullYear();
    const m = String(fecha.getMonth() + 1).padStart(2, "0");
    const d = String(fecha.getDate()).padStart(2, "0");

    return `${y}-${m}-${d}`;
}

function horasFecha(fecha) {
    return Number(asistencias[fecha]?.horas || 0);
}

function formatoHoras(horas) {
    return `${horas.toFixed(2)} h`;
}

function sumarHoras(inicio, fin) {
    let total = 0;

    const fecha = new Date(inicio);

    while (fecha <= fin) {
        total += horasFecha(fechaLocal(fecha));
        fecha.setDate(fecha.getDate() + 1);
    }

    return total;
}

function actualizarResumen() {
    const hoyLocal = fechaLocal(hoy);

    document.getElementById("horasHoy").textContent =
        formatoHoras(horasFecha(hoyLocal));

    const inicioSemana = new Date(hoy);

    const diaSemana = (hoy.getDay() + 6) % 7;

    inicioSemana.setDate(
        hoy.getDate() - diaSemana
    );

    const finSemana = new Date(inicioSemana);
    finSemana.setDate(finSemana.getDate() + 6);

    document.getElementById("horasSemana").textContent =
        formatoHoras(sumarHoras(inicioSemana, finSemana));

    const inicioMes = new Date(
        hoy.getFullYear(),
        hoy.getMonth(),
        1
    );

    const finMes = new Date(
        hoy.getFullYear(),
        hoy.getMonth() + 1,
        0
    );

    document.getElementById("horasMes").textContent =
        formatoHoras(sumarHoras(inicioMes, finMes));
}

function crearFila(etiqueta, valor) {
    const fila = document.createElement("div");
    fila.className = "detail-row";

    const nombre = document.createElement("span");
    nombre.textContent = etiqueta;

    const dato = document.createElement("strong");
    dato.textContent = valor;

    fila.append(nombre, dato);

    return fila;
}

function mostrarDetalle(fecha) {
    fechaSeleccionada = fecha;

    const [y, m, d] = fecha.split("-").map(Number);

    const fechaObjeto = new Date(y, m - 1, d);

    tituloFecha.textContent =
        fechaObjeto.toLocaleDateString("es-MX", {
            day: "numeric",
            month: "long",
            year: "numeric"
        });

    detalle.replaceChildren();

    const datos = asistencias[fecha];

    if (!datos || datos.registros.length === 0) {
        const mensaje = document.createElement("p");
        mensaje.className = "empty-state";
        mensaje.textContent = "No hay registros para esta fecha.";
        detalle.appendChild(mensaje);
        renderizarCalendario();
        return;
    }

    datos.registros.forEach((registro, indice) => {
        const titulo = document.createElement("h3");
        titulo.textContent = `Jornada ${indice + 1}`;
        titulo.style.fontSize = "14px";
        titulo.style.marginTop = "18px";

        detalle.appendChild(titulo);

        detalle.appendChild(
            crearFila("Entrada", registro.entrada)
        );

        detalle.appendChild(
            crearFila("Salida", registro.salida || "Pendiente")
        );

        detalle.appendChild(
            crearFila(
                "Horas trabajadas",
                formatoHoras(registro.horas)
            )
        );

        const retraso = registro.entrada > "09:10";

        detalle.appendChild(
            crearFila(
                "Puntualidad",
                retraso ? "Con retraso" : "A tiempo"
            )
        );

        if (registro.salida) {
            detalle.appendChild(
                crearFila(
                    "Salida",
                    registro.salida < "18:00"
                        ? "Salida temprana"
                        : "Horario cumplido"
                )
            );
        }
    });

    detalle.appendChild(
        crearFila(
            "Total del día",
            formatoHoras(datos.horas)
        )
    );

    renderizarCalendario();
}

function renderizarCalendario() {
    calendario.replaceChildren();

    const año = mesVisible.getFullYear();
    const mes = mesVisible.getMonth();

    tituloMes.textContent =
        mesVisible.toLocaleDateString("es-MX", {
            month: "long",
            year: "numeric"
        });

    const primerDia = new Date(año, mes, 1);
    const diasMes = new Date(año, mes + 1, 0).getDate();

    const espacios = (primerDia.getDay() + 6) % 7;

    for (let i = 0; i < espacios; i++) {
        const vacio = document.createElement("div");
        vacio.className = "calendar-empty";
        calendario.appendChild(vacio);
    }

    for (let dia = 1; dia <= diasMes; dia++) {
        const fecha = fechaLocal(new Date(año, mes, dia));
        const horas = horasFecha(fecha);
        const tieneRegistro = Boolean(asistencias[fecha]);

        const boton = document.createElement("button");
        boton.type = "button";
        boton.className = "calendar-day";

        if (tieneRegistro) boton.classList.add("worked");
        if (fecha === fechaSeleccionada) {
            boton.classList.add("selected");
        }
        if (fecha === fechaLocal(hoy)) {
            boton.classList.add("today");
        }

        const numero = document.createElement("span");
        numero.className = "day-number";
        numero.textContent = dia;

        boton.appendChild(numero);

        if (tieneRegistro) {
            const textoHoras = document.createElement("span");
            textoHoras.className = "day-hours";
            textoHoras.textContent = formatoHoras(horas);
            boton.appendChild(textoHoras);
        }

        boton.setAttribute(
            "aria-label",
            `Ver asistencia del ${fecha}`
        );

        boton.addEventListener("click", () => {
            mostrarDetalle(fecha);
        });

        calendario.appendChild(boton);
    }
}

document.getElementById("mesAnterior")
    .addEventListener("click", () => {
        mesVisible.setMonth(mesVisible.getMonth() - 1);
        renderizarCalendario();
    });

document.getElementById("mesSiguiente")
    .addEventListener("click", () => {
        mesVisible.setMonth(mesVisible.getMonth() + 1);
        renderizarCalendario();
    });

actualizarResumen();
mostrarDetalle(fechaSeleccionada);