import { computed, shallowRef } from 'vue';
import type { Theme } from '../domain/theme.ts';
import { readSavedTheme, savedTheme, saveTheme } from '../infrastructure/theme.ts';

const draft = shallowRef<Theme | null>(null);
let saving: Theme | null = null;

const displayed = computed(() => draft.value ?? savedTheme.value);

const sameColours = (one: Theme, other: Theme): boolean => one.background === other.background && one.accent === other.accent;

function preview({ background, accent }: Theme): void {
    draft.value = { background, accent };
}

async function save(theme: Theme): Promise<void> {
    try {
        await saveTheme(theme);
    } finally {
        if (saving === theme) {
            saving = null;
            if (draft.value && sameColours(draft.value, theme)) draft.value = null;
        }
    }
}

function choose({ background, accent }: Theme): Promise<void> | null {
    const theme = { background, accent };
    if (sameColours(theme, saving ?? savedTheme.value)) {
        draft.value = saving && theme;
        return null;
    }
    draft.value = theme;
    saving = theme;

    return save(theme);
}

function startPage(): void {
    draft.value = saving;
    readSavedTheme();
}

export function useTheme() {
    return { theme: displayed, preview, choose, startPage };
}
