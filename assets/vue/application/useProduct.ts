import { computed, ref } from 'vue';
import type { ProductDetail } from '../domain/product.ts';
import { priceRowsOf } from '../domain/productPriceRows.ts';
import { designProduct, forgetProductPrice, loadProduct, saveProductPrice, updateProduct } from '../infrastructure/api/products.ts';

export function useProduct() {
    const detail = ref<ProductDetail | null>(null);
    const loadError = ref<Error | null>(null);
    const priceRows = computed(() => priceRowsOf(detail.value));
    const load = async (id: string) => {
        await loadProduct(id, detail, loadError);
    };

    return { detail, priceRows, loadError, load, update: updateProduct, design: designProduct, savePrice: saveProductPrice, forgetPrice: forgetProductPrice };
}
