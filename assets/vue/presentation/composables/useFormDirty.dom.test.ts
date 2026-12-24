import { createApp, defineComponent, h, nextTick, reactive, ref } from 'vue';
import { describe, expect, it } from 'vitest';
import { anyFormDirty, clearDirtyForms, provideModalDirty } from '../../application/dirtyForms.ts';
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

describe('useFormDirty registry', () => {
    it('keeps the leave guard informed while the form differs', async () => {
        clearDirtyForms();
        const { form, app } = mounted();

        form.name = 'typed';
        await nextTick();
        expect(anyFormDirty()).toBe(true);
        app.unmount();
        expect(anyFormDirty()).toBe(false);
    });
});

describe('useFormDirty in a modal', () => {
    it('reports to the modal around it and not to a modal beside it', async () => {
        clearDirtyForms();
        const form = reactive({ name: 'a' });
        const modals: Array<{ dirty: { value: boolean } }> = [];
        const Child = defineComponent({
            setup() {
                useFormDirty(ref(false), () => form);
                return () => h('div');
            },
        });
        const Modal = defineComponent({
            props: { withForm: Boolean },
            setup(props) {
                modals.push({ dirty: provideModalDirty() });
                return () => h('div', props.withForm ? [h(Child)] : []);
            },
        });
        createApp(defineComponent({ setup: () => () => [h(Modal, { withForm: true }), h(Modal)] })).mount(document.createElement('div'));

        form.name = 'typed';
        await nextTick();

        expect(modals.map((modal) => modal.dirty.value)).toEqual([true, false]);
    });
});

describe('useFormDirty with a child that fills the form while mounting', () => {
    it('stays clean when the form mounts inside a scheduled update', async () => {
        const dirty = ref(false);
        const show = ref(false);
        const form = reactive({ name: '', source: null as string | null });
        const Child = defineComponent({
            setup() {
                form.source = 'default';
                return () => h('span');
            },
        });
        const Form = defineComponent({
            setup() {
                useFormDirty(dirty, () => form);
                return () => h(Child);
            },
        });
        createApp({ render: () => (show.value ? h(Form) : null) }).mount(document.createElement('div'));

        show.value = true;
        await nextTick();
        await nextTick();
        expect(dirty.value).toBe(false);

        form.name = 'typed';
        await nextTick();
        expect(dirty.value).toBe(true);
    });
});
