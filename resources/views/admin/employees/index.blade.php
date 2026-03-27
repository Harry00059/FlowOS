@extends('layouts.shell', [
    'shellSidebarData' => ($isHr ?? false) ? ['active' => 'employees'] : [],
    'mobileNavActive' => 'employees',
])

@section('title', 'Employees — SST Ventures OS')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/admin-employees.css') }}">
@endpush

@section('content')
    <div class="admin-page-standard admin-page-stack emp-employees-page">
        @include('admin.partials.page_intro', [
            'segments' => [['label' => 'Employees']],
            'title' => 'Employees',
            'subtitle' => number_format(count($employees)).' '.\Illuminate\Support\Str::plural('team member', count($employees)),
        ])
        <div class="emp-page-inner">

            @if (count($resetRequests) > 0)
                <div class="emp-reset-banner card reset-banner">
                    <div class="card-head">
                        <div>
                            <div class="card-title">Password reset requests</div>
                            <div class="card-sub">{{ count($resetRequests) }} pending password {{ \Illuminate\Support\Str::plural('reset', count($resetRequests)) }}</div>
                        </div>
                    </div>
                    <div class="alert-list">
                        @foreach ($resetRequests as $rr)
                            <div class="alert-item">
                                <div class="alert-dot amber" aria-hidden="true"></div>
                                <div>
                                    <div class="alert-text">{{ $rr->name }} ({{ $rr->username ? '@'.$rr->username : '—' }})</div>
                                    <div class="alert-sub">Used: {{ $rr->identifier_used ?? '—' }} · {{ \Illuminate\Support\Carbon::parse($rr->created_at)->format('d M Y, H:i') }}</div>
                                </div>
                                <button type="button" class="alert-action" onclick="showReset({{ (int) $rr->employee_id }}, @json($rr->name))">Reset password</button>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <aside class="emp-employees-aside" aria-label="Add employee">
                <div class="card">
                    <div class="card-head">
                        <span class="card-icon flex items-center justify-center" aria-hidden="true">
                            <x-flowos-icon name="plus" class="h-5 w-5" />
                        </span>
                        <div class="card-title">Add Employee</div>
                    </div>
                    <div class="card-body">
                        @if (session('error'))
                            <div class="alert alert-error">{{ session('error') }}</div>
                        @endif
                        @if (session('success'))
                            <div class="alert alert-success">{{ session('success') }}</div>
                        @endif
                        <form method="POST" action="{{ route('admin.employees.store') }}">
                            @csrf
                            <input type="hidden" name="action" value="add">
                            <div class="fg">
                                <label class="flabel" for="add_name">Full name<span class="frequired" aria-hidden="true">*</span></label>
                                <input type="text" name="name" id="add_name" class="finput" placeholder="e.g. Sathish Kumar" value="{{ old('name') }}" required autocomplete="name">
                            </div>
                            <div class="fg">
                                <label class="flabel" for="add_username">Username<span class="frequired" aria-hidden="true">*</span></label>
                                <input type="text" name="username" id="add_username" class="finput" placeholder="e.g. sathish" value="{{ old('username') }}" required autocomplete="username">
                            </div>
                            <div class="fg">
                                <label class="flabel" for="add_password">Password<span class="frequired" aria-hidden="true">*</span></label>
                                <input type="password" name="password" id="add_password" class="finput" placeholder="Create a strong password" required autocomplete="new-password">
                            </div>
                            <div class="fg">
                                <label class="flabel" for="add_role">Role</label>
                                <select name="role" id="add_role" class="fselect">
                                    <option value="employee" @selected(old('role', 'employee') === 'employee')>Employee</option>
                                    <option value="accountant" @selected(old('role') === 'accountant')>Accountant</option>
                                    <option value="hr" @selected(old('role') === 'hr')>HR</option>
                                    <option value="admin" @selected(old('role') === 'admin')>Admin</option>
                                </select>
                            </div>
                            <div class="fg">
                                <label class="flabel" for="add_mobile">Mobile</label>
                                <input type="text" name="mobile" id="add_mobile" class="finput" placeholder="10-digit number" value="{{ old('mobile') }}" inputmode="numeric">
                            </div>
                            <div class="fg">
                                <label class="flabel" for="add_email">Email</label>
                                <input type="email" name="email" id="add_email" class="finput" placeholder="employee@sstventures.in" value="{{ old('email') }}">
                            </div>
                            <div class="fg">
                                <span class="flabel">Divisions</span>
                                <div class="div-checkbox-grid">
                                    @foreach (['GC', 'CP', 'DC', 'AU'] as $div)
                                        @php $lc = strtolower($div); @endphp
                                        <label class="div-checkbox div-{{ $lc }}">
                                            <input type="checkbox" name="add_divisions[]" value="{{ $div }}" checked>
                                            <span class="div-dot" aria-hidden="true"></span>
                                            <span>{{ $div }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                            <p class="fhint">Access follows division: GC (CCTV, invoice, Quick Bill) · CP (wedding, Quick Bill) · DC (invoice, Quick Bill).</p>
                            <div class="emp-form-submit">
                                <button type="submit" class="btn-primary">Add employee</button>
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
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                            </svg>
                            <input type="search" id="empSearch" class="emp-toolbar-input" placeholder="Search team members…" autocomplete="off" autocapitalize="off" spellcheck="false">
                        </div>
                    </div>
                </div>

                <div class="emp-list-panel">
                    <div id="empSearchEmpty" class="emp-search-empty" role="status" hidden>No team members match your search.</div>
                    <div class="emp-grid" id="empGrid">
                        @foreach ($employees as $e)
                            @php
                                $rc = $roleCfg[$e->role ?? 'employee'] ?? $roleCfg['employee'];
                                $twAv = $rc['twAvatar'] ?? 'bg-gradient-to-br from-gray-600 to-gray-700';
                                $twRb = $rc['twBadge'] ?? 'border-gray-600 bg-gray-800 text-gray-300';
                                $isMe = (int) ($e->id ?? 0) === (int) auth()->id();
                                $phoneLine = $e->mobile ?? $e->phone ?? '';
                                $divisionsForEdit = $e->divisions ?? 'GC,CP,DC,AU';
                                $searchBlob = \Illuminate\Support\Str::lower(trim(
                                    ($e->name ?? '').' '.($e->username ?? '').' '.($e->email ?? '').' '.$phoneLine
                                ));
                            @endphp
                            <article class="emp-card {{ ($e->status ?? '') === 'inactive' ? 'inactive-overlay' : '' }}" data-emp-search="{{ e($searchBlob) }}">
                                <div class="emp-avatar text-white {{ $twAv }}">
                                    {{ strtoupper(substr($e->name ?? '', 0, 2)) }}
                                </div>
                                <div class="emp-info">
                                    <div class="emp-name">
                                        {{ $e->name }}
                                        @if ($isMe)
                                            <span class="emp-name__you">(you)</span>
                                        @endif
                                    </div>
                                    <p class="emp-meta-line">{{ $e->username ? '@'.$e->username : '—' }} · {{ $phoneLine !== '' ? $phoneLine : 'No mobile' }}</p>
                                    @if (! empty($e->email))
                                        <p class="emp-meta-line emp-meta-line--email"><x-flowos-icon name="mail" class="emp-meta-line__icon" /> {{ $e->email }}</p>
                                    @else
                                        <p class="emp-meta-line emp-meta-line--empty">No email on file</p>
                                    @endif
                                    <div class="emp-card__badges">
                                        <span class="badge border {{ $twRb }}">{{ $rc['label'] }}</span>
                                        <span class="badge border {{ ($e->status ?? '') === 'active' ? 'border-emerald-500/40 bg-emerald-500/15 text-emerald-300' : 'border-gray-600 bg-gray-800 text-gray-500' }}">{{ ucfirst($e->status ?? '') }}</span>
                                    </div>
                                    @if (! empty($e->divisions))
                                        <div class="emp-divisions">
                                            <span class="emp-divisions__label">Divisions</span>
                                            <ul class="emp-divisions__chips" role="list">
                                                @foreach (array_filter(array_map('trim', explode(',', $e->divisions))) as $div)
                                                    @php
                                                        $divKey = strtolower($div);
                                                        $divMod = in_array($divKey, ['gc', 'cp', 'dc', 'au'], true) ? $divKey : 'unknown';
                                                    @endphp
                                                    <li class="emp-divisions__item">
                                                        <span class="emp-div-chip emp-div-chip--{{ $divMod }}">{{ $div }}</span>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </div>
                                    @endif
                                    <p class="emp-stats">{{ (int) ($e->total_jobs ?? 0) }} jobs · {{ (int) ($e->active_jobs ?? 0) }} active · {{ (int) ($e->done_jobs ?? 0) }} done</p>
                                </div>
                                @if (! $isMe)
                                    <div class="emp-actions">
                                        @if (($e->status ?? '') === 'active')
                                            <form method="POST" action="{{ route('admin.employees.store') }}" class="inline">
                                                @csrf
                                                <input type="hidden" name="action" value="toggle">
                                                <input type="hidden" name="emp_id" value="{{ $e->id }}">
                                                <input type="hidden" name="status" value="inactive">
                                                <button type="submit" class="act-btn act-deactivate">Deactivate</button>
                                            </form>
                                        @else
                                            <form method="POST" action="{{ route('admin.employees.store') }}" class="inline">
                                                @csrf
                                                <input type="hidden" name="action" value="toggle">
                                                <input type="hidden" name="emp_id" value="{{ $e->id }}">
                                                <input type="hidden" name="status" value="active">
                                                <button type="submit" class="act-btn act-activate">Activate</button>
                                            </form>
                                        @endif
                                        <button type="button" class="act-btn act-reset" onclick="showReset({{ (int) $e->id }}, @json($e->name))">Reset password</button>
                                        <button type="button" class="act-btn act-edit"
                                                onclick="showEdit({{ (int) $e->id }}, @json($e->name), @json($phoneLine), @json($e->email ?? ''), @json($divisionsForEdit), @json((bool) ($e->voice_access_override ?? false)))">
                                            Edit
                                        </button>
                                    </div>
                                @else
                                    <div class="emp-actions emp-actions--single">
                                        <button type="button" class="act-btn act-edit"
                                                onclick="showEdit({{ (int) $e->id }}, @json($e->name), @json($phoneLine), @json($e->email ?? ''), @json($divisionsForEdit), @json((bool) ($e->voice_access_override ?? false)))">
                                            Edit my info
                                        </button>
                                    </div>
                                @endif
                            </article>
                        @endforeach
                    </div>
                </div>
            </section>
        </div>

        <div class="modal-overlay" id="resetModal" aria-hidden="true">
            <div class="modal-box">
                <div class="modal-title">Reset password</div>
                <p class="emp-modal-lead">This will apply to <strong id="resetName"></strong>.</p>
                <form method="POST" action="{{ route('admin.employees.store') }}" id="resetForm">
                    @csrf
                    <input type="hidden" name="action" value="reset_password">
                    <input type="hidden" name="emp_id" id="resetEmpId">
                    <div class="fg">
                        <label class="flabel" for="newPassInput">New password<span class="frequired" aria-hidden="true">*</span></label>
                        <input type="password" name="new_password" id="newPassInput" class="finput" required autocomplete="new-password" placeholder="Enter a new password">
                    </div>
                    <div class="modal-btn-row">
                        <button type="submit" class="modal-btn modal-confirm">Reset</button>
                        <button type="button" class="modal-btn modal-cancel" onclick="closeReset()">Cancel</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="modal-overlay" id="editModal" aria-hidden="true">
            <div class="modal-box modal-wide">
                <div class="modal-title">Edit profile</div>
                <p class="emp-modal-lead">Updating <strong id="editNameLabel"></strong></p>
                <form method="POST" action="{{ route('admin.employees.store') }}" id="editForm">
                    @csrf
                    <input type="hidden" name="action" value="edit_profile">
                    <input type="hidden" name="emp_id" id="editEmpId">
                    <div class="fg">
                        <label class="flabel" for="editNameInput">Full name<span class="frequired" aria-hidden="true">*</span></label>
                        <input type="text" name="emp_name" id="editNameInput" class="finput" required autocomplete="name">
                    </div>
                    <div class="fg">
                        <label class="flabel" for="editMobileInput">Mobile number</label>
                        <input type="text" name="emp_mobile" id="editMobileInput" class="finput" placeholder="10-digit mobile" maxlength="15" inputmode="numeric" autocomplete="tel">
                    </div>
                    <div class="fg">
                        <label class="flabel" for="editEmailInput">Email address</label>
                        <input type="email" name="emp_email" id="editEmailInput" class="finput" placeholder="name@company.com" autocomplete="email">
                        <span class="emp-field-hint">Used for notifications and records.</span>
                    </div>
                    <div class="fg">
                        <span class="flabel">Divisions</span>
                        <div class="div-checkbox-grid">
                            @foreach (['GC', 'CP', 'DC', 'AU'] as $div)
                                @php $lc = strtolower($div); @endphp
                                <label class="div-checkbox div-{{ $lc }}">
                                    <input type="checkbox" name="emp_divisions[]" value="{{ $div }}">
                                    <span class="div-dot" aria-hidden="true"></span>
                                    <span>{{ $div }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                    <p class="fhint fhint--tight">Access is derived from the divisions selected above.</p>
                    <div class="fg">
                        <label class="div-checkbox cursor-pointer">
                            <input type="checkbox" name="voice_access_override" id="editVoiceOverride" value="1">
                            <span>Voice access override</span>
                        </label>
                        <span class="emp-field-hint">Allow Voice on Add Job without the usual 30-day discipline rule.</span>
                    </div>
                    <div class="modal-btn-row">
                        <button type="submit" class="modal-btn modal-confirm">Save changes</button>
                        <button type="button" class="modal-btn modal-cancel" onclick="closeEdit()">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    var search = document.getElementById('empSearch');
    var empty = document.getElementById('empSearchEmpty');
    var grid = document.getElementById('empGrid');
    function filterEmpList() {
        if (!search || !grid) return;
        var q = (search.value || '').trim().toLowerCase();
        var cards = grid.querySelectorAll('.emp-card');
        var visible = 0;
        cards.forEach(function (card) {
            var hay = card.getAttribute('data-emp-search') || '';
            var show = !q || hay.indexOf(q) !== -1;
            card.style.display = show ? '' : 'none';
            if (show) visible++;
        });
        if (empty) {
            var showEmpty = q.length > 0 && visible === 0 && cards.length > 0;
            empty.hidden = !showEmpty;
        }
    }
    if (search) {
        search.addEventListener('input', filterEmpList);
        search.addEventListener('search', filterEmpList);
    }
})();
function showReset(id, name) {
    document.getElementById('resetEmpId').value = id;
    document.getElementById('resetName').textContent = name;
    document.getElementById('resetModal').classList.add('show');
    document.getElementById('newPassInput').value = '';
    document.getElementById('newPassInput').focus();
}
function closeReset() {
    document.getElementById('resetModal').classList.remove('show');
}
document.getElementById('resetModal').addEventListener('click', function(e) {
    if (e.target === this) closeReset();
});

function showEdit(id, name, mobile, email, divisions, voiceOverride) {
    document.getElementById('editEmpId').value = id;
    document.getElementById('editNameLabel').textContent = name;
    document.getElementById('editNameInput').value = name;
    document.getElementById('editMobileInput').value = mobile || '';
    document.getElementById('editEmailInput').value = email || '';
    document.getElementById('editVoiceOverride').checked = !!voiceOverride;
    var divs = (divisions || 'GC,CP,DC,AU').split(',').map(function(d) { return d.trim(); });
    document.querySelectorAll('input[name="emp_divisions[]"]').forEach(function(cb) {
        cb.checked = divs.indexOf(cb.value) !== -1;
    });
    document.getElementById('editModal').classList.add('show');
    document.getElementById('editNameInput').focus();
}
function closeEdit() {
    document.getElementById('editModal').classList.remove('show');
}
document.getElementById('editModal').addEventListener('click', function(e) {
    if (e.target === this) closeEdit();
});
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeReset();
        closeEdit();
    }
});
</script>
@endpush
