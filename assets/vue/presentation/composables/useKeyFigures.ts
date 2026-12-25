import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { roundHalfAwayFromZero } from '../../domain/cents.ts';
import { ratio, salesChanges } from '../../domain/salesOverview.ts';
import { formatCents, formatPercent, formatSignedCents, formatSignedPoints } from '../../i18n/useMoney.ts';
import type { ProductsAnalysis, ProductsReport } from '../../domain/productReport.ts';

interface Change {
    value: number;
    text: string;
    lowerIsBetter?: boolean;
}

interface KeyFigure {
    key: string;
    label: string;
    value: string;
    details: string[];
    change?: Change | undefined;
    detailChange?: Change | undefined;
}

const percent = (value: number | null) => (value === null ? '' : formatPercent(value));

export function useKeyFigures(report: () => ProductsReport, sleeping: () => ProductsAnalysis['totals']['sleepingStock']) {
    const { t, n } = useI18n();
    const cents = (value: number | null | undefined): Change | undefined => (value === null || value === undefined ? undefined : { value, text: formatSignedCents(value) });
    const points = (value: number | null | undefined, lowerIsBetter = false): Change | undefined => (value === null || value === undefined ? undefined : { value, lowerIsBetter, text: t('reports-overview.points', { points: formatSignedPoints(value) }) });

    return computed((): KeyFigure[] => {
        const { totals, previous } = report();
        const changes = salesChanges(totals, previous);
        const marginRate = ratio(totals.margin, totals.revenue);
        const basket = ratio(totals.revenue, totals.orders);
        const stock = sleeping();
        const figure = (key: string, value: string, details: (string | null)[], change?: Change, detailChange?: Change): KeyFigure => (
            { key, label: t(`reports-overview.figures.${key}`), value, details: details.filter((detail): detail is string => detail !== null), change, detailChange }
        );
        const share = (key: string, value: number | null) => (value === null ? null : t(`reports-overview.details.${key}`, { share: percent(value) }));

        return [
            figure('margin', formatCents(totals.margin), [share('marginRate', marginRate)], cents(changes?.margin), points(changes?.marginRate)),
            figure('revenue', formatCents(totals.revenue), [t('reports-overview.details.orders', { count: n(totals.orders) }, totals.orders)], cents(changes?.revenue)),
            figure('basket', basket === null ? '' : formatCents(roundHalfAwayFromZero(basket)), [totals.orders ? t('reports-overview.details.articles', { count: n(totals.units / totals.orders, { maximumFractionDigits: 1 }) }) : null], cents(changes?.basket)),
            figure('discounts', formatCents(totals.discount), [share('fullPrice', ratio(totals.discount, totals.gross)), share('discountedUnits', ratio(totals.discountedUnits, totals.units))], undefined, points(changes?.discountShare, true)),
            ...(stock ? [figure('sleeping', formatCents(stock.cost), [share('stockCost', ratio(stock.cost, stock.stockCost))])] : []),
        ];
    });
}
