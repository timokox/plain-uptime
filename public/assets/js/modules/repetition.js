// Shows only the fields of the chosen repetition. Without scripts all of them stay visible.

export function init(form) {
    const select = form.elements.repetition;
    const parts = form.querySelectorAll('[data-repetition]');
    const update = () => {
        for (const part of parts) {
            part.hidden = !part.dataset.repetition.split(' ').includes(select.value);
        }
    };

    select.addEventListener('change', update);
    update();
}
