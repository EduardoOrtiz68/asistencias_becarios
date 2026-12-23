/* ==========================================
   BRAVO MONTACARGAS
   GENERADOR DE CREDENCIAL JPG
========================================== */

async function descargarJPG(datos) {

    try {

        // ==================================
        // CREAR CANVAS
        // ==================================

        const canvas = document.createElement("canvas");

        canvas.width = 638;
        canvas.height = 1011;

        const ctx = canvas.getContext("2d");

        // ==================================
        // FONDO BLANCO
        // ==================================

        ctx.fillStyle = "#ffffff";

        ctx.fillRect(
            0,
            0,
            638,
            1011
        );

        // ==================================
        // DECORACIÓN ROJA
        // ==================================

        ctx.fillStyle = "#b50925";

        ctx.beginPath();

        ctx.moveTo(0, 910);

        ctx.lineTo(638, 800);

        ctx.lineTo(638, 1011);

        ctx.lineTo(0, 1011);

        ctx.closePath();

        ctx.fill();

        // ==================================
        // CARGAR IMÁGENES
        // ==================================

        const logo = await cargarImagen(
            "images/bravo-logo.png"
        );

        const foto = await cargarImagen(
            "images/icono-bm-usuario.png"
        );

        // ==================================
        // DIBUJAR LOGO
        // ==================================

        ctx.drawImage(
            logo,
            130,
            60,
            378,
            103
        );

        // ==================================
        // DIBUJAR FOTO
        // ==================================

        ctx.drawImage(
            foto,
            194,
            225,
            250,
            250
        );

        // ==================================
        // NOMBRE DEL EMPLEADO
        // ==================================

        ctx.textAlign = "center";

        ctx.fillStyle = "#171717";

        ctx.font = "bold 40px Arial";

        ctx.fillText(
            datos.nombre,
            319,
            555,
            580
        );

        // ==================================
        // TIPO DE COLABORADOR Y ÁREA
        // ==================================

        ctx.fillStyle = "#555555";

        ctx.font = "bold 28px Arial";

        const descripcion =
            datos.descripcion ||
            `${datos.tipo}: ${datos.area}`;

        ctx.fillText(
            descripcion,
            319,
            610,
            580
        );

        // ==================================
        // GENERAR CÓDIGO DE BARRAS
        // ==================================

        const resultado = calcularBarras(
            datos.codigo
        );

        const escala = Math.min(
            2.25,
            500 / resultado.anchoTotal
        );

        const ancho =
            resultado.anchoTotal * escala;

        const inicio =
            (638 - ancho) / 2;

        // FONDO BLANCO DEL CÓDIGO

        ctx.fillStyle = "#ffffff";

        ctx.fillRect(
            inicio - 15,
            665,
            ancho + 30,
            180
        );

        // DIBUJAR BARRAS

        ctx.fillStyle = "#000000";

        resultado.barras.forEach(barra => {

            ctx.fillRect(
                inicio + barra.x * escala,
                685,
                barra.ancho * escala,
                115
            );

        });

        // ==================================
        // IDENTIFICADOR DEL EMPLEADO
        // ==================================

        ctx.fillStyle = "#000000";

        ctx.font = "22px Arial";

        ctx.fillText(
            datos.codigo,
            319,
            830
        );

        // ==================================
        // GENERAR JPG
        // ==================================

        canvas.toBlob(

            function(blob) {

                if (!blob) {

                    alert(
                        "No se pudo generar la credencial."
                    );

                    return;
                }

                const url =
                    URL.createObjectURL(blob);

                const enlace =
                    document.createElement("a");

                enlace.href = url;

                enlace.download =
                    "Credencial_" +
                    datos.codigo +
                    ".jpg";

                document.body.appendChild(enlace);

                enlace.click();

                enlace.remove();

                setTimeout(function() {

                    URL.revokeObjectURL(url);

                }, 1000);

            },

            "image/jpeg",

            0.95

        );

    } catch (error) {

        console.error(
            "Error al generar credencial:",
            error
        );

        alert(
            "No fue posible generar la credencial: "
            + error.message
        );

    }

}