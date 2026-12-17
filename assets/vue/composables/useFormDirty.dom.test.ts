import { createApp, defineComponent, h, nextTick, reactive, ref } from 'vue';
import { describe, expect, it } from 'vitest';
import { useFormDirty } from './useFormDirty.ts';

const mounted = () => {
    const dirty = ref(false);
    const form = reactive({ name: 'a' });
    let settle = () => {};
    const app = createApp(defineComponent({
        setup() {
            settle = useFormDirty(dirty, () => form).settle;
            return () => h('div');
        },
    }));
    app.mount(document.createElement('div'));
    return { dirty, form, settle: () => settle(), app };
};

describe('useFormDirty', () => {
    it('is clean until the form differs from its first state', async () => {
        const { dirty, form } = mounted();

        expect(dirty.value).toBe(false);
        form.name = 'typed';
        await nextTick();
        expect(dirty.value).toBe(true);
        form.name = 'a';
        await nextTick();
        expect(dirty.value).toBe(false);
    });

    it('takes the current state as the new reference when settled', async () => {
        const { dirty, form, settle } = mounted();

        form.name = 'saved';
        await nextTick();
        settle();

        expect(dirty.value).toBe(false);
        form.name = 'again';
        await nextTick();
        expect(dirty.value).toBe(true);
    });

    it('is clean again once the form is gone', async () => {
        const { dirty, form, app } = mounted();

        form.name = 'typed';
        await nextTick();
        app.unmount();

        expect(dirty.value).toBe(false);
    });
});
