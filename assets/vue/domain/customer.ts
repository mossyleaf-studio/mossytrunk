export type CustomerKind = 'private' | 'business';

export interface CustomerPayload {
    kind: CustomerKind;
    name: string;
    contact: { email: string | null; phone: string | null };
    address: { street: string | null; postcode: string | null; city: string | null; country: string | null };
    business: { contactName: string | null; siret: string | null; vatNumber: string | null };
}

export interface Customer extends CustomerPayload {
    id: string;
}
