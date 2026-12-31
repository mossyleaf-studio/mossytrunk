export const inList = (mark, list) => (list === 'all' ? mark !== 'hidden' : mark === list);
export const press = (mark, pressed) => (mark === pressed ? null : pressed);
