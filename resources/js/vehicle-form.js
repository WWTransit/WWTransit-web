const form = document.querySelector('[data-vehicle-form]');

if (form) {
    const mode = form.elements.transport_mode;
    const model = form.elements.model;

    function updateFields() {
        for (const field of form.querySelectorAll('[data-modes]')) {
            field.hidden = !field.dataset.modes.split(' ').includes(mode.value);
            field.querySelector('input').disabled = field.hidden;
        }

        for (const option of form.querySelectorAll('option[data-mode]')) {
            option.disabled = option.dataset.mode !== mode.value
                || (option.dataset.type && option.dataset.type !== model.value);
        }
    }

    mode.addEventListener('change', updateFields);
    model.addEventListener('input', updateFields);
    updateFields();
}
