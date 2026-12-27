import type { Locator } from '@playwright/test';
import { present } from './json.ts';

export const boxOf = async (locator: Locator) => present(await locator.boundingBox(), `the box of ${locator.toString()}`);
