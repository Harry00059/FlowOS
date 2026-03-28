import { ref, watch, onMounted } from 'vue';

const MULTIPLIERS = {
    camera: 1.4,
    cctv: 1.4,
    dvr: 1.35,
    nvr: 1.35,
    switch: 1.3,
    cable: 1.25,
    patch: 1.25,
    ups: 1.3,
    installation: 1.1,
    config: 1.1,
    labour: 1.1,
    service: 1.1,
};
const DEFAULT_MULT = 1.3;

function getMultiplier(name) {
    const n = (name || '').toLowerCase();
    for (const [kw, m] of Object.entries(MULTIPLIERS)) {
        if (n.includes(kw)) {
            return m;
        }
    }

    return DEFAULT_MULT;
}

function fmt(n) {
    return new Intl.NumberFormat('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(n);
}

function cameraAddonTotal(rowsArr) {
    let cam = 0;
    for (const r of rowsArr) {
        const name = (r.name || '').toLowerCase();
        const qty = Number(r.qty) || 0;
        if (name.includes('camera')) {
            cam += qty;
        }
    }
    if (cam <= 0) {
        return 0;
    }
    const install = cam * 250;
    const config = 800 + cam * 250;

    return install + config;
}

export function useCctvQuotationCreate(props, csrfToken) {
    const csrf = () => (typeof csrfToken === 'function' ? csrfToken() : csrfToken);
    const customerId = ref(props.customerId > 0 ? String(props.customerId) : '');
    const customerName = ref(props.customerName || '');
    const customerSearch = ref('');
    const customerResults = ref([]);
    const customerResultsOpen = ref(false);
    const targetProfit = ref(20);
    const advance = ref(0);
    const validUntil = ref(props.defaultValidUntil || '');
    const notes = ref('');
    const rows = ref([{ name: '', qty: 1, vendor: 0, est: '—', headroom: '—' }]);
    const sCost = ref('₹0.00');
    const sSelling = ref('0.00');
    const sTargetProfit = ref('₹0.00');
    const sAdvance = ref('₹0.00');
    const sBalance = ref('₹0.00');
    const previewMeta = ref('');
    let previewTimer = null;

    function recalcLocalFallback(offline) {
        const targetPct = Number(targetProfit.value) || 20;
        let vendorTotal = 0;
        for (const r of rows.value) {
            const name = r.name || '';
            const qty = Number(r.qty) || 0;
            const vendor = Number(r.vendor) || 0;
            const lineVendor = qty * vendor;
            vendorTotal += lineVendor;
            const mult = getMultiplier(name);
            const estSell = vendor * mult;
            const headroom = vendor > 0 ? `${(((estSell - vendor) / vendor) * 100).toFixed(0)}%` : '—';
            r.est = vendor > 0 ? `₹${fmt(estSell)}` : '—';
            r.headroom = headroom;
        }
        const targetP = vendorTotal * (targetPct / 100);
        const addon = cameraAddonTotal(rows.value);
        const estimatedTotal = vendorTotal + targetP + addon;
        const adv = Number(advance.value) || 0;
        const balance = Math.max(0, estimatedTotal - adv);
        sCost.value = `₹${fmt(vendorTotal)}`;
        sSelling.value = fmt(estimatedTotal);
        sTargetProfit.value = `₹${fmt(targetP)}${addon > 0 ? ` + ${fmt(addon)} svc` : ''}`;
        sAdvance.value = `₹${fmt(adv)}`;
        sBalance.value = `₹${fmt(balance)}`;
        previewMeta.value = offline ? 'Offline estimate — reconnect to use full margin engine.' : '';
    }

    async function previewFromServer() {
        const items = [];
        for (const r of rows.value) {
            const name = (r.name || '').trim();
            const qty = Number(r.qty) || 0;
            const vendor = Number(r.vendor) || 0;
            if (name && qty > 0 && vendor > 0) {
                items.push({ name, qty, vendor_price: vendor });
            }
        }
        if (items.length === 0) {
            for (const r of rows.value) {
                r.est = '—';
                r.headroom = '—';
            }
            const adv = Number(advance.value) || 0;
            sCost.value = '₹0.00';
            sSelling.value = fmt(0);
            sTargetProfit.value = '₹0.00';
            sAdvance.value = `₹${fmt(adv)}`;
            sBalance.value = '₹0.00';
            previewMeta.value = '';

            return;
        }
        const targetPct = Number(targetProfit.value) || 20;
        try {
            const r = await fetch(props.routes.preview, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ target_profit: targetPct, items }),
            });
            const data = await r.json();
            if (data.success === false) {
                recalcLocalFallback(true);
                if (data.message) {
                    previewMeta.value = data.message;
                }

                return;
            }
            const d = data.success ? data.data || {} : data;
            if (!d.lines) {
                recalcLocalFallback(true);

                return;
            }
            let li = 0;
            for (const row of rows.value) {
                const name = row.name || '';
                const qty = Number(row.qty) || 0;
                const vendor = Number(row.vendor) || 0;
                if (!name.trim() || qty <= 0 || vendor <= 0) {
                    row.est = '—';
                    row.headroom = '—';
                    continue;
                }
                const line = d.lines[li++];
                row.est = line ? `₹${fmt(line.selling_price)}` : '—';
                row.headroom = line && line.margin_pct != null ? `${Number(line.margin_pct).toFixed(0)}%` : '0%';
            }
            const adv = Number(advance.value) || 0;
            const balance = Math.max(0, (d.final_total || 0) - adv);
            sCost.value = `₹${fmt(d.vendor_total || 0)}`;
            sSelling.value = fmt(d.final_total || 0);
            sTargetProfit.value = `₹${fmt(d.profit_amount || 0)}`;
            sAdvance.value = `₹${fmt(adv)}`;
            sBalance.value = `₹${fmt(balance)}`;
            let t = `Overall margin ${Number(d.margin_pct ?? 0).toFixed(1)}% on vendor cost`;
            if (d.iterations) {
                t += ` · Solver ${d.iterations} pass${d.iterations === 1 ? '' : 'es'}`;
            }
            if (d.addon) {
                t += ` · Camera add-on ₹${fmt((d.addon.install || 0) + (d.addon.config || 0))}`;
            }
            previewMeta.value = t;
        } catch {
            recalcLocalFallback(true);
        }
    }

    function scheduleRecalc() {
        clearTimeout(previewTimer);
        previewTimer = setTimeout(() => previewFromServer(), 320);
    }

    function addRow() {
        rows.value.push({ name: '', qty: 1, vendor: 0, est: '—', headroom: '—' });
        scheduleRecalc();
    }

    function removeRow(i) {
        if (rows.value.length <= 1) {
            return;
        }
        rows.value.splice(i, 1);
        scheduleRecalc();
    }

    function clearCustomer() {
        customerId.value = '';
        customerName.value = '';
        customerSearch.value = '';
    }

    let csTimer = null;
    function onCustomerInput() {
        clearTimeout(csTimer);
        const q = customerSearch.value.trim();
        if (q.length < 2) {
            customerResults.value = [];
            customerResultsOpen.value = false;

            return;
        }
        csTimer = setTimeout(async () => {
            try {
                const r = await fetch(`${props.routes.customerSearch}?q=${encodeURIComponent(q)}`);
                const data = await r.json();
                const list =
                    data && data.success === true && Array.isArray(data.data) ? data.data : Array.isArray(data) ? data : [];
                customerResults.value = list;
                customerResultsOpen.value = list.length > 0;
            } catch {
                customerResults.value = [];
                customerResultsOpen.value = false;
            }
        }, 300);
    }

    function pickCustomer(c) {
        customerId.value = String(c.id);
        customerName.value = c.name || '';
        customerResultsOpen.value = false;
        customerSearch.value = '';
    }

    let acTimers = {};
    async function onItemNameInput(i, ev) {
        const el = ev?.target;
        const q = (el?.value || '').trim();
        clearTimeout(acTimers[i]);
        if (q.length < 1) {
            return;
        }
        acTimers[i] = setTimeout(async () => {
            try {
                const r = await fetch(`${props.routes.itemsAutocomplete}?q=${encodeURIComponent(q)}`);
                const data = await r.json();
                const arr =
                    data && data.success === true && Array.isArray(data.data) ? data.data : Array.isArray(data) ? data : [];
                rows.value[i]._ac = arr.slice(0, 6);
            } catch {
                rows.value[i]._ac = [];
            }
        }, 300);
    }

    function pickItemAc(i, val) {
        rows.value[i].name = val;
        rows.value[i]._ac = [];
        scheduleRecalc();
    }

    watch([targetProfit, advance], scheduleRecalc);
    watch(rows, scheduleRecalc, { deep: true });

    onMounted(() => {
        scheduleRecalc();
    });

    return {
        customerId,
        customerName,
        customerSearch,
        customerResults,
        customerResultsOpen,
        targetProfit,
        advance,
        validUntil,
        notes,
        rows,
        sCost,
        sSelling,
        sTargetProfit,
        sAdvance,
        sBalance,
        previewMeta,
        scheduleRecalc,
        addRow,
        removeRow,
        clearCustomer,
        onCustomerInput,
        pickCustomer,
        onItemNameInput,
        pickItemAc,
        fmt,
    };
}
