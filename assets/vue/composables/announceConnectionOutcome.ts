import { connectionOutcome } from './connectedServiceMessages.js';
import { takeQuery } from './useQueryState.js';
import { useToast } from './useToast.js';

export function announceConnectionOutcome(services: { key: string; label: string }[]): void {
    const outcome = takeQuery('connection');
    const serviceKey = takeQuery('service');
    const label = services.find((candidate) => candidate.key === serviceKey)?.label;
    const announcement = connectionOutcome(outcome, label);
    if (announcement) useToast()[announcement.tone as 'success' | 'error'](announcement.message);
}
