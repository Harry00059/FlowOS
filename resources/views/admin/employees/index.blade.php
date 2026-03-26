<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employees — SST Ventures OS</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="{{ asset('assets/js/theme-init.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('assets/css/theme.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/admin-dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/admin-employees.css') }}">
</head>
<body @class(['emp-page', 'admin-app' => ! $isHr, 'app-shell', 'has-mobile-nav'])>
@if ($isHr)
    @include('hr.partials.sidebar', ['active' => 'employees'])
@else
    @include('admin.partials.sidebar')
@endif

<div class="main">
    <div class="emp-topbar">
        <div>
            <div class="emp-topbar-title">👥 Employees</div>
            <div class="emp-topbar-sub">{{ count($employees) }} team members</div>
        </div>
    </div>
    <div class="emp-page-inner">

        @if (count($resetRequests) > 0)
            <div class="card reset-banner" style="grid-column:1/-1;">
                <div class="card-head">
                    <div>
                        <div class="card-title">🔑 Password Reset Requests</div>
                        <div class="card-sub">{{ count($resetRequests) }} employee{{ count($resetRequests) !== 1 ? 's' : '' }} requested password reset</div>
                    </div>
                </div>
                <div class="alert-list">
                    @foreach ($resetRequests as $rr)
                        <div class="alert-item">
                            <div class="alert-dot amber" aria-hidden="true"></div>
                            <div>
                                <div class="alert-text">{{ $rr->name }} (@{{ $rr->username }})</div>
                                <div class="alert-sub">Used: {{ $rr->identifier_used ?? '—' }} · {{ \Illuminate\Support\Carbon::parse($rr->created_at)->format('d M Y, H:i') }}</div>
                            </div>
                            <button type="button" class="alert-action" onclick="showReset({{ (int) $rr->employee_id }}, @json($rr->name))">Reset PW</button>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <div>
            <div class="card">
                <div class="card-head">
                    <span class="card-icon" aria-hidden="true">➕</span>
                    <div class="card-title">Add Employee</div>
                </div>
                <div class="card-body">
                    @if (session('error'))
                        <div class="alert alert-error">⚠️ {{ session('error') }}</div>
                    @endif
                    @if (session('success'))
                        <div class="alert alert-success">✅ {{ session('success') }}</div>
                    @endif
                    <form method="POST" action="{{ route('admin.employees.store') }}">
                        @csrf
                        <input type="hidden" name="action" value="add">
                        <div class="fg">
                            <label class="flabel" for="add_name">Full Name *</label>
                            <input type="text" name="name" id="add_name" class="finput" placeholder="e.g. Sathish Kumar" value="{{ old('name') }}" required>
                        </div>
                        <div class="fg">
                            <label class="flabel" for="add_username">Username *</label>
                            <input type="text" name="username" id="add_username" class="finput" placeholder="e.g. sathish" value="{{ old('username') }}" required autocomplete="username">
                        </div>
                        <div class="fg">
                            <label class="flabel" for="add_password">Password *</label>
                            <input type="password" name="password" id="add_password" class="finput" placeholder="Strong password" required autocomplete="new-password">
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
                        <p class="fhint">Access is auto-derived: GC→CCTV+Invoice+Quick Bill · CP→Wedding+Quick Bill · DC→Invoice+Quick Bill</p>
                        <button type="submit" class="btn-primary" style="margin-top:10px;">➕ Add Employee</button>
                    </form>
                </div>
            </div>
        </div>

        <div>
            <div class="emp-grid">
                @foreach ($employees as $e)
                    @php
                        $rc = $roleCfg[$e->role ?? 'employee'] ?? $roleCfg['employee'];
                        $isMe = (int) ($e->id ?? 0) === (int) auth()->id();
                        $phoneLine = $e->mobile ?? $e->phone ?? '';
                        $divisionsForEdit = $e->divisions ?? 'GC,CP,DC,AU';
                    @endphp
                    <div class="emp-card {{ ($e->status ?? '') === 'inactive' ? 'inactive-overlay' : '' }}">
                        <div class="emp-avatar" style="background:linear-gradient(135deg,{{ $rc['color'] }},{{ $rc['color'] }}88)">
                            {{ strtoupper(substr($e->name ?? '', 0, 2)) }}
                        </div>
                        <div class="emp-info">
                            <div class="emp-name">
                                {{ $e->name }}
                                @if ($isMe)
                                    <span style="font-size:.65rem;color:var(--muted)">(You)</span>
                                @endif
                            </div>
                            <div class="emp-username">@{{ $e->username }} · {{ $phoneLine !== '' ? $phoneLine : 'No mobile' }}</div>
                            @if (! empty($e->email))
                                <div class="emp-username" style="margin-top:2px;">✉️ {{ $e->email }}</div>
                            @else
                                <div class="emp-username" style="margin-top:2px;color:#484F58;">✉️ No email set</div>
                            @endif
                            <div style="margin-top:6px;display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                <span class="badge" style="background:{{ $rc['bg'] }};color:{{ $rc['color'] }}">{{ $rc['label'] }}</span>
                                <span class="badge" style="background:{{ ($e->status ?? '') === 'active' ? 'rgba(16,185,129,.12)' : 'rgba(107,114,128,.12)' }};color:{{ ($e->status ?? '') === 'active' ? 'var(--green)' : 'var(--muted)' }}">{{ ucfirst($e->status ?? '') }}</span>
                            </div>
                            @if (! empty($e->divisions))
                                <div style="margin-top:5px;display:flex;flex-wrap:wrap;gap:4px;">
                                    @php
                                        $divColors = ['GC' => '#FFEE32', 'CP' => '#7C3AED', 'DC' => '#059669', 'AU' => '#D97706'];
                                    @endphp
                                    @foreach (array_filter(array_map('trim', explode(',', $e->divisions))) as $div)
                                        @php $col = $divColors[$div] ?? '#8B949E'; @endphp
                                        <span style="font-size:.65rem;font-weight:700;padding:2px 7px;border-radius:20px;background:{{ $col }}22;color:{{ $col }};border:1px solid {{ $col }}44;">{{ $div }}</span>
                                    @endforeach
                                </div>
                            @endif
                            <div class="emp-stats">{{ (int) ($e->total_jobs ?? 0) }} jobs · {{ (int) ($e->active_jobs ?? 0) }} active · {{ (int) ($e->done_jobs ?? 0) }} done</div>
                        </div>
                        @if (! $isMe)
                            <div class="emp-actions">
                                @if (($e->status ?? '') === 'active')
                                    <form method="POST" action="{{ route('admin.employees.store') }}" style="display:inline">
                                        @csrf
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="emp_id" value="{{ $e->id }}">
                                        <input type="hidden" name="status" value="inactive">
                                        <button type="submit" class="act-btn act-deactivate">Deactivate</button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('admin.employees.store') }}" style="display:inline">
                                        @csrf
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="emp_id" value="{{ $e->id }}">
                                        <input type="hidden" name="status" value="active">
                                        <button type="submit" class="act-btn act-activate">Activate</button>
                                    </form>
                                @endif
                                <button type="button" class="act-btn act-reset" onclick="showReset({{ (int) $e->id }}, @json($e->name))">Reset PW</button>
                                <button type="button" class="act-btn act-edit"
                                        onclick="showEdit({{ (int) $e->id }}, @json($e->name), @json($phoneLine), @json($e->email ?? ''), @json($divisionsForEdit), @json((bool) ($e->voice_access_override ?? false)))">
                                    ✏️ Edit
                                </button>
                            </div>
                        @else
                            <div class="emp-actions">
                                <button type="button" class="act-btn act-edit"
                                        onclick="showEdit({{ (int) $e->id }}, @json($e->name), @json($phoneLine), @json($e->email ?? ''), @json($divisionsForEdit), @json((bool) ($e->voice_access_override ?? false)))">
                                    ✏️ Edit My Info
                                </button>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>

<div class="modal-overlay" id="resetModal" aria-hidden="true">
    <div class="modal-box">
        <div class="modal-title">🔑 Reset Password</div>
        <p style="font-size:13px;color:var(--muted);margin-bottom:14px;">For: <strong id="resetName" style="color:var(--text)"></strong></p>
        <form method="POST" action="{{ route('admin.employees.store') }}" id="resetForm">
            @csrf
            <input type="hidden" name="action" value="reset_password">
            <input type="hidden" name="emp_id" id="resetEmpId">
            <div class="fg">
                <label class="flabel" for="newPassInput">New Password</label>
                <input type="password" name="new_password" id="newPassInput" class="finput" required autocomplete="new-password">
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
        <div class="modal-title">✏️ Edit Employee Profile</div>
        <p style="font-size:13px;color:var(--muted);margin-bottom:16px;">Update contact details for: <strong id="editNameLabel" style="color:var(--text)"></strong></p>
        <form method="POST" action="{{ route('admin.employees.store') }}" id="editForm">
            @csrf
            <input type="hidden" name="action" value="edit_profile">
            <input type="hidden" name="emp_id" id="editEmpId">
            <div class="fg">
                <label class="flabel" for="editNameInput">Full Name</label>
                <input type="text" name="emp_name" id="editNameInput" class="finput" required>
            </div>
            <div class="fg">
                <label class="flabel" for="editMobileInput">Mobile Number</label>
                <input type="text" name="emp_mobile" id="editMobileInput" class="finput" placeholder="10-digit number" maxlength="15">
            </div>
            <div class="fg">
                <label class="flabel" for="editEmailInput">Email Address</label>
                <input type="email" name="emp_email" id="editEmailInput" class="finput" placeholder="employee@sstventures.in">
                <span class="fhint" style="display:block;margin-top:4px;color:#484F58;">Used for professional communication & records</span>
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
            <p class="fhint" style="margin-bottom:12px;">Access auto-derived from divisions</p>
            <div class="fg">
                <label class="div-checkbox" style="cursor:pointer;">
                    <input type="checkbox" name="voice_access_override" id="editVoiceOverride" value="1">
                    <span>🎤 Voice access (override)</span>
                </label>
                <span class="fhint" style="display:block;margin-top:6px;">Grant Voice on Add Job regardless of 30-day discipline</span>
            </div>
            <div class="modal-btn-row">
                <button type="submit" class="modal-btn modal-confirm">💾 Save Changes</button>
                <button type="button" class="modal-btn modal-cancel" onclick="closeEdit()">Cancel</button>
            </div>
        </form>
    </div>
</div>

<script>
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
@if ($isHr)
    @include('hr.partials.mobile_nav', ['active' => 'employees'])
@else
    @include('admin.partials.mobile_nav', ['active' => 'employees'])
@endif
</body>
</html>
</think>


<｜tool▁calls▁begin｜><｜tool▁call▁begin｜>
Read