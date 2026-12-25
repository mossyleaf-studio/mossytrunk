import type { Ref } from 'vue';
import type { ProductsAnalysis, ProductsReport } from '../../domain/productReport.ts';
import { useApi } from '../useApi.ts';

const api = useApi();
const url = '/api/reports/products';
const query = (period: string) => `?period=${encodeURIComponent(period)}`;

export const loadProductsReport = (period: string, target: Ref<ProductsReport | null>, failure: Ref<Error | null>) => api.load(`${url}${query(period)}`, target, failure);
export const loadProductsAnalysis = (period: string, target: Ref<ProductsAnalysis | null>, failure: Ref<Error | null>) => api.load(`${url}/analysis${query(period)}`, target, failure);
