import {computed, ref} from 'vue';

const pending = ref(0);
let backgroundDepth = 0;
export const pmsLoading = computed(() => pending.value > 0);

export function withoutPmsLoader<T>(action: () => T): T {
    backgroundDepth++;
    try { return action(); } finally { backgroundDepth--; }
}

export async function pmsFetch(input: RequestInfo | URL, options?: RequestInit): Promise<Response> {
    const url = new URL(input instanceof Request ? input.url : String(input), location.origin);
    const quiet = backgroundDepth > 0 || /\/(realtime\/config|broadcasting\/auth|timers\/running)$/.test(url.pathname);
    if (!quiet) pending.value++;
    try { return await fetch(input, options); }
    finally { if (!quiet) pending.value--; }
}

/** Keep company scope on full-page navigation, new tabs and downloads. */
export function pmsWorkspaceHref(path: string): string {
    const url = new URL(path, location.origin);
    if (url.origin === location.origin && /^\/pms(?:\/|$)/.test(url.pathname)) {
        if (!url.pathname.startsWith('/pms/api')) url.pathname='/pms';
        url.searchParams.delete('workspace_company');url.searchParams.delete('workspace_group');
    }
    return url.origin === location.origin ? url.pathname + url.search + url.hash : url.href;
}
