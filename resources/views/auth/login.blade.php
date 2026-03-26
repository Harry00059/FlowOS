@php
    $error = $errors->first() ?: (session('error') ?? '');
    if ($error === '' && request('reason') === 'timeout') {
        $error = 'Your session has expired due to inactivity. Please sign in again.';
    }
    $loginSideLogo = $loginSideLogo ?? null;

    $loginIntroWebmFs = public_path('assets/media/login-intro.webm');
    $loginIntroMp4Fs = public_path('assets/media/login-intro.mp4');
    $loginIntroVideoWeb = asset('assets/media/login-intro.webm');
    $loginIntroVideoMp4 = asset('assets/media/login-intro.mp4');
    if (is_file($loginIntroWebmFs)) {
        $loginIntroVideoWeb .= '?v=' . (int) filemtime($loginIntroWebmFs);
    }
    if (is_file($loginIntroMp4Fs)) {
        $loginIntroVideoMp4 .= '?v=' . (int) filemtime($loginIntroMp4Fs);
    }

    $__sst_script_name = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $__sst_app_base = dirname(dirname($__sst_script_name));
    if ($__sst_app_base === '/' || $__sst_app_base === '.') {
        $__sst_fc_sw_scope = '/flowchat/';
    } else {
        $__sst_fc_sw_scope = rtrim($__sst_app_base, '/') . '/flowchat/';
    }
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<title>SST Ventures OS — Login</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700&family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<script src="{{ asset('assets/js/theme-init.js') }}"></script>
<script>window.SST_DEFAULT_TZ=@json(config('app.timezone'));</script>
<link rel="stylesheet" href="{{ asset('assets/css/theme.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/animations.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/page-transitions.css') }}">
<style>
:root,[data-theme="light"]{
    --login-grid-line:rgba(48,77,109,.014);
    --login-card-glow:rgba(99,173,242,.14);
    --login-card-surface:rgba(255,255,255,.74);
    --login-radial-1:rgba(99,173,242,.15);
    --login-radial-2:rgba(167,204,237,.12);
    --login-radial-3:rgba(99,173,242,.08);
    --login-label-color:var(--muted);
}
[data-theme="dark"]{
    --login-grid-line:rgba(255,255,255,.014);
    --login-card-glow:rgba(255,238,50,.1);
    --login-card-surface:rgba(51,53,51,.58);
    --login-radial-1:rgba(255,238,50,.12);
    --login-radial-2:rgba(255,209,0,.1);
    --login-radial-3:rgba(255,238,50,.06);
    --login-label-color:#94a3b8;
}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0;}
html{
    scroll-behavior:smooth;
    -webkit-font-smoothing:antialiased;
    -moz-osx-font-smoothing:grayscale;
    height:100%;
    max-height:100%;
    overflow:hidden;
}
body{
    font-family:'Plus Jakarta Sans',system-ui,-apple-system,sans-serif;
    background:var(--bg);
    height:100%;
    max-height:100%;
    min-height:100dvh;
    display:flex;
    flex-direction:column;
    align-items:stretch;
    justify-content:center;
    padding:max(0px, env(safe-area-inset-top)) max(0px, env(safe-area-inset-right)) max(0px, env(safe-area-inset-bottom)) max(0px, env(safe-area-inset-left));
    overflow:hidden;
    font-size:15px;
    line-height:1.5;
}
.login-page{
    flex:1;
    min-height:0;
    display:flex;
    flex-direction:row;
    align-items:stretch;
    justify-content:stretch;
    width:100%;
    max-width:100%;
    margin:0;
    gap:0;
}
.login-side-brand{
    flex:1 1 50%;
    min-width:0;
    display:flex;
    align-items:center;
    justify-content:center;
    padding:clamp(20px, 4vw, 48px) clamp(16px, 3vw, 40px);
    z-index:2;
}
.login-side-brand--slot{
    flex:1 1 50%;
    min-height:0;
    align-self:stretch;
}
.login-page-divider{
    flex:0 0 1px;
    width:1px;
    min-height:0;
    align-self:stretch;
    background:linear-gradient(
        180deg,
        transparent 2%,
        rgba(255,255,255,.04) 18%,
        color-mix(in srgb, var(--border) 85%, transparent) 50%,
        rgba(255,255,255,.04) 82%,
        transparent 98%
    );
    opacity:.75;
    box-shadow:0 0 20px color-mix(in srgb, var(--accent) 12%, transparent);
}
[data-theme="light"] .login-page-divider{
    background:linear-gradient(
        180deg,
        transparent 2%,
        rgba(0,0,0,.03) 18%,
        color-mix(in srgb, var(--border) 90%, transparent) 50%,
        rgba(0,0,0,.03) 82%,
        transparent 98%
    );
    box-shadow:0 0 16px color-mix(in srgb, var(--accent) 8%, transparent);
}
.login-side-logo{
    display:block;
    width:auto;
    height:auto;
    max-width:min(86.4%, 42.24vw);
    max-height:min(81.6vh, 787px);
    object-fit:contain;
    object-position:center;
    filter:drop-shadow(0 8px 40px rgba(0,0,0,.4)) drop-shadow(0 0 48px var(--accent-bg));
}
.login-main-column{
    flex:1 1 50%;
    min-width:0;
    min-height:0;
    display:flex;
    flex-direction:column;
    align-items:center;
    justify-content:center;
    overflow:hidden;
    padding:clamp(12px, 2.5vw, 32px) clamp(16px, 3vw, 48px);
}
.login-main-inner{
    width:100%;
    max-width:440px;
    max-height:100%;
    overflow:hidden;
    display:flex;
    flex-direction:column;
    align-items:stretch;
    justify-content:center;
}
body::before{
    content:'';
    position:fixed;
    inset:0;
    background:
        radial-gradient(ellipse 120% 80% at 50% -30%, var(--login-radial-1), transparent 50%),
        radial-gradient(ellipse 80% 60% at 100% 50%, var(--login-radial-2), transparent 45%),
        radial-gradient(ellipse 70% 50% at 0% 80%, var(--login-radial-3), transparent 40%);
    pointer-events:none;
    z-index:0;
}
body::after{
    content:'';
    position:fixed;
    inset:0;
    background-image:
        linear-gradient(var(--login-grid-line) 1px, transparent 1px),
        linear-gradient(90deg, var(--login-grid-line) 1px, transparent 1px);
    background-size:80px 80px;
    pointer-events:none;
    z-index:0;
    opacity:.85;
}
.login-orb{
    position:fixed;
    border-radius:50%;
    filter:blur(80px);
    opacity:.4;
    pointer-events:none;
    z-index:0;
}
.login-orb-1{width:400px;height:400px;background:var(--login-orb-1);top:-100px;left:-100px;}
.login-orb-2{width:300px;height:300px;background:var(--login-orb-2);bottom:-80px;right:-80px;}
.login-orb-3{width:200px;height:200px;background:var(--login-orb-3);top:50%;left:10%;}
.login-top-actions{
    position:fixed;
    top:16px;
    right:16px;
    z-index:100;
    display:flex;
    align-items:center;
    gap:10px;
    flex-wrap:wrap;
    justify-content:flex-end;
    max-width:calc(100vw - 32px);
    transition:opacity .5s cubic-bezier(0.4,0,0.2,1) .12s;
}
.system-status{
    display:inline-flex;
    align-items:center;
    gap:8px;
    font-family:'Plus Jakarta Sans',system-ui,sans-serif;
    font-size:12px;
    font-weight:600;
    letter-spacing:0;
    padding:8px 14px;
    border-radius:10px;
    border:1px solid var(--border);
    background:var(--surface);
    color:var(--text);
    white-space:nowrap;
    line-height:1.2;
}
.system-status .label{opacity:.92;}
.system-status .dot{width:8px;height:8px;border-radius:50%;flex-shrink:0;}
.system-status.online .dot{background:var(--green);box-shadow:0 0 10px var(--green);}
.system-status.local .dot{background:var(--amber);box-shadow:0 0 10px var(--amber);}
.system-status.offline .dot{background:var(--red);box-shadow:0 0 8px var(--red);}
.login-theme-btn{width:40px;height:40px;border-radius:10px;border:1px solid var(--border);background:var(--surface);color:var(--muted);cursor:pointer;display:flex;align-items:center;justify-content:center;transition:all .2s;}
.login-theme-btn:hover{border-color:var(--accent);color:var(--accent);}
[data-theme="light"] .login-theme-btn .icon-sun{display:none;}
[data-theme="light"] .login-theme-btn .icon-moon{display:block;}
[data-theme="dark"] .login-theme-btn .icon-sun{display:block;}
[data-theme="dark"] .login-theme-btn .icon-moon{display:none;}
.login-wrap{
    width:100%;
    max-width:420px;
    position:relative;
    z-index:2;
    flex-shrink:1;
    min-height:0;
    opacity:0;
    transform:translateY(20px);
    animation:loginEntrance .85s cubic-bezier(0.16,1,0.3,1) .08s forwards;
}
.login-wrap::before{
    content:'';
    position:absolute;
    left:50%;
    top:45%;
    transform:translate(-50%,-50%);
    width:min(520px,140vw);
    height:min(640px,120vh);
    background:radial-gradient(ellipse at 50% 45%, var(--login-card-glow), transparent 68%);
    pointer-events:none;
    z-index:-1;
}
@keyframes loginEntrance{
    to{opacity:1;transform:translateY(0);}
}
@keyframes logoFloat{
    0%,100%{transform:translateY(0);}
    50%{transform:translateY(-5px);}
}
@keyframes loginHeadlineBounce{
    0%,100%{transform:translateY(0);}
    50%{transform:translateY(-6px);}
}
@media (prefers-reduced-motion:reduce){
    .login-wrap{animation:none;opacity:1;transform:none;}
    .login-brand-wordmark,.login-logo-sub--bounce{animation:none!important;}
    .btn-login{transition:opacity .2s,box-shadow .2s;}
    .login-intro-overlay{display:none!important;}
    html.login-intro-pending .login-wrap{opacity:1;transform:none;}
}
/* Intro video → login (mobile / tablet: dvh, safe-area, touch targets, letterbox in portrait) */
.login-intro-overlay{
    display:none;
    position:fixed;
    inset:0;
    width:100%;
    height:100%;
    min-height:100vh;
    min-height:100dvh;
    min-height:-webkit-fill-available;
    z-index:10000050;
    flex-direction:column;
    align-items:stretch;
    justify-content:stretch;
    background:#000;
    opacity:1;
    transition:opacity .65s cubic-bezier(0.4,0,0.2,1),visibility .65s;
    touch-action:none;
    -webkit-tap-highlight-color:transparent;
}
html.login-intro-pending .login-intro-overlay{display:flex;}
.login-intro-overlay.is-done{
    opacity:0;
    visibility:hidden;
    pointer-events:none;
}
.login-intro-video-shell{
    flex:1 1 auto;
    min-height:0;
    width:100%;
    display:flex;
    align-items:center;
    justify-content:center;
    position:relative;
    background:#000;
}
.login-intro-overlay video{
    width:100%;
    height:100%;
    max-width:100%;
    max-height:100%;
    object-fit:cover;
    object-position:center;
}
/* Portrait phones / tablets: show full frame (letterboxing) so content isn’t cropped */
@media (orientation:portrait){
    .login-intro-overlay video{
        object-fit:contain;
    }
}
@media (orientation:landscape){
    .login-intro-overlay video{
        object-fit:cover;
    }
}
.login-intro-skip{
    position:absolute;
    bottom:max(20px, env(safe-area-inset-bottom, 0px));
    right:max(20px, env(safe-area-inset-right, 0px));
    left:auto;
    z-index:2;
    font-family:'Plus Jakarta Sans',system-ui,sans-serif;
    font-size:.8125rem;
    font-weight:600;
    letter-spacing:.06em;
    text-transform:uppercase;
    padding:10px 18px;
    min-height:44px;
    min-width:44px;
    border-radius:10px;
    border:1px solid rgba(255,255,255,.35);
    background:rgba(0,0,0,.45);
    color:rgba(255,255,255,.92);
    cursor:pointer;
    backdrop-filter:blur(10px);
    -webkit-backdrop-filter:blur(10px);
    transition:border-color .2s,background .2s,color .2s,transform .2s;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    box-sizing:border-box;
}
@media (hover:none) and (pointer:coarse){
    .login-intro-skip{
        padding:12px 22px;
        bottom:max(16px, env(safe-area-inset-bottom, 0px));
        right:max(12px, env(safe-area-inset-right, 0px));
    }
}
.login-intro-skip:hover{
    border-color:rgba(255,238,50,.55);
    color:#fff;
    background:rgba(255,238,50,.12);
}
.login-intro-skip:focus-visible{outline:2px solid var(--accent);outline-offset:2px;}
html.login-intro-pending .login-top-actions{opacity:0;pointer-events:none;transition:opacity .4s ease .2s;}
html.login-intro-pending .login-wrap{
    opacity:0;
    transform:translateY(28px);
    animation:none;
}
.login-wrap.login-post-intro{
    animation:loginAfterIntro .9s cubic-bezier(0.16,1,0.3,1) forwards;
}
@keyframes loginAfterIntro{
    from{opacity:0;transform:translateY(28px);}
    to{opacity:1;transform:translateY(0);}
}
.login-brand{
    text-align:center;
    margin-bottom:clamp(8px, 1.8vh, 14px);
}
.login-brand-wordmark{
    font-size:clamp(1.35rem, 3.2vw, 1.65rem);
    font-weight:800;
    color:var(--text);
    letter-spacing:-.03em;
    line-height:1.15;
    margin:0 0 .2rem;
    text-shadow:0 2px 24px var(--accent-bg);
    animation:loginHeadlineBounce 4.5s ease-in-out infinite;
    transition:transform .35s cubic-bezier(0.34,1.56,0.64,1);
}
.login-brand-wordmark:hover{transform:scale(1.02);}
.login-logo-sub{
    font-size:10px;
    color:var(--muted);
    letter-spacing:.14em;
    text-transform:uppercase;
    font-weight:600;
    line-height:1.35;
    margin:0;
}
.login-logo-sub--bounce{
    display:block;
    animation:loginHeadlineBounce 4.5s ease-in-out infinite;
    animation-delay:.18s;
}
.login-card{
    background:var(--login-card-surface);
    backdrop-filter:blur(16px);
    -webkit-backdrop-filter:blur(16px);
    border:1px solid var(--border);
    border-radius:18px;
    padding:clamp(1rem, 2.2vh, 1.35rem) clamp(1.1rem, 2.5vw, 1.5rem) clamp(1rem, 2vh, 1.25rem);
    box-shadow:
        0 25px 80px rgba(0,0,0,.18),
        0 0 0 1px rgba(255,255,255,.06) inset,
        inset 0 1px 0 rgba(255,255,255,.08);
    transition:border-color .35s ease, box-shadow .35s ease;
    position:relative;
    overflow:hidden;
}
.login-card::before{
    content:'';
    position:absolute;
    top:0;left:0;right:0;
    height:3px;
    background:linear-gradient(90deg,var(--accent-secondary),var(--accent));
    opacity:.95;
}
.login-card::after{
    content:'';
    position:absolute;
    inset:0;
    border-radius:inherit;
    padding:1px;
    background:linear-gradient(145deg,rgba(255,238,50,.12),transparent 42%,transparent 58%,rgba(255,255,255,.06));
    -webkit-mask:linear-gradient(#fff 0 0) content-box,linear-gradient(#fff 0 0);
    mask:linear-gradient(#fff 0 0) content-box,linear-gradient(#fff 0 0);
    -webkit-mask-composite:xor;
    mask-composite:exclude;
    pointer-events:none;
}
[data-theme="light"] .login-card::after{
    background:linear-gradient(145deg,rgba(99,173,242,.15),transparent 45%,transparent 55%,rgba(255,255,255,.35));
}
.login-card:hover{
    border-color:var(--accent-border);
    box-shadow:
        0 30px 90px rgba(0,0,0,.22),
        0 0 48px var(--accent-bg),
        0 0 0 1px rgba(255,255,255,.06) inset,
        inset 0 1px 0 rgba(255,255,255,.1);
}
.login-card.scan-username .version-badge,
.login-card.scan-username .division-dots .div-dot{
    border-color:var(--accent-border);
    box-shadow:0 0 12px var(--accent-bg);
}
.login-card__header{
    margin-bottom:clamp(.65rem, 1.6vh, 1rem);
    text-align:center;
}
.version-badge{
    display:inline-block;
    font-family:'JetBrains Mono',ui-monospace,monospace;
    background:var(--accent-bg);
    border:1px solid var(--accent-border);
    color:var(--accent);
    font-size:9px;
    font-weight:600;
    padding:5px 10px;
    border-radius:6px;
    margin-bottom:clamp(.45rem, 1.2vh, .65rem);
    letter-spacing:.04em;
    line-height:1;
    transition:box-shadow .3s ease,border-color .3s ease;
}
.login-title{
    font-size:clamp(1.2rem,2.5vw,1.45rem);
    font-weight:700;
    color:var(--text);
    margin:0 0 .35rem;
    letter-spacing:-.02em;
    line-height:1.2;
}
.login-sub{
    font-size:.9375rem;
    color:var(--muted);
    margin:0 auto;
    line-height:1.55;
    max-width:26rem;
}
.error-box{
    display:none;
    background:rgba(220,38,38,.1);
    border:1px solid rgba(220,38,38,.35);
    border-radius:10px;
    padding:.6rem .75rem;
    font-size:.75rem;
    color:var(--red);
    margin:0 0 .65rem;
    line-height:1.45;
}
.error-box.is-visible{display:block;animation:shake .5s ease;}
.error-box.has-server-error{display:block;}
@keyframes shake{
    0%,100%{transform:translateX(0);}
    20%{transform:translateX(-8px);}
    40%{transform:translateX(8px);}
    60%{transform:translateX(-5px);}
    80%{transform:translateX(5px);}
}
#loginForm{margin-top:0;}
.form-group{margin-bottom:.65rem;}
.form-label{
    display:block;
    font-family:'Plus Jakarta Sans',system-ui,sans-serif;
    font-size:.6875rem;
    font-weight:600;
    color:var(--login-label-color);
    text-transform:uppercase;
    letter-spacing:.08em;
    margin-bottom:.375rem;
    line-height:1.3;
}
.form-input{
    width:100%;
    min-height:44px;
    background:var(--surface2);
    border:1px solid var(--border);
    border-radius:10px;
    padding:.8125rem 1rem;
    font-size:16px;
    color:var(--text);
    font-family:'Plus Jakarta Sans',system-ui,sans-serif;
    outline:none;
    transition:border-color .25s ease, box-shadow .35s ease;
    line-height:1.4;
}
.form-input:hover{border-color:rgba(255,255,255,.12);}
.form-input:focus{
    border-color:var(--accent);
    box-shadow:0 0 0 3px var(--accent-bg);
    animation:inputFocusGlow .6s ease;
}
@keyframes inputFocusGlow{
    0%{box-shadow:0 0 0 0 var(--accent-bg);}
    100%{box-shadow:0 0 0 3px var(--accent-bg);}
}
.form-input:focus-visible{outline:2px solid var(--accent);outline-offset:2px;}
.form-input::placeholder{color:var(--muted);}
.form-input.input-valid{
    border-color:rgba(5,150,105,.45);
    box-shadow:0 0 0 1px rgba(34,197,94,.25),0 0 20px rgba(34,197,94,.12);
}
.form-input.input-invalid{
    border-color:rgba(220,38,38,.55);
    box-shadow:0 0 0 1px rgba(239,68,68,.3),0 0 18px rgba(239,68,68,.12);
}
.password-wrap{position:relative;}
.password-wrap .form-input{padding-right:52px;}
.toggle-password{
    position:absolute;
    right:8px;
    top:50%;
    transform:translateY(-50%);
    width:40px;
    height:40px;
    border:none;
    border-radius:10px;
    background:transparent;
    color:var(--muted);
    cursor:pointer;
    display:flex;
    align-items:center;
    justify-content:center;
    transition:color .2s,background .2s;
}
.toggle-password:hover{color:var(--accent);background:var(--accent-bg);}
.toggle-password[aria-pressed="true"]{color:var(--accent);}
.login-options{
    display:flex;
    flex-direction:column;
    align-items:stretch;
    gap:.28rem;
    margin:.1rem 0 .35rem;
}
.login-options label{
    display:flex;
    align-items:flex-start;
    gap:.55rem;
    width:100%;
    max-width:100%;
    font-size:.75rem;
    font-weight:500;
    color:var(--text);
    cursor:pointer;
    user-select:none;
    line-height:1.45;
}
/* Custom checkboxes — match form inputs + accent (not default OS white boxes) */
.login-options input[type="checkbox"]{
    appearance:none;
    -webkit-appearance:none;
    width:20px;
    height:20px;
    min-width:20px;
    margin:2px 0 0 0;
    flex-shrink:0;
    border-radius:6px;
    border:1px solid var(--border);
    background:var(--surface2);
    cursor:pointer;
    transition:border-color .2s ease,background .2s ease,box-shadow .2s ease;
    box-shadow:0 1px 0 rgba(0,0,0,.04);
}
.login-options input[type="checkbox"]:hover{
    border-color:var(--accent-border);
    background:var(--surface);
}
.login-options input[type="checkbox"]:focus{
    outline:none;
}
.login-options input[type="checkbox"]:focus-visible{
    outline:2px solid var(--accent);
    outline-offset:2px;
    border-color:var(--accent);
}
/* Dark theme: yellow fill + dark check */
.login-options input[type="checkbox"]:checked{
    background-color:var(--accent);
    border-color:var(--accent);
    background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23202020' stroke-width='2.6' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M20 6L9 17l-5-5'/%3E%3C/svg%3E");
    background-size:13px;
    background-position:center;
    background-repeat:no-repeat;
    box-shadow:0 0 0 1px rgba(255,238,50,.25);
}
/* Light theme: blue fill + white check */
[data-theme="light"] .login-options input[type="checkbox"]:checked{
    background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23ffffff' stroke-width='2.6' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M20 6L9 17l-5-5'/%3E%3C/svg%3E");
    box-shadow:0 0 0 1px rgba(99,173,242,.35);
}
.login-forgot-wrap{text-align:right;margin-top:.45rem;}
.login-forgot-link{
    display:inline-block;
    font-size:.8125rem;
    font-weight:600;
    color:var(--accent);
    text-decoration:none;
    letter-spacing:.01em;
    line-height:1.4;
}
.login-forgot-link:hover{text-decoration:underline;text-underline-offset:3px;}
.btn-login{
    width:100%;
    min-height:44px;
    background:linear-gradient(135deg,var(--accent-secondary) 0%,var(--accent) 50%,var(--accent-secondary) 100%);
    background-size:200% 200%;
    color:var(--on-accent);
    border:none;
    border-radius:10px;
    padding:.875rem 1rem;
    font-size:.9375rem;
    font-weight:700;
    font-family:'Plus Jakarta Sans',system-ui,sans-serif;
    letter-spacing:.01em;
    cursor:pointer;
    transition:transform .25s ease, box-shadow .3s ease, background-position .45s ease;
    margin-top:.45rem;
    box-shadow:
        0 4px 24px var(--accent-bg),
        0 0 28px rgba(255,238,50,.18);
}
[data-theme="light"] .btn-login{
    box-shadow:0 4px 24px var(--accent-bg),0 0 24px rgba(99,173,242,.2);
}
.btn-login:hover{
    transform:translateY(-2px);
    background-position:100% 50%;
    box-shadow:0 12px 36px var(--accent-border),0 0 40px rgba(255,238,50,.22);
}
[data-theme="light"] .btn-login:hover{
    box-shadow:0 12px 36px var(--accent-border),0 0 36px rgba(99,173,242,.25);
}
.btn-login:active{transform:translateY(0);}
.btn-login:focus-visible{outline:2px solid var(--accent);outline-offset:2px;}
.btn-login:disabled{opacity:.88;cursor:not-allowed;transform:none;}
.btn-login.loading{
    pointer-events:none;
}
.btn-login.loading .btn-text-inline::after{
    content:'';
    display:inline-block;
    width:16px;
    height:16px;
    margin-left:10px;
    border:2px solid rgba(255,255,255,.35);
    border-top-color:var(--on-accent);
    border-radius:50%;
    animation:spin .7s linear infinite;
    vertical-align:middle;
}
@keyframes spin{to{transform:rotate(360deg);}}
.division-section{
    margin-top:clamp(.55rem, 1.4vh, .85rem);
    padding-top:clamp(.45rem, 1.2vh, .65rem);
    border-top:1px solid var(--border);
}
.division-dots{
    display:flex;
    justify-content:center;
    flex-wrap:wrap;
    gap:.5rem;
}
.div-dot{
    font-family:'JetBrains Mono',ui-monospace,monospace;
    font-size:10px;
    font-weight:600;
    padding:.5rem .75rem;
    border-radius:8px;
    letter-spacing:.04em;
    line-height:1.2;
    cursor:default;
    transition:box-shadow .3s ease,border-color .3s ease;
}
.dot-gc{background:rgba(99,173,242,.15);color:var(--accent);border:1px solid rgba(99,173,242,.35);}
.dot-cp{background:rgba(130,160,188,.2);color:var(--accent-secondary);border:1px solid rgba(130,160,188,.35);}
.dot-dc{background:rgba(5,150,105,.15);color:var(--green);border:1px solid rgba(5,150,105,.35);}
.dot-au{background:rgba(84,94,117,.15);color:var(--muted);border:1px solid rgba(84,94,117,.25);}
[data-theme="dark"] .dot-gc{background:rgba(255,238,50,.08);border-color:rgba(255,238,50,.25);}
.login-footer{
    text-align:center;
    margin-top:clamp(.45rem, 1.2vh, .65rem);
    padding:0 8px;
    font-size:.75rem;
    color:var(--muted);
    letter-spacing:0;
    line-height:1.55;
}
.login-footer__brand{
    font-weight:600;
    color:var(--text);
    font-size:.8125rem;
    letter-spacing:-.01em;
    margin:0 0 .12rem;
    line-height:1.3;
}
.login-footer__tagline{margin:0 0 .2rem;line-height:1.4;white-space:nowrap;}
.login-footer__meta{
    margin:0;
    font-size:.6875rem;
    color:var(--muted);
    line-height:1.45;
}
.login-footer__trust{
    font-family:'JetBrains Mono',ui-monospace,monospace;
    font-size:9px;
    font-weight:500;
    opacity:.88;
    margin:.4rem 0 0;
    line-height:1.45;
    letter-spacing:0;
}
.login-success-overlay{
    position:fixed;
    inset:0;
    z-index:9998;
    background:var(--bg);
    opacity:0;
    pointer-events:none;
    transition:opacity .55s ease;
}
.login-success-overlay.is-visible{
    opacity:1;
    pointer-events:auto;
}
.login-utc{
    font-family:'JetBrains Mono',ui-monospace,monospace;
    font-size:9px;
    font-weight:500;
    color:var(--muted);
    text-align:center;
    margin-top:clamp(.4rem, 1.1vh, .55rem);
    padding-top:clamp(.35rem, 1vh, .5rem);
    border-top:1px solid var(--border);
    letter-spacing:0;
    font-variant-numeric:tabular-nums;
    line-height:1.45;
}
.login-utc-row{display:block;text-align:center;}
.login-utc-row + .login-utc-row{margin-top:.25rem;}
.login-utc-ref{opacity:.85;font-size:8px;font-weight:400;}
@media (max-width:640px){
    .login-footer__tagline{white-space:normal;}
}
@media (max-height:700px){
    .login-brand{margin-bottom:6px;}
    .login-card{padding:.85rem 1.1rem .75rem;}
    .form-group{margin-bottom:.5rem;}
    .division-section{margin-top:.4rem;padding-top:.35rem;}
    .login-side-logo{
        max-height:min(49.92vh, 403px);
        max-width:min(86.4%, 44.16vw);
        min-width:0;
    }
}
@media (max-width:900px){
    .login-page{flex-direction:column;align-items:stretch;gap:0;}
    .login-side-brand{
        flex:0 0 auto;
        order:0;
        min-height:min(28vh, 220px);
        padding:clamp(12px, 3vw, 24px) 16px;
        width:100%;
    }
    .login-side-brand--slot{min-height:min(20vh, 120px);}
    .login-page-divider{
        flex:0 0 1px;
        width:100%;
        height:1px;
        min-height:1px;
        align-self:stretch;
        background:linear-gradient(
            90deg,
            transparent 2%,
            rgba(255,255,255,.04) 18%,
            color-mix(in srgb, var(--border) 85%, transparent) 50%,
            rgba(255,255,255,.04) 82%,
            transparent 98%
        );
    }
    [data-theme="light"] .login-page-divider{
        background:linear-gradient(
            90deg,
            transparent 2%,
            rgba(0,0,0,.03) 18%,
            color-mix(in srgb, var(--border) 90%, transparent) 50%,
            rgba(0,0,0,.03) 82%,
            transparent 98%
        );
    }
    .login-side-logo{
        max-height:min(40.32vh, 336px);
        max-width:min(154.56%, 605px);
        min-width:0;
    }
    .login-main-column{
        flex:1 1 auto;
        width:100%;
        min-height:0;
    }
}
</style>
</head>
<body class="login-body">
<script>
(function(){
    try {
        if (sessionStorage.getItem('sst_login_intro_done') === '1') return;
    } catch (e) {}
    if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        document.documentElement.classList.add('login-intro-pending');
    }
})();
</script>
<div id="loginIntroOverlay" class="login-intro-overlay" aria-hidden="true" role="dialog" aria-label="Intro video">
    <div class="login-intro-video-shell">
        <video id="loginIntroVideo" class="login-intro-video" playsinline webkit-playsinline muted preload="none" disablePictureInPicture></video>
    </div>
    <button type="button" class="login-intro-skip" id="loginIntroSkip">Skip</button>
</div>
<div id="loginSuccessOverlay" class="login-success-overlay" aria-hidden="true"></div>
<script src="{{ asset('assets/js/preloader.js') }}"></script>
<script>
(function run(){
    if (document.documentElement.classList.contains('login-intro-pending')) return;
    if (window.SSTPreloader) {
        window.SSTPreloader.run({ showOnFirstOnly: false, text: 'SST Ventures OS' });
    } else {
        setTimeout(run, 20);
    }
})();
</script>
<script>
window.SST_LOGIN_INTRO = @json(['webm' => $loginIntroVideoWeb, 'mp4' => $loginIntroVideoMp4], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
</script>
<div class="login-top-actions">
    <div id="systemStatus" class="system-status offline" role="status"><span class="dot" aria-hidden="true"></span><span class="label">Checking…</span></div>
    <button type="button" class="login-theme-btn sst-magnetic" id="loginThemeBtn" aria-label="Toggle theme" onclick="var t=document.documentElement.getAttribute('data-theme')==='light'?'dark':'light';document.documentElement.setAttribute('data-theme',t);localStorage.setItem('sst-theme',t);location.reload();">
        <svg class="icon-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>
        <svg class="icon-moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
    </button>
</div>
<div class="login-orb login-orb-1"></div>
<div class="login-orb login-orb-2"></div>
<div class="login-orb login-orb-3"></div>
<div class="login-page">
    {{-- Transparent side logo: place login-side-logo.png | .webp | .jpg | .jpeg in assets/img/ (FlowChat-style drop-in). --}}
    <aside class="login-side-brand{{ $loginSideLogo === null ? ' login-side-brand--slot' : '' }}" aria-label="Brand logo">
        @if ($loginSideLogo !== null)
        <img src="{{ $loginSideLogo }}" alt="" class="login-side-logo" width="720" height="480" decoding="async">
        @endif
    </aside>
    <div class="login-page-divider" aria-hidden="true"></div>
    <div class="login-main-column">
    <div class="login-main-inner">
<div class="login-wrap">

    <div class="login-brand">
        <p class="login-brand-wordmark">SST Ventures</p>
        <p class="login-logo-sub login-logo-sub--bounce">Business Operating System</p>
    </div>

    <div class="login-card sst-dir-hover" id="loginCard">
        <header class="login-card__header">
            <span class="version-badge">PROTOTYPE v1.0</span>
            <h1 class="login-title">Welcome back</h1>
            <p class="login-sub">Sign in to your account to continue</p>
        </header>

        <div id="loginErrorBox" class="error-box{{ $error !== '' ? ' has-server-error is-visible' : '' }}">
            {{ $error !== '' ? $error : '' }}
        </div>

        {{-- Relative /login so POST always matches the same host:port as this page (APP_URL alone breaks php artisan serve on :8000). --}}
        <form method="POST" action="/login" id="loginForm" novalidate>
            @csrf
            <div class="form-group" id="groupUsername">
                <label class="form-label" for="loginUsername">Username</label>
                <input
                    type="text"
                    name="username"
                    id="loginUsername"
                    class="form-input"
                    placeholder="Enter your username"
                    autocomplete="username"
                    value="{{ old('username') }}"
                    required
                >
            </div>
            <div class="form-group">
                <label class="form-label" for="loginPassword">Password</label>
                <div class="password-wrap">
                    <input
                        type="password"
                        name="password"
                        id="loginPassword"
                        class="form-input"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                    >
                    <button type="button" class="toggle-password" id="togglePassword" aria-label="Show password" aria-pressed="false" title="Show password">
                        <svg class="eye-open" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        <svg class="eye-off" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display:none"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                    </button>
                </div>
            </div>
            <div class="login-options">
                <label><input type="checkbox" name="remember_me" id="rememberMe" value="1"> Remember me on this device</label>
                <label><input type="checkbox" name="trusted_device" id="trustedDevice" value="1"> Mark as trusted device</label>
            </div>
            <button type="submit" class="btn-login sst-magnetic" id="loginBtn"><span class="btn-text-inline">Sign In</span></button>
            <div class="login-forgot-wrap">
                <a href="forgot_password.php" class="login-forgot-link">Forgot password?</a>
            </div>
        </form>

        <div class="division-section">
            <div class="division-dots" role="list">
                <span class="div-dot dot-gc" role="listitem" title="GC — Greenchip admin &amp; CCTV / GC workflows">GC</span>
                <span class="div-dot dot-cp" role="listitem" title="CP — Printing (wedding, other printing, CP calculators)">CP</span>
                <span class="div-dot dot-dc" role="listitem" title="DC — Dispatch &amp; normal invoicing">DC</span>
                <span class="div-dot dot-au" role="listitem" title="AU — Accounts / admin utilities">AU</span>
            </div>
        </div>
        <div class="login-utc" id="loginUtc" aria-live="polite">
            <span class="login-utc-row" id="loginOfficeTime"></span>
            <span class="login-utc-row login-utc-ref" id="loginUtcTime"></span>
        </div>
    </div>

    <footer class="login-footer">
        <p class="login-footer__brand">Powered by FlowOS</p>
        <p class="login-footer__tagline">Everything. In One Flow.</p>
        <p class="login-footer__meta">V.1.1 © 2026 FlowOS Product</p>
        <p class="login-footer__trust">Secure login · Session encrypted (HTTPS recommended)</p>
    </footer>

</div>
    </div>
    </div>
</div>
<script>
(function(){
    var form = document.getElementById('loginForm');
    var btn = document.getElementById('loginBtn');
    var btnLabel = btn ? btn.querySelector('.btn-text-inline') : null;
    var errBox = document.getElementById('loginErrorBox');
    var userIn = document.getElementById('loginUsername');
    var passIn = document.getElementById('loginPassword');
    var card = document.getElementById('loginCard');
    var togglePw = document.getElementById('togglePassword');
    var overlay = document.getElementById('loginSuccessOverlay');
    var statusEl = document.getElementById('systemStatus');
    var officeEl = document.getElementById('loginOfficeTime');
    var utcEl = document.getElementById('loginUtcTime');
    var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function userOk(v) {
        v = (v || '').trim();
        return v.length >= 2 && /^[a-zA-Z0-9_.@-]+$/.test(v);
    }
    function passOk(v) {
        return (v || '').length >= 8;
    }
    function refreshInputStates() {
        if (!userIn || !passIn) return;
        ['input-invalid','input-valid'].forEach(function(c){ userIn.classList.remove(c); passIn.classList.remove(c); });
        var u = userIn.value;
        var p = passIn.value;
        if (u.length > 0) userIn.classList.add(userOk(u) ? 'input-valid' : 'input-invalid');
        if (p.length > 0) passIn.classList.add(passOk(p) ? 'input-valid' : 'input-invalid');
    }
    if (userIn) userIn.addEventListener('input', refreshInputStates);
    if (passIn) passIn.addEventListener('input', refreshInputStates);
    if (userIn) {
        userIn.addEventListener('focus', function(){ if (card) card.classList.add('scan-username'); });
        userIn.addEventListener('blur', function(){ if (card) card.classList.remove('scan-username'); });
    }
    refreshInputStates();

    if (togglePw && passIn) {
        var eyeOpen = togglePw.querySelector('.eye-open');
        var eyeOff = togglePw.querySelector('.eye-off');
        togglePw.addEventListener('click', function() {
            var show = passIn.type === 'password';
            passIn.type = show ? 'text' : 'password';
            togglePw.setAttribute('aria-pressed', show ? 'true' : 'false');
            togglePw.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            togglePw.title = show ? 'Hide password' : 'Show password';
            if (eyeOpen) eyeOpen.style.display = show ? 'none' : '';
            if (eyeOff) eyeOff.style.display = show ? '' : 'none';
        });
    }

    function showError(msg) {
        if (!errBox) return;
        errBox.textContent = msg;
        errBox.classList.add('is-visible');
        errBox.classList.remove('has-server-error');
        void errBox.offsetWidth;
        errBox.classList.add('is-visible');
    }
    function clearError() {
        if (!errBox) return;
        errBox.textContent = '';
        errBox.classList.remove('is-visible', 'has-server-error');
    }

    var healthUrl = @json(url('/api/health'));
    function setStatus(mode, text) {
        if (!statusEl) return;
        statusEl.className = 'system-status ' + mode;
        var lab = statusEl.querySelector('.label');
        if (lab) lab.textContent = text;
    }
    function pingHealth() {
        if (!navigator.onLine) {
            setStatus('offline', 'Offline');
            return;
        }
        fetch(healthUrl, { cache: 'no-store', credentials: 'same-origin' })
            .then(function(r){ return r.json().catch(function(){ return {}; }); })
            .then(function(j){
                if (j && j.database === true) setStatus('online', 'Online');
                else setStatus('local', 'Local mode');
            })
            .catch(function(){ setStatus('local', 'Local mode'); });
    }
    pingHealth();
    setInterval(pingHealth, 30000);
    window.addEventListener('online', pingHealth);
    window.addEventListener('offline', function(){ setStatus('offline', 'Offline'); });

    var officeTz = (typeof window.SST_DEFAULT_TZ === 'string' && window.SST_DEFAULT_TZ) ? window.SST_DEFAULT_TZ : 'Asia/Kolkata';
    function formatInTimeZone(d, tz) {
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
                hour12: false
            }).format(d);
        } catch (e) {
            return d.toLocaleString(undefined, { hour12: false });
        }
    }
    function tickClocks() {
        if (!officeEl || !utcEl) return;
        try {
            var now = new Date();
            officeEl.textContent = 'Office · ' + formatInTimeZone(now, officeTz) + ' · ' + officeTz;
            utcEl.textContent = 'UTC · ' + now.toISOString().replace('T', ' ').slice(0, 19);
        } catch (e) {
            officeEl.textContent = '';
            utcEl.textContent = '';
        }
    }
    tickClocks();
    setInterval(tickClocks, 1000);

    if (form && btn && btnLabel && window.fetch) {
        form.addEventListener('submit', function(ev) {
            ev.preventDefault();
            clearError();
            refreshInputStates();
            var fd = new FormData(form);
            fd.set('ajax', '1');
            btn.classList.add('loading');
            btn.disabled = true;
            btnLabel.textContent = 'Signing in…';
            var postUrl = form.getAttribute('action');
            if (!postUrl) postUrl = window.location.href;
            fetch(postUrl, {
                method: 'POST',
                body: fd,
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            })
            .then(async function(r){
                var text = await r.text();
                var data = {};
                if (text) {
                    try { data = JSON.parse(text); } catch (e) { data = {}; }
                }
                if (data && data.message && !data.error) {
                    data.error = data.message;
                }
                if (data && data.errors && typeof data.errors === 'object') {
                    var first = Object.keys(data.errors)[0];
                    if (first && data.errors[first] && data.errors[first][0]) {
                        data.error = data.error || data.errors[first][0];
                    }
                }
                if (!r.ok) {
                    if (r.status === 419) {
                        data.error = data.error || 'Session expired. Refresh the page and try again.';
                    } else if (r.status >= 500) {
                        data.error = data.error || 'Server error. Try again.';
                    } else if (!data.error) {
                        data.error = 'Request failed (' + r.status + ').';
                    }
                }
                return data;
            })
            .then(function(data){
                if (data && data.ok && data.redirect) {
                    if (overlay && !reduceMotion) {
                        overlay.setAttribute('aria-hidden', 'false');
                        overlay.classList.add('is-visible');
                        setTimeout(function(){ window.location.href = data.redirect; }, 480);
                    } else {
                        window.location.href = data.redirect;
                    }
                    return;
                }
                var msg = (data && data.error) ? data.error : 'Invalid credentials.';
                showError(msg);
                btn.classList.remove('loading');
                btn.disabled = false;
                btnLabel.textContent = 'Sign In';
            })
            .catch(function(){
                showError('Network error. Try again.');
                btn.classList.remove('loading');
                btn.disabled = false;
                btnLabel.textContent = 'Sign In';
            });
        });
    }
})();
</script>
<script>
(function(){
    var pending = document.documentElement.classList.contains('login-intro-pending');
    var overlay = document.getElementById('loginIntroOverlay');
    var video = document.getElementById('loginIntroVideo');
    var skipBtn = document.getElementById('loginIntroSkip');
    if (!overlay) return;

    if (!pending) {
        overlay.remove();
        return;
    }

    overlay.setAttribute('aria-hidden', 'false');
    var finished = false;
    function finishIntro() {
        if (finished) return;
        finished = true;
        try { sessionStorage.setItem('sst_login_intro_done', '1'); } catch (e) {}
        document.documentElement.classList.remove('login-intro-pending');
        var wrap = document.querySelector('.login-wrap');
        if (wrap) wrap.classList.add('login-post-intro');
        overlay.classList.add('is-done');
        overlay.setAttribute('aria-hidden', 'true');
        if (video) {
            try { video.pause(); } catch (e) {}
        }
        setTimeout(function() {
            if (overlay.parentNode) overlay.remove();
            var userIn = document.getElementById('loginUsername');
            if (userIn && document.body.contains(userIn)) userIn.focus({ preventScroll: true });
        }, 720);
    }

    if (skipBtn) skipBtn.addEventListener('click', finishIntro);

    var cfg = window.SST_LOGIN_INTRO || {};
    var hasWebm = cfg.webm && String(cfg.webm).length > 0;
    var hasMp4 = cfg.mp4 && String(cfg.mp4).length > 0;
    if (video && (hasWebm || hasMp4)) {
        try {
            video.setAttribute('playsinline', '');
            video.setAttribute('webkit-playsinline', '');
            video.playsInline = true;
        } catch (e) {}
        if (hasWebm) {
            var w = document.createElement('source');
            w.src = cfg.webm;
            w.type = 'video/webm';
            video.appendChild(w);
        }
        if (hasMp4) {
            var m = document.createElement('source');
            m.src = cfg.mp4;
            m.type = 'video/mp4';
            video.appendChild(m);
        }
        video.addEventListener('ended', finishIntro);
        video.addEventListener('error', function() { setTimeout(finishIntro, 350); });
        document.addEventListener('visibilitychange', function onVis() {
            if (document.visibilityState !== 'visible' || finished) return;
            if (video.paused && video.readyState >= 2) {
                var p = video.play();
                if (p && p.catch) p.catch(function () {});
            }
        });
        video.load();
        var playPromise = video.play();
        if (playPromise !== undefined && typeof playPromise.catch === 'function') {
            playPromise.catch(function() { setTimeout(finishIntro, 450); });
        }
    } else {
        finishIntro();
    }
})();
</script>
<script src="{{ asset('assets/js/animations.js') }}"></script>
<script>
(function () {
  if (!('serviceWorker' in navigator) || !window.isSecureContext) return;
  var scope = @json($__sst_fc_sw_scope, JSON_UNESCAPED_SLASHES);
  navigator.serviceWorker.register(scope + 'sw.js', { scope: scope }).catch(function () {});
})();
</script>
</body>
</html>
