const focusedNumberField = () => {
    const active = document.activeElement;
    return active instanceof HTMLElement && active.getAttribute('role') === 'spinbutton' ? active : null;
};

const clickedAction = (event: Event) =>
    event.target instanceof Element ? event.target.closest<HTMLElement>('button:not(:disabled, [aria-disabled="true"]), a[href]') : null;

export function commitTypedNumber(): void {
    const field = focusedNumberField();
    field?.blur();
    field?.focus({ preventScroll: true });
}

export function installCommitBeforeClick() {
    document.addEventListener('mousedown', (event) => {
        if (focusedNumberField() && clickedAction(event)) event.preventDefault();
    });
    document.addEventListener('click', (event) => {
        const action = clickedAction(event);
        const field = focusedNumberField();
        if (!action || !field || event.detail === 0) return;
        field.blur();
        action.focus({ preventScroll: true });
    }, true);
}
