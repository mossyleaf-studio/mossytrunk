import { present } from './present.ts';
import { themeNamed, type Theme } from './theme.ts';

export function coloursOf(name: string): Theme {
    const { background, accent } = present(themeNamed(name));
    return { background, accent };
}
