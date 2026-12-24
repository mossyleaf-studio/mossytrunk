export function ignoreWhenUnavailable(event: Event) {
    if ((event.currentTarget as HTMLElement).getAttribute('aria-disabled') !== 'true') return;
    event.preventDefault();
    event.stopImmediatePropagation();
}
