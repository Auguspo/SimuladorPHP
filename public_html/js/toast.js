/**
 * Componente Toast reutilizable.
 * Uso desde cualquier archivo JS:
 *   showToast('Mensaje de error', 'error', 5000);
 *   showToast('Operación exitosa', 'success', 3000);
 *   showToast('Atención', 'warning', 4000);
 *   showToast('Información', 'info', 4000);
 */
window.showToast = function(message, type = 'error', duration = 5000, action = null) {
    if (!message) return;

    let container = document.getElementById('toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toast-container';
        document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    toast.className = 'toast ' + type;
    toast.style.setProperty('--toast-duration', duration + 'ms');

    const icons = {
        error:   '✕',
        success: '✔',
        warning: '⚠',
        info:    'ℹ'
    };

    toast.innerHTML =
        '<div class="toast-icon">' + (icons[type] || icons.error) + '</div>' +
        '<div class="toast-message">' + String(message).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</div>' +
        '<button class="toast-close" aria-label="Cerrar">✕</button>';

    // Acción opcional dentro del toast, por ejemplo { label: 'Deshacer', onClick: fn }
    if (action && action.label && typeof action.onClick === 'function') {
        const btnAction = document.createElement('button');
        btnAction.type = 'button';
        btnAction.className = 'toast-action';
        btnAction.textContent = action.label;
        btnAction.addEventListener('click', function() {
            action.onClick();
            toast.remove();
        });
        toast.insertBefore(btnAction, toast.querySelector('.toast-close'));
    }

    const btnClose = toast.querySelector('.toast-close');
    btnClose.addEventListener('click', function() {
        toast.style.animation = 'none';
        toast.style.opacity = '0';
        toast.style.transform = 'translateX(120px) scale(0.95)';
        setTimeout(function() { toast.remove(); }, 300);
    });

    container.appendChild(toast);

    // Forzar reflow para que la animación de entrada se aplique
    toast.offsetHeight;

    // Auto-remover tras el duration
    setTimeout(function() {
        if (toast.isConnected) {
            toast.style.animation = 'toast-out 0.3s ease-in forwards';
            setTimeout(function() { toast.remove(); }, 300);
        }
    }, duration);
};
