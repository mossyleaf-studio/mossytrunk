import { present } from '../domain/present.ts';

export function found<T>(node: unknown, kind: abstract new (...args: never) => T): T {
    if (node instanceof kind) return node;
    throw new Error(`no ${kind.name} found`);
}

export const find = (selector: string, root: ParentNode = document): HTMLElement => found(root.querySelector(selector), HTMLElement);

export const findAll = (selector: string, root: ParentNode = document): HTMLElement[] => [...root.querySelectorAll(selector)].map((node) => found(node, HTMLElement));

export function field(selector: string, root: ParentNode = document): HTMLInputElement | HTMLTextAreaElement {
    const node = root.querySelector(selector);
    if (node instanceof HTMLInputElement || node instanceof HTMLTextAreaElement) return node;
    throw new Error(`no field ${selector}`);
}

export const textOf = (node: Node): string => node.textContent?.trim() ?? '';

export const withText = <T extends Node>(nodes: Iterable<T>, text: string): T => present([...nodes].find((node) => textOf(node) === text));
