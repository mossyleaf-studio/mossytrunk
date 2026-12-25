import { describe, expect, it, vi } from 'vitest';
import { isUserSection, pullRequestUrl } from './useChangelog.ts';

vi.mock('../infrastructure/useApi.ts', () => ({ useApi: () => ({}) }));

const section = (title: string) => ({ title, items: [] });

describe('isUserSection', () => {
    it.each(['', 'Features', 'Bug Fixes', 'Performance Improvements'])('opens %j', (title) => {
        expect(isUserSection(section(title))).toBe(true);
    });

    it('keeps the other sections closed', () => {
        expect(isUserSection(section('Chores'))).toBe(false);
    });
});

describe('pullRequestUrl', () => {
    it('points to the pull request of the repository', () => {
        expect(pullRequestUrl(12)).toBe('https://github.com/mossyleaf-studio/mossytrunk/pull/12');
    });
});
