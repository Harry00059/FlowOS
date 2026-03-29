<script setup>
import { Deferred, Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import AppShell from '../../../Layouts/AppShell.vue';

const page = usePage();

const p = computed(() => page.props);

const customerId = computed(() => Number(p.value.customerId ?? 0));
const customer = computed(() => p.value.customer ?? {});
const role = computed(() => String(p.value.role ?? ''));
const name = computed(() => p.value.name ?? '');
const div = computed(() => p.value.div);
const initials = computed(() => p.value.initials ?? '?');
const avatarColor = computed(() => p.value.avatarColor ?? '#FFEE32');
const statusChipClass = computed(() => p.value.statusChipClass ?? '');
const crmStatusLabel = computed(() => p.value.crmStatusLabel ?? '');
const typeBadge = computed(() => p.value.typeBadge ?? '');
const loyaltyBadge = computed(() => p.value.loyaltyBadge ?? '');
const customerWhatsappHref = computed(() => p.value.customerWhatsappHref);
const mapsUrl = computed(() => p.value.mapsUrl ?? '');
const crmUrls = computed(() => p.value.crmUrls ?? {});
const crmActionUrl = computed(() => p.value.crmActionUrl ?? '');
const contactLogUrl = computed(() => p.value.contactLogUrl ?? '');
const totalJobs = computed(() => Number(p.value.totalJobs ?? 0));
const activeJobs = computed(() => Number(p.value.activeJobs ?? 0));
const doneJobs = computed(() => Number(p.value.doneJobs ?? 0));
const invTotal = computed(() => Number(p.value.invTotal ?? 0));
const totalJobAmount = computed(() => Number(p.value.totalJobAmount ?? 0));
const outstanding = computed(() => Number(p.value.outstanding ?? 0));
const jobsThisMonth = computed(() => Number(p.value.jobsThisMonth ?? 0));
const jobTrend = computed(() => Number(p.value.jobTrend ?? 0));
const daysSinceJob = computed(() => (p.value.daysSinceJob != null ? Number(p.value.daysSinceJob) : null));
const daysSinceActivity = computed(() => (p.value.daysSinceActivity != null ? Number(p.value.daysSinceActivity) : null));
const invPaid = computed(() => Number(p.value.invPaid ?? 0));
const aov = computed(() => Number(p.value.aov ?? 0));
const paySpeed = computed(() => p.value.paySpeed);
const lastJobTs = computed(() => p.value.lastJobTs);
const valueScore = computed(() => Number(p.value.valueScore ?? 0));
const isTop10 = computed(() => !!p.value.isTop10);
const crmHeavy = computed(() => p.value.crmHeavy);
const jobTimelineItems = computed(() => crmHeavy.value?.jobTimelineItems ?? []);
const attachments = computed(() => crmHeavy.value?.attachments ?? []);
const contactLog = computed(() => crmHeavy.value?.contactLog ?? []);
const adminProfit = computed(() => crmHeavy.value?.adminProfit ?? null);
const csrf = computed(() => page.props.csrf_token ?? '');

const openJobs = reactive({});

function toggleJob(id) {
    openJobs[id] = !openJobs[id];
}

function isOpen(id) {
    return !!openJobs[id];
}

function logChannel(channel) {
    const body = new URLSearchParams({ _token: csrf.value, channel });
    fetch(contactLogUrl.value, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrf.value,
            'X-Requested-With': 'XMLHttpRequest',
                'Content-Type': 'application/x-www-form-urlencoded',
        },
        body,
        keepalive: true,
    }).catch(() => {});
}

function fmtMoney(n) {
    return `₹${Number(n || 0).toLocaleString('en-IN', { maximumFractionDigits: 0 })}`;
}

function lastJobLabel() {
    const t = lastJobTs.value;
    if (t == null || t === '') {
        return '—';
    }
    const sec = Number(t);
    return new Date(sec * 1000).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
}

const internalNotes = ref('');

watch(
    () => customer.value.internal_notes,
    (v) => {
        internalNotes.value = v ?? '';
    },
    { immediate: true },
);

const flashCrm = computed(() => page.props.flash?.crm_flash ?? '');
const flashError = computed(() => page.props.flash?.error ?? '');

function saveNotes(e) {
    router.post(crmActionUrl.value, new FormData(e.target));
}

function uploadFile(e) {
    e.preventDefault();
    router.post(crmActionUrl.value, new FormData(e.target), { forceFormData: true });
}

function deleteAttachment(e) {
    e.preventDefault();
    if (!window.confirm('Delete this file?')) {
        return;
    }
    router.post(crmActionUrl.value, new FormData(e.target));
}

const gpsHref = computed(() => {
    const lat = customer.value.gps_lat;
    const lng = customer.value.gps_lng;
    if (lat && lng) {
        return `https://maps.google.com/?q=${lat},${lng}`;
    }
    return mapsUrl.value || '';
});

const jobFilterText = ref('');

const filteredJobTimelineItems = computed(() => {
    const q = jobFilterText.value.trim().toLowerCase();
    const items = jobTimelineItems.value;
    if (!q) {
        return items;
    }
    return items.filter((jt) => {
        const blob = [jt.job?.job_number, jt.job?.service_type, jt.description_snippet, jt.job?.status, jt.job?.assigned_name]
            .filter(Boolean)
            .join(' ')
            .toLowerCase();
        return blob.includes(q);
    });
});

const contactLogGrouped = computed(() => {
    const log = contactLog.value;
    if (!log.length) {
        return [];
    }
    const map = new Map();
    for (const lg of log) {
        const raw = lg.created_at;
        const key = raw ? new Date(raw).toISOString().slice(0, 10) : '_';
        if (!map.has(key)) {
            map.set(key, { key, items: [] });
        }
        map.get(key).items.push(lg);
    }
    const groups = Array.from(map.values());
    groups.sort((a, b) => {
        if (a.key === '_') {
            return 1;
        }
        if (b.key === '_') {
            return -1;
        }
        return b.key.localeCompare(a.key);
    });
    return groups;
});

function contactLogDayLabel(key) {
    if (key === '_') {
        return 'Date unknown';
    }
    return new Date(`${key}T12:00:00`).toLocaleDateString('en-IN', {
        weekday: 'short',
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
}

const nextAction = computed(() => {
    if (outstanding.value > 0.01) {
        return {
            tone: 'warn',
            title: 'Outstanding balance',
            body: `Collect ${fmtMoney(outstanding.value)} before large new orders.`,
        };
    }
    if (daysSinceJob.value !== null && daysSinceJob.value >= 180) {
        return {
            tone: 'urgent',
            title: 'Re-engage',
            body: `No job in ${daysSinceJob.value} days — reach out with an offer.`,
        };
    }
    if (daysSinceJob.value !== null && daysSinceJob.value >= 90) {
        return {
            tone: 'caution',
            title: 'Check in',
            body: `${daysSinceJob.value} days since last job — consider a friendly follow-up.`,
        };
    }
    if (activeJobs.value === 0 && totalJobs.value > 0) {
        return {
            tone: 'info',
            title: 'Pipeline clear',
            body: 'No open jobs — ready for the next booking.',
        };
    }
    return {
        tone: 'ok',
        title: 'On track',
        body: 'Keep regular touchpoints to maintain the relationship.',
    };
});

const healthSignals = computed(() => {
    const payOk = outstanding.value <= 0.01;
    const recencyOk = daysSinceJob.value === null || daysSinceJob.value < 90;
    const activeOk = activeJobs.value > 0 || totalJobs.value === 0;
    return [
        { label: 'Payments', ok: payOk, hint: payOk ? 'No major outstanding' : `${fmtMoney(outstanding.value)} due` },
        { label: 'Recency', ok: recencyOk, hint: daysSinceJob.value === null ? '—' : `${daysSinceJob.value}d since job` },
        { label: 'Pipeline', ok: activeOk, hint: activeJobs.value ? `${activeJobs.value} active` : 'No active jobs' },
    ];
});
</script>

<template>
    <div>
        <Head :title="`${name} — CRM — SST Ventures OS`" />

        <AppShell :title="`${name} — CRM`">
            <div class="crm-customer-page">
                <header class="crm-sticky-stack">
                    <div class="crm-topbar">
                        <Link :href="crmUrls.customersBack" class="topbar-back" title="Back to customers">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="15 18 9 12 15 6" /></svg>
                            <span class="sr-only">Back to customers</span>
                        </Link>
                        <div>
                            <div class="topbar-title">{{ name !== '' ? name : `Customer #${customerId}` }}</div>
                            <div class="topbar-sub">
                                Customer #{{ customerId }} · {{ totalJobs }} job{{ totalJobs !== 1 ? 's' : '' }}
                                <template v-if="div"> · {{ div.code }}</template>
                                <template v-if="outstanding > 0.01">
                                    · <span class="topbar-outstanding">Outstanding {{ fmtMoney(outstanding) }}</span>
                                </template>
                            </div>
                        </div>
                        <div class="topbar-right">
                            <Link
                                v-if="role !== 'admin'"
                                :href="crmUrls.newJob"
                                class="tb-btn-text tb-btn-text--accent"
                                title="New Job"
                            >
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10" /><line x1="12" y1="8" x2="12" y2="16" /><line x1="8" y1="12" x2="16" y2="12" /></svg>
                                New Job
                            </Link>
                        </div>
                    </div>
                    <nav class="crm-section-nav" aria-label="Customer profile sections">
                        <a href="#crm-overview" class="crm-section-nav__link">Overview</a>
                        <a href="#crm-insights" class="crm-section-nav__link">Insights</a>
                        <a href="#crm-contact-block" class="crm-section-nav__link">Contact</a>
                        <a href="#crm-jobs" class="crm-section-nav__link">Jobs</a>
                        <a href="#crm-files" class="crm-section-nav__link">Files</a>
                        <a href="#crm-comms" class="crm-section-nav__link">Activity</a>
                    </nav>
                </header>

                <div v-if="flashCrm" class="crm-flash" role="status">{{ flashCrm }}</div>
                <div v-if="flashError" class="mb-4 rounded-lg border border-red-500/35 bg-red-500/10 px-4 py-3 text-[13px] text-red-100" role="alert">
                    {{ flashError }}
                </div>

                <section id="crm-overview" class="crm-anchor-section profile-banner card--elevated section-gap" aria-labelledby="crm-overview-heading">
                    <div class="profile-header">
                        <div class="profile-avatar" :style="{ background: avatarColor + '22', border: '2px solid ' + avatarColor + '44' }">
                            <span :style="{ color: avatarColor }">{{ initials }}</span>
                        </div>
                        <div class="profile-info">
                            <div class="profile-name-row">
                                <h1 id="crm-overview-heading" class="profile-name profile-name--h1">{{ name !== '' ? name : `Customer #${customerId}` }}</h1>
                                <div class="profile-badges">
                                    <span v-if="div" class="div-badge" :style="{ background: div.bg, color: div.color, border: '1px solid ' + div.color + '44' }">{{ div.code }}</span>
                                    <span class="p-chip" :class="statusChipClass">{{ crmStatusLabel }}</span>
                                    <span class="p-chip p-chip--type">{{ typeBadge }}</span>
                                    <span v-if="loyaltyBadge" class="p-chip p-chip--loyalty">{{ loyaltyBadge }}</span>
                                    <span v-if="isTop10 && invTotal > 0" class="p-chip p-chip--top">Top revenue band</span>
                                </div>
                            </div>
                            <div v-if="outstanding > 0.01" class="crm-alert-inline">
                                Outstanding {{ fmtMoney(outstanding) }} · follow up before new work
                            </div>
                            <div class="profile-meta">
                                <span v-if="customer.mobile" class="meta-item">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72 12.84 12.84 0 00.7 2.81 2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45 12.84 12.84 0 002.81.7A2 2 0 0122 16.92z" /></svg>
                                    <a :href="`tel:${customer.mobile}`" @click="logChannel('call')">{{ customer.mobile }}</a>
                                </span>
                                <span v-if="customer.email" class="meta-item">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z" /><polyline points="22,6 12,13 2,6" /></svg>
                                    <a :href="`mailto:${customer.email}`" @click="logChannel('email')">{{ customer.email }}</a>
                                </span>
                                <span v-if="customer.area" class="meta-item">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z" /><circle cx="12" cy="10" r="3" /></svg>
                                    {{ customer.area }}
                                </span>
                                <span v-if="daysSinceActivity !== null" class="meta-item">Last activity {{ daysSinceActivity }}d ago</span>
                            </div>

                            <div class="crm-health-row" role="list" aria-label="Account health at a glance">
                                <div
                                    v-for="sig in healthSignals"
                                    :key="sig.label"
                                    class="crm-health-pill"
                                    :class="sig.ok ? 'crm-health-pill--ok' : 'crm-health-pill--watch'"
                                    role="listitem"
                                >
                                    <span class="crm-health-dot" aria-hidden="true" />
                                    <span class="crm-health-label">{{ sig.label }}</span>
                                    <span class="crm-health-hint">{{ sig.hint }}</span>
                                </div>
                            </div>

                            <div class="crm-next-action" :class="`crm-next-action--${nextAction.tone}`">
                                <div class="crm-next-action__title">Suggested next step</div>
                                <div class="crm-next-action__head">{{ nextAction.title }}</div>
                                <p class="crm-next-action__body">{{ nextAction.body }}</p>
                            </div>

                            <div class="identity-strip identity-strip--kpi" aria-label="Key revenue metrics">
                                <div class="id-cell"><span class="k">Lifetime invoiced</span><span class="v">{{ fmtMoney(invTotal) }}</span></div>
                                <div class="id-cell"><span class="k">Collected</span><span class="v">{{ fmtMoney(invPaid) }}</span></div>
                                <div class="id-cell"><span class="k">Job value (est.)</span><span class="v">{{ fmtMoney(totalJobAmount) }}</span></div>
                                <div class="id-cell"><span class="k">Avg order</span><span class="v">{{ fmtMoney(aov) }}</span></div>
                                <div class="id-cell"><span class="k">Last job</span><span class="v">{{ lastJobLabel() }}</span></div>
                                <div class="id-cell"><span class="k">Days since job</span><span class="v">{{ daysSinceJob !== null ? daysSinceJob : '—' }}</span></div>
                                <div class="id-cell"><span class="k">Payment speed</span><span class="v">{{ paySpeed !== null ? `~${paySpeed}d after invoice` : '—' }}</span></div>
                            </div>
                            <div class="value-meter">
                                <div class="value-meter-label">Relationship strength</div>
                                <div class="value-meter-track"><div class="value-meter-fill" :style="{ width: `${Math.min(100, valueScore)}%` }" /></div>
                                <div class="value-meter-meta"><span>Score {{ valueScore }}/100</span><span>Revenue · frequency · recency</span></div>
                            </div>
                            <div class="qa-panel">
                                <Link v-if="role !== 'admin'" :href="crmUrls.newJob" class="qa-link qa-link--primary">＋ New job</Link>
                                <Link :href="crmUrls.invoices" class="qa-link">🧾 Invoices</Link>
                                <Link :href="crmUrls.editCustomer" class="qa-link">✏️ {{ role === 'employee' ? 'Edit customer' : 'View record' }}</Link>
                                <template v-if="customer.mobile">
                                    <a :href="`tel:${customer.mobile}`" class="qa-link" @click="logChannel('call')">📞 Call</a>
                                    <a
                                        v-if="customerWhatsappHref"
                                        :href="customerWhatsappHref"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="qa-link"
                                        @click="logChannel('whatsapp')"
                                        >💬 WhatsApp</a
                                    >
                                </template>
                                <a v-if="gpsHref" :href="gpsHref" target="_blank" rel="noopener noreferrer" class="qa-link" @click="logChannel('visit')">📍 Map</a>
                            </div>
                        </div>
                        <div class="profile-actions">
                            <Link v-if="role !== 'admin'" :href="crmUrls.newJob" class="btn btn-primary">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10" /><line x1="12" y1="8" x2="12" y2="16" /><line x1="8" y1="12" x2="16" y2="12" /></svg>
                                New Job
                            </Link>
                            <a v-if="customer.mobile" :href="`tel:${customer.mobile}`" class="btn btn-green" @click="logChannel('call')">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72 12.84 12.84 0 00.7 2.81 2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45 12.84 12.84 0 002.81.7A2 2 0 0122 16.92z" /></svg>
                                Call
                            </a>
                            <a
                                v-if="customerWhatsappHref"
                                :href="customerWhatsappHref"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="btn btn-wa"
                                @click="logChannel('whatsapp')"
                            >
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.38 8.38 0 01-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.38 8.38 0 013.8-.9h.5a8.48 8.48 0 018 8v.5z" /></svg>
                                WhatsApp
                            </a>
                            <a v-if="gpsHref" :href="gpsHref" target="_blank" rel="noopener noreferrer" class="btn btn-outline" @click="logChannel('visit')">📍 Map</a>
                        </div>
                    </div>
                </section>

                <div class="grid-2">
                    <div class="crm-col-main">
                        <section id="crm-insights" class="crm-anchor-section card card--elevated section-gap" aria-labelledby="crm-insights-heading">
                            <div class="card-head">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="18" y1="20" x2="18" y2="10" /><line x1="12" y1="20" x2="12" y2="4" /><line x1="6" y1="20" x2="6" y2="14" /></svg>
                                <h2 id="crm-insights-heading" class="card-title card-title--h2">Business insights</h2>
                            </div>
                            <div class="stats-grid">
                                <div class="stat-box stat-blue">
                                    <div class="stat-num" style="color: var(--accent)">{{ totalJobs }}</div>
                                    <div class="stat-label">Total jobs</div>
                                </div>
                                <div class="stat-box stat-amber">
                                    <div class="stat-num" style="color: var(--amber)">{{ activeJobs }}</div>
                                    <div class="stat-label">In progress</div>
                                </div>
                                <div class="stat-box stat-green">
                                    <div class="stat-num" style="color: var(--green)">{{ doneJobs }}</div>
                                    <div class="stat-label">Completed</div>
                                </div>
                                <div class="stat-box stat-total" style="grid-column: span 2">
                                    <div class="stat-num" style="color: var(--text)">{{ fmtMoney(invTotal > 0 ? invTotal : totalJobAmount) }}</div>
                                    <div class="stat-label">Invoiced (lifetime)<template v-if="invTotal === 0 && totalJobAmount > 0"> *</template></div>
                                </div>
                            </div>
                            <p class="insight-line">
                                <template v-if="jobsThisMonth === 0">No jobs entered this month yet.</template>
                                <template v-else-if="jobTrend > 0">📈 {{ jobTrend }} more job{{ jobTrend !== 1 ? 's' : '' }} this month vs last.</template>
                                <template v-else-if="jobTrend < 0">📉 {{ Math.abs(jobTrend) }} fewer job{{ Math.abs(jobTrend) !== 1 ? 's' : '' }} this month vs last.</template>
                                <template v-else>Flat job volume month over month.</template>
                                <template v-if="activeJobs === 0 && totalJobs > 0">
                                    No open jobs —
                                    {{ daysSinceJob !== null && daysSinceJob > 90 ? 'consider a check-in.' : 'ready for the next booking.' }}
                                </template>
                            </p>
                            <p v-if="daysSinceJob !== null && daysSinceJob >= 180" class="insight-line" style="color: var(--amber); font-weight: 600">
                                Re-engage: no job in {{ daysSinceJob }} days — reach out with an offer or follow-up.
                            </p>
                            <p v-if="outstanding > 0.01" class="insight-line" style="color: var(--red); font-weight: 600">
                                {{ fmtMoney(outstanding) }} outstanding on invoices — collect before large new orders.
                            </p>
                        </section>

                        <Deferred data="crmHeavy">
                            <template #fallback>
                                <div class="card card--elevated section-gap crm-defer-skel" aria-busy="true">
                                    <div class="crm-defer-skel-line" style="width: 55%" />
                                    <div class="crm-defer-skel-line" style="width: 100%; margin-top: 12px" />
                                    <div class="crm-defer-skel-line" style="width: 80%; margin-top: 8px" />
                                </div>
                            </template>
                            <template #default>
                                <div v-if="adminProfit" class="card card--elevated section-gap" style="border-color: rgba(255, 238, 50, 0.25)">
                                    <div class="card-head">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6" /></svg>
                                        <span class="card-title"
                                            >Admin · Profit view <small v-if="adminProfit.from_jobs" style="font-size: 0.7rem; color: var(--muted); font-weight: 400">(from jobs)</small></span
                                        >
                                    </div>
                                    <div class="stats-grid">
                                        <div class="stat-box stat-total" style="grid-column: span 1">
                                            <div class="stat-num" style="font-size: 1.1rem">{{ fmtMoney(adminProfit.revenue) }}</div>
                                            <div class="stat-label">Invoice revenue</div>
                                        </div>
                                        <div class="stat-box stat-amber" style="grid-column: span 1">
                                            <div class="stat-num" style="font-size: 1.1rem">{{ fmtMoney(adminProfit.cost) }}</div>
                                            <div class="stat-label">Vendor cost</div>
                                        </div>
                                        <div class="stat-box stat-green" style="grid-column: span 2">
                                            <div
                                                class="stat-num"
                                                style="font-size: 1.15rem"
                                                :style="{ color: adminProfit.profit >= 0 ? 'var(--green)' : 'var(--red)' }"
                                            >
                                                {{ fmtMoney(adminProfit.profit) }}
                                            </div>
                                            <div class="stat-label">Gross profit (excl. GST nuances)</div>
                                        </div>
                                    </div>
                                </div>

                                <section id="crm-files" class="crm-anchor-section card card--elevated section-gap" aria-labelledby="crm-files-heading">
                                    <div class="card-head">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z" /><polyline points="14 2 14 8 20 8" /></svg>
                                        <h2 id="crm-files-heading" class="card-title card-title--h2">Documents &amp; files</h2>
                                    </div>
                                    <form class="mb-3.5 flex flex-wrap items-center gap-2" @submit.prevent="uploadFile" enctype="multipart/form-data">
                                        <input type="hidden" name="_token" :value="csrf" />
                                        <input type="hidden" name="action" value="upload_attachment" />
                                        <input type="file" name="crm_file" required accept=".pdf,.jpg,.jpeg,.png,.webp,.gif,.doc,.docx,.xls,.xlsx,.txt" style="font-size: 0.78rem; max-width: 100%" />
                                        <button type="submit" class="btn btn-primary" style="padding: 8px 14px; font-size: 0.78rem">Upload</button>
                                    </form>
                                    <p v-if="attachments.length === 0" style="font-size: 0.8rem; color: var(--muted)">No files yet — GST certs, contracts, sample photos.</p>
                                    <div v-for="at in attachments" :key="at.id" class="attach-row">
                                        <div>
                                            <a :href="`/${at.stored_path}`" target="_blank" rel="noopener noreferrer">{{ at.filename }}</a>
                                            <div style="font-size: 0.68rem; color: var(--muted); margin-top: 2px">
                                                {{ at.uploader || '—' }} ·
                                                {{ at.created_at ? new Date(at.created_at).toLocaleString('en-IN', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '' }}
                                            </div>
                                        </div>
                                        <form @submit="deleteAttachment">
                                            <input type="hidden" name="_token" :value="csrf" />
                                            <input type="hidden" name="action" value="delete_attachment" />
                                            <input type="hidden" name="attachment_id" :value="at.id" />
                                            <button type="submit" style="font-size: 0.72rem; padding: 4px 10px; border-radius: 6px; border: 1px solid var(--border); background: transparent; color: var(--red); cursor: pointer">Remove</button>
                                        </form>
                                    </div>
                                </section>
                            </template>
                        </Deferred>

                        <div id="crm-contact-block" class="crm-anchor-section crm-contact-notes-stack">
                        <div class="card">
                            <div class="card-head">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72 12.84 12.84 0 00.7 2.81 2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45 12.84 12.84 0 002.81.7A2 2 0 0122 16.92z" /></svg>
                                <h2 class="card-title card-title--h2">Contact details</h2>
                            </div>
                            <div v-if="customer.mobile" class="info-row">
                                <span class="info-label">
                                    <svg class="info-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72 12.84 12.84 0 00.7 2.81 2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45 12.84 12.84 0 002.81.7A2 2 0 0122 16.92z" /></svg>
                                    Mobile 1
                                </span>
                                <span class="info-value"><a :href="`tel:${customer.mobile}`" @click="logChannel('call')">{{ customer.mobile }}</a></span>
                            </div>
                            <div v-if="customer.mobile2" class="info-row">
                                <span class="info-label">
                                    <svg class="info-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72 12.84 12.84 0 00.7 2.81 2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45 12.84 12.84 0 002.81.7A2 2 0 0122 16.92z" /></svg>
                                    Mobile 2
                                </span>
                                <span class="info-value"><a :href="`tel:${customer.mobile2}`" @click="logChannel('call')">{{ customer.mobile2 }}</a></span>
                            </div>
                            <div v-if="customer.email" class="info-row">
                                <span class="info-label">
                                    <svg class="info-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z" /><polyline points="22,6 12,13 2,6" /></svg>
                                    Email
                                </span>
                                <span class="info-value"><a :href="`mailto:${customer.email}`" @click="logChannel('email')">{{ customer.email }}</a></span>
                            </div>
                            <div v-if="customer.area" class="info-row">
                                <span class="info-label">
                                    <svg class="info-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z" /><circle cx="12" cy="10" r="3" /></svg>
                                    Area
                                </span>
                                <span class="info-value">{{ customer.area }}</span>
                            </div>
                            <div v-if="customer.address" class="info-row">
                                <span class="info-label">
                                    <svg class="info-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z" /><circle cx="12" cy="10" r="3" /></svg>
                                    Address
                                </span>
                                <span class="info-value">{{ customer.address }}</span>
                            </div>
                            <div v-if="customer.site_type" class="info-row">
                                <span class="info-label">
                                    <svg class="info-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z" /></svg>
                                    Site type
                                </span>
                                <span class="info-value">{{ customer.site_type }}</span>
                            </div>
                            <div v-if="customer.gps_lat && customer.gps_lng" class="info-row">
                                <span class="info-label">
                                    <svg class="info-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z" /><circle cx="12" cy="10" r="3" /></svg>
                                    Location
                                </span>
                                <span class="info-value"><a :href="gpsHref" target="_blank" rel="noopener noreferrer" @click="logChannel('visit')">Open in Maps</a></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">
                                    <svg class="info-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" /><line x1="16" y1="2" x2="16" y2="6" /><line x1="8" y1="2" x2="8" y2="6" /><line x1="3" y1="10" x2="21" y2="10" /></svg>
                                    Customer since
                                </span>
                                <span class="info-value">{{
                                    customer.created_at
                                        ? new Date(customer.created_at).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' })
                                        : '—'
                                }}</span>
                            </div>
                        </div>

                        <div class="card card--elevated section-gap">
                            <div class="card-head">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" /></svg>
                                <h2 class="card-title card-title--h2">Team notes (internal)</h2>
                            </div>
                            <p style="font-size: 0.74rem; color: var(--muted); margin-bottom: 10px">Not shown on invoices — for your crew only.</p>
                            <form @submit.prevent="saveNotes">
                                <input type="hidden" name="_token" :value="csrf" />
                                <input type="hidden" name="action" value="save_internal_notes" />
                                <textarea v-model="internalNotes" name="internal_notes" rows="5" class="form-input-crm" />
                                <button type="submit" class="btn btn-primary" style="margin-top: 10px; padding: 8px 16px; font-size: 0.8rem">Save team notes</button>
                            </form>
                        </div>

                        <div v-if="customer.notes" class="card card--elevated section-gap">
                            <div class="card-head">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z" /><polyline points="14 2 14 8 20 8" /><line x1="16" y1="13" x2="8" y2="13" /><line x1="16" y1="17" x2="8" y2="17" /></svg>
                                <h2 class="card-title card-title--h2">Account notes</h2>
                            </div>
                            <div class="notes-box">{{ customer.notes }}</div>
                        </div>
                        </div>
                    </div>

                    <div class="crm-col-aside">
                        <div class="crm-quick-rail card section-gap" aria-label="Quick links">
                            <div class="crm-quick-rail__title">Shortcuts</div>
                            <div class="crm-quick-rail__grid">
                                <Link v-if="role !== 'admin'" :href="crmUrls.newJob" class="crm-quick-rail__item">New job</Link>
                                <Link :href="crmUrls.invoices" class="crm-quick-rail__item">Invoices</Link>
                                <Link :href="crmUrls.editCustomer" class="crm-quick-rail__item">{{ role === 'employee' ? 'Edit customer' : 'View record' }}</Link>
                                <Link :href="crmUrls.customersBack" class="crm-quick-rail__item">All customers</Link>
                                <a v-if="customer.mobile" :href="`tel:${customer.mobile}`" class="crm-quick-rail__item" @click="logChannel('call')">Call</a>
                                <a
                                    v-if="customerWhatsappHref"
                                    :href="customerWhatsappHref"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="crm-quick-rail__item"
                                    @click="logChannel('whatsapp')"
                                    >WhatsApp</a
                                >
                                <a v-if="gpsHref" :href="gpsHref" target="_blank" rel="noopener noreferrer" class="crm-quick-rail__item" @click="logChannel('visit')">Maps</a>
                            </div>
                        </div>
                        <Deferred data="crmHeavy">
                            <template #fallback>
                                <div class="card section-gap crm-defer-skel" aria-busy="true">
                                    <div class="crm-defer-skel-line" style="width: 40%" />
                                    <div class="crm-defer-skel-line" style="width: 100%; margin-top: 14px; height: 72px" />
                                </div>
                                <div class="card card--elevated section-gap crm-defer-skel">
                                    <div class="crm-defer-skel-line" style="width: 50%" />
                                    <div class="crm-defer-skel-line" style="width: 90%; margin-top: 10px" />
                                </div>
                            </template>
                            <template #default>
                        <section id="crm-jobs" class="crm-anchor-section card" aria-labelledby="crm-jobs-heading">
                            <div class="card-head crm-jobs-head">
                                <div class="crm-jobs-head__left">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 11l3 3L22 4" /><path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11" /></svg>
                                    <h2 id="crm-jobs-heading" class="card-title card-title--h2">Job history</h2>
                                </div>
                                <div class="crm-jobs-head__right">
                                    <label class="crm-job-filter">
                                        <span class="sr-only">Filter jobs</span>
                                        <input v-model="jobFilterText" type="search" class="crm-job-filter__input" placeholder="Filter jobs…" autocomplete="off" />
                                    </label>
                                    <Link v-if="role !== 'admin'" :href="crmUrls.newJob" class="crm-jobs-new">＋ New Job</Link>
                                </div>
                            </div>

                            <div v-if="jobTimelineItems.length === 0" class="empty-jobs">
                                <div class="empty-jobs-icon" aria-hidden="true">📋</div>
                                <div>No jobs yet for this customer.</div>
                                <Link v-if="role !== 'admin'" :href="crmUrls.newJob" class="btn btn-primary" style="margin-top: 14px">＋ Create first job</Link>
                            </div>
                            <p v-else-if="filteredJobTimelineItems.length === 0" class="crm-empty-filter">No jobs match “{{ jobFilterText }}”. <button type="button" class="crm-empty-filter__clear" @click="jobFilterText = ''">Clear filter</button></p>
                            <div v-else class="timeline-wrap">
                                <div v-for="jt in filteredJobTimelineItems" :key="jt.jid" class="job-tl-item">
                                    <span class="job-tl-dot" :style="{ background: jt.status.color }" />
                                    <div class="job-tl-head">
                                        <div>
                                            <span class="job-number">{{ jt.job.job_number }}</span>
                                            <span
                                                class="crm-status-badge"
                                                :style="{
                                                    background: jt.status.bg,
                                                    color: jt.status.color,
                                                    border: '1px solid ' + jt.status.color + '44',
                                                }"
                                            >
                                                <span v-if="jt.status.dot" class="crm-status-dot" :style="{ background: jt.status.color }" />
                                                {{ jt.job.status }}
                                            </span>
                                            <span v-if="jt.job.priority === 'urgent'" class="job-tag job-tag--urgent">#Urgent</span>
                                            <span v-if="jt.job.priority === 'high'" class="job-tag job-tag--high">#High</span>
                                        </div>
                                        <div class="job-tl-actions">
                                            <Link v-if="jt.repeat_url" :href="jt.repeat_url">🔁 Repeat</Link>
                                            <Link :href="jt.open_url">Open job</Link>
                                            <a v-if="jt.invoice_href" :href="jt.invoice_href">Invoice</a>
                                        </div>
                                    </div>
                                    <Link :href="jt.open_url" class="job-card" style="margin-top: 8px">
                                        <div class="job-desc">
                                            {{ jt.job.service_type }}
                                            <span v-if="jt.description_snippet" style="color: var(--muted); font-weight: 400; font-size: 0.82rem"> — {{ jt.description_snippet }}</span>
                                        </div>
                                        <div class="job-meta-row">
                                            <span class="job-meta">📅 {{ jt.job_date_label }}</span>
                                            <span v-if="jt.job.assigned_name" class="job-meta">👤 {{ jt.job.assigned_name }}</span>
                                            <span v-if="jt.amount_display" class="job-amount">{{ jt.amount_display }}</span>
                                        </div>
                                    </Link>
                                    <template v-if="(jt.lines && jt.lines.length > 0) || jt.invoice">
                                        <button type="button" class="job-expand-toggle" :aria-expanded="isOpen(jt.jid) ? 'true' : 'false'" @click="toggleJob(jt.jid)">
                                            <span>{{ isOpen(jt.jid) ? 'Invoice & line items ▴' : 'Invoice & line items ▾' }}</span>
                                        </button>
                                        <div class="job-expand-body" :id="'jobx' + jt.jid" :class="{ 'is-open': isOpen(jt.jid) }">
                                            <div v-if="jt.invoice">
                                                <strong>Invoice</strong> {{ jt.invoice.invoice_number }}
                                                · ₹{{ Number(jt.invoice.final_total || 0).toLocaleString('en-IN') }}
                                                <template v-if="jt.invoice.payment_status"> · {{ jt.invoice.payment_status }}</template>
                                                <template v-if="Number(jt.invoice.balance || 0) > 0.01">
                                                    · <span style="color: var(--red)">Due ₹{{ Number(jt.invoice.balance).toLocaleString('en-IN') }}</span>
                                                </template>
                                            </div>
                                            <table v-if="jt.lines && jt.lines.length > 0" class="crm-mini-table">
                                                <tr v-for="(ln, li) in jt.lines" :key="li">
                                                    <td>{{ ln.item_name }}</td>
                                                    <td style="text-align: right">×{{ Number(ln.qty) }} · ₹{{ Number(ln.total).toLocaleString('en-IN') }}</td>
                                                </tr>
                                            </table>
                                            <span v-else-if="!jt.invoice" style="color: var(--muted)">No invoice lines linked to this job.</span>
                                        </div>
                                    </template>
                                    <div v-if="['Completed', 'Delivered'].includes(jt.job.status) && jt.job.ai_final_description" class="job-ai-summary" style="margin-top: 10px">
                                        <div class="job-ai-summary-label">✨ AI summary</div>
                                        {{ jt.job.ai_final_description }}
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section id="crm-comms" class="crm-anchor-section card card--elevated section-gap" aria-labelledby="crm-comms-heading">
                            <div class="card-head">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z" /></svg>
                                <h2 id="crm-comms-heading" class="card-title card-title--h2">Communication log</h2>
                            </div>
                            <p v-if="contactLog.length === 0" class="crm-comms-empty">No logged touches yet. Call, WhatsApp, or email from this page logs automatically.</p>
                            <div v-for="(grp, gi) in contactLogGrouped" :key="grp.key + String(gi)" class="crm-log-day-group">
                                <div class="crm-log-day-label">{{ contactLogDayLabel(grp.key) }}</div>
                                <div v-for="(lg, i) in grp.items" :key="`${grp.key}-${i}`" class="crm-log-item">
                                    <div class="crm-log-meta">
                                        <span class="crm-log-channel" :class="lg.channel_css_class">{{ lg.channel_display_label }}</span>
                                        <span class="crm-log-emp">{{ lg.emp_name || '—' }}</span>
                                        <span class="crm-log-time">{{
                                            lg.created_at ? new Date(lg.created_at).toLocaleString('en-IN', { hour: 'numeric', minute: '2-digit' }) : ''
                                        }}</span>
                                    </div>
                                    <div v-if="(lg.note || '').trim() !== ''" class="crm-log-note">{{ lg.note }}</div>
                                </div>
                            </div>
                        </section>
                            </template>
                        </Deferred>
                    </div>
                </div>
            </div>
        </AppShell>
    </div>
</template>
