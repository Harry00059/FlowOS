import { computed, nextTick, ref, watch } from 'vue';
import { formatInrWhole } from '../lib/formatInvoiceMoney';

export function useCpInvoiceForm(internalUrls, pageProps) {
    const searchUrl = internalUrls.customerSearch || '';
    const todayCheckUrl = internalUrls.invoicesCpToday || '';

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
    const printingCost = ref(Number(pageProps.fillPrinting) || 0);
    const customerCost = ref(Number(pageProps.fillCustomerCost) || 0);
    const gstType = ref(pageProps.fillGstType || 'none');
    const amountPaid = ref(Number(pageProps.fillAmountPaid) || 0);
    const notes = ref(pageProps.fillNotes || '');
    const dupRows = ref([]);

    const invoiceForm = ref(null);
    const dupDialog = ref(null);

    const fmtInr = formatInrWhole;

    const margin = computed(() => (Number(customerCost.value) || 0) - (Number(printingCost.value) || 0));

    const gstAmount = computed(() => {
        const sub = Number(customerCost.value) || 0;
        if (gstType.value === '18_added') {
            return sub * 0.18;
        }
        if (gstType.value === '18_deducted') {
            return sub - sub / 1.18;
        }

        return 0;
    });

    const finalTotal = computed(() => {
        const sub = Number(customerCost.value) || 0;

        return sub + (gstType.value === '18_added' ? gstAmount.value : 0);
    });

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
        const sub = typeof row.subtext === 'string' && row.subtext ? row.subtext : [mob, ar].filter(Boolean).join(' · ');
        selectedSub.value = sub;
        showSearchInput.value = false;
        openResults.value = false;
        query.value = '';
        results.value = [];
    }

    function clearCustomer() {
        customerId.value = '';
        selectedName.value = '';
        selectedSub.value = '';
        showSearchInput.value = true;
        query.value = '';
        results.value = [];
        openResults.value = false;
        nextTick(() => {
            const el = invoiceForm.value?.querySelector?.('input[type="search"]');
            el?.focus?.();
        });
    }

    function validate() {
        const n = (notes.value || '').trim();
        if (!n) {
            window.alert('Printing details (notes) are required.');
            document.getElementById('notes')?.focus();

            return false;
        }
        const subtotal = Number(customerCost.value) || 0;
        if (subtotal <= 0) {
            window.alert('Customer cost must be greater than zero.');

            return false;
        }
        const final = finalTotal.value;
        if (final <= 0) {
            window.alert('Final total must be greater than zero.');

            return false;
        }
        const paid = Number(amountPaid.value) || 0;
        if (paid > final) {
            window.alert('Amount collected cannot exceed the invoice total.');
            document.getElementById('amount_paid')?.focus();

            return false;
        }

        return true;
    }

    function nativeSubmit() {
        const el = invoiceForm.value;
        if (el) {
            HTMLFormElement.prototype.submit.call(el);
        }
    }

    function runSubmitFlow() {
        if (!validate()) {
            return;
        }
        if (confirmDuplicate.value) {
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
        printingCost,
        customerCost,
        gstType,
        amountPaid,
        notes,
        dupRows,
        invoiceForm,
        dupDialog,
        fmtInr,
        margin,
        gstAmount,
        finalTotal,
        balanceDue,
        pickCustomer,
        clearCustomer,
        submitWithAction,
        onFormSubmit,
        confirmDuplicateAnyway,
    };
}
