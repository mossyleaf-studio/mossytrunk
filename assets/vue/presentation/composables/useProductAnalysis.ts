import { Ban, Check, Eye, Hourglass, PackagePlus, Tag } from '@lucide/vue';
import { perLocale } from '../../i18n/locale.ts';
import type { AbcClass, Quadrant, Verdict } from '../../domain/productReport.ts';
import { formatCents } from '../../i18n/useMoney.ts';

export const VERDICTS: Verdict[] = ['restock', 'discontinue', 'reprice', 'watch', 'keep', 'too_early'];

export const VERDICT_TONES: Record<Verdict, 'success' | 'warning' | 'danger' | 'neutral'> = {
    restock: 'warning',
    discontinue: 'danger',
    reprice: 'neutral',
    watch: 'neutral',
    keep: 'success',
    too_early: 'neutral',
};

export const VERDICT_ICONS = {
    restock: PackagePlus,
    discontinue: Ban,
    reprice: Tag,
    watch: Eye,
    keep: Check,
    too_early: Hourglass,
};

export const QUADRANTS: Quadrant[] = ['star', 'workhorse', 'puzzle', 'dog'];

export const POPULAR_QUADRANTS: (string | null)[] = ['star', 'workhorse'];

export const CLASSES: AbcClass[] = ['A', 'B', 'C'];

interface AnalysedProduct {
    categoryId: string;
    reason: string | null;
    quadrant: string | null;
    ordersSinceArrival: number;
    coverOrders: number | null;
    per100Orders: number | null;
    unitMargin: number | null;
}

interface AnalysedCategory {
    id: string;
    popularFrom: number | null;
    unitMarginFrom: number | null;
}

interface Analysis {
    categories: AnalysedCategory[];
    rules: { enoughOrders: number };
    orders: number;
    busiestEvent?: { orders: number; name: string } | null;
}

type Translate = (key: string, params?: Record<string, unknown>) => string;

export const classTone = (abcClass: AbcClass): string => `var(--color-ordinal-${CLASSES.indexOf(abcClass) + 1})`;

const paceFormatter = perLocale((locale: string) => new Intl.NumberFormat(locale, { minimumFractionDigits: 1, maximumFractionDigits: 1 }));

export const formatRate = (rate: number): string => paceFormatter().format(rate);

export const orDash = <T>(value: T | null | undefined, format: (value: T) => string): string => (value === null || value === undefined ? '—' : format(value));

const RESTOCK_REASONS = ['sold_out', 'low_cover'];

const REASON_PARAMS: Record<string, (product: AnalysedProduct, analysis: Analysis, category?: AnalysedCategory) => Record<string, unknown>> = {
    too_few_orders: (product, analysis) => ({ orders: product.ordersSinceArrival, enough: analysis.rules.enoughOrders }),
    arrived_late: (product, analysis) => ({ orders: product.ordersSinceArrival, half: analysis.orders }),
    low_cover: (product, analysis) => ({ cover: product.coverOrders, orders: analysis.busiestEvent?.orders, event: analysis.busiestEvent?.name }),
    workhorse: (_product, _analysis, category) => ({ limit: orDash(category?.unitMarginFrom, formatCents) }),
};

const reasonKey = (product: AnalysedProduct): string => (RESTOCK_REASONS.includes(product.reason as string) && !POPULAR_QUADRANTS.includes(product.quadrant) ? `${product.reason}_top_earner` : (product.reason as string));

export function reasonSentence(product: AnalysedProduct, analysis: Analysis, t: Translate): string | null {
    if (!product.reason) {
        return null;
    }
    const category = analysis.categories.find((candidate) => candidate.id === product.categoryId);
    return t(`reports.analysis.reasons.${reasonKey(product)}`, {
        pace: orDash(product.per100Orders, formatRate),
        margin: orDash(product.unitMargin, formatCents),
        limit: orDash(category?.popularFrom, formatRate),
        ...REASON_PARAMS[product.reason]?.(product, analysis, category),
    });
}
