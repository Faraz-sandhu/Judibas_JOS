/** Reference-only accounting typing policy. Saved values are never changed on mount. */
export function installAccountingTextCase(root: Document = document): () => void {
    let lowercase = false;
    let hint: HTMLElement | null = null, toast: HTMLElement | null = null;
    let focused: HTMLInputElement | HTMLTextAreaElement | null = null;
    let toastTimer: ReturnType<typeof setTimeout> | undefined;
    const hintId = 'accounting-typing-hint-' + Math.random().toString(36).slice(2);
    function clearHint() {
        hint?.remove(); hint = null;
        if (focused) {
            const ids=(focused.getAttribute('aria-describedby')||'').split(/\s+/).filter(id=>id&&id!==hintId);
            if(ids.length)focused.setAttribute('aria-describedby',ids.join(' '));else focused.removeAttribute('aria-describedby');
        }
        focused=null;
    }
    function showHint(el: HTMLInputElement | HTMLTextAreaElement) {
        clearHint(); focused=el;
        hint=root.createElement('small');hint.id=hintId;hint.className='ac-typing-hint';
        const mode=root.createElement('span');mode.textContent=lowercase?'lowercase':'UPPERCASE';mode.className='ac-typing-mode';
        const key=root.createElement('kbd');key.textContent='Alt + L';
        hint.append(mode,root.createTextNode(' \u00b7 '),key,root.createTextNode(' to switch to '+(lowercase?'UPPERCASE':'lowercase')));
        (el.closest('dialog')||root.body).append(hint);
        positionHint();
        el.setAttribute('aria-describedby',((el.getAttribute('aria-describedby')||'')+' '+hintId).trim());
    }
    function positionHint() {
        if(!hint||!focused)return;
        const rect=focused.getBoundingClientRect(),view=root.defaultView!;
        hint.style.visibility=rect.bottom<0||rect.top>view.innerHeight?'hidden':'visible';
        const width=Math.min(430,view.innerWidth-24);
        hint.style.maxWidth=width+'px';
        hint.style.left=Math.max(12,Math.min(rect.left,view.innerWidth-width-12))+'px';
        hint.style.top=(rect.bottom+42<view.innerHeight?rect.bottom+4:Math.max(8,rect.top-34))+'px';
    }
    function focusIn(event: Event) {const el=field(event.target);if(el)showHint(el);else clearHint();}
    function focusOut() {clearHint();}
    function showToast(el: HTMLInputElement | HTMLTextAreaElement) {
        clearTimeout(toastTimer);toast?.remove();
        toast=root.createElement('div');toast.className='ac-typing-toast';toast.setAttribute('role','status');
        toast.textContent=lowercase?'Lowercase typing enabled':'Uppercase typing enabled';
        (el.closest('dialog')||root.body).append(toast);
        toastTimer=setTimeout(()=>{toast?.remove();toast=null;},3000);
    }
    type Field = HTMLInputElement | HTMLTextAreaElement;
    const pending = new WeakMap<Field, {value: string; start: number; end: number}>();
    function field(target: EventTarget | null): Field | null {
        if (!(target instanceof HTMLInputElement || target instanceof HTMLTextAreaElement)) return null;
        if (!target.closest('.ac-workspace, .ac-dialog')) return null;
        if (!target.matches('[data-accounting-case="reference"]')) return null;
        if (target.disabled || target.readOnly || target.closest('[data-accounting-case="preserve"]')) return null;
        if (target instanceof HTMLInputElement && target.type !== 'text') return null;
        if (['decimal', 'numeric', 'email', 'url', 'tel'].includes(target.inputMode)) return null;
        if (/(^|[\s_-])(phone|mobile|telephone|tel)([\s_-]|$)/i.test([target.name,target.id,target.getAttribute('autocomplete')||'',target.getAttribute('aria-label')||''].join(' '))) return null;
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
        if (!event.repeat) {lowercase = !lowercase;const el=field(event.target)!;showHint(el);showToast(el);}
    }
    function compositionEnd(event: Event) {
        const el = field(event.target);
        if (el) el.dispatchEvent(new Event('input', {bubbles: true}));
    }
    root.addEventListener('scroll', positionHint, true);
    root.defaultView?.addEventListener('resize', positionHint);
    root.addEventListener('focusin', focusIn, true);
    root.addEventListener('focusout', focusOut, true);
    root.addEventListener('beforeinput', remember, true);
    root.addEventListener('compositionstart', remember, true);
    root.addEventListener('input', input, true);
    root.addEventListener('compositionend', compositionEnd, true);
    root.addEventListener('keydown', keydown, true);
    return () => {
        clearHint();clearTimeout(toastTimer);toast?.remove();
        root.removeEventListener('scroll', positionHint, true);
        root.defaultView?.removeEventListener('resize', positionHint);
        root.removeEventListener('focusin', focusIn, true);
        root.removeEventListener('focusout', focusOut, true);
        root.removeEventListener('beforeinput', remember, true);
        root.removeEventListener('compositionstart', remember, true);
        root.removeEventListener('input', input, true);
        root.removeEventListener('compositionend', compositionEnd, true);
        root.removeEventListener('keydown', keydown, true);
    };
}
