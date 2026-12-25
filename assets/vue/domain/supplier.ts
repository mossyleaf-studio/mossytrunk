export interface Supplier {
    id: string;
    name: string;
    contact: string | null;
    notes: string | null;
    leadDays: number | null;
}

export interface SupplierPayload {
    name: string;
    contact?: string | null;
    notes?: string | null;
    leadDays?: number | null;
}
