export const unbroken = (name: string | null): boolean => /\S{20}/.test(name ?? '');
