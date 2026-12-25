import type { APIResponse } from '@playwright/test';

export type Guard<T> = (value: unknown, wrong?: string[]) => value is T;

export const isText: Guard<string> = (value): value is string => typeof value === 'string';
export const isNumber: Guard<number> = (value): value is number => typeof value === 'number';
export const isBoolean: Guard<boolean> = (value): value is boolean => typeof value === 'boolean';
export const isAnything: Guard<unknown> = (value): value is unknown => true;
export const isRecord: Guard<Record<string, unknown>> = (value): value is Record<string, unknown> => typeof value === 'object' && value !== null && !Array.isArray(value);

export const nullable = <T>(guard: Guard<T>): Guard<T | null> => (value, wrong): value is T | null => value === null || guard(value, wrong);

export const listOf = <T>(guard: Guard<T>): Guard<T[]> => (value, wrong): value is T[] => Array.isArray(value) && value.every((item) => guard(item, wrong));

export const recordOf = <T>(guard: Guard<T>): Guard<Record<string, T>> => (value, wrong): value is Record<string, T> => isRecord(value) && Object.values(value).every((item) => guard(item, wrong));

export const shaped = <T>(shape: { [K in keyof T]: Guard<T[K]> }): Guard<T> => (value, wrong): value is T => {
    if (!isRecord(value)) return false;
    for (const key in shape) {
        if (!shape[key](value[key], wrong)) {
            wrong?.push(key);
            return false;
        }
    }
    return true;
};

export function checked<T>(value: unknown, guard: Guard<T>, source: string): T {
    const wrong: string[] = [];
    if (guard(value, wrong)) return value;
    throw new Error(`Unexpected data from ${source}${wrong.length ? `, wrong field "${wrong.reverse().join('.')}"` : ''}: ${JSON.stringify(value)}`);
}

export async function readJson<T>(response: APIResponse, guard: Guard<T>): Promise<T> {
    const value: unknown = await response.json();
    return checked(value, guard, response.url());
}

export const hasId = shaped<{ id: string }>({ id: isText });

export function present<T>(value: T | null | undefined, what: string): T {
    if (value === null || value === undefined) throw new Error(`Missing ${what}`);
    return value;
}
