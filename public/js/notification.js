/**
 * Muestra una notificación moderna en la esquina superior derecha.
 * @param {'success'|'alert'|'info'|'error'} type - Tipo de notificación.
 * @param {string} message - Texto que se mostrará.
 * @param {number} [duration=4000] - Duración en milisegundos antes de desaparecer.
 */
function showNotification(type, message, duration = 4000) {
    // Crear el contenedor si aún no existe en el DOM
    let container = document.getElementById('toast-container');
    if (!container) {
    container = document.createElement('div');
    container.id = 'toast-container';
    container.className = 'toast-container';
    document.body.appendChild(container);
    }

    // Iconos SVG minimalistas para cada tipo
    const icons = {
    success: `<svg fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>`,
    alert: `<svg fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>`,
    info: `<svg fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>`,
    error: `<svg fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>`
    };

    const validType = icons[type] ? type : 'info';

    // Crear el elemento de la notificación
    const toast = document.createElement('div');
    toast.className = `toast toast-${validType}`;
    toast.innerHTML = `
    <div class="toast-icon">${icons[validType]}</div>
    <div class="toast-message">${message}</div>
    <button class="toast-close" aria-label="Cerrar">
        <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
        </svg>
    </button>
    <div class="toast-progress" style="transition: transform ${duration}ms linear;"></div>
    `;

    container.appendChild(toast);

    // Activar animación de entrada y barra de progreso
    requestAnimationFrame(() => {
    toast.classList.add('show');
    const progressBar = toast.querySelector('.toast-progress');
    if (progressBar) {
        progressBar.style.transform = 'scaleX(0)';
    }
    });

    // Función para cerrar y eliminar del DOM
    const removeToast = () => {
    toast.classList.remove('show');
    toast.classList.add('hide');
    toast.addEventListener('transitionend', () => toast.remove(), { once: true });
    };

    // Temporizador automático
    const timer = setTimeout(removeToast, duration);

    // Cierre manual con la "X"
    toast.querySelector('.toast-close').addEventListener('click', () => {
    clearTimeout(timer);
    removeToast();
    });
}