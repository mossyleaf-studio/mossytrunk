import { ApiError } from '../infrastructure/http.ts';
import { t } from '../i18n/index.js';

export interface ErrorLink {
    href: string;
    label: string;
}

export function describeError(error: unknown): { message: string; link?: ErrorLink } {
    const code = error instanceof ApiError ? error.code : undefined;
    if (!code) return { message: (error as Error).message };
    const message = t(`common.${code === 'unknown' ? 'error' : code}`);
    return code === 'sessionExpired' ? { message, link: { href: '/login', label: t('common.signIn') } } : { message };
}
