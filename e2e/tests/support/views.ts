import { hasId, isAnything, isBoolean, isNumber, isText, listOf, nullable, shaped } from './json.ts';

export const isListedProducts = listOf(shaped<{ id: string; name: string; displayName: string; variants: string[]; sellingPrice: number; categoryId: string; lowStockThreshold: number | null }>({
    id: isText, name: isText, displayName: isText, variants: listOf(isText), sellingPrice: isNumber, categoryId: isText, lowStockThreshold: nullable(isNumber),
}));

export const isListedCategories = listOf(shaped<{ id: string; name: string; color: string; code: string; variants: string[]; prefixesNames: boolean; usualPrices: unknown }>({
    id: isText, name: isText, color: isText, code: isText, variants: listOf(isText), prefixesNames: isBoolean, usualPrices: isAnything,
}));

export const isNamed = shaped<{ id: string; name: string }>({ id: isText, name: isText });

export const isPlacedOrder = shaped<{ id: string; reference: string }>({ id: isText, reference: isText });

const isSupplierLine = shaped<{ id: string; productId: string; label: string; group: string | null; orderedQuantity: number; totalPrice: number }>({
    id: isText, productId: isText, label: isText, group: nullable(isText), orderedQuantity: isNumber, totalPrice: isNumber,
});

export const isSupplierOrder = shaped<{ reference: string; lines: { id: string; productId: string; label: string; group: string | null; orderedQuantity: number; totalPrice: number }[] }>({ reference: isText, lines: listOf(isSupplierLine) });

export const isSupplierOrderList = listOf(shaped<{ id: string; supplier: { id: string }; discount: number; total: number; lines: { id: string; productId: string; label: string; group: string | null; orderedQuantity: number; totalPrice: number }[] }>({
    id: isText, supplier: hasId, discount: isNumber, total: isNumber, lines: listOf(isSupplierLine),
}));
