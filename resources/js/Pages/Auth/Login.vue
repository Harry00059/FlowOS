<script setup>
import { onMounted } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import { useLoginPage } from '../../composables/useLoginPage';
import '../../../css/login-page.css';

const page = usePage();

try {
    if (sessionStorage.getItem('sst_login_intro_done') !== '1' && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        document.documentElement.classList.add('login-intro-pending');
    }
} catch {
    //
}

const p = page.props;
const login = useLoginPage({
    healthUrl: p.healthUrl,
    officeTz: p.officeTimezone,
    intro: p.loginIntro || {},
    swScope: p.flowchatSwScope,
    initialError: p.error || '',
    oldUsername: p.oldUsername || '',
});

const {
    introOverlay,
    introVideo,
    successOverlay,
    loginForm,
    errorText,
    errorVisible,
    username,
    password,
    showPassword,
    loading,
    btnLabel,
    statusMode,
    statusText,
    officeTime,
    utcTime,
    scanUsername,
    usernameFieldClass,
    passwordFieldClass,
    submitLogin,
    toggleTheme,
    finishIntro,
} = login;

onMounted(() => {
    ['/assets/js/preloader.js', '/assets/js/motion.js', '/assets/js/animations.js'].forEach((path) => {
        const el = document.createElement('script');
        el.src = new URL(path, window.location.origin).href;
        el.async = true;
        document.body.appendChild(el);
    });
});
</script>

<template>
    <Head title="Login" />

    <div
        ref="introOverlay"
        id="loginIntroOverlay"
        class="login-intro-overlay"
        aria-hidden="true"
        role="dialog"
        aria-label="Intro video"
    >
        <div class="login-intro-video-shell">
            <video
                ref="introVideo"
                id="loginIntroVideo"
                class="login-intro-video"
                playsinline
                webkit-playsinline
                muted
                preload="none"
                disablePictureInPicture
            ></video>
        </div>
        <button type="button" class="login-intro-skip" id="loginIntroSkip" @click.prevent="finishIntro()">Skip</button>
    </div>
    <div ref="successOverlay" id="loginSuccessOverlay" class="login-success-overlay" aria-hidden="true"></div>
    <div class="login-top-actions">
        <div id="systemStatus" class="system-status" :class="statusMode" role="status">
            <span class="dot" aria-hidden="true"></span><span class="label">{{ statusText }}</span>
        </div>
        <button type="button" class="login-theme-btn sst-magnetic" id="loginThemeBtn" aria-label="Toggle theme" @click="toggleTheme()">
            <svg class="icon-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="12" cy="12" r="5" />
                <path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42" />
            </svg>
            <svg class="icon-moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z" />
            </svg>
        </button>
    </div>
    <div class="login-orb login-orb-1"></div>
    <div class="login-orb login-orb-2"></div>
    <div class="login-orb login-orb-3"></div>
    <div class="login-page">
        <aside
            class="login-side-brand motion-safe:animate-sst-login-brand motion-reduce:animate-none"
            :class="p.loginSideLogo ? '' : 'login-side-brand--slot'"
            aria-label="Brand logo"
        >
            <img v-if="p.loginSideLogo" :src="p.loginSideLogo" alt="" class="login-side-logo" width="720" height="480" decoding="async" />
        </aside>
        <div class="login-page-divider motion-safe:animate-sst-login-divider motion-reduce:animate-none" aria-hidden="true"></div>
        <div class="login-main-column motion-safe:animate-sst-login-main motion-reduce:animate-none">
            <div class="login-main-inner">
                <div class="login-wrap">
                    <div class="login-brand">
                        <p class="login-brand-wordmark">SST Ventures</p>
                        <p class="login-logo-sub login-logo-sub--bounce">Business Operating System</p>
                    </div>

                    <div id="loginCard" class="login-card sst-dir-hover" :class="{ 'scan-username': scanUsername }">
                        <header class="login-card__header">
                            <span class="version-badge">PROTOTYPE v1.0</span>
                            <h1 class="login-title">Welcome back</h1>
                            <p class="login-sub">Sign in to your account to continue</p>
                        </header>

                        <div
                            id="loginErrorBox"
                            class="error-box"
                            :class="{ 'has-server-error': errorVisible, 'is-visible': errorVisible }"
                        >
                            {{ errorText }}
                        </div>

                        <form id="loginForm" ref="loginForm" method="POST" action="/login" novalidate @submit="submitLogin($event)">
                            <input type="hidden" name="_token" :value="p.csrf_token" />
                            <div id="groupUsername" class="form-group">
                                <label class="form-label" for="loginUsername">Username</label>
                                <input
                                    id="loginUsername"
                                    v-model="username"
                                    type="text"
                                    name="username"
                                    class="form-input"
                                    :class="usernameFieldClass()"
                                    placeholder="Enter your username"
                                    autocomplete="username"
                                    required
                                    @focus="scanUsername = true"
                                    @blur="scanUsername = false"
                                />
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="loginPassword">Password</label>
                                <div class="password-wrap">
                                    <input
                                        id="loginPassword"
                                        v-model="password"
                                        :type="showPassword ? 'text' : 'password'"
                                        name="password"
                                        class="form-input"
                                        :class="passwordFieldClass()"
                                        placeholder="Enter your password"
                                        autocomplete="current-password"
                                        required
                                    />
                                    <button
                                        type="button"
                                        class="toggle-password"
                                        id="togglePassword"
                                        :aria-label="showPassword ? 'Hide password' : 'Show password'"
                                        :aria-pressed="showPassword"
                                        :title="showPassword ? 'Hide password' : 'Show password'"
                                        @click="showPassword = !showPassword"
                                    >
                                        <svg
                                            v-show="!showPassword"
                                            class="eye-open"
                                            width="20"
                                            height="20"
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="2"
                                        >
                                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                                            <circle cx="12" cy="12" r="3" />
                                        </svg>
                                        <svg
                                            v-show="showPassword"
                                            class="eye-off"
                                            width="20"
                                            height="20"
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="2"
                                        >
                                            <path
                                                d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"
                                            />
                                            <line x1="1" y1="1" x2="23" y2="23" />
                                        </svg>
                                    </button>
                                </div>
                            </div>
                            <div class="login-options">
                                <label><input id="rememberMe" type="checkbox" name="remember_me" value="1" /> Remember me on this device</label>
                                <label><input id="trustedDevice" type="checkbox" name="trusted_device" value="1" /> Mark as trusted device</label>
                            </div>
                            <button
                                id="loginBtn"
                                type="submit"
                                class="btn-login sst-magnetic"
                                :disabled="loading"
                                :class="{ loading }"
                            >
                                <span class="btn-text-inline">{{ btnLabel }}</span>
                            </button>
                            <div class="login-forgot-wrap">
                                <a :href="p.passwordRequestUrl" class="login-forgot-link">Forgot password?</a>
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
                        <div id="loginUtc" class="login-utc" aria-live="polite">
                            <span id="loginOfficeTime" class="login-utc-row">{{ officeTime }}</span>
                            <span id="loginUtcTime" class="login-utc-row login-utc-ref">{{ utcTime }}</span>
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
</template>
