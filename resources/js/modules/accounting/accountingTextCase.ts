/** Accounting-only typing policy. Existing saved values are never changed on mount. */
export function installAccountingTextCase(root: Document = document): () => void {
    let lowercase = false;
    type Field = HTMLInputElement | HTMLTextAreaElement;
    const pending = new WeakMap<Field, {value: string; start: number; end: number}>();
    function field(target: EventTarget | null): Field | null {
        if (!(target instanceof HTMLInputElement || target instanceof HTMLTextAreaElement)) return null;
        if (!target.closest('.ac-workspace, .ac-dialog')) return null;
        if (target.disabled || target.readOnly || target.closest('[data-accounting-case="preserve"]')) return null;
        if (target instanceof HTMLInputElement && target.type !== 'text') return null;
        if (['decimal', 'numeric', 'email', 'url', 'tel'].includes(target.inputMode)) return null;
        if (/search|find /i.test(target.placeholder)) return null;
        return target;
    }
    function remember(event: Event) {
        if ((event as InputEvent).isComposing) return;
        const el = field(event.target);
        if (el) pending.set(el, {value: el.value, start: el.selectionStart ?? 0, end: el.selectionEnd ?? 0});
    }
    function input(event: Event) {
        const el = field(event.target);
        if (!el || (event as InputEvent).isComposing) return;
        const before = pending.get(el);
        pending.delete(el);
        if (/^(delete|history)/.test((event as InputEvent).inputType || '')) return;
        const start = el.selectionStart, end = el.selectionEnd;
        const convert = (text: string) => lowercase ? text.toLowerCase() : text.toUpperCase();
        let next = el.value;
        if (before) {
            const prefix = before.value.slice(0, before.start);
            const suffix = before.value.slice(before.end);
            if (next.startsWith(prefix) && next.endsWith(suffix) && next.length >= prefix.length + suffix.length) {
                next = prefix + convert(next.slice(prefix.length, next.length - suffix.length)) + suffix;
            } else next = convert(next);
        } else next = convert(next);
        if (next === el.value) return;
        const delta = next.length - el.value.length;
        el.value = next;
        if (start !== null && end !== null) el.setSelectionRange(start + delta, end + delta);
        // Capture runs before Vue's v-model handler, so the stored value matches the visible text.
    }
    function keydown(event: KeyboardEvent) {
        if (!field(event.target) || !event.altKey || event.ctrlKey || event.metaKey || event.shiftKey || event.key.toLowerCase() !== 'l') return;
        event.preventDefault();
        if (!event.repeat) lowercase = !lowercase;
    }
    function compositionEnd(event: Event) {
        const el = field(event.target);
        if (el) el.dispatchEvent(new Event('input', {bubbles: true}));
    }
    root.addEventListener('beforeinput', remember, true);
    root.addEventListener('compositionstart', remember, true);
    root.addEventListener('input', input, true);
    root.addEventListener('compositionend', compositionEnd, true);
    root.addEventListener('keydown', keydown, true);
    return () => {
        root.removeEventListener('beforeinput', remember, true);
        root.removeEventListener('compositionstart', remember, true);
        root.removeEventListener('input', input, true);
        root.removeEventListener('compositionend', compositionEnd, true);
        root.removeEventListener('keydown', keydown, true);
    };
}
