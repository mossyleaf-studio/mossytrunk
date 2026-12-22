export interface PricedLine {
    quantity: number | undefined;
    unitPrice: number | null;
}

export const lineTotal = (line: PricedLine): number => (line.quantity ?? 0) * (line.unitPrice ?? 0);

export const commissionTotal = (lines: PricedLine[]): number => lines.reduce((sum, line) => sum + lineTotal(line), 0);

export const commissionsTotal = (commissions: { total: number }[]): number => commissions.reduce((sum, commission) => sum + commission.total, 0);

export function typedNumber(text: string, locale?: string): number {
    const decimal = new Intl.NumberFormat(locale).format(1.5).charAt(1);
    const [whole, fraction = ''] = text.split(decimal).map((part) => part.replace(/\D/g, ''));
    return Number(`${whole}.${fraction}`) || 0;
}
