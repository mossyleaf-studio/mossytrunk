import * as Turbo from '@hotwired/turbo';
import { clearDirtyForms } from './dirtyForms.ts';

export function visit(url: string | URL): void {
    Turbo.visit(url);
}

export function leaveAfterSave(url: string | URL): void {
    clearDirtyForms();
    Turbo.visit(url);
}

export function forgetVisitedPages(): void {
    Turbo.cache.clear();
}
