import { hasId, isAnything, isBoolean, isNumber, isText, listOf, nullable, shaped } from './json.ts';

export const isListedProducts = listOf(shaped({
    id: isText, name: isText, displayName: isText, variants: listOf(isText), sellingPrice: isNumber, categoryId: isText, lowStockThreshold: nullable(isNumber),
}));

export const isListedCategories = listOf(shaped({
    id: isText, name: isText, color: isText, code: isText, variants: listOf(isText), prefixesNames: isBoolean, usualPrices: isAnything,
}));

export const isNamed = shaped({ id: isText, name: isText });

export const isPlacedOrder = shaped({ id: isText, reference: isText });

const isSupplierLine = shaped({
    id: isText, productId: isText, label: isText, group: nullable(isText), orderedQuantity: isNumber, totalPrice: isNumber,
});

export const isSupplierOrder = shaped({ reference: isText, lines: listOf(isSupplierLine) });

export const isSupplierOrderList = listOf(shaped({
    id: isText, supplier: hasId, discount: isNumber, total: isNumber, lines: listOf(isSupplierLine),
}));
