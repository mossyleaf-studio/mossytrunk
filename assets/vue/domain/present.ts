export function present<T>(value: T | undefined): T {
    if (value === undefined) throw new RangeError('missing value');
    return value;
}
