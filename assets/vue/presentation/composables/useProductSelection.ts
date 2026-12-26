import { computed, type Ref } from 'vue';
import { t } from '../../i18n/index.ts';
import type { Product } from '../../domain/product.ts';

export function useProductSelection(products: Ref<Product[]>, selectedIds: Ref<string[]>, hiddenCount: Ref<number>) {
    const selected = computed(() => {
        const ids = new Set(selectedIds.value);
        return products.value.filter((product) => ids.has(product.id));
    });
    const summary = computed(() => {
        const count = t('products.selection.count', selectedIds.value.length);
        return hiddenCount.value > 0 ? `${count}, ${t('products.selection.hidden', hiddenCount.value)}` : count;
    });
    const deleteMessage = computed(() => [
        hiddenCount.value > 0 ? t('products.selection.hiddenWarning', hiddenCount.value) : '',
        t('products.selection.deleteMessage'),
    ].filter(Boolean).join(' '));
    const untick = (id: string) => {
        selectedIds.value = selectedIds.value.filter((ticked) => ticked !== id);
    };

    return { selected, summary, deleteMessage, untick };
}
