const ONE_YEAR = 60 * 60 * 24 * 365;

export function writeLocaleCookie(language: string): void {
    document.cookie = `locale=${language}; path=/; max-age=${ONE_YEAR}; SameSite=Lax`;
}
