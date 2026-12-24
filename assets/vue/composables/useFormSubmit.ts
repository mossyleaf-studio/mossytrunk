import { nextTick, ref } from 'vue';
import { holdFocus, openerOf } from './holdFocus.ts';
import type { ErrorLink } from './http.ts';
import { useToast } from './useToast.ts';

interface Failure {
    message: string;
    link?: ErrorLink;
    fieldErrors?: Record<string, string | undefined>;
}

export type FieldErrors = Record<string, string | undefined>;

export function formErrors(error: Failure, fallbackField = 'form'): FieldErrors {
    const fields = error.fieldErrors ?? {};
    return Object.keys(fields).length > 0 ? fields : { [fallbackField]: error.message };
}

export function useFormSubmit(fallbackField = 'form', { byField = true }: { byField?: boolean } = {}) {
    const saving = ref(false);
    const errors = ref<FieldErrors>({});

    async function run(action: () => Promise<unknown> | unknown): Promise<boolean> {
        if (saving.value) return false;
        const submitter = typeof document === 'undefined' ? null : openerOf(document.activeElement);
        const giveBack = submitter && holdFocus(submitter);
        saving.value = true;
        errors.value = {};
        try {
            await action();
            return true;
        } catch (caught) {
            const error = caught as Failure;
            if (error.link) useToast().error(error.message, error.link);
            errors.value = byField ? formErrors(error, fallbackField) : { [fallbackField]: error.message };
            return false;
        } finally {
            saving.value = false;
            if (giveBack) void nextTick(giveBack);
        }
    }

    return { saving, errors, run };
}
