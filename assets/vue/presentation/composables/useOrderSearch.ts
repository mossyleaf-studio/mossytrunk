import { computed, type Ref } from 'vue';
import type { SalesChannel } from '../../domain/channel.ts';
import type { OrderSummary } from '../../domain/order.ts';
import { formatDay, formatNumericDay, formatTime } from '../../i18n/useDate.ts';
import { queryFlag, queryList, queryText } from '../../application/useQueryState.ts';
import { t } from '../../i18n/index.ts';
import { normalize } from './useSearch.ts';

function searchableText(order: OrderSummary): string {
    const time = formatTime(order.placedAt);
    return normalize([
        order.reference,
        ...order.externalReferences,
        order.placedAt.slice(0, 10),
        formatNumericDay(order.placedAt),
        formatDay(order.placedAt),
        time,
        time.replace(':', 'h'),
    ].join(' '));
}

export function useOrderSearch(orders: Ref<OrderSummary[]>, channels: Ref<Pick<SalesChannel, 'id' | 'name'>[]>) {
    const search = queryText('search');
    const unassigned = queryFlag('unassigned', 'yes');
    const channel = queryList('channel');

    const unassignedCount = computed(() => orders.value.filter((order) => order.unidentifiedLines > 0).length);

    const texts = computed(() => new Map(orders.value.map((order) => [order.id, searchableText(order)])));
    const visible = computed(() => {
        const terms = normalize(search.value).split(/\s+/).filter(Boolean);
        return orders.value.filter((order) => (!unassigned.value || order.unidentifiedLines > 0)
            && (channel.value.length === 0 || channel.value.includes(order.channelId as string))
            && terms.every((term) => texts.value.get(order.id)?.includes(term)));
    });

    const filtering = computed(() => search.value !== '' || unassigned.value || channel.value.length > 0);

    const channelOptions = computed(() => channels.value.map((candidate) => ({
        value: candidate.id,
        label: candidate.name,
        count: orders.value.filter((order) => order.channelId === candidate.id).length,
    })));
    const channelTags = computed(() => channelOptions.value
        .filter((option) => channel.value.includes(option.value))
        .map((option) => ({ filter: t('orders.filters.channel'), value: option.value, label: option.label })));
    const removeChannel = (tag: { value: string }) => { channel.value = channel.value.filter((value) => value !== tag.value); };
    const reset = () => {
        search.value = '';
        unassigned.value = false;
        channel.value = [];
    };

    return { search, unassigned, channel, unassignedCount, visible, filtering, channelOptions, channelTags, removeChannel, reset };
}
