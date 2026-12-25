import type { BrowserContext } from '@playwright/test';
import { watchFocusInPage } from './focus-watch.ts';

const FIX = 'Fix: keep the button enabled and ignore the second click, or give focus to the control that replaces it.';

export async function watchFocus(context: BrowserContext) {
    const losses: string[] = [];
    await context.exposeBinding('__focusLost', (_source, loss: string) => { losses.push(loss); });
    await context.addInitScript(watchFocusInPage);

    return {
        async take() {
            await Promise.all(context.pages().map((page) => page.evaluate(() => window.__focusSettled?.(5000)).catch(() => {})));
            return losses.splice(0);
        },
        async expectKept() {
            const lost = await this.take();
            if (lost.length > 0) {
                throw new Error(`Keyboard focus was lost to the page:\n${lost.map((loss) => `- ${loss}`).join('\n')}\n${FIX}`);
            }
        },
    };
}
