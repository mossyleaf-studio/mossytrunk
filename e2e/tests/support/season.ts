import { unique } from './unique.ts';
import type { APIRequestContext } from '@playwright/test';
import { createCategory, createEvent, createProduct, placeOrder, restock, type EventRef, type Product } from './api.ts';

export const YEAR = '2041';
export const PAST_YEAR = '2025';

export async function arrangeSeason(request: APIRequestContext) {
    const category = await createCategory(request, unique('Sticker'), { prefixesNames: false });
    const sticker = async (label: string, sellingPrice: number, lot: { quantity: number; totalPaid: number } | null = null) => {
        const product = await createProduct(request, { name: unique(label), sellingPrice, category });
        if (lot) await restock(request, product, lot);
        return product;
    };
    const star = await sticker('Vedette', 300, { quantity: 80, totalPaid: 4_000 });
    const cheap = await sticker('Pastille', 100, { quantity: 200, totalPaid: 16_000 });
    const pricey = await sticker('Brume', 1_500, { quantity: 30, totalPaid: 3_000 });
    const rare = await sticker('Rosée', 300, { quantity: 10, totalPaid: 500 });
    const unsold = await sticker('Mirage', 300, { quantity: 10, totalPaid: 500 });
    const late = await sticker('Nouveau', 300);

    const expo = await createEvent(request, { startDate: `${YEAR}-03-14` });
    const market = await createEvent(request, { startDate: `${YEAR}-06-20` });
    const past = await createEvent(request, { startDate: `${PAST_YEAR}-06-14` });

    const soldAt = (event: EventRef, counts: [Product, number][]) => counts.flatMap(([product, count]) => Array.from({ length: count }, (): [EventRef, Product] => [event, product]));
    const sales: [EventRef, Product][] = [
        ...soldAt(expo, [[star, 50], [cheap, 40], [pricey, 8], [rare, 2]]),
        ...soldAt(market, [[star, 30], [cheap, 20], [pricey, 2], [late, 8]]),
        [past, cheap],
    ];
    for (let i = 0; i < sales.length; i += 10) {
        await Promise.all(sales.slice(i, i + 10).map(([event, product], j) => placeOrder(request, `${event.startDate}T1${(i + j) % 8}:${String((i + j) % 60).padStart(2, '0')}`, [{ product }])));
    }

    return { category, star, cheap, pricey, rare, unsold, late, expo, market };
}
