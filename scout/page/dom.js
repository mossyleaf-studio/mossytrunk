export function h(tag, props = {}, ...children) {
    const node = document.createElement(tag);
    for (const [name, value] of Object.entries(props)) {
        if (value === null || value === undefined || value === false) {
            continue;
        }
        if (name.startsWith('on')) {
            node.addEventListener(name.slice(2), value);
        } else if (name === 'class') {
            node.className = value;
        } else if (name === 'value') {
            node.value = value;
        } else {
            node.setAttribute(name, value === true ? '' : value);
        }
    }
    node.append(...children.flat(Infinity).filter((child) => child !== null && child !== undefined && child !== false && child !== ''));

    return node;
}

const MONEY = new Intl.NumberFormat('en-GB', { style: 'currency', currency: 'EUR', maximumFractionDigits: 0 });
const COUNT = new Intl.NumberFormat('en-GB', { maximumFractionDigits: 0 });
const DAY = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
const round = (amount) => (Math.abs(amount) >= 100 ? Math.round(amount / 10) * 10 : Math.round(amount));

export const money = (amount) => MONEY.format(amount);
export const about = (amount) => MONEY.format(round(amount));
export const count = (number) => COUNT.format(number);
export const days = (start, end) => (end && end !== start ? DAY.formatRange(new Date(start), new Date(end)) : DAY.format(new Date(start)));
export const plural = (number, one, many = `${one}s`) => `${count(number)} ${number === 1 ? one : many}`;

export function today() {
    const now = new Date();

    return [now.getFullYear(), now.getMonth() + 1, now.getDate()].map((part) => String(part).padStart(2, '0')).join('-');
}

export const isWeb = (text) => /^https:\/\/\S+$/.test(text ?? '');
export const isMail = (text) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(text ?? '');

export const outside = (url, text = new URL(url).hostname.replace(/^www\./, '')) =>
    h('a', { href: url, target: '_blank', rel: 'noopener noreferrer' }, text);

export function say(text) {
    const line = document.getElementById('said');
    line.textContent = text;
    line.classList.add('shown');
    clearTimeout(say.timer);
    say.timer = setTimeout(() => line.classList.remove('shown'), 3500);
}

export const copyButton = (label, read) =>
    h('button', {
        type: 'button', class: 'pill',
        onclick: async () => {
            try {
                await navigator.clipboard.writeText(read());
                say(`${label.replace(/^Copy (the )?/, '').replace(/^./, (letter) => letter.toUpperCase())} copied.`);
            } catch {
                say('The browser refused to copy: select the text and copy it by hand.');
            }
        },
    }, label);

export const choice = (id, label, options, value, onpick) =>
    h('label', { class: 'field', for: id }, h('span', {}, label),
        h('select', { id, onchange: ({ target }) => onpick(target.value) },
            Object.entries(options).map(([key, text]) => h('option', { value: key, selected: key === value }, text))));
