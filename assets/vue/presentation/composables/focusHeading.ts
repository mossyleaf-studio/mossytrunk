export function focusHeading(...selectors: string[]) {
    const heading = selectors.map((selector) => document.querySelector<HTMLElement>(selector)).find(Boolean);
    if (!heading) return;
    heading.tabIndex = -1;
    heading.focus();
}
