import { ref } from 'vue';
import type { ArtistAuthorOverview, ArtistAuthorYear } from '../domain/accounting.ts';
import { isArtistAuthorOverview } from '../infrastructure/payloadGuards.ts';
import { useApi } from '../infrastructure/useApi.ts';

export function defaultArtistYear(years: ArtistAuthorYear[]) {
    return years.findLast((year) => year.status === 'due' || year.status === 'changed') ?? years[0];
}

export function useArtistAuthor() {
    const api = useApi();
    const artist = ref<ArtistAuthorOverview | null>(null);
    const artistError = ref<Error | null>(null);

    return {
        artist,
        artistError,
        loadArtist: () => api.load('/api/accounting/artist-author', artist, artistError, isArtistAuthorOverview),
        declareYear: (year: number) => api.put(`/api/accounting/artist-author/${year}/declaration`),
        withdrawYear: (year: number) => api.del(`/api/accounting/artist-author/${year}/declaration`),
    };
}
