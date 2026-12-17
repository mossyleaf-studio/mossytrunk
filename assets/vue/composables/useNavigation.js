import * as Turbo from '@hotwired/turbo';
import { clearDirtyForms } from './dirtyForms.ts';

export function visit(url) {
    clearDirtyForms();
    Turbo.visit(url);
}
