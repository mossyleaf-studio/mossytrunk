import { present } from '../../domain/present.ts';
import { t } from '../../i18n/index.ts';

const LOT_ORIGINS: Record<string, string> = {
    purchase: 'stock.origin.purchase',
    supplier_order: 'stock.origin.supplierOrder',
    correction: 'stock.origin.correction',
    return: 'stock.origin.return',
};

const MOVEMENTS: Record<string, string> = {
    ...LOT_ORIGINS,
    correction: 'stock.movement.surplus',
    sale: 'stock.movement.sale',
    loss: 'stock.movement.loss',
    supply: 'stock.movement.supply',
};

export const lotOriginLabel = (origin: string): string => t(present(LOT_ORIGINS[origin]));

export const movementLabel = (kind: string): string => t(present(MOVEMENTS[kind]));
