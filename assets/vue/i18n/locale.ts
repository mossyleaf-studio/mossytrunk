import { present } from '../domain/present.ts';

export type Language = 'fr' | 'en';

export const LANGUAGES: { value: Language; label: string; intl: string }[] = [
    { value: 'fr', label: 'Français', intl: 'fr-FR' },
    { value: 'en', label: 'English', intl: 'en-GB' },
];

const DEFAULT_LANGUAGE: Language = 'en';

export function currentLanguage(): Language {
    const language = document.body?.dataset['locale'];
    return LANGUAGES.find((known) => known.value === language)?.value ?? DEFAULT_LANGUAGE;
}

let resolved: { body: HTMLElement | undefined; locale: string } = { body: undefined, locale: '' };

export function intlLocale(): string {
    if (resolved.body !== document.body) {
        const language = currentLanguage();
        resolved = { body: document.body, locale: present(LANGUAGES.find((known) => known.value === language)).intl };
    }
    return resolved.locale;
}

export function perLocale<T extends object>(build: (locale: string) => T): () => T {
    const cache = new Map<string, T>();
    return () => {
        const locale = intlLocale();
        const built = cache.get(locale) ?? build(locale);
        cache.set(locale, built);
        return built;
    };
}
