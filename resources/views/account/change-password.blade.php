<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Change Password — SST Ventures OS</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="{{ asset('assets/js/theme-init.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('assets/css/theme.css') }}">
    @if (! $isHr)
        <link rel="stylesheet" href="{{ asset('assets/css/admin-dashboard.css') }}">
    @else
        <link rel="stylesheet" href="{{ asset('assets/css/admin-employees.css') }}">
    @endif
    <style>
        .cpw-title{font-size:15px;font-weight:700;margin-bottom:4px;}
        .cpw-sub{font-size:12px;color:var(--muted);margin-bottom:20px;}
        .cpw-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius,14px);padding:22px;max-width:420px;}
        .cpw-field{margin-bottom:14px;}
        .cpw-label{font-size:11px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:.4px;display:block;margin-bottom:5px;}
        .cpw-input{width:100%;padding:10px 12px;border-radius:8px;border:1px solid var(--border);background:var(--surface2);color:var(--text);font-size:13px;font-family:inherit;}
        .cpw-input:focus{outline:none;border-color:var(--accent);box-shadow:0 0 0 3px var(--accent-bg);}
        .cpw-error{font-size:12px;color:#FCA5A5;margin-top:6px;}
        .cpw-success{font-size:12px;color:#6EE7B7;margin-bottom:12px;padding:10px;border-radius:8px;background:rgba(16,185,129,.1);border:1px solid rgba(16,185,129,.3);}
        .cpw-submit{width:100%;padding:11px;border:none;border-radius:8px;font-weight:700;font-size:13px;font-family:inherit;cursor:pointer;color:var(--on-accent);background:linear-gradient(135deg,var(--accent-secondary),var(--accent));}
    </style>
</head>
<body class="{{ $isHr ? 'emp-page' : 'admin-app' }} app-shell has-mobile-nav">
@if ($isHr)
    @include('hr.partials.sidebar', ['active' => 'password'])
    <div class="main">
        <div class="emp-topbar">
            <div class="emp-topbar-title">🔐 Change Password</div>
            <div class="emp-topbar-sub">Update your login password</div>
        </div>
        <div style="padding:22px 24px;">
            @if (session('status'))
                <div class="cpw-success">{{ session('status') }}</div>
            @endif
            <div class="cpw-card">
                <form method="POST" action="{{ route('account.password.update') }}">
                    @csrf
                    <div class="cpw-field">
                        <label class="cpw-label" for="current_password">Current password</label>
                        <input class="cpw-input" type="password" name="current_password" id="current_password" required autocomplete="current-password">
                        @error('current_password')
                            <div class="cpw-error">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="cpw-field">
                        <label class="cpw-label" for="password">New password</label>
                        <input class="cpw-input" type="password" name="password" id="password" required autocomplete="new-password">
                        @error('password')
                            <div class="cpw-error">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="cpw-field">
                        <label class="cpw-label" for="password_confirmation">Confirm new password</label>
                        <input class="cpw-input" type="password" name="password_confirmation" id="password_confirmation" required autocomplete="new-password">
                    </div>
                    <button type="submit" class="cpw-submit">Save password</button>
                </form>
            </div>
        </div>
    </div>
    @include('hr.partials.mobile_nav', ['active' => 'password'])
@else
    @include('admin.partials.sidebar')
    <div class="admin-main">
        <div class="admin-page">
            <div class="admin-breadcrumb"><span>Account</span></div>
            <div class="cpw-title">🔐 Change Password</div>
            <p class="cpw-sub">Use a strong password (8+ characters, letters and a number or symbol).</p>
            @if (session('status'))
                <div class="cpw-success">{{ session('status') }}</div>
            @endif
            <div class="cpw-card">
                <form method="POST" action="{{ route('account.password.update') }}">
                    @csrf
                    <div class="cpw-field">
                        <label class="cpw-label" for="current_password">Current password</label>
                        <input class="cpw-input" type="password" name="current_password" id="current_password" required autocomplete="current-password">
                        @error('current_password')
                            <div class="cpw-error">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="cpw-field">
                        <label class="cpw-label" for="password">New password</label>
                        <input class="cpw-input" type="password" name="password" id="password" required autocomplete="new-password">
                        @error('password')
                            <div class="cpw-error">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="cpw-field">
                        <label class="cpw-label" for="password_confirmation">Confirm new password</label>
                        <input class="cpw-input" type="password" name="password_confirmation" id="password_confirmation" required autocomplete="new-password">
                    </div>
                    <button type="submit" class="cpw-submit">Save password</button>
                </form>
            </div>
        </div>
    </div>
    @include('admin.partials.mobile_nav', ['active' => ''])
@endif
</body>
</html>
