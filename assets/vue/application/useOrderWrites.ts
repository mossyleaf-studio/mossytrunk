import { addOrdersSupplies, annotateOrder, deleteOrder, grantOrderDiscount, identifyOrderLine, listMergeCandidates, markLineOutsideCatalogue, mergeOrders, refundOrder, removeOrderSupply, splitOrderLine, stampOrder, withdrawOrderDiscount } from '../infrastructure/api/orders.ts';

export function useOrderWrites() {
    return { remove: deleteOrder, refund: refundOrder, mergeWith: mergeOrders, candidates: listMergeCandidates, annotate: annotateOrder };
}

export function useOrderLineWrites() {
    return { identifyLine: identifyOrderLine, markLineOutsideCatalogue, splitLine: splitOrderLine };
}

export function useOrderSupplyWrites() {
    return { addSupplies: addOrdersSupplies, removeSupply: removeOrderSupply };
}

export function useOrderSummaryWrites() {
    return { stamp: stampOrder, grantDiscount: grantOrderDiscount, withdrawDiscount: withdrawOrderDiscount };
}
