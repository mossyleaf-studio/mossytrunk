import { present } from './present.ts';
import { themeNamed, type Theme } from './theme.ts';

export const colours = ({ background, accent }: Theme): Theme => ({ background, accent });

export const coloursOf = (name: string): Theme => colours(present(themeNamed(name)));
