declare module '@hotwired/turbo' {
    export function visit(location: string | URL): void;
    export const cache: { clear(): void };
}
