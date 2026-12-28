// Pide confirmación antes de enviar cualquier formulario con data-confirm.
document.addEventListener('submit', (event) => {
    const message = event.target.dataset.confirm;

    if (message && ! window.confirm(message)) {
        event.preventDefault();
    }
});
