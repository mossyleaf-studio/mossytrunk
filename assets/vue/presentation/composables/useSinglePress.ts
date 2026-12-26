import { onBeforeUnmount, onMounted } from 'vue';

const DOUBLE_PRESS_MS = 400;
const DOUBLE_PRESS_PX = 10;
const PRESS_EVENTS = ['pointerdown', 'mousedown', 'click'] as const;

export function useSinglePress(shown: () => unknown, controls: string): void {
    let lastClick: { at: number; x: number; y: number; shown: unknown } | null = null;

    function isSecondPress(event: MouseEvent) {
        if (event.detail > 1 && (event.target as Element).closest(controls)) return true;
        return lastClick !== null
            && shown() !== lastClick.shown
            && event.timeStamp - lastClick.at < DOUBLE_PRESS_MS
            && Math.hypot(event.clientX - lastClick.x, event.clientY - lastClick.y) < DOUBLE_PRESS_PX;
    }

    function guardPress(event: MouseEvent) {
        if (!isSecondPress(event)) {
            if (event.type === 'click' && event.detail > 0) lastClick = { at: event.timeStamp, x: event.clientX, y: event.clientY, shown: shown() };
        } else if (event.type !== 'mousedown') {
            event.stopPropagation();
        } else if (!(event.target instanceof HTMLInputElement)) {
            event.preventDefault();
        }
    }

    onMounted(() => PRESS_EVENTS.forEach((type) => window.addEventListener(type, guardPress, true)));
    onBeforeUnmount(() => PRESS_EVENTS.forEach((type) => window.removeEventListener(type, guardPress, true)));
}
