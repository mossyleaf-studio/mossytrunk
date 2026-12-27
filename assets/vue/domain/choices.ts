export const isText = (value: unknown): value is string => typeof value === 'string';

export const textOr = (value: unknown, current: string): string => (isText(value) ? value : current);

export const textsOr = (value: unknown, current: string[]): string[] => (Array.isArray(value) && value.every(isText) ? value : current);

export const oneOf = <Choice extends string>(choices: readonly Choice[], value: unknown, current: Choice): Choice => choices.find((choice) => choice === value) ?? current;

export const isWhole = (value: unknown): value is number => Number.isInteger(value);
