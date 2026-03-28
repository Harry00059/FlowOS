/** Mirrors App\Support\InvoicePresentation::PAYMENT_MODE_LABELS for client display. */
export const PAYMENT_MODE_LABELS = {
    cash: 'Cash',
    gpay: 'GPay (Customer)',
    gpay_sir: 'GPay (Sir)',
    credit: 'Credit',
    neft: 'NEFT',
    n_a: 'N/A',
    mixed: 'Mixed',
};

export function paymentModeLabel(mode) {
    const m = String(mode || '');

    return PAYMENT_MODE_LABELS[m] || m.charAt(0).toUpperCase() + m.slice(1);
}
