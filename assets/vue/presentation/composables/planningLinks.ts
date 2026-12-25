import type { ReleaseOwner, Restock } from '../../domain/planning.ts';

export const orderRestockUrl = (restock: Pick<Restock, 'id' | 'supplier'>) => `/supplier-orders?restock=${restock.id}&supplier=${restock.supplier.id}`;

export const ownerUrl = (owner: Pick<ReleaseOwner, 'kind' | 'id'>) => (owner.kind === 'collection' ? `/designs?collection=${owner.id}` : `/designs/${owner.id}`);
