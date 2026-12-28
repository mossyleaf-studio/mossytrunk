import { nextTick } from 'vue';

const PLANNING = '.agenda-block__heading, .agenda-row, .agenda-block .empty-state, .planning-page__overview';

export async function slideThrough(
    scope: HTMLElement | null,
    change: () => void,
    movers: () => Iterable<HTMLElement> = () => scope?.querySelectorAll<HTMLElement>(PLANNING) ?? [],
    arriving = 0,
) {
    const tops = new Map([...movers()].map((element) => [element, element.getBoundingClientRect().top]));
    change();
    await nextTick();
    const moved = [...movers()];
    for (const element of moved) {
        delete element.dataset['sliding'];
        element.style.transition = 'none';
        element.style.translate = '';
    }
    const shifts = moved.map((element) => {
        const was = tops.get(element);
        return was === undefined ? arriving : was - element.getBoundingClientRect().top;
    });
    moved.forEach((element, index) => { element.style.translate = shifts[index] ? `0 ${shifts[index]}px` : ''; });
    moved[0]?.getBoundingClientRect();
    moved.forEach((element, index) => {
        element.style.transition = '';
        if (!shifts[index]) return;
        element.dataset['sliding'] = '';
        element.style.translate = '';
    });
}

export function slideAcross(elements: Iterable<HTMLElement>, percent: number) {
    const moved = [...elements];
    for (const element of moved) {
        delete element.dataset['sliding'];
        element.style.transition = 'none';
        element.style.translate = `${percent}% 0`;
    }
    moved[0]?.getBoundingClientRect();
    for (const element of moved) {
        element.style.transition = '';
        element.dataset['sliding'] = '';
        element.style.translate = '';
    }
}

export function stillSliding(elements: Iterable<HTMLElement>) {
    for (const element of elements) {
        delete element.dataset['sliding'];
        element.style.translate = '';
    }
}

export const reducedMotion = () => matchMedia('(prefers-reduced-motion: reduce)').matches;
