export const SUPPLIER_ORDER_STATUSES: Record<'ordered' | 'received', { label: string; tone: 'warning' | 'success' }> = {
    ordered: { label: 'purchasing.status.ordered', tone: 'warning' },
    received: { label: 'purchasing.status.received', tone: 'success' },
};
