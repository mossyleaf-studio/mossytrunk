type Focused = { element: Element; description: string; popIn: Element | null; disabled: boolean };
type Loss = { description: string; what: string; url: string; age: number };

declare global {
    interface Window {
        __focusLost: (loss: string) => Promise<void>;
        __focusSettled?: (timeout: number) => Promise<boolean>;
    }
}

export function watchFocusInPage() {
    const QUIET_FRAMES = 6;
    const frame = window.requestAnimationFrame.bind(window);
    const later = window.setTimeout.bind(window);
    const clearLater = window.clearTimeout.bind(window);
    const POP_IN = '[role="dialog"], [role="alertdialog"], [role="menu"], [role="listbox"]';
    const ROLES: Partial<Record<string, string>> = { a: 'link', button: 'button', select: 'combobox', textarea: 'textbox', input: 'textbox', checkbox: 'checkbox', radio: 'radio', submit: 'button' };

    let last: Focused | null = null;
    let pending: Loss | null = null;
    let running = 0;
    let quiet = 0;
    const waiting: (() => void)[] = [];
    const sent: Promise<void>[] = [];

    const text = (node: Node | null) => (node?.textContent ?? '').replace(/\s+/g, ' ').trim();

    function describe(element: Element) {
        const tag = element.localName;
        const role = element.getAttribute('role') ?? ROLES[element instanceof HTMLInputElement ? element.type : tag] ?? ROLES[tag];
        const labelledBy = (element.getAttribute('aria-labelledby') ?? '').split(' ').map((id) => text(document.getElementById(id))).join(' ').trim();
        const name = element.getAttribute('aria-label') || labelledBy || [...(('labels' in element && element.labels instanceof NodeList) ? element.labels : [])].map(text).join(' ').trim()
            || (tag === 'select' || tag === 'textarea' ? '' : text(element)) || element.getAttribute('title') || element.getAttribute('placeholder');
        const classes = [...element.classList].map((name) => `.${name}`).join('');
        return name ? `${role ?? tag} "${name.slice(0, 80)}"` : `${tag}${classes}`;
    }

    function report(loss: Loss) {
        const { description, what, url } = loss;
        pending = null;
        sent.push(window.__focusLost(`${description} ${what} on ${url}`));
    }

    function sample() {
        const active = document.activeElement;
        if (active && active !== document.body && active !== document.documentElement) {
            pending = null;
            if (last?.element !== active || !active.matches(':disabled')) {
                last = { element: active, description: describe(active), popIn: active.closest(POP_IN), disabled: active.matches(':disabled') };
            }
            return;
        }
        if (!last) return;
        const { element, description, popIn } = last;
        const disabled = last.disabled || element.matches(':disabled');
        let what = null;
        if (popIn && !popIn.isConnected) what = 'lost it when its pop-in closed';
        else if (!element.isConnected) what = 'was removed';
        else if (disabled) what = 'was disabled';
        last = null;
        if (what) pending = { description, what, url: location.href, age: 0 };
    }

    function landedOutOfSight({ target }: FocusEvent) {
        if (!(target instanceof Element) || target.getAttribute('tabindex') !== '-1') return;
        const { width, height } = target.getBoundingClientRect();
        if (width > 1 && height > 1 && target.checkVisibility({ checkVisibilityCSS: true })) return;
        sent.push(window.__focusLost(`${describe(target)} got focus while out of the Tab order and invisible on ${location.href}`));
    }

    function settled() {
        return running === 0 && quiet >= QUIET_FRAMES;
    }

    const animating = () => document.getAnimations().some((animation) => animation.playState === 'running' && Number.isFinite(Number(animation.effect?.getComputedTiming().endTime)));

    function tick() {
        sample();
        quiet = animating() ? 0 : quiet + 1;
        if (pending) pending.age += 1;
        if (settled()) {
            if (pending) report(pending);
            waiting.splice(0).forEach((resolve) => resolve());
        }
        frame(tick);
    }

    const stir = () => { quiet = 0; };

    function follow(request: (done: () => void) => void) {
        running += 1;
        stir();
        const done = () => { later(() => { running -= 1; stir(); }); };
        request(done);
    }

    const fetch = window.fetch;
    window.fetch = function (this: typeof window, ...args: Parameters<typeof fetch>) {
        const response = fetch.apply(this, args);
        follow((done) => { void response.then(done, done); });
        return response;
    };
    const send = XMLHttpRequest.prototype.send;
    XMLHttpRequest.prototype.send = function (this: XMLHttpRequest, ...args: Parameters<typeof send>) {
        follow((done) => this.addEventListener('loadend', done, { once: true }));
        send.apply(this, args);
    };

    function leave() {
        last = null;
        pending = null;
    }

    function userActs(event: Event) {
        if (!event.isTrusted) return;
        sample();
        if (pending && pending.what !== 'was disabled' && pending.age >= 2 && !animating()) report(pending);
    }

    new MutationObserver(() => {
        stir();
        if (last?.element.matches(':disabled')) last.disabled = true;
        sample();
    }).observe(document, { subtree: true, childList: true, attributes: true, characterData: true });
    document.addEventListener('focusin', sample, true);
    document.addEventListener('focusin', landedOutOfSight, true);
    window.addEventListener('keydown', userActs, true);
    window.addEventListener('pointerdown', userActs, true);
    window.addEventListener('pagehide', leave);
    window.addEventListener('beforeunload', leave);
    document.addEventListener('turbo:visit', leave);
    document.addEventListener('turbo:before-render', leave);
    document.addEventListener('turbo:render', leave);
    if ('navigation' in window) window.navigation.addEventListener('navigate', (event) => { if (!event.destination.sameDocument) leave(); });
    frame(tick);

    window.__focusSettled = async (timeout: number) => {
        stir();
        const settled = await new Promise<boolean>((resolve) => {
            const timer = later(() => {
                sample();
                if (pending) report(pending);
                resolve(false);
            }, timeout);
            waiting.push(() => { clearLater(timer); resolve(true); });
        });
        await Promise.all(sent.splice(0));
        return settled;
    };
}
