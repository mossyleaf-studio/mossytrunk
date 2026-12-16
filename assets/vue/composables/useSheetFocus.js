import { nextTick } from 'vue';

export const SHEET_STACKED = '(max-width: 64rem)';
export const SHEET_STACKED_WIDE = '(width < 110rem)';
const REDUCED_MOTION = '(prefers-reduced-motion: reduce)';

export const stackedQuery = (view) => (view !== 'palmares' ? SHEET_STACKED_WIDE : SHEET_STACKED);

export function useSheetFocus({ productId, view }) {
    let opener = null;

    async function select(product) {
        productId.value = product.id === productId.value ? '' : product.id;
        opener = productId.value ? document.activeElement : null;
        await nextTick();
        if (productId.value && window.matchMedia(stackedQuery(view.value)).matches) {
            const smooth = !window.matchMedia(REDUCED_MOTION).matches;
            const title = document.getElementById('product-sheet-title');
            title?.scrollIntoView({ behavior: smooth ? 'smooth' : 'auto', block: 'start' });
            title?.focus({ preventScroll: true });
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
