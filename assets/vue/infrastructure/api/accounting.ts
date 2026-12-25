import type { Ref } from 'vue';
import type { ArtistAuthorOverview, ContributionYear, Periodicity, UrssafOverview } from '../../domain/accounting.ts';
import type { ProductPotential } from '../../domain/product.ts';
import { isArtistAuthorOverview } from '../payloadGuards.ts';
import { useApi } from '../useApi.ts';

const api = useApi();
const url = '/api/accounting';
const urssafUrl = `${url}/urssaf`;
const artistUrl = `${url}/artist-author`;
const ratesUrl = `${url}/contribution-rates`;

export const loadUrssaf = (year: number | null, target: Ref<UrssafOverview | null>, failure: Ref<Error | null>) => api.load(`${urssafUrl}${year ? `?year=${year}` : ''}`, target, failure);
export const loadStockPotential = (target: Ref<ProductPotential | null>, failure: Ref<Error | null>) => api.load(`${url}/stock-potential`, target, failure);
export const setUrssafPeriodicity = (periodicity: Periodicity) => api.put(`${urssafUrl}/periodicity`, { periodicity });
export const declarePeriod = (key: string) => api.put(`${urssafUrl}/${key}/declaration`);
export const withdrawPeriod = (key: string) => api.del(`${urssafUrl}/${key}/declaration`);
export const ordersExportUrl = (from: string, to: string) => `${url}/orders.csv?from=${from}&to=${to}`;
export const loadArtistAuthor = (target: Ref<ArtistAuthorOverview | null>, failure: Ref<Error | null>) => api.load(artistUrl, target, failure, isArtistAuthorOverview);
export const declareArtistYear = (year: number) => api.put(`${artistUrl}/${year}/declaration`);
export const withdrawArtistYear = (year: number) => api.del(`${artistUrl}/${year}/declaration`);
export const loadContributionRates = (target: Ref<{ years: ContributionYear[] } | null>, failure: Ref<Error | null>) => api.load(ratesUrl, target, failure);
export const defineContributionRates = (years: ContributionYear[]) => api.put(ratesUrl, { years });
