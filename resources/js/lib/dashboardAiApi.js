/** Same-origin JSON endpoint; registered in routes/web.php (auth + role). */
export const DASHBOARD_AI_DIGEST_PATH = '/internal/dashboard-ai-digest';

/**
 * @param {Record<string, unknown>} context
 * @param {string} [prompt]
 * @returns {Promise<{ digest: string, source: string, fallback?: boolean }>}
 */
export async function fetchDashboardDigest(context, prompt = '') {
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const res = await fetch(DASHBOARD_AI_DIGEST_PATH, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': token,
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({
            context,
            ...(prompt.trim() ? { prompt: prompt.trim() } : {}),
        }),
    });
    const json = await res.json().catch(() => ({}));
    if (!res.ok || !json?.success) {
        const msg = json?.message || `Request failed (${res.status})`;
        throw new Error(msg);
    }
    const data = json.data || {};
    return {
        digest: String(data.digest || '').trim() || 'No summary returned.',
        source: String(data.source || 'heuristic'),
        fallback: Boolean(data.fallback),
    };
}
