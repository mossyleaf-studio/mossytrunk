import { planRelease, replanRelease, tickReleaseStep } from '../infrastructure/api/planning.ts';

export function useReleaseWrites() {
    return { plan: planRelease, replan: replanRelease, tick: tickReleaseStep };
}
