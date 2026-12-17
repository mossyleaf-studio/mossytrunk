import * as Turbo from '@hotwired/turbo';
import { clearDirtyForms } from './dirtyForms.ts';

export function visit(url) {
    Turbo.visit(url);
}

export function leaveAfterSave(url) {
    clearDirtyForms();
    Turbo.visit(url);
}
