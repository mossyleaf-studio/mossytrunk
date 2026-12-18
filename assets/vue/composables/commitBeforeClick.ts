const focusedNumberField = () => {
    const active = document.activeElement;
    return active instanceof HTMLElement && active.getAttribute('role') === 'spinbutton' ? active : null;
};

const clickedAction = (event: Event) =>
    event.target instanceof Element && event.target.closest('button:not(:disabled), a[href]') !== null;

export function installCommitBeforeClick() {
    document.addEventListener('mousedown', (event) => {
        if (focusedNumberField() && clickedAction(event)) event.preventDefault();
    });
    document.addEventListener('click', (event) => {
        if (clickedAction(event)) focusedNumberField()?.blur();
    }, true);
}
