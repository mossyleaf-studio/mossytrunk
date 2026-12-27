import type { HTMLAttributes } from 'vue';

declare module 'vue' {
    interface ComponentCustomProps {
        id?: HTMLAttributes['id'];
        role?: HTMLAttributes['role'];
        title?: HTMLAttributes['title'];
        onBlur?: HTMLAttributes['onBlur'];
        onClick?: HTMLAttributes['onClick'];
        onFocusin?: HTMLAttributes['onFocusin'];
        onFocusout?: HTMLAttributes['onFocusout'];
        onInput?: HTMLAttributes['onInput'];
        onKeydown?: HTMLAttributes['onKeydown'];
        onKeypress?: HTMLAttributes['onKeypress'];
        onMousedown?: HTMLAttributes['onMousedown'];
        onPointerdown?: HTMLAttributes['onPointerdown'];
    }
}

declare module 'vue-i18n' {
    interface TranslationProps {
        id?: string;
    }
}
