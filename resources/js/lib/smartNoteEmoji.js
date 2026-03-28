/** Mirrors App\Support\SmartNotePresentation::typeEmoji */
export function smartNoteTypeEmoji(noteType) {
    const t = String(noteType || 'customer');
    const map = {
        customer: '👤',
        parts: '🔧',
        followup: '🔔',
        payment: '💰',
        access: '🚪',
    };
    return map[t] || '📝';
}
