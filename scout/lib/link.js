export function orderLink(base, { name, pick = [] }, language) {
    const bytes = new TextEncoder().encode(JSON.stringify([name, pick, language]));

    return `${base}#k-${btoa(String.fromCharCode(...bytes)).replace(/\+/g, '-p').replace(/\//g, '-s').replace(/=+$/, '')}`;
}

export function readOrderLink(hash) {
    if (!hash.startsWith('#k-')) {
        return null;
    }
    try {
        const text = atob(hash.slice(3).replace(/-p/g, '+').replace(/-s/g, '/'));
        const [shop, pick, language] = JSON.parse(new TextDecoder().decode(Uint8Array.from(text, (letter) => letter.charCodeAt(0))));

        return typeof shop === 'string' && Array.isArray(pick) ? { shop: shop.slice(0, 120), pick, language } : null;
    } catch {
        return null;
    }
}
