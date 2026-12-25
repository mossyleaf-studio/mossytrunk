import { ref } from 'vue';
import type { ArtistAuthorOverview } from '../domain/accounting.ts';
import { declareArtistYear, loadArtistAuthor, withdrawArtistYear } from '../infrastructure/api/accounting.ts';

export function useArtistAuthor() {
    const artist = ref<ArtistAuthorOverview | null>(null);
    const artistError = ref<Error | null>(null);

    return {
        artist,
        artistError,
        loadArtist: () => loadArtistAuthor(artist, artistError),
        declareYear: declareArtistYear,
        withdrawYear: withdrawArtistYear,
    };
}
