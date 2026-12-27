import { createI18n } from 'vue-i18n';
import { present } from '../domain/present.ts';
import { currentLanguage } from './locale.ts';

const files = import.meta.webpackContext('./', { recursive: true, regExp: /^\.\/[a-z]{2}\/[a-z-]+\.json$/ });

const messages: Record<string, Record<string, object>> = {};
for (const path of files.keys()) {
    const match = path.match(/^\.\/([a-z]{2})\/([a-z-]+)\.json$/);
    const language = present(match?.[1]);
    const content: unknown = files(path);
    if (typeof content !== 'object' || content === null) throw new TypeError(path);
    messages[language] = { ...messages[language], [present(match?.[2])]: content };
}

const twoFormsCountingZeroAsOne = (choice: number, choicesLength: number): number => {
    if (choicesLength === 3) return Math.min(choice, 2);
    return choice < 2 ? 0 : 1;
};

export const i18n = createI18n({
    legacy: false,
    locale: currentLanguage(),
    fallbackLocale: 'en',
    messages,
    pluralRules: { fr: twoFormsCountingZeroAsOne },
});

export const t = i18n.global.t;

document.addEventListener('vue:before-mount', (event) => {
    const language = currentLanguage();
    i18n.global.locale.value = language;
    document.documentElement.lang = language;
    event.detail.app.use(i18n);
});
