export const unitsOf = (lines: { quantity: number }[]): number => lines.reduce((count, line) => count + (line.quantity || 0), 0);

export const returnedUnitsOf = (lines: { productId: string | null; quantity: number }[]): number => unitsOf(lines.filter((line) => line.productId));
