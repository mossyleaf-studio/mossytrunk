import { getCurrentScope, nextTick, onScopeDispose, ref } from 'vue';
import { holdActive } from './holdFocus.ts';
import { useToast } from '../../application/useToast.ts';
import { describeError } from '../../application/describeError.ts';

export type FieldErrors = Record<string, string | undefined>;

const SAVED_SHOWN_MS = 1500;

const LIST_ITEM = /^(?!.*Prices\[)(.+)\[\d+\]$/;

function byList(fields: FieldErrors): FieldErrors {
    const found: Record<string, Set<string | undefined>> = {};
    for (const [path, message] of Object.entries(fields)) (found[path.replace(LIST_ITEM, '$1')] ??= new Set()).add(message);
    return Object.fromEntries(Object.entries(found).map(([path, messages]) => [path, [...messages].join(' ')]));
}

export function useFormSubmit(fallbackField = 'form', { byField = true }: { byField?: boolean } = {}) {
    const saving = ref(false);
    const errors = ref<FieldErrors>({});
    const saved = ref(false);
    let shown: ReturnType<typeof setTimeout> | undefined;

    function forgetSaved() {
        clearTimeout(shown);
        saved.value = false;
    }

    if (getCurrentScope()) onScopeDispose(forgetSaved);

    async function run(action: () => Promise<unknown> | unknown): Promise<boolean> {
        if (saving.value) return false;
        const giveBack = holdActive();
        saving.value = true;
        errors.value = {};
        forgetSaved();
        try {
            await action();
            saved.value = true;
            shown = setTimeout(forgetSaved, SAVED_SHOWN_MS);
            return true;
        } catch (caught) {
            const { message, link } = describeError(caught);
            if (link) useToast().error(message, link);
            const fields = (caught as { fieldErrors?: FieldErrors }).fieldErrors ?? {};
            errors.value = byField && Object.keys(fields).length > 0 ? byList(fields) : { [fallbackField]: message };
            return false;
        } finally {
            saving.value = false;
            if (giveBack) void nextTick(giveBack);
        }
    }

    return { saving, errors, saved, run };
}
