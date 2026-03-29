import './bootstrap';
import './shell';
import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.data('employeeDashboardAi', (raw) => {
    const c = raw && typeof raw === 'object' ? raw : {};
    const urls = c.urls && typeof c.urls === 'object' ? c.urls : {};
    const payloads = c.payloads && typeof c.payloads === 'object' ? c.payloads : {};

    return {
        createModalOpen: false,
        tipsText: typeof c.initialTips === 'string' ? c.initialTips : 'Loading…',
        summaryText: typeof c.initialSummary === 'string' ? c.initialSummary : 'Loading…',
        suggestionsText: typeof c.initialSuggestions === 'string' ? c.initialSuggestions : 'Loading…',

        csrf() {
            const m = document.querySelector('meta[name="csrf-token"]');

            return m ? m.getAttribute('content') || '' : '';
        },

        async postJson(url, body) {
            const r = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': this.csrf(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(body),
            });

            return r.json().catch(() => ({}));
        },

        async init() {
            const unwrap = (d) => {
                if (!d || typeof d !== 'object') {
                    return { payload: {}, err: '' };
                }
                if (d.success === true) {
                    return { payload: d.data !== undefined ? d.data : {}, err: '' };
                }
                if (d.success === false) {
                    return { payload: {}, err: String(d.message || 'Error') };
                }

                return { payload: d, err: '' };
            };

            const run = async (url, body, pick) => {
                if (!url) {
                    return '—';
                }
                try {
                    const d = await this.postJson(url, body || {});
                    const { payload, err } = unwrap(d);
                    if (err) {
                        return err;
                    }

                    return pick(payload, d) || '—';
                } catch {
                    return '—';
                }
            };

            const results = await Promise.all([
                run(urls.tips, payloads.tips, (p) => p.tip || p.error),
                run(urls.summary, payloads.summary, (p) => p.summary || p.error),
                run(urls.suggestions, payloads.suggestions, (p) => p.suggestion || p.error),
            ]);

            [this.tipsText, this.summaryText, this.suggestionsText] = results;
        },
    };
});

Alpine.data('customerSearchCombobox', (raw) => {
    const c = raw && typeof raw === 'object' ? raw : {};

    return {
        url: typeof c.url === 'string' ? c.url : '',
        crmUrlTpl: typeof c.crmUrlTpl === 'string' ? c.crmUrlTpl : '',
        editUrlTpl: typeof c.editUrlTpl === 'string' ? c.editUrlTpl : '',
        query: '',
        results: [],
        open: false,
        loading: false,
        error: '',
        debounceMs: 240,
        _timer: null,

        init() {
            this.$watch('query', () => this.scheduleFetch());
        },

        scheduleFetch() {
            clearTimeout(this._timer);
            this._timer = setTimeout(() => this.fetchResults(), this.debounceMs);
        },

        async fetchResults() {
            const q = (this.query || '').trim();
            this.error = '';

            if (q.length < 2) {
                this.results = [];
                this.open = false;
                this.loading = false;

                return;
            }

            if (! this.url) {
                return;
            }

            this.loading = true;

            try {
                const u = new URL(this.url, window.location.origin);
                u.searchParams.set('q', q);

                const r = await fetch(u.toString(), {
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });

                if (r.status === 401) {
                    this.results = [];
                    this.open = false;

                    return;
                }

                const data = await r.json().catch(() => ({}));
                let rows = [];
                if (data && data.success === true && Array.isArray(data.data)) {
                    rows = data.data;
                } else if (Array.isArray(data)) {
                    rows = data;
                }

                this.results = rows;
                this.open = this.results.length > 0;
            } catch {
                this.error = 'Could not search.';
                this.results = [];
                this.open = false;
            } finally {
                this.loading = false;
            }
        },

        fillUrl(tpl, id) {
            if (! tpl) {
                return '';
            }

            return tpl.split('__ID__').join(String(id));
        },

        onFocus() {
            if (this.results.length > 0) {
                this.open = true;
            }
        },
    };
});

Alpine.data('jobCreatePage', (raw) => {
    const c = raw && typeof raw === 'object' ? raw : {};

    return {
        step: typeof c.initialStep === 'number' ? c.initialStep : 1,
        accordionOpen: false,
        voiceRecording: false,
        voiceStatus: '',
        voiceError: false,
        aiStatus: '',
        aiBusy: false,
        customerQuery: '',
        customerResults: [],
        customerOpen: false,
        customerLoading: false,
        customerId: typeof c.initialCustomerId === 'number' ? c.initialCustomerId : 0,
        customerName: typeof c.initialCustomerName === 'string' ? c.initialCustomerName : '',
        customerSub: typeof c.initialCustomerSub === 'string' ? c.initialCustomerSub : '',
        customerPicked: !!c.customerPicked,
        priority: typeof c.initialPriority === 'string' ? c.initialPriority : 'normal',
        customerSearchUrl: typeof c.customerSearchUrl === 'string' ? c.customerSearchUrl : '',
        voiceUrl: typeof c.voiceUrl === 'string' ? c.voiceUrl : '',
        aiUrl: typeof c.aiUrl === 'string' ? c.aiUrl : '',
        canUseVoice: !!c.canUseVoice,
        _mediaRecorder: null,
        _audioChunks: [],

        csrf() {
            const m = document.querySelector('meta[name="csrf-token"]');

            return m ? m.getAttribute('content') || '' : '';
        },

        init() {
            this.calcMargin();
            if (c.scrollAi) {
                this.$nextTick(() => {
                    const el = document.getElementById('aiFillSection');
                    if (el) {
                        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                });
            }
        },

        stepperProgress() {
            return this.step === 2 ? '100%' : '50%';
        },

        step1Class() {
            const done = this.step === 2;

            return done ? 'done' : 'active';
        },

        step2Class() {
            if (this.step === 1) {
                return 'pending';
            }

            return 'active';
        },

        calcMargin() {
            const costEl = document.getElementById('purchaseCost');
            const totalEl = document.getElementById('totalAmount');
            const advEl = document.getElementById('advancePaid');
            const cost = costEl ? parseFloat(costEl.value) || 0 : 0;
            const total = totalEl ? parseFloat(totalEl.value) || 0 : 0;
            const adv = advEl ? parseFloat(advEl.value) || 0 : 0;
            const margin = total - cost;

            const fmt = (n) => (typeof n.toLocaleString === 'function' ? '₹' + n.toLocaleString('en-IN') : '₹' + n);

            const pc = document.getElementById('previewCost');
            const pt = document.getElementById('previewTotal');
            const pa = document.getElementById('previewAdvance');
            const pm = document.getElementById('previewMargin');
            if (pc) {
                pc.textContent = fmt(cost);
            }
            if (pt) {
                pt.textContent = fmt(total);
            }
            if (pa) {
                pa.textContent = fmt(adv);
            }
            if (pm) {
                pm.textContent = fmt(margin);
                pm.classList.remove('text-emerald-600', 'text-red-600');
                pm.classList.add(margin >= 0 ? 'text-emerald-600' : 'text-red-600');
            }
            const warn = document.getElementById('marginWarn');
            if (warn) {
                warn.style.display = margin < 0 && total > 0 ? 'block' : 'none';
            }
        },

        validateStep1() {
            const cust = this.customerPicked
                ? this.customerId
                : parseInt(document.querySelector('input[name="customer_id"]')?.value || '0', 10) || 0;
            const divId = parseInt(document.getElementById('divisionSelect')?.value || '0', 10) || 0;
            const svc = (document.getElementById('serviceType')?.value || '').trim();
            const errs = [];
            if (cust <= 0) {
                errs.push('Please select a customer.');
            }
            if (divId <= 0) {
                errs.push('Please select a division.');
            }
            if (!svc) {
                errs.push('Please enter a service type.');
            }

            return errs;
        },

        goNext() {
            const errs = this.validateStep1();
            if (errs.length) {
                window.alert(errs.join('\n'));

                return;
            }
            this.step = 2;
            this.$nextTick(() => {
                document.getElementById('jobStepper')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            });
        },

        goBack() {
            this.step = 1;
            this.$nextTick(() => {
                document.getElementById('jobStepper')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            });
        },

        toggleAccordion() {
            this.accordionOpen = !this.accordionOpen;
        },

        async fetchCustomers() {
            const q = (this.customerQuery || '').trim();
            if (q.length < 2) {
                this.customerResults = [];
                this.customerOpen = false;

                return;
            }
            if (!this.customerSearchUrl) {
                return;
            }
            this.customerLoading = true;
            try {
                const u = new URL(this.customerSearchUrl, window.location.origin);
                u.searchParams.set('q', q);
                const r = await fetch(u.toString(), {
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                const data = await r.json().catch(() => ({}));
                let rows = [];
                if (data && data.success === true && Array.isArray(data.data)) {
                    rows = data.data;
                } else if (Array.isArray(data)) {
                    rows = data;
                }
                this.customerResults = rows;
                this.customerOpen = this.customerResults.length > 0;
            } catch {
                this.customerResults = [];
                this.customerOpen = false;
            } finally {
                this.customerLoading = false;
            }
        },

        pickCustomer(row) {
            this.customerId = row.id;
            this.customerName = row.name || '';
            const mob = row.mobile || '';
            const ar = row.area || '';
            this.customerSub = [mob, ar].filter(Boolean).join(' · ');
            this.customerPicked = true;
            this.customerOpen = false;
            this.customerQuery = '';
        },

        clearCustomer() {
            this.customerId = 0;
            this.customerPicked = false;
            this.customerName = '';
            this.customerSub = '';
        },

        async runAiFill() {
            const serviceType = (document.getElementById('serviceType')?.value || '').trim();
            const statusEl = document.getElementById('aiStatus');
            const textarea = document.getElementById('jobDescription');
            if (!serviceType) {
                if (statusEl) {
                    statusEl.textContent = 'Please enter a Service Type first.';
                    statusEl.classList.remove('hidden');
                    statusEl.className = 'mt-2 rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-[11px] text-red-200';
                }

                return;
            }
            this.aiBusy = true;
            if (statusEl) {
                statusEl.classList.add('hidden');
            }
            const divSelect = document.getElementById('divisionSelect');
            const divText = divSelect ? divSelect.options[divSelect.selectedIndex]?.text || '' : '';
            let divCode = 'GC';
            if (divText.includes('CP')) {
                divCode = 'CP';
            } else if (divText.includes('DC')) {
                divCode = 'DC';
            } else if (divText.includes('AU')) {
                divCode = 'AU';
            }
            try {
                const r = await fetch(this.aiUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrf(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        service_type: serviceType,
                        division: divCode,
                        area: '',
                    }),
                });
                const raw = await r.text();
                let data;
                try {
                    data = JSON.parse(raw);
                } catch {
                    throw new Error('Invalid server response.');
                }
                if (!r.ok) {
                    throw new Error(data.message || data.error || 'AI request failed');
                }
                const inner = data.success ? (data.data || {}) : data;
                if (inner.description && textarea) {
                    textarea.value = '';
                    const text = inner.description;
                    let i = 0;
                    const interval = setInterval(() => {
                        textarea.value += text[i];
                        i += 1;
                        if (i >= text.length) {
                            clearInterval(interval);
                        }
                    }, 12);
                }
                if (statusEl) {
                    statusEl.textContent = 'AI description generated. Edit if needed.';
                    statusEl.className = 'mt-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-[11px] text-emerald-200';
                    statusEl.classList.remove('hidden');
                }
            } catch (e) {
                if (statusEl) {
                    statusEl.textContent = 'AI failed: ' + (e.message || 'Unknown error');
                    statusEl.className = 'mt-2 rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-[11px] text-red-200';
                    statusEl.classList.remove('hidden');
                }
            } finally {
                this.aiBusy = false;
            }
        },

        async toggleVoice() {
            if (!this.canUseVoice || !this.voiceUrl) {
                return;
            }
            const textarea = document.getElementById('jobDescription');
            const statusEl = document.getElementById('voiceStatus');
            const bar = document.getElementById('voiceRecordingBar');

            if (this._mediaRecorder && this._mediaRecorder.state === 'recording') {
                this._mediaRecorder.stop();

                return;
            }

            try {
                const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                this._mediaRecorder = new MediaRecorder(stream);
                this._audioChunks = [];
                this._mediaRecorder.ondataavailable = (e) => {
                    if (e.data.size > 0) {
                        this._audioChunks.push(e.data);
                    }
                };
                this._mediaRecorder.onstop = async () => {
                    if (bar) {
                        bar.classList.add('hidden');
                    }
                    stream.getTracks().forEach((t) => t.stop());
                    this.voiceRecording = false;
                    if (this._audioChunks.length === 0) {
                        if (statusEl) {
                            statusEl.textContent = 'No audio recorded.';
                            statusEl.className = 'mt-2 rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-[11px] text-red-200';
                            statusEl.classList.remove('hidden');
                        }

                        return;
                    }
                    const blob = new Blob(this._audioChunks, { type: 'audio/webm' });
                    const fd = new FormData();
                    fd.append('audio', blob, 'recording.webm');
                    fd.append('_token', this.csrf());
                    try {
                        const res = await fetch(this.voiceUrl, {
                            method: 'POST',
                            credentials: 'same-origin',
                            body: fd,
                            headers: {
                                Accept: 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                        });
                        const data = await res.json().catch(() => ({}));
                        if (data.text && textarea) {
                            const existing = textarea.value.trim();
                            textarea.value = existing ? `${existing} ${data.text}` : data.text;
                        }
                        if (statusEl) {
                            statusEl.textContent = data.text ? 'Transcribed. Verify and edit.' : (data.error || 'Transcription failed');
                            statusEl.className = data.text
                                ? 'mt-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-[11px] text-emerald-200'
                                : 'mt-2 rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-[11px] text-red-200';
                            statusEl.classList.remove('hidden');
                        }
                    } catch (e) {
                        if (statusEl) {
                            statusEl.textContent = e.message || 'Network error';
                            statusEl.classList.remove('hidden');
                        }
                    }
                };
                this._mediaRecorder.start();
                this.voiceRecording = true;
                if (bar) {
                    bar.classList.remove('hidden');
                }
            } catch {
                if (statusEl) {
                    statusEl.textContent = 'Microphone access denied or not supported.';
                    statusEl.classList.remove('hidden');
                }
            }
        },
    };
});

/** Alpine job edit (legacy): mirrors SmartNoteItem.vue + API `note` payload (no Blade). */
function flowosSmartNoteEmoji(t) {
    const map = { customer: '👤', parts: '🔧', followup: '🔔', payment: '💰', access: '🚪' };

    return map[String(t || 'customer')] || '📝';
}

function flowosFormatSmartNoteAt(iso) {
    if (!iso) {
        return '';
    }
    try {
        const d = new Date(String(iso).replace(' ', 'T'));

        return d.toLocaleString('en-GB', {
            day: 'numeric',
            month: 'short',
            hour: 'numeric',
            minute: '2-digit',
            hour12: true,
        });
    } catch {
        return '';
    }
}

function flowosBuildSmartNoteHtml(n) {
    const id = Number(n.id) || 0;
    const resolved = Number(n.is_resolved ?? 0);
    const type = String(n.note_type || 'customer');
    const esc = (s) =>
        String(s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    const note = esc(n.note ?? '');
    const emp = esc(n.emp_name ?? '—');
    const at = flowosFormatSmartNoteAt(n.created_at);
    const resolveBtn = resolved
        ? '<span class="jn-resolved-badge ml-auto text-[10px] font-bold text-emerald-400">✓ Resolved</span>'
        : '<button type="button" class="jn-resolve-btn ml-auto rounded-md border border-emerald-500/40 px-2 py-0.5 text-[10px] font-bold text-emerald-500">Resolve</button>';

    return `<div class="bg-[var(--surface2)] px-4 py-3 ${resolved ? 'opacity-70' : ''}" data-note-id="${id}" data-resolved="${resolved}"><div class="flex items-start gap-2"><span>${flowosSmartNoteEmoji(type)}</span><span class="text-[10px] font-bold uppercase text-[var(--muted)]">${esc(type)}</span>${resolveBtn}</div><p class="mt-2 whitespace-pre-wrap text-[13px] text-[var(--text)]">${note}</p><p class="mt-2 text-[11px] text-[var(--muted)]">${emp} · ${esc(at)}</p></div>`;
}

Alpine.data('jobEditSheet', (raw) => {
    const c = raw && typeof raw === 'object' ? raw : {};

    return {
        completeModalOpen: false,
        selectedStatus: typeof c.initialStatus === 'string' ? c.initialStatus : 'Pending',
        statusCheckout: false,
        smartNoteType: 'customer',
        smartNoteText: '',
        smartNoteBusy: false,
        aiBusy: false,
        smartStoreUrl: typeof c.smartStoreUrl === 'string' ? c.smartStoreUrl : '',
        smartResolveUrlTpl: typeof c.smartResolveUrlTpl === 'string' ? c.smartResolveUrlTpl : '',
        aiUrl: typeof c.aiUrl === 'string' ? c.aiUrl : '',
        jobMeta: c.jobMeta && typeof c.jobMeta === 'object' ? c.jobMeta : {},

        csrf() {
            const m = document.querySelector('meta[name="csrf-token"]');

            return m ? m.getAttribute('content') || '' : '';
        },

        init() {
            this.$watch('selectedStatus', (v) => {
                if (v !== 'Completed') {
                    this.statusCheckout = false;
                }
            });
        },

        setStatus(status) {
            this.selectedStatus = status;
        },

        statusFormSubmit(e) {
            if (this.selectedStatus === 'Completed' && !this.statusCheckout) {
                e.preventDefault();
                window.alert('Please confirm: I have handed back the Bag and Adapter');

                return false;
            }

            return true;
        },

        onResolveNoteClick(e) {
            const btn = e.target.closest('.jn-resolve-btn');
            if (!btn || !this.$refs.notesList?.contains(btn)) {
                return;
            }
            const row = btn.closest('[data-note-id]');
            const id = row ? parseInt(row.getAttribute('data-note-id') || '0', 10) : 0;
            if (id) {
                this.resolveNote(id);
            }
        },

        async saveSmartNote() {
            const note = (this.smartNoteText || '').trim();
            if (!note || !this.smartStoreUrl) {
                return;
            }
            this.smartNoteBusy = true;
            try {
                const r = await fetch(this.smartStoreUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrf(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ note, note_type: this.smartNoteType }),
                });
                const data = await r.json().catch(() => ({}));
                const payload = data.success ? (data.data || {}) : {};
                if (data.success) {
                    const list = this.$refs.notesList;
                    if (list && payload.note && typeof payload.note === 'object') {
                        list.querySelector('[data-empty-notes]')?.remove();
                        list.insertAdjacentHTML('afterbegin', flowosBuildSmartNoteHtml(payload.note));
                    }
                    this.smartNoteText = '';
                } else {
                    window.alert(data.message || 'Failed to save note');
                }
            } catch {
                window.alert('Request failed');
            } finally {
                this.smartNoteBusy = false;
            }
        },

        async resolveNote(id) {
            const tpl = this.smartResolveUrlTpl || '';
            const url = tpl.split('__ID__').join(String(id));
            if (!url) {
                return;
            }
            try {
                const r = await fetch(url, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrf(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                });
                const data = await r.json().catch(() => ({}));
                if (data.success) {
                    const list = this.$refs.notesList;
                    const row = list?.querySelector(`[data-note-id="${id}"]`);
                    if (row) {
                        row.classList.add('opacity-70');
                        row.setAttribute('data-resolved', '1');
                        const btn = row.querySelector('.jn-resolve-btn');
                        if (btn) {
                            const span = document.createElement('span');
                            span.className = 'jn-resolved-badge ml-auto text-[10px] font-bold text-emerald-400';
                            span.textContent = '✓ Resolved';
                            btn.replaceWith(span);
                        }
                    }
                } else {
                    window.alert(data.message || 'Failed');
                }
            } catch {
                window.alert('Request failed');
            }
        },

        async aiSuggest() {
            if (!this.aiUrl) {
                return;
            }
            this.aiBusy = true;
            try {
                const r = await fetch(this.aiUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrf(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        job_number: this.jobMeta.job_number || '',
                        customer_name: this.jobMeta.customer_name || '',
                        service_type: this.jobMeta.service_type || '',
                        status: this.jobMeta.status || '',
                        note_type: this.smartNoteType,
                    }),
                });
                const data = await r.json().catch(() => ({}));
                const inner = data.success ? (data.data || {}) : data;
                if (inner.note) {
                    this.smartNoteText = inner.note;
                } else {
                    window.alert(data.message || inner.error || 'AI failed');
                }
            } catch {
                window.alert('Request failed');
            } finally {
                this.aiBusy = false;
            }
        },

        onPhotoDrop(e) {
            e.preventDefault();
            const input = document.getElementById('photoInput');
            if (!input || !e.dataTransfer.files.length) {
                return;
            }
            input.files = e.dataTransfer.files;
            const zone = document.getElementById('uploadZone');
            const label = document.getElementById('uploadFilename');
            if (zone) {
                zone.classList.add('border-emerald-500/50');
            }
            if (label) {
                label.textContent = '✓ ' + e.dataTransfer.files[0].name;
            }
        },
    };
});

Alpine.data('employeeExpenseForm', (raw) => {
    const c = raw && typeof raw === 'object' ? raw : {};
    const initial = typeof c.initialType === 'string' && c.initialType ? c.initialType : 'Travel/Petrol';

    return {
        expType: initial,
    };
});

Alpine.data('cpInvoiceForm', (raw) => {
    const c = raw && typeof raw === 'object' ? raw : {};

    return {
        searchUrl: typeof c.searchUrl === 'string' ? c.searchUrl : '',
        todayCheckUrl: typeof c.todayCheckUrl === 'string' ? c.todayCheckUrl : '',
        query: '',
        results: [],
        openResults: false,
        loadingSearch: false,
        _searchTimer: null,
        customerId: c.initialCustomer ? String(c.initialCustomer.id) : '',
        selectedName: c.initialCustomer ? String(c.initialCustomer.name || '') : '',
        selectedSub: '',
        showSearchInput: !c.initialCustomer,
        confirmDuplicate: false,
        postAction: 'print',
        printingCost: Number(c.printingCost) || 0,
        customerCost: Number(c.customerCost) || 0,
        gstType: typeof c.gstType === 'string' ? c.gstType : 'none',
        amountPaid: Number(c.amountPaid) || 0,
        notes: typeof c.notes === 'string' ? c.notes : '',
        dupRows: [],

        init() {
            if (c.initialCustomer) {
                const ic = c.initialCustomer;
                const mob = String(ic.mobile || '');
                const ar = String(ic.area || '');
                this.selectedSub = [mob, ar].filter(Boolean).join(' · ');
            }
            this.$watch('query', () => this.scheduleSearch());
        },

        fmtInr(n) {
            const x = Number(n) || 0;

            return '₹' + x.toLocaleString('en-IN', {maximumFractionDigits: 0});
        },

        get margin() {
            return (Number(this.customerCost) || 0) - (Number(this.printingCost) || 0);
        },

        get gstAmount() {
            const sub = Number(this.customerCost) || 0;
            if (this.gstType === '18_added') {
                return sub * 0.18;
            }
            if (this.gstType === '18_deducted') {
                return sub - sub / 1.18;
            }

            return 0;
        },

        get finalTotal() {
            const sub = Number(this.customerCost) || 0;

            return sub + (this.gstType === '18_added' ? this.gstAmount : 0);
        },

        get balanceDue() {
            const paid = Number(this.amountPaid) || 0;

            return Math.max(0, this.finalTotal - paid);
        },

        scheduleSearch() {
            clearTimeout(this._searchTimer);
            this._searchTimer = setTimeout(() => this.runSearch(), 300);
        },

        async runSearch() {
            const q = (this.query || '').trim();
            this.openResults = false;
            if (q.length < 2) {
                this.results = [];
                this.loadingSearch = false;

                return;
            }
            if (!this.searchUrl) {
                return;
            }
            this.loadingSearch = true;
            try {
                const u = new URL(this.searchUrl, window.location.origin);
                u.searchParams.set('q', q);
                const r = await fetch(u.toString(), {
                    credentials: 'same-origin',
                    headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
                });
                if (!r.ok) {
                    this.results = [];

                    return;
                }
                const data = await r.json().catch(() => ({}));
                let rows = [];
                if (data && data.success === true && Array.isArray(data.data)) {
                    rows = data.data;
                } else if (Array.isArray(data)) {
                    rows = data;
                }
                this.results = rows;
                this.openResults = this.results.length > 0;
            } catch {
                this.results = [];
            } finally {
                this.loadingSearch = false;
            }
        },

        pickCustomer(row) {
            this.customerId = String(row.id);
            this.selectedName = String(row.name || '');
            const mob = String(row.mobile || '');
            const ar = String(row.area || '');
            const sub = typeof row.subtext === 'string' && row.subtext ? row.subtext : [mob, ar].filter(Boolean).join(' · ');
            this.selectedSub = sub;
            this.showSearchInput = false;
            this.openResults = false;
            this.query = '';
            this.results = [];
        },

        clearCustomer() {
            this.customerId = '';
            this.selectedName = '';
            this.selectedSub = '';
            this.showSearchInput = true;
            this.query = '';
            this.results = [];
            this.openResults = false;
            this.$nextTick(() => {
                const el = this.$root.querySelector('input[type="search"]');
                if (el) {
                    el.focus();
                }
            });
        },

        validate() {
            const notes = (this.notes || '').trim();
            if (!notes) {
                window.alert('Printing details (notes) are required.');
                document.getElementById('notes')?.focus();

                return false;
            }
            const subtotal = Number(this.customerCost) || 0;
            if (subtotal <= 0) {
                window.alert('Customer cost must be greater than zero.');

                return false;
            }
            const final = this.finalTotal;
            if (final <= 0) {
                window.alert('Final total must be greater than zero.');

                return false;
            }
            const paid = Number(this.amountPaid) || 0;
            if (paid > final) {
                window.alert('Amount collected cannot exceed the invoice total.');
                document.getElementById('amount_paid')?.focus();

                return false;
            }

            return true;
        },

        submitWithAction(action) {
            this.postAction = action;
            this.runSubmitFlow();
        },

        onFormSubmit() {
            this.runSubmitFlow();
        },

        runSubmitFlow() {
            if (!this.validate()) {
                return;
            }
            if (this.confirmDuplicate) {
                HTMLFormElement.prototype.submit.call(this.$refs.invoiceForm);

                return;
            }
            const cid = (this.customerId || '').trim();
            if (!cid) {
                HTMLFormElement.prototype.submit.call(this.$refs.invoiceForm);

                return;
            }
            if (!this.todayCheckUrl) {
                HTMLFormElement.prototype.submit.call(this.$refs.invoiceForm);

                return;
            }
            const u = new URL(this.todayCheckUrl, window.location.origin);
            u.searchParams.set('customer_id', cid);
            fetch(u.toString(), {
                credentials: 'same-origin',
                headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
            })
                .then(async (r) => {
                    if (!r.ok) {
                        HTMLFormElement.prototype.submit.call(this.$refs.invoiceForm);

                        return {skip: true};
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
                        HTMLFormElement.prototype.submit.call(this.$refs.invoiceForm);

                        return;
                    }
                    this.dupRows = rows;
                    this.$refs.dupDialog?.showModal();
                })
                .catch(() => HTMLFormElement.prototype.submit.call(this.$refs.invoiceForm));
        },

        confirmDuplicateAnyway() {
            this.confirmDuplicate = true;
            this.$refs.dupDialog?.close();
            HTMLFormElement.prototype.submit.call(this.$refs.invoiceForm);
        },
    };
});

Alpine.data('normalInvoiceForm', (raw) => {
    const c = raw && typeof raw === 'object' ? raw : {};
    const defaultRow = () => ({
        name: '',
        qty: 1,
        vendor: 0,
        selling: 0,
        source: 'vendor',
    });

    const initItems = () => {
        if (Array.isArray(c.initialItems) && c.initialItems.length) {
            return c.initialItems.map((r) => ({
                name: String(r.name || ''),
                qty: Math.max(1, parseInt(String(r.qty), 10) || 1),
                vendor: Number(r.vendor) || 0,
                selling: Number(r.selling) || 0,
                source: ['vendor', 'stock', 'exchange'].includes(r.source) ? r.source : 'vendor',
            }));
        }

        return [defaultRow()];
    };

    return {
        searchUrl: typeof c.searchUrl === 'string' ? c.searchUrl : '',
        todayCheckUrl: typeof c.todayCheckUrl === 'string' ? c.todayCheckUrl : '',
        createUrl: typeof c.createUrl === 'string' ? c.createUrl : '',
        pageIsEdit: !!c.pageIsEdit,
        query: '',
        results: [],
        openResults: false,
        loadingSearch: false,
        _searchTimer: null,
        customerId: c.initialCustomer ? String(c.initialCustomer.id) : '',
        selectedName: '',
        selectedSub: '',
        showSearchInput: !c.initialCustomer,
        confirmDuplicate: false,
        postAction: 'print',
        gstType: typeof c.gstType === 'string' ? c.gstType : 'none',
        amountPaid: Number(c.amountPaid) || 0,
        items: initItems(),
        dupRows: [],

        init() {
            if (c.initialCustomer) {
                const ic = c.initialCustomer;
                this.selectedName = String(ic.name || '');
                const mob = String(ic.mobile || '');
                const ar = String(ic.area || '');
                this.selectedSub = [mob, ar].filter(Boolean).join(' · ');
            }
            this.$watch('query', () => this.scheduleSearch());
        },

        fmtInr(n) {
            const x = Number(n) || 0;

            return '₹' + x.toLocaleString('en-IN', { maximumFractionDigits: 0 });
        },

        lineTotal(row) {
            const q = Number(row.qty) || 0;
            const s = Number(row.selling) || 0;

            return q * s;
        },

        get vendorTotal() {
            let v = 0;
            this.items.forEach((row) => {
                const q = Number(row.qty) || 0;
                const p = Number(row.vendor) || 0;
                v += q * p;
            });

            return v;
        },

        get subtotal() {
            let s = 0;
            this.items.forEach((row) => {
                s += this.lineTotal(row);
            });

            return s;
        },

        get gstAmount() {
            const sub = this.subtotal;
            if (this.gstType === '18_added') {
                return sub * 0.18;
            }
            if (this.gstType === '18_deducted') {
                return sub - sub / 1.18;
            }

            return 0;
        },

        get finalTotal() {
            const sub = this.subtotal;

            return sub + (this.gstType === '18_added' ? this.gstAmount : 0);
        },

        get margin() {
            return this.subtotal - this.vendorTotal;
        },

        get balanceDue() {
            const paid = Number(this.amountPaid) || 0;

            return Math.max(0, this.finalTotal - paid);
        },

        scheduleSearch() {
            clearTimeout(this._searchTimer);
            this._searchTimer = setTimeout(() => this.runSearch(), 300);
        },

        async runSearch() {
            const q = (this.query || '').trim();
            this.openResults = false;
            if (q.length < 2) {
                this.results = [];
                this.loadingSearch = false;

                return;
            }
            if (!this.searchUrl) {
                return;
            }
            this.loadingSearch = true;
            try {
                const u = new URL(this.searchUrl, window.location.origin);
                u.searchParams.set('q', q);
                const r = await fetch(u.toString(), {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (!r.ok) {
                    this.results = [];

                    return;
                }
                const data = await r.json().catch(() => ({}));
                let rows = [];
                if (data && data.success === true && Array.isArray(data.data)) {
                    rows = data.data;
                } else if (Array.isArray(data)) {
                    rows = data;
                }
                this.results = rows;
                this.openResults = this.results.length > 0;
            } catch {
                this.results = [];
            } finally {
                this.loadingSearch = false;
            }
        },

        pickCustomer(row) {
            this.customerId = String(row.id);
            this.selectedName = String(row.name || '');
            const mob = String(row.mobile || '');
            const ar = String(row.area || '');
            const sub =
                typeof row.subtext === 'string' && row.subtext ? row.subtext : [mob, ar].filter(Boolean).join(' · ');
            this.selectedSub = sub;
            this.showSearchInput = false;
            this.openResults = false;
            this.query = '';
            this.results = [];
        },

        clearCustomer() {
            if (this.pageIsEdit) {
                return;
            }
            this.customerId = '';
            this.selectedName = '';
            this.selectedSub = '';
            this.showSearchInput = true;
            this.query = '';
            this.results = [];
            this.openResults = false;
            this.$nextTick(() => {
                const el = this.$root.querySelector('input[type="search"]');
                if (el) {
                    el.focus();
                }
            });
        },

        addRow() {
            this.items.push(defaultRow());
        },

        removeRow(idx) {
            if (this.items.length > 1) {
                this.items.splice(idx, 1);
            }
        },

        validate() {
            const ft = this.finalTotal;
            if (ft <= 0) {
                window.alert('Please add at least one item with a selling price.');

                return false;
            }
            if (!this.pageIsEdit) {
                const paid = Number(this.amountPaid) || 0;
                if (paid > ft) {
                    window.alert(
                        'Amount collected (₹' + paid + ') cannot exceed the invoice total (₹' + ft + ').',
                    );
                    document.getElementById('amount_paid')?.focus();

                    return false;
                }
            }

            return true;
        },

        submitWithAction(action) {
            this.postAction = action;
            this.runSubmitFlow();
        },

        onFormSubmit() {
            this.runSubmitFlow();
        },

        runSubmitFlow() {
            if (!this.validate()) {
                return;
            }
            if (this.pageIsEdit || this.confirmDuplicate) {
                HTMLFormElement.prototype.submit.call(this.$refs.invoiceForm);

                return;
            }
            const cid = (this.customerId || '').trim();
            if (!cid) {
                HTMLFormElement.prototype.submit.call(this.$refs.invoiceForm);

                return;
            }
            if (!this.todayCheckUrl) {
                HTMLFormElement.prototype.submit.call(this.$refs.invoiceForm);

                return;
            }
            const u = new URL(this.todayCheckUrl, window.location.origin);
            u.searchParams.set('customer_id', cid);
            fetch(u.toString(), {
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            })
                .then(async (r) => {
                    if (!r.ok) {
                        HTMLFormElement.prototype.submit.call(this.$refs.invoiceForm);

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
                        HTMLFormElement.prototype.submit.call(this.$refs.invoiceForm);

                        return;
                    }
                    this.dupRows = rows;
                    this.$refs.dupDialog?.showModal();
                })
                .catch(() => HTMLFormElement.prototype.submit.call(this.$refs.invoiceForm));
        },

        confirmDuplicateAnyway() {
            this.confirmDuplicate = true;
            this.$refs.dupDialog?.close();
            HTMLFormElement.prototype.submit.call(this.$refs.invoiceForm);
        },

        goEditTodayInvoice() {
            if (!this.dupRows.length) {
                return;
            }
            const invId = this.dupRows[0].id;
            const jobEl = document.querySelector('input[name="job_id"]');
            const jid = jobEl && jobEl.value ? String(jobEl.value).trim() : '';
            let url = this.createUrl.split('?')[0] + '?edit=' + encodeURIComponent(String(invId));
            if (jid) {
                url += '&job_id=' + encodeURIComponent(jid);
            }
            window.location.href = url;
        },
    };
});

Alpine.data('employeeJobsIndex', (raw) => {
    const c = raw && typeof raw === 'object' ? raw : {};

    return {
        createModalOpen: false,
        hasCreateModal: !!c.hasCreateModal,
        jobRowNav(ev, url) {
            if (window.getSelection().toString()) {
                return;
            }
            if (ev.target.closest('a,button,input,select,textarea,label')) {
                return;
            }
            if (url) {
                window.location.href = url;
            }
        },
        openCreateModal() {
            this.createModalOpen = true;
        },
        closeCreateModal() {
            this.createModalOpen = false;
        },
    };
});

Alpine.data('loginPage', (raw) => {
    const c = raw && typeof raw === 'object' ? raw : {};

    return {
        healthUrl: c.healthUrl || '',
        officeTz: c.officeTz || 'Asia/Kolkata',
        introWebm: c.intro?.webm || '',
        introMp4: c.intro?.mp4 || '',
        swScope: c.swScope || '',
        errorText: c.initialError || '',
        errorVisible: !!(c.initialError && String(c.initialError).length),
        username: c.oldUsername || '',
        password: '',
        showPassword: false,
        loading: false,
        btnLabel: 'Sign In',
        statusMode: 'offline',
        statusText: 'Checking…',
        officeTime: '',
        utcTime: '',
        reduceMotion: false,
        introPending: false,
        scanUsername: false,
        successVisible: false,
        _introDone: false,
        healthTimer: null,
        clockTimer: null,

        init() {
            this.reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            this.introPending = document.documentElement.classList.contains('login-intro-pending');
            this.$nextTick(() => {
                if (!this.introPending) {
                    this.$refs.introOverlay?.remove();
                    this.runPreloader();

                    return;
                }
                this.setupIntroVideo();
            });
            this.registerServiceWorker();
            this.pingHealth();
            this.healthTimer = setInterval(() => this.pingHealth(), 30000);
            window.addEventListener('online', () => this.pingHealth());
            window.addEventListener('offline', () => this.setStatus('offline', 'Offline'));
            this.tickClocks();
            this.clockTimer = setInterval(() => this.tickClocks(), 1000);
        },

        toggleTheme() {
            const next = document.documentElement.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
            document.documentElement.setAttribute('data-theme', next);
            localStorage.setItem('sst-theme', next);
            location.reload();
        },

        registerServiceWorker() {
            if (!('serviceWorker' in navigator) || !window.isSecureContext) {
                return;
            }
            const scope = this.swScope;
            navigator.serviceWorker.register(`${scope}sw.js`, { scope }).catch(() => {});
        },

        runPreloader() {
            if (document.documentElement.classList.contains('login-intro-pending')) {
                return;
            }
            const run = () => {
                if (window.SSTPreloader) {
                    window.SSTPreloader.run({ showOnFirstOnly: false, text: 'SST Ventures OS' });
                } else {
                    setTimeout(run, 20);
                }
            };
            run();
        },

        userOk(v) {
            const s = (v || '').trim();

            return s.length >= 2 && /^[a-zA-Z0-9_.@-]+$/.test(s);
        },

        passOk(v) {
            return (v || '').length >= 8;
        },

        usernameFieldClass() {
            if (!this.username.length) {
                return '';
            }

            return this.userOk(this.username) ? 'input-valid' : 'input-invalid';
        },

        passwordFieldClass() {
            if (!this.password.length) {
                return '';
            }

            return this.passOk(this.password) ? 'input-valid' : 'input-invalid';
        },

        clearError() {
            this.errorText = '';
            this.errorVisible = false;
        },

        showError(msg) {
            this.errorText = msg;
            this.errorVisible = true;
        },

        setStatus(mode, text) {
            this.statusMode = mode;
            this.statusText = text;
        },

        pingHealth() {
            if (!this.healthUrl) {
                return;
            }
            if (!navigator.onLine) {
                this.setStatus('offline', 'Offline');

                return;
            }
            fetch(this.healthUrl, { cache: 'no-store', credentials: 'same-origin' })
                .then((r) => r.json().catch(() => ({})))
                .then((j) => {
                    if (j && j.database === true) {
                        this.setStatus('online', 'Online');
                    } else {
                        this.setStatus('local', 'Local mode');
                    }
                })
                .catch(() => this.setStatus('local', 'Local mode'));
        },

        formatInTimeZone(d, tz) {
            try {
                return new Intl.DateTimeFormat('en-GB', {
                    timeZone: tz,
                    weekday: 'short',
                    year: 'numeric',
                    month: 'short',
                    day: '2-digit',
                    hour: '2-digit',
                    minute: '2-digit',
                    second: '2-digit',
                    hour12: false,
                }).format(d);
            } catch {
                return d.toLocaleString(undefined, { hour12: false });
            }
        },

        tickClocks() {
            try {
                const now = new Date();
                this.officeTime = `Office · ${this.formatInTimeZone(now, this.officeTz)} · ${this.officeTz}`;
                this.utcTime = `UTC · ${now.toISOString().replace('T', ' ').slice(0, 19)}`;
            } catch {
                this.officeTime = '';
                this.utcTime = '';
            }
        },

        finishIntro() {
            if (this._introDone) {
                return;
            }
            this._introDone = true;
            try {
                sessionStorage.setItem('sst_login_intro_done', '1');
            } catch {
                /* ignore */
            }
            document.documentElement.classList.remove('login-intro-pending');
            const wrap = document.querySelector('.login-wrap');
            if (wrap) {
                wrap.classList.add('login-post-intro');
            }
            const overlay = this.$refs.introOverlay;
            if (overlay) {
                overlay.classList.add('is-done');
                overlay.setAttribute('aria-hidden', 'true');
            }
            const video = this.$refs.introVideo;
            if (video) {
                try {
                    video.pause();
                } catch {
                    /* ignore */
                }
            }
            setTimeout(() => {
                overlay?.remove();
                this.runPreloader();
                const userIn = document.getElementById('loginUsername');
                if (userIn && document.body.contains(userIn)) {
                    userIn.focus({ preventScroll: true });
                }
            }, 720);
        },

        setupIntroVideo() {
            const overlay = this.$refs.introOverlay;
            const video = this.$refs.introVideo;
            if (!overlay) {
                return;
            }
            overlay.setAttribute('aria-hidden', 'false');
            const webm = this.introWebm;
            const mp4 = this.introMp4;
            if (!video || (!webm && !mp4)) {
                this.finishIntro();

                return;
            }
            try {
                video.setAttribute('playsinline', '');
                video.setAttribute('webkit-playsinline', '');
                video.playsInline = true;
            } catch {
                /* ignore */
            }
            if (webm) {
                const w = document.createElement('source');
                w.src = webm;
                w.type = 'video/webm';
                video.appendChild(w);
            }
            if (mp4) {
                const m = document.createElement('source');
                m.src = mp4;
                m.type = 'video/mp4';
                video.appendChild(m);
            }
            video.addEventListener('ended', () => this.finishIntro());
            video.addEventListener('error', () => setTimeout(() => this.finishIntro(), 350));
            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState !== 'visible' || this._introDone) {
                    return;
                }
                if (video.paused && video.readyState >= 2) {
                    const p = video.play();
                    if (p?.catch) {
                        p.catch(() => {});
                    }
                }
            });
            video.load();
            const playPromise = video.play();
            if (playPromise !== undefined && typeof playPromise.catch === 'function') {
                playPromise.catch(() => setTimeout(() => this.finishIntro(), 450));
            }
        },

        async submitLogin(ev) {
            ev.preventDefault();
            this.clearError();
            const form = this.$refs.loginForm;
            if (!form || !window.fetch) {
                form?.submit();

                return;
            }
            this.loading = true;
            this.btnLabel = 'Signing in…';
            const fd = new FormData(form);
            fd.set('ajax', '1');
            const postUrl = form.getAttribute('action') || window.location.href;
            try {
                const r = await fetch(postUrl, {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        Accept: 'application/json',
                    },
                });
                const text = await r.text();
                let data = {};
                if (text) {
                    try {
                        data = JSON.parse(text);
                    } catch {
                        data = {};
                    }
                }
                const envelopeMessage = typeof data.message === 'string' ? data.message : '';
                if (envelopeMessage && !data.error) {
                    data.error = envelopeMessage;
                }
                const nestedErrors = data.data?.errors ?? data.errors;
                if (nestedErrors && typeof nestedErrors === 'object') {
                    const first = Object.keys(nestedErrors)[0];
                    if (first && nestedErrors[first]?.[0]) {
                        data.error = data.error || nestedErrors[first][0];
                    }
                }
                if (!r.ok) {
                    if (r.status === 419) {
                        data.error = data.error || 'Session expired. Refresh the page and try again.';
                    } else if (r.status >= 500) {
                        data.error = data.error || 'Server error. Try again.';
                    } else if (!data.error) {
                        data.error = envelopeMessage || `Request failed (${r.status}).`;
                    }
                }
                const redirect =
                    (data.data && data.data.redirect) || data.redirect;
                const success = data.success === true || data.ok === true;
                if (success && redirect) {
                    if (this.$refs.successOverlay && !this.reduceMotion) {
                        this.successVisible = true;
                        this.$refs.successOverlay.setAttribute('aria-hidden', 'false');
                        this.$refs.successOverlay.classList.add('is-visible');
                        setTimeout(() => {
                            window.location.href = redirect;
                        }, 480);
                    } else {
                        window.location.href = redirect;
                    }

                    return;
                }
                this.showError(data.error || 'Invalid credentials.');
            } catch {
                this.showError('Network error. Try again.');
            } finally {
                this.loading = false;
                this.btnLabel = 'Sign In';
            }
        },
    };
});

Alpine.data('flowchatEmbed', (raw) => {
    const c = raw && typeof raw === 'object' ? raw : {};
    const threadId = Number(c.threadId) || 0;
    const apiUrl = typeof c.apiUrl === 'string' ? c.apiUrl : '';
    const sseUrl = typeof c.sseUrl === 'string' ? c.sseUrl : '';
    const csrf = typeof c.csrf === 'string' ? c.csrf : '';
    const empId = Number(c.empId) || 0;
    const placeholder = typeof c.placeholder === 'string' ? c.placeholder : 'Type a message…';

    return {
        messages: [],
        lastId: 0,
        loading: true,
        error: '',
        input: '',
        sending: false,
        sendCooldownUntil: 0,
        connectionState: 'idle',
        reconnectAttempt: 0,
        reconnectTimer: null,
        debugEnabled: false,
        threadId,
        apiUrl,
        sseUrl,
        csrf,
        empId,
        placeholder,
        sse: null,
        maxMessages: 10000,

        async postJson(body) {
            const r = await fetch(apiUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(body),
            });

            return r.json().catch(() => ({}));
        },

        bubbleDir(m) {
            const r = String(m.sender_role || '');
            const mt = String(m.message_type || '');
            if (r === 'bot' || mt === 'system') {
                return 'sys';
            }
            if (Number(m.sender_id) === empId) {
                return 'out';
            }

            return 'in';
        },

        formatTime(m) {
            try {
                return new Date(m.created_at).toLocaleTimeString('en-IN', {
                    hour: '2-digit',
                    minute: '2-digit',
                    hour12: true,
                });
            } catch {
                return '';
            }
        },

        scrollBottom() {
            const el = this.$refs.msgBox;
            if (el) {
                const nearBottom = el.scrollHeight - el.scrollTop - el.clientHeight < 120;
                if (nearBottom) {
                    el.scrollTop = el.scrollHeight;
                }
            }
        },

        get cooldownMs() {
            return Math.max(0, this.sendCooldownUntil - Date.now());
        },

        get debugPanel() {
            const box = this.$refs?.msgBox;

            return {
                state: this.connectionState,
                messages: this.messages.length,
                window: box ? `${Math.round(box.scrollTop)}..${Math.round(box.scrollTop + box.clientHeight)}` : 'n/a',
            };
        },

        async markRead(mid) {
            if (!mid || !apiUrl) {
                return;
            }
            try {
                await this.postJson({
                    action: 'mark_read',
                    thread_id: threadId,
                    message_id: mid,
                });
            } catch {
                //
            }
        },

        async load() {
            this.loading = true;
            this.error = '';
            try {
                const d = await this.postJson({
                    action: 'get_messages',
                    thread_id: threadId,
                    limit: 30,
                });
                if (d.success === false) {
                    this.error = d.message || 'Error';
                    this.loading = false;

                    return;
                }
                const payload = d.success ? (d.data || {}) : d;
                this.messages = Array.isArray(payload.messages) ? payload.messages : [];
                if (this.messages.length) {
                    this.lastId = Number(this.messages[this.messages.length - 1].id) || 0;
                }
                this.$nextTick(() => {
                    this.scrollBottom();
                    this.markRead(this.lastId);
                });
                this.connectionState = 'connected';
                this.startSse();
            } catch {
                this.error = 'Could not load chat.';
                this.connectionState = 'error';
            } finally {
                this.loading = false;
            }
        },

        startSse() {
            if (!sseUrl || threadId <= 0) {
                return;
            }
            if (this.sse) {
                try {
                    this.sse.close();
                } catch {
                    //
                }
            }
            this.connectionState = 'connecting';
            const url = `${sseUrl}?mode=thread&thread_id=${threadId}&last_id=${this.lastId}`;
            this.sse = new EventSource(url, { withCredentials: true });
            this.sse.onopen = () => {
                this.connectionState = 'connected';
                this.reconnectAttempt = 0;
            };
            this.sse.addEventListener('message', (e) => {
                if (!e.data) {
                    return;
                }
                let msg;
                try {
                    msg = JSON.parse(e.data);
                } catch {
                    return;
                }
                if (!msg || !msg.id) {
                    return;
                }
                if (this.messages.some((x) => Number(x.id) === Number(msg.id))) {
                    return;
                }
                this.messages.push(msg);
                if (this.messages.length > this.maxMessages) {
                    this.messages.splice(0, this.messages.length - this.maxMessages);
                }
                this.lastId = Number(msg.id);
                this.$nextTick(() => {
                    this.scrollBottom();
                    this.markRead(this.lastId);
                });
            });
            this.sse.onerror = () => {
                this.connectionState = 'reconnecting';
                if (this.sse) {
                    this.sse.close();
                    this.sse = null;
                }
                clearTimeout(this.reconnectTimer);
                this.reconnectAttempt += 1;
                const waitMs = Math.min(15000, Math.round((2 ** this.reconnectAttempt) * 500));
                this.reconnectTimer = setTimeout(() => this.startSse(), waitMs);
            };
        },

        async send() {
            const txt = String(this.input || '').trim();
            if (!txt || this.sending || !apiUrl || this.cooldownMs > 0) {
                return;
            }
            this.sending = true;
            this.sendCooldownUntil = Date.now() + 900;
            this.input = '';
            try {
                const d = await this.postJson({
                    action: 'send_message',
                    thread_id: threadId,
                    message: txt,
                });
                if (d.success === false) {
                    this.error = d.message || 'Send failed.';
                    this.input = txt;
                }
            } catch {
                this.error = 'Send failed.';
                this.input = txt;
            } finally {
                this.sending = false;
            }
        },

        init() {
            if (threadId <= 0 || !apiUrl) {
                this.loading = false;
                this.error = 'Chat unavailable.';

                return;
            }
            this.load();
            window.addEventListener('keydown', (e) => {
                if (e.key === '`' && e.shiftKey) {
                    this.debugEnabled = !this.debugEnabled;
                }
            });
            document.addEventListener('visibilitychange', () => {
                if (!document.hidden) {
                    this.startSse();
                } else if (this.sse) {
                    try {
                        this.sse.close();
                    } catch {
                        //
                    }
                    this.sse = null;
                    this.connectionState = 'paused';
                }
            });
        },
    };
});

Alpine.start();
