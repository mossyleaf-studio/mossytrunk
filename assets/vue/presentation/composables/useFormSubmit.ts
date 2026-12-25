import { nextTick, ref } from 'vue';
import { holdActive } from './holdFocus.ts';
import { useToast } from '../../application/useToast.ts';
import { describeError } from '../../application/describeError.ts';

export type FieldErrors = Record<string, string | undefined>;

export function useFormSubmit(fallbackField = 'form', { byField = true }: { byField?: boolean } = {}) {
    const saving = ref(false);
    const errors = ref<FieldErrors>({});

    async function run(action: () => Promise<unknown> | unknown): Promise<boolean> {
        if (saving.value) return false;
        const giveBack = holdActive();
        saving.value = true;
        errors.value = {};
        try {
            await action();
            return true;
        } catch (caught) {
            const { message, link } = describeError(caught);
            if (link) useToast().error(message, link);
            const fields = (caught as { fieldErrors?: FieldErrors }).fieldErrors ?? {};
            errors.value = byField && Object.keys(fields).length > 0 ? fields : { [fallbackField]: message };
            return false;
        } finally {
            saving.value = false;
            if (giveBack) void nextTick(giveBack);
        }
    }

    return { saving, errors, run };
}
