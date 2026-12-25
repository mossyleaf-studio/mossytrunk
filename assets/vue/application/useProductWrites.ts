import { archiveProduct, batchUpdateProducts, createProduct, deleteProduct, deleteProducts, moveProductVariant, restoreProduct, saveChannelPrice, updateProduct } from '../infrastructure/api/products.ts';

export function useProductWrites() {
    return {
        create: createProduct,
        update: updateProduct,
        remove: deleteProduct,
        archive: archiveProduct,
        restore: restoreProduct,
        batchUpdate: batchUpdateProducts,
        removeSelected: deleteProducts,
        moveVariant: moveProductVariant,
        setChannelPrice: saveChannelPrice,
    };
}
