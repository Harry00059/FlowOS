/** Match PHP InvoicePresentation::money for display (2 decimals). */
export function formatInvoiceMoney(amount) {
    const n = Number(amount) || 0;

    return `₹${n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

/** Integer-style ₹ for line summaries (Alpine fmtInr). */
export function formatInrWhole(amount) {
    const x = Number(amount) || 0;

    return `₹${x.toLocaleString('en-IN', { maximumFractionDigits: 0 })}`;
}
