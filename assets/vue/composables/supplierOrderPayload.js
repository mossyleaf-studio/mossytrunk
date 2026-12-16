export function toPayload(form, { received, discount }) {
    return {
        supplierId: form.supplierId,
        orderedOn: form.orderedOn,
        receivedOn: received ? form.receivedOn : null,
        supplierReference: form.supplierReference.trim() || null,
        lines: form.lines.map(({ productId, variant, quantity, totalPrice, received: got }) => ({ productId, variant, quantity: quantity ?? 0, totalPrice: totalPrice ?? 0, received: received ? got ?? -1 : null })),
        discount,
        deliveryFees: form.deliveryFees ?? 0,
        currency: form.currency,
        exchangeRate: form.currency === 'USD' ? form.exchangeRate ?? 0 : 1,
    };
}
