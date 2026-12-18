import { nextTick, type Ref } from 'vue';

const REDUCED_MOTION = '(prefers-reduced-motion: reduce)';

function sheetIsStacked(title: HTMLElement | null): title is HTMLElement {
    const sheet = title?.closest('.product-reports__sheet');
    return !!sheet && getComputedStyle(sheet).position === 'static';
}

export function useSheetFocus({ productId }: { productId: Ref<string> }) {
    let opener: HTMLElement | null = null;

    async function select(product: { id: string }) {
        productId.value = product.id === productId.value ? '' : product.id;
        opener = productId.value && document.activeElement instanceof HTMLElement ? document.activeElement : null;
        await nextTick();
        const title = document.getElementById('product-sheet-title');
        if (productId.value && sheetIsStacked(title)) {
            const smooth = !window.matchMedia(REDUCED_MOTION).matches;
            title.scrollIntoView({ behavior: smooth ? 'smooth' : 'auto', block: 'start' });
            title.focus({ preventScroll: true });
        }
    }

    async function close() {
        productId.value = '';
        await nextTick();
        if (opener?.isConnected) opener.focus();
        opener = null;
    }

    return { select, close };
}
