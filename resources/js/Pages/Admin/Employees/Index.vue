<script setup>
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import AppShell from '../../../Layouts/AppShell.vue';

const page = usePage();
const p = computed(() => page.props);

const breadcrumbs = computed(() => [
    { label: 'Dashboard', href: p.value.flowos?.homeUrl || '/admin' },
    { label: 'Employees' },
]);

const searchQ = ref('');
const filteredCards = computed(() => {
    const cards = p.value.employeeCards;
    if (!Array.isArray(cards)) {
        return [];
    }
    const q = searchQ.value.trim().toLowerCase();
    if (!q) {
        return cards;
    }

    return cards.filter((c) => String(c.search_blob || '').includes(q));
});

const showSearchEmpty = computed(() => {
    const cards = p.value.employeeCards;
    if (!Array.isArray(cards) || cards.length === 0) {
        return false;
    }
    const q = searchQ.value.trim();

    return q.length > 0 && filteredCards.value.length === 0;
});

const defaultDivisions = ['GC', 'CP', 'DC', 'AU'];

const addForm = useForm({
    action: 'add',
    name: '',
    username: '',
    password: '',
    role: 'employee',
    mobile: '',
    email: '',
    add_divisions: [...defaultDivisions],
});

function submitAdd() {
    addForm.post(p.value.employeesStoreUrl, {
        preserveScroll: true,
        onSuccess: () => {
            addForm.reset();
            addForm.add_divisions = [...defaultDivisions];
            addForm.role = 'employee';
        },
    });
}

function postStore(data) {
    router.post(p.value.employeesStoreUrl, data, { preserveScroll: true });
}

function submitToggle(empId, status) {
    postStore({
        action: 'toggle',
        emp_id: empId,
        status,
    });
}

const resetOpen = ref(false);
const resetEmpId = ref(0);
const resetName = ref('');
const resetPassword = ref('');

function openReset(empId, name) {
    resetEmpId.value = empId;
    resetName.value = name || '';
    resetPassword.value = '';
    resetOpen.value = true;
}

function closeReset() {
    resetOpen.value = false;
}

function submitReset() {
    postStore({
        action: 'reset_password',
        emp_id: resetEmpId.value,
        new_password: resetPassword.value,
    });
    closeReset();
}

const editOpen = ref(false);
const editEmpId = ref(0);
const editNameLabel = ref('');
const editName = ref('');
const editMobile = ref('');
const editEmail = ref('');
const editDivisions = ref([...defaultDivisions]);
const editVoiceOverride = ref(false);

function openEdit(card) {
    editEmpId.value = card.employee_id;
    editNameLabel.value = card.employee_name || '';
    editName.value = card.employee_name || '';
    editMobile.value = card.phone_line || '';
    editEmail.value = card.email || '';
    const raw = String(card.divisions_for_edit || 'GC,CP,DC,AU');
    editDivisions.value = raw
        .split(',')
        .map((d) => d.trim())
        .filter((d) => ['GC', 'CP', 'DC', 'AU'].includes(d));
    if (editDivisions.value.length === 0) {
        editDivisions.value = ['GC'];
    }
    editVoiceOverride.value = !!card.voice_access_override;
    editOpen.value = true;
}

function closeEdit() {
    editOpen.value = false;
}

function toggleEditDivision(code, checked) {
    const set = new Set(editDivisions.value);
    if (checked) {
        set.add(code);
    } else {
        set.delete(code);
    }
    let next = [...set];
    if (next.length === 0) {
        next = ['GC'];
    }
    editDivisions.value = next;
}

function submitEdit() {
    postStore({
        action: 'edit_profile',
        emp_id: editEmpId.value,
        emp_name: editName.value,
        emp_mobile: editMobile.value,
        emp_email: editEmail.value,
        emp_divisions: editDivisions.value,
        voice_access_override: editVoiceOverride.value ? '1' : '',
    });
    closeEdit();
}

function onKeydown(e) {
    if (e.key === 'Escape') {
        closeReset();
        closeEdit();
    }
}

let cssLinkEl = null;

onMounted(() => {
    document.addEventListener('keydown', onKeydown);
    const href = p.value.employeesPageCssUrl;
    if (href && typeof href === 'string') {
        cssLinkEl = document.createElement('link');
        cssLinkEl.rel = 'stylesheet';
        cssLinkEl.href = href;
        document.head.appendChild(cssLinkEl);
    }
});

onUnmounted(() => {
    document.removeEventListener('keydown', onKeydown);
    if (cssLinkEl?.parentNode) {
        cssLinkEl.parentNode.removeChild(cssLinkEl);
    }
});
</script>

<template>
    <AppShell title="Employees" :breadcrumbs="breadcrumbs">
        <div class="admin-page-standard admin-page-stack emp-employees-page">
            <div class="mb-6">
                <h2 class="text-2xl font-bold tracking-tight text-[var(--text)]">Employees</h2>
                <p class="mt-1 text-sm text-[var(--muted)]">{{ p.employeesPageIntroSubtitle }}</p>
            </div>

            <div class="emp-page-inner">
                <div v-if="p.showResetRequestsBanner" class="emp-reset-banner card reset-banner">
                    <div class="card-head">
                        <div>
                            <div class="card-title">Password reset requests</div>
                            <div class="card-sub">{{ p.resetBannerSubtitle }}</div>
                        </div>
                    </div>
                    <div class="alert-list">
                        <div v-for="(row, idx) in p.resetRequestRows" :key="idx" class="alert-item">
                            <div class="alert-dot amber" aria-hidden="true" />
                            <div>
                                <div class="alert-text">{{ row.alert_text }}</div>
                                <div class="alert-sub">{{ row.alert_sub }}</div>
                            </div>
                            <button type="button" class="alert-action" @click="openReset(row.employee_id, row.name)">
                                Reset password
                            </button>
                        </div>
                    </div>
                </div>

                <aside class="emp-employees-aside" aria-label="Add employee">
                    <div class="card">
                        <div class="card-head">
                            <span class="card-icon flex items-center justify-center" aria-hidden="true">
                                <svg
                                    xmlns="http://www.w3.org/2000/svg"
                                    class="h-5 w-5"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="1.5"
                                    stroke="currentColor"
                                >
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                </svg>
                            </span>
                            <div class="card-title">Add Employee</div>
                        </div>
                        <div class="card-body">
                            <form @submit.prevent="submitAdd">
                                <div class="fg">
                                    <label class="flabel" for="add_name">Full name<span class="frequired" aria-hidden="true">*</span></label>
                                    <input
                                        id="add_name"
                                        v-model="addForm.name"
                                        type="text"
                                        name="name"
                                        class="finput"
                                        placeholder="e.g. Sathish Kumar"
                                        required
                                        autocomplete="name"
                                    />
                                </div>
                                <div class="fg">
                                    <label class="flabel" for="add_username">Username<span class="frequired" aria-hidden="true">*</span></label>
                                    <input
                                        id="add_username"
                                        v-model="addForm.username"
                                        type="text"
                                        name="username"
                                        class="finput"
                                        placeholder="e.g. sathish"
                                        required
                                        autocomplete="username"
                                    />
                                </div>
                                <div class="fg">
                                    <label class="flabel" for="add_password">Password<span class="frequired" aria-hidden="true">*</span></label>
                                    <input
                                        id="add_password"
                                        v-model="addForm.password"
                                        type="password"
                                        name="password"
                                        class="finput"
                                        placeholder="Create a strong password"
                                        required
                                        autocomplete="new-password"
                                    />
                                </div>
                                <div class="fg">
                                    <label class="flabel" for="add_role">Role</label>
                                    <select id="add_role" v-model="addForm.role" name="role" class="fselect">
                                        <option value="employee">Employee</option>
                                        <option value="accountant">Accountant</option>
                                        <option value="hr">HR</option>
                                        <option value="admin">Admin</option>
                                    </select>
                                </div>
                                <div class="fg">
                                    <label class="flabel" for="add_mobile">Mobile</label>
                                    <input
                                        id="add_mobile"
                                        v-model="addForm.mobile"
                                        type="text"
                                        name="mobile"
                                        class="finput"
                                        placeholder="10-digit number"
                                        inputmode="numeric"
                                    />
                                </div>
                                <div class="fg">
                                    <label class="flabel" for="add_email">Email</label>
                                    <input
                                        id="add_email"
                                        v-model="addForm.email"
                                        type="email"
                                        name="email"
                                        class="finput"
                                        placeholder="employee@sstventures.in"
                                    />
                                </div>
                                <div class="fg">
                                    <span class="flabel">Divisions</span>
                                    <div class="div-checkbox-grid">
                                        <label
                                            v-for="div in p.divisionCheckboxFields || []"
                                            :key="div.code"
                                            class="div-checkbox"
                                            :class="`div-${div.slug}`"
                                        >
                                            <input
                                                v-model="addForm.add_divisions"
                                                type="checkbox"
                                                name="add_divisions[]"
                                                :value="div.code"
                                            />
                                            <span class="div-dot" aria-hidden="true" />
                                            <span>{{ div.code }}</span>
                                        </label>
                                    </div>
                                </div>
                                <p class="fhint">
                                    Access follows division: GC (CCTV, invoice, Quick Bill) · CP (wedding, Quick Bill) · DC (invoice, Quick
                                    Bill).
                                </p>
                                <div class="emp-form-submit">
                                    <button type="submit" class="btn-primary" :disabled="addForm.processing">Add employee</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </aside>

                <section class="emp-employees-main" aria-labelledby="emp-team-heading">
                    <div class="emp-employees-toolbar">
                        <div>
                            <h2 id="emp-team-heading" class="emp-toolbar-title">Team directory</h2>
                            <p class="emp-toolbar-sub">Search by name, username, email, or mobile</p>
                        </div>
                        <div class="emp-toolbar-search">
                            <label for="empSearch">Search team</label>
                            <div class="emp-toolbar-search-wrap">
                                <svg
                                    xmlns="http://www.w3.org/2000/svg"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="1.5"
                                    stroke="currentColor"
                                    aria-hidden="true"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z"
                                    />
                                </svg>
                                <input
                                    id="empSearch"
                                    v-model="searchQ"
                                    type="search"
                                    class="emp-toolbar-input"
                                    placeholder="Search team members…"
                                    autocomplete="off"
                                    autocapitalize="off"
                                    spellcheck="false"
                                />
                            </div>
                        </div>
                    </div>

                    <div class="emp-list-panel">
                        <div v-show="showSearchEmpty" class="emp-search-empty" role="status">No team members match your search.</div>
                        <div class="emp-grid">
                            <article
                                v-for="card in filteredCards"
                                :key="card.employee_id"
                                class="emp-card"
                                :class="card.card_inactive_class"
                            >
                                <div class="emp-avatar text-white" :class="card.tw_avatar">
                                    {{ card.initials }}
                                </div>
                                <div class="emp-info">
                                    <div class="emp-name">
                                        {{ card.employee_name }}
                                        <span v-if="card.is_current_user" class="emp-name__you">(you)</span>
                                    </div>
                                    <p class="emp-meta-line">{{ card.meta_line_primary }}</p>
                                    <p v-if="card.has_email" class="emp-meta-line emp-meta-line--email">
                                        <svg
                                            xmlns="http://www.w3.org/2000/svg"
                                            class="emp-meta-line__icon inline h-3.5 w-3.5"
                                            fill="none"
                                            viewBox="0 0 24 24"
                                            stroke-width="1.5"
                                            stroke="currentColor"
                                        >
                                            <path
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                                d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75"
                                            />
                                        </svg>
                                        {{ card.email }}
                                    </p>
                                    <p v-else class="emp-meta-line emp-meta-line--empty">No email on file</p>
                                    <div class="emp-card__badges">
                                        <span class="badge border" :class="card.tw_badge">{{ card.role_label }}</span>
                                        <span class="badge border" :class="card.status_badge_classes">{{ card.status_label }}</span>
                                    </div>
                                    <div v-if="card.show_division_chips" class="emp-divisions">
                                        <span class="emp-divisions__label">Divisions</span>
                                        <ul class="emp-divisions__chips" role="list">
                                            <li v-for="(chip, ci) in card.division_chips" :key="ci" class="emp-divisions__item">
                                                <span class="emp-div-chip" :class="`emp-div-chip--${chip.mod}`">{{ chip.label }}</span>
                                            </li>
                                        </ul>
                                    </div>
                                    <p class="emp-stats">{{ card.jobs_stats_line }}</p>
                                </div>
                                <div v-if="!card.is_current_user" class="emp-actions">
                                    <button
                                        v-if="card.show_deactivate_form"
                                        type="button"
                                        class="act-btn act-deactivate"
                                        @click="submitToggle(card.employee_id, 'inactive')"
                                    >
                                        Deactivate
                                    </button>
                                    <button
                                        v-else
                                        type="button"
                                        class="act-btn act-activate"
                                        @click="submitToggle(card.employee_id, 'active')"
                                    >
                                        Activate
                                    </button>
                                    <button type="button" class="act-btn act-reset" @click="openReset(card.employee_id, card.employee_name)">
                                        Reset password
                                    </button>
                                    <button type="button" class="act-btn act-edit" @click="openEdit(card)">Edit</button>
                                </div>
                                <div v-else class="emp-actions emp-actions--single">
                                    <button type="button" class="act-btn act-edit" @click="openEdit(card)">Edit my info</button>
                                </div>
                            </article>
                        </div>
                    </div>
                </section>
            </div>

            <div
                id="resetModal"
                class="modal-overlay"
                :class="{ show: resetOpen }"
                :aria-hidden="!resetOpen"
                @click.self="closeReset"
            >
                <div class="modal-box">
                    <div class="modal-title">Reset password</div>
                    <p class="emp-modal-lead">This will apply to <strong>{{ resetName }}</strong>.</p>
                    <form id="resetForm" @submit.prevent="submitReset">
                        <div class="fg">
                            <label class="flabel" for="newPassInput">New password<span class="frequired" aria-hidden="true">*</span></label>
                            <input
                                id="newPassInput"
                                v-model="resetPassword"
                                type="password"
                                name="new_password"
                                class="finput"
                                required
                                autocomplete="new-password"
                                placeholder="Enter a new password"
                            />
                        </div>
                        <div class="modal-btn-row">
                            <button type="submit" class="modal-btn modal-confirm">Reset</button>
                            <button type="button" class="modal-btn modal-cancel" @click="closeReset">Cancel</button>
                        </div>
                    </form>
                </div>
            </div>

            <div
                id="editModal"
                class="modal-overlay"
                :class="{ show: editOpen }"
                :aria-hidden="!editOpen"
                @click.self="closeEdit"
            >
                <div class="modal-box modal-wide">
                    <div class="modal-title">Edit profile</div>
                    <p class="emp-modal-lead">Updating <strong>{{ editNameLabel }}</strong></p>
                    <form id="editForm" @submit.prevent="submitEdit">
                        <div class="fg">
                            <label class="flabel" for="editNameInput">Full name<span class="frequired" aria-hidden="true">*</span></label>
                            <input
                                id="editNameInput"
                                v-model="editName"
                                type="text"
                                name="emp_name"
                                class="finput"
                                required
                                autocomplete="name"
                            />
                        </div>
                        <div class="fg">
                            <label class="flabel" for="editMobileInput">Mobile number</label>
                            <input
                                id="editMobileInput"
                                v-model="editMobile"
                                type="text"
                                name="emp_mobile"
                                class="finput"
                                placeholder="10-digit mobile"
                                maxlength="15"
                                inputmode="numeric"
                                autocomplete="tel"
                            />
                        </div>
                        <div class="fg">
                            <label class="flabel" for="editEmailInput">Email address</label>
                            <input
                                id="editEmailInput"
                                v-model="editEmail"
                                type="email"
                                name="emp_email"
                                class="finput"
                                placeholder="name@company.com"
                                autocomplete="email"
                            />
                            <span class="emp-field-hint">Used for notifications and records.</span>
                        </div>
                        <div class="fg">
                            <span class="flabel">Divisions</span>
                            <div class="div-checkbox-grid">
                                <label
                                    v-for="div in p.divisionCheckboxFields || []"
                                    :key="'e-' + div.code"
                                    class="div-checkbox"
                                    :class="`div-${div.slug}`"
                                >
                                    <input
                                        type="checkbox"
                                        name="emp_divisions[]"
                                        :value="div.code"
                                        :checked="editDivisions.includes(div.code)"
                                        @change="toggleEditDivision(div.code, $event.target.checked)"
                                    />
                                    <span class="div-dot" aria-hidden="true" />
                                    <span>{{ div.code }}</span>
                                </label>
                            </div>
                        </div>
                        <p class="fhint fhint--tight">Access is derived from the divisions selected above.</p>
                        <div class="fg">
                            <label class="div-checkbox cursor-pointer">
                                <input id="editVoiceOverride" v-model="editVoiceOverride" type="checkbox" name="voice_access_override" value="1" />
                                <span>Voice access override</span>
                            </label>
                            <span class="emp-field-hint">Allow Voice on Add Job without the usual 30-day discipline rule.</span>
                        </div>
                        <div class="modal-btn-row">
                            <button type="submit" class="modal-btn modal-confirm">Save changes</button>
                            <button type="button" class="modal-btn modal-cancel" @click="closeEdit">Cancel</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </AppShell>
</template>
