let cached = null;

export function useSession() {
    const element = document.getElementById('app-session');
    if (!element) return null;

    const text = element.textContent;
    if (cached?.text !== text) cached = { text, value: JSON.parse(text) };

    return cached.value;
}
