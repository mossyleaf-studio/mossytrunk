import { nextTick, ref } from 'vue';
import { beforeEach, describe, expect, it } from 'vitest';
import { anyFormDirty, clearDirtyForms } from './dirtyForms.ts';
import { useFormFrom } from './useFormFrom.ts';

const setup = () => {
    const source = ref({ name: 'a', tags: ['x'] });
    const { form, dirty, settle } = useFormFrom(() => source.value, (s) => ({ name: s.name, tags: [...s.tags] }));
    return { source, form, dirty, settle };
};

describe('useFormFrom', () => {
    beforeEach(clearDirtyForms);

    it('registers its edits in the leave guard registry', async () => {
        const { form } = setup();
        expect(anyFormDirty()).toBe(false);

        form.name = 'typed';
        await nextTick();

        expect(anyFormDirty()).toBe(true);
    });

    it('fills the form from the source', () => {
        const { form, dirty } = setup();

        expect(form).toEqual({ name: 'a', tags: ['x'] });
        expect(dirty.value).toBe(false);
    });

    it('follows a new source while the form is untouched', async () => {
        const { source, form } = setup();

        source.value = { name: 'b', tags: ['y'] };
        await nextTick();

        expect(form).toEqual({ name: 'b', tags: ['y'] });
    });

    it('keeps edits when an equal source arrives', async () => {
        const { source, form, dirty } = setup();
        form.name = 'typed';

        source.value = { name: 'a', tags: ['x'] };
        await nextTick();

        expect(form.name).toBe('typed');
        expect(dirty.value).toBe(true);
    });

    it('is clean again once the saved source matches the edits', async () => {
        const { source, form, dirty } = setup();
        form.name = 'typed';

        source.value = { name: 'typed', tags: ['x'] };
        await nextTick();

        expect(dirty.value).toBe(false);
    });

    it('takes the stored content after settle, even when the server normalised it', async () => {
        const { source, form, dirty, settle } = setup();
        form.name = 'typed ';

        settle();
        expect(dirty.value).toBe(false);
        source.value = { name: 'typed', tags: ['x'] };
        await nextTick();

        expect(form.name).toBe('typed');
        expect(dirty.value).toBe(false);
    });
});
