export function paginationLabel(label) {
    const raw = String(label ?? '');
    const noTags = raw.replace(/<[^>]*>/g, ' ');
    const decoded = noTags
        .replace(/&laquo;/gi, '«')
        .replace(/&raquo;/gi, '»')
        .replace(/&lsaquo;/gi, '‹')
        .replace(/&rsaquo;/gi, '›')
        .replace(/&nbsp;/gi, ' ')
        .replace(/&amp;/gi, '&');
    const text = decoded.replace(/\s+/g, ' ').trim();

    if (text === '' || text === '…') {
        return text;
    }
    if (text.includes('Previous')) {
        return 'Prev';
    }
    if (text.includes('Next')) {
        return 'Next';
    }

    return text;
}
