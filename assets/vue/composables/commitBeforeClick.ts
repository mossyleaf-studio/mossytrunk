const NUMBER_FIELD = '[role="spinbutton"]';
const PENDING_FIELD = `${NUMBER_FIELD}, [data-commit-before-click]`;

const focusedField = (selector: string) => {
    const active = document.activeElement;
    return active instanceof HTMLElement && active.matches(selector) ? active : null;
};

const clickedAction = (event: Event) =>
    event.target instanceof Element ? event.target.closest<HTMLElement>('button:not(:disabled, [aria-disabled="true"]), a[href]') : null;

export function commitTypedNumber(): void {
    const field = focusedField(NUMBER_FIELD);
    field?.blur();
    field?.focus({ preventScroll: true });
}

export function installCommitBeforeClick() {
    document.addEventListener('mousedown', (event) => {
        if (focusedField(PENDING_FIELD) && clickedAction(event)) event.preventDefault();
    });
    document.addEventListener('click', (event) => {
        const action = clickedAction(event);
        const field = focusedField(PENDING_FIELD);
        if (!action || !field || event.detail === 0) return;
        field.blur();
        action.focus({ preventScroll: true });
    }, true);
}
