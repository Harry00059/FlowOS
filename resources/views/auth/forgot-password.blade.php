<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<title>Forgot Password — SST Ventures OS</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<script src="{{ asset('assets/js/theme-init.js') }}"></script>
<link rel="stylesheet" href="{{ asset('assets/css/theme.css') }}">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0;}
body{font-family:'Plus Jakarta Sans',sans-serif;background:var(--bg);color:var(--text);min-height:100vh;min-height:100dvh;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:max(24px, env(safe-area-inset-top)) 24px max(24px, env(safe-area-inset-bottom));}
body::before{content:'';position:fixed;inset:0;background:var(--gradient-orb);pointer-events:none;z-index:0;}
.fp-outer{width:100%;max-width:420px;position:relative;z-index:2;}
.fp-top{display:flex;justify-content:flex-end;margin-bottom:16px;}
.fp-theme-btn{width:40px;height:40px;border-radius:10px;border:1px solid var(--border);background:var(--surface);color:var(--muted);cursor:pointer;display:flex;align-items:center;justify-content:center;transition:all .2s;}
.fp-theme-btn:hover{border-color:var(--accent);color:var(--accent);}
[data-theme="light"] .fp-theme-btn .icon-sun{display:none;}
[data-theme="light"] .fp-theme-btn .icon-moon{display:block;}
[data-theme="dark"] .fp-theme-btn .icon-sun{display:block;}
[data-theme="dark"] .fp-theme-btn .icon-moon{display:none;}
.fp-brand{text-align:center;margin-bottom:20px;}
.fp-brand-wordmark{font-size:1.125rem;font-weight:800;letter-spacing:-0.02em;color:var(--text);}
.fp-brand-sub{font-size:0.75rem;font-weight:600;color:var(--muted);margin-top:4px;}
.fp-wrap{width:100%;background:var(--surface);border:1px solid var(--border);border-radius:20px;padding:32px 36px;box-shadow:0 24px 48px rgba(0,0,0,.2);}
.fp-title{font-size:18px;font-weight:700;margin-bottom:8px;text-align:center;}
.fp-sub{font-size:13px;color:var(--muted);text-align:center;margin-bottom:8px;line-height:1.5;}
.fp-steps{font-size:12px;color:var(--muted);text-align:center;margin-bottom:24px;line-height:1.45;}
.fp-form .form-group{margin-bottom:20px;}
.fp-form .form-label{display:block;font-size:11px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:.5px;margin-bottom:8px;}
.fp-form .form-input{width:100%;padding:14px 16px;background:var(--surface2);border:1px solid var(--border);border-radius:10px;font-size:14px;color:var(--text);font-family:inherit;}
.fp-form .form-input:focus{outline:none;border-color:var(--accent);box-shadow:0 0 0 3px var(--accent-bg);}
.fp-form .form-input::placeholder{color:var(--muted);}
.btn-submit{width:100%;padding:14px;background:linear-gradient(135deg,var(--accent-secondary),var(--accent));color:var(--on-accent);border:none;border-radius:10px;font-size:14px;font-weight:700;font-family:inherit;cursor:pointer;transition:all .2s;}
.btn-submit:hover{transform:translateY(-1px);box-shadow:0 6px 20px var(--accent-border);}
.fp-link{display:block;text-align:center;margin-top:20px;font-size:13px;color:var(--accent);text-decoration:none;}
.fp-link:hover{text-decoration:underline;}
.alert{padding:12px 16px;border-radius:10px;margin-bottom:20px;font-size:13px;}
.alert-error{background:rgba(220,38,38,.12);border:1px solid rgba(220,38,38,.3);color:var(--red);}
.alert-success{background:rgba(16,185,129,.12);border:1px solid rgba(16,185,129,.3);color:var(--green);}
</style>
</head>
<body>
<div class="fp-outer">
    <div class="fp-top">
        <button type="button" class="fp-theme-btn" id="fpThemeBtn" aria-label="Toggle theme">
            <svg class="icon-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>
            <svg class="icon-moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
        </button>
    </div>
    <div class="fp-brand">
        <p class="fp-brand-wordmark">SST Ventures</p>
        <p class="fp-brand-sub">Business Operating System</p>
    </div>
    <div class="fp-wrap">
        <div class="fp-title">Forgot password</div>
        <div class="fp-sub">Enter your name, username, mobile, or email. An admin will reset your password.</div>
        <p class="fp-steps">You’ll stay on this page after sending the request. An administrator will follow up on the Employees screen.</p>

        @if (session('forgot_password_success'))
        <div class="alert alert-success">
            Request sent. Admin will reset your password for {{ session('forgot_password_success') }}. You can close this page.
        </div>
        @else
            @if ($errors->has('identifier'))
            <div class="alert alert-error">{{ $errors->first('identifier') }}</div>
            @endif

            <form method="POST" action="{{ route('password.request.store') }}" class="fp-form">
                @csrf
                <div class="form-group">
                    <label class="form-label" for="identifier">Name, Username, Mobile, or Email</label>
                    <input type="text" name="identifier" id="identifier" class="form-input" placeholder="e.g. Sathish / sathish / 9876543210 / email@example.com" value="{{ $identifier }}" required autofocus maxlength="500" autocomplete="username">
                </div>
                <button type="submit" class="btn-submit">Send request</button>
            </form>
        @endif

        <a href="{{ route('login') }}" class="fp-link">Back to login</a>
    </div>
</div>
<script>
(function () {
    var btn = document.getElementById('fpThemeBtn');
    if (!btn) return;
    btn.addEventListener('click', function () {
        var h = document.documentElement;
        var next = h.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        h.setAttribute('data-theme', next);
        try { localStorage.setItem('sst-theme', next); } catch (e) {}
    });
})();
</script>
</body>
</html>
