import { queryText, takeQuery } from '../../application/useQueryState.ts';

function scopedText(name: string, legacyName: string, fallback = '') {
    const legacy = takeQuery(legacyName);
    const hasScoped = new URLSearchParams(window.location.search).has(name);
    const state = queryText(name, fallback);
    if (legacy !== null && !hasScoped) {
        state.value = legacy;
    }
    return state;
}

export function useProductReportFilters() {
    return {
        verdict: scopedText('decisionsVerdict', 'verdict', 'all'),
        search: scopedText('decisionsSearch', 'q'),
        sort: scopedText('decisionsSort', 'sort', 'margin'),
        dir: scopedText('decisionsDir', 'dir', 'desc'),
        stockSort: queryText('stockSort', 'shortest'),
    };
}
