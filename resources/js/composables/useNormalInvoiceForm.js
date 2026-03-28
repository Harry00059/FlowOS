import { computed, nextTick, ref, watch } from 'vue';
import { formatInrWhole } from '../lib/formatInvoiceMoney';

export function useNormalInvoiceForm(internalUrls, pageProps) {
    const searchUrl = internalUrls.customerSearch || '';
    const todayCheckUrl = internalUrls.invoicesToday || '';
    const createUrl = internalUrls.invoicesCreate || '';
    const pageIsEdit = !!pageProps.pageIsEdit;

    const defaultRow = () => ({
        name: '',
        qty: 1,
        vendor: 0,
        selling: 0,
        source: 'vendor',
    });

    const initItems = () => {
        const raw = pageProps.initialItems;
        if (Array.isArray(raw) && raw.length) {
            return raw.map((r) => ({
                name: String(r.name || ''),
                qty: Math.max(1, parseInt(String(r.qty), 10) || 1),
                vendor: Number(r.vendor) || 0,
                selling: Number(r.selling) || 0,
                source: ['vendor', 'stock', 'exchange'].includes(r.source) ? r.source : 'vendor',
            }));
        }

        return [defaultRow()];
    };

    const query = ref('');
    const results = ref([]);
    const openResults = ref(false);
    const loadingSearch = ref(false);
    let searchTimer = null;

    const ic = pageProps.initialCustomer;
    const customerId = ref(ic ? String(ic.id) : '');
    const selectedName = ref(ic ? String(ic.name || '') : '');
    const selectedSub = ref('');
    if (ic) {
        const mob = String(ic.mobile || '');
        const ar = String(ic.area || '');
        selectedSub.value = [mob, ar].filter(Boolean).join(' · ');
    }
    const showSearchInput = ref(!ic);
    const confirmDuplicate = ref(false);
    const postAction = ref('print');
    const gstType = ref(pageProps.fillGstType || 'none');
    const amountPaid = ref(Number(pageProps.fillAmountPaid) || 0);
    const items = ref(initItems());
    const dupRows = ref([]);

    const invoiceForm = ref(null);
    const dupDialog = ref(null);
    const searchInputRef = ref(null);

    const fmtInr = formatInrWhole;

    function lineTotal(row) {
        const q = Number(row.qty) || 0;
        const s = Number(row.selling) || 0;

        return q * s;
    }

    const vendorTotal = computed(() => {
        let v = 0;
        items.value.forEach((row) => {
            const q = Number(row.qty) || 0;
            const p = Number(row.vendor) || 0;
            v += q * p;
        });

        return v;
    });

    const subtotal = computed(() => {
        let s = 0;
        items.value.forEach((row) => {
            s += lineTotal(row);
        });

        return s;
    });

    const gstAmount = computed(() => {
        const sub = subtotal.value;
        if (gstType.value === '18_added') {
            return sub * 0.18;
        }
        if (gstType.value === '18_deducted') {
            return sub - sub / 1.18;
        }

        return 0;
    });

    const finalTotal = computed(() => {
        const sub = subtotal.value;

        return sub + (gstType.value === '18_added' ? gstAmount.value : 0);
    });

    const margin = computed(() => subtotal.value - vendorTotal.value);

    const balanceDue = computed(() => {
        const paid = Number(amountPaid.value) || 0;

        return Math.max(0, finalTotal.value - paid);
    });

    function scheduleSearch() {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => runSearch(), 300);
    }

    async function runSearch() {
        const q = (query.value || '').trim();
        openResults.value = false;
        if (q.length < 2) {
            results.value = [];
            loadingSearch.value = false;

            return;
        }
        if (!searchUrl) {
            return;
        }
        loadingSearch.value = true;
        try {
            const u = new URL(searchUrl, window.location.origin);
            u.searchParams.set('q', q);
            const r = await fetch(u.toString(), {
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!r.ok) {
                results.value = [];

                return;
            }
            const data = await r.json().catch(() => ({}));
            let rows = [];
            if (data && data.success === true && Array.isArray(data.data)) {
                rows = data.data;
            } else if (Array.isArray(data)) {
                rows = data;
            }
            results.value = rows;
            openResults.value = rows.length > 0;
        } catch {
            results.value = [];
        } finally {
            loadingSearch.value = false;
        }
    }

    function pickCustomer(row) {
        customerId.value = String(row.id);
        selectedName.value = String(row.name || '');
        const mob = String(row.mobile || '');
        const ar = String(row.area || '');
        const sub =
            typeof row.subtext === 'string' && row.subtext ? row.subtext : [mob, ar].filter(Boolean).join(' · ');
        selectedSub.value = sub;
        showSearchInput.value = false;
        openResults.value = false;
        query.value = '';
        results.value = [];
    }

    function clearCustomer() {
        if (pageIsEdit) {
            return;
        }
        customerId.value = '';
        selectedName.value = '';
        selectedSub.value = '';
        showSearchInput.value = true;
        query.value = '';
        results.value = [];
        openResults.value = false;
        nextTick(() => searchInputRef.value?.focus?.());
    }

    function addRow() {
        items.value = [...items.value, defaultRow()];
    }

    function removeRow(idx) {
        if (items.value.length > 1) {
            items.value = items.value.filter((_, i) => i !== idx);
        }
    }

    function validate() {
        const ft = finalTotal.value;
        if (ft <= 0) {
            window.alert('Please add at least one item with a selling price.');

            return false;
        }
        if (!pageIsEdit) {
            const paid = Number(amountPaid.value) || 0;
            if (paid > ft) {
                window.alert(`Amount collected (₹${paid}) cannot exceed the invoice total (₹${ft}).`);
                document.getElementById('amount_paid')?.focus();

                return false;
            }
        }

        return true;
    }

    function nativeSubmit() {
        const el = invoiceForm.value;
        if (el && typeof el.submit === 'function') {
            HTMLFormElement.prototype.submit.call(el);
        }
    }

    function runSubmitFlow() {
        if (!validate()) {
            return;
        }
        if (pageIsEdit || confirmDuplicate.value) {
            nativeSubmit();

            return;
        }
        const cid = (customerId.value || '').trim();
        if (!cid) {
            nativeSubmit();

            return;
        }
        if (!todayCheckUrl) {
            nativeSubmit();

            return;
        }
        const u = new URL(todayCheckUrl, window.location.origin);
        u.searchParams.set('customer_id', cid);
        fetch(u.toString(), {
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then(async (r) => {
                if (!r.ok) {
                    nativeSubmit();

                    return { skip: true };
                }
                const json = await r.json().catch(() => ({}));
                let rows = [];
                if (json && json.success === true && Array.isArray(json.data)) {
                    rows = json.data;
                } else if (Array.isArray(json)) {
                    rows = json;
                }

                return rows;
            })
            .then((rows) => {
                if (rows && rows.skip) {
                    return;
                }
                if (!rows || !rows.length) {
                    nativeSubmit();

                    return;
                }
                dupRows.value = rows;
                dupDialog.value?.showModal?.();
            })
            .catch(() => nativeSubmit());
    }

    function submitWithAction(action) {
        postAction.value = action;
        runSubmitFlow();
    }

    function onFormSubmit(e) {
        e.preventDefault();
        runSubmitFlow();
    }

    function confirmDuplicateAnyway() {
        confirmDuplicate.value = true;
        dupDialog.value?.close?.();
        nativeSubmit();
    }

    function goEditTodayInvoice() {
        if (!dupRows.value.length) {
            return;
        }
        const invId = dupRows.value[0].id;
        const jidEl = invoiceForm.value?.querySelector?.('input[name="job_id"]');
        const jid = jidEl?.value ? String(jidEl.value).trim() : '';
        let url = `${createUrl.split('?')[0]}?edit=${encodeURIComponent(String(invId))}`;
        if (jid) {
            url += `&job_id=${encodeURIComponent(jid)}`;
        }
        window.location.href = url;
    }

    watch(query, () => scheduleSearch());

    return {
        query,
        results,
        openResults,
        loadingSearch,
        customerId,
        selectedName,
        selectedSub,
        showSearchInput,
        confirmDuplicate,
        postAction,
        gstType,
        amountPaid,
        items,
        dupRows,
        invoiceForm,
        dupDialog,
        searchInputRef,
        fmtInr,
        lineTotal,
        vendorTotal,
        subtotal,
        gstAmount,
        finalTotal,
        margin,
        balanceDue,
        pickCustomer,
        clearCustomer,
        addRow,
        removeRow,
        submitWithAction,
        onFormSubmit,
        confirmDuplicateAnyway,
        goEditTodayInvoice,
        pageIsEdit,
        runSearch,
    };
}
