declare module '*.css';

declare module 'node:util' {
    export function format(message?: unknown, ...values: unknown[]): string;
}
