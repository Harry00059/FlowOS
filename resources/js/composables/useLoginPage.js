import { onMounted, onUnmounted, ref, nextTick } from 'vue';

/**
 * Login page behavior for Inertia `Auth/Login.vue` (health ping, intro, AJAX sign-in).
 */
export function useLoginPage(raw) {
    const c = raw && typeof raw === 'object' ? raw : {};

    const healthUrl = ref(c.healthUrl || '');
    const officeTz = ref(c.officeTz || 'Asia/Kolkata');
    const introWebm = ref(c.intro?.webm || '');
    const introMp4 = ref(c.intro?.mp4 || '');
    const swScope = ref(c.swScope || '');
    const errorText = ref(c.initialError || '');
    const errorVisible = ref(!!(c.initialError && String(c.initialError).length));
    const username = ref(c.oldUsername || '');
    const password = ref('');
    const showPassword = ref(false);
    const loading = ref(false);
    const btnLabel = ref('Sign In');
    const statusMode = ref('offline');
    const statusText = ref('Checking…');
    const officeTime = ref('');
    const utcTime = ref('');
    const reduceMotion = ref(false);
    const introPending = ref(false);
    const scanUsername = ref(false);
    const successVisible = ref(false);
    const introDone = ref(false);

    const introOverlay = ref(null);
    const introVideo = ref(null);
    const successOverlay = ref(null);
    const loginForm = ref(null);

    let healthTimer = null;
    let clockTimer = null;

    function userOk(v) {
        const s = (v || '').trim();

        return s.length >= 2 && /^[a-zA-Z0-9_.@-]+$/.test(s);
    }

    function passOk(v) {
        return (v || '').length >= 8;
    }

    function usernameFieldClass() {
        if (!username.value.length) {
            return '';
        }

        return userOk(username.value) ? 'input-valid' : 'input-invalid';
    }

    function passwordFieldClass() {
        if (!password.value.length) {
            return '';
        }

        return passOk(password.value) ? 'input-valid' : 'input-invalid';
    }

    function clearError() {
        errorText.value = '';
        errorVisible.value = false;
    }

    function showError(msg) {
        errorText.value = msg;
        errorVisible.value = true;
    }

    function setStatus(mode, text) {
        statusMode.value = mode;
        statusText.value = text;
    }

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
                hour12: false,
            }).format(d);
        } catch {
            return d.toLocaleString(undefined, { hour12: false });
        }
    }

    function tickClocks() {
        try {
            const now = new Date();
            officeTime.value = `Office · ${formatInTimeZone(now, officeTz.value)} · ${officeTz.value}`;
            utcTime.value = `UTC · ${now.toISOString().replace('T', ' ').slice(0, 19)}`;
        } catch {
            officeTime.value = '';
            utcTime.value = '';
        }
    }

    function runPreloader() {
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
    }

    function registerServiceWorker() {
        if (!('serviceWorker' in navigator) || !window.isSecureContext) {
            return;
        }
        const scope = swScope.value;
        navigator.serviceWorker.register(`${scope}sw.js`, { scope }).catch(() => {});
    }

    function pingHealth() {
        if (!healthUrl.value) {
            return;
        }
        if (!navigator.onLine) {
            setStatus('offline', 'Offline');

            return;
        }
        fetch(healthUrl.value, { cache: 'no-store', credentials: 'same-origin' })
            .then((r) => r.json().catch(() => ({})))
            .then((j) => {
                const ok = j && j.status === 'ok' && j.database === true;
                if (ok) {
                    setStatus('online', 'Online');
                } else {
                    setStatus('local', 'Local mode');
                }
            })
            .catch(() => setStatus('local', 'Local mode'));
    }

    function finishIntro() {
        if (introDone.value) {
            return;
        }
        introDone.value = true;
        try {
            sessionStorage.setItem('sst_login_intro_done', '1');
        } catch {
            //
        }
        document.documentElement.classList.remove('login-intro-pending');
        const wrap = document.querySelector('.login-wrap');
        if (wrap) {
            wrap.classList.add('login-post-intro');
        }
        const overlay = introOverlay.value;
        if (overlay) {
            overlay.classList.add('is-done');
            overlay.setAttribute('aria-hidden', 'true');
        }
        const video = introVideo.value;
        if (video) {
            try {
                video.pause();
            } catch {
                //
            }
        }
        setTimeout(() => {
            overlay?.remove?.();
            runPreloader();
            const userIn = document.getElementById('loginUsername');
            if (userIn && document.body.contains(userIn)) {
                userIn.focus({ preventScroll: true });
            }
        }, 720);
    }

    function setupIntroVideo() {
        const overlay = introOverlay.value;
        const video = introVideo.value;
        if (!overlay) {
            return;
        }
        overlay.setAttribute('aria-hidden', 'false');
        const webm = introWebm.value;
        const mp4 = introMp4.value;
        if (!video || (!webm && !mp4)) {
            finishIntro();

            return;
        }
        try {
            video.setAttribute('playsinline', '');
            video.setAttribute('webkit-playsinline', '');
            video.playsInline = true;
        } catch {
            //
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
        video.addEventListener('ended', () => finishIntro());
        video.addEventListener('error', () => setTimeout(() => finishIntro(), 350));
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState !== 'visible' || introDone.value) {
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
            playPromise.catch(() => setTimeout(() => finishIntro(), 450));
        }
    }

    async function submitLogin(ev) {
        ev.preventDefault();
        clearError();
        const form = loginForm.value;
        if (!form || !window.fetch) {
            form?.submit();

            return;
        }
        loading.value = true;
        btnLabel.value = 'Signing in…';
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
            let envelopeMessage = typeof data.message === 'string' ? data.message : '';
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
            const redirect = (data.data && data.data.redirect) || data.redirect;
            const success = data.success === true || data.ok === true;
            if (success && redirect) {
                if (successOverlay.value && !reduceMotion.value) {
                    successVisible.value = true;
                    successOverlay.value.setAttribute('aria-hidden', 'false');
                    successOverlay.value.classList.add('is-visible');
                    setTimeout(() => {
                        window.location.href = redirect;
                    }, 480);
                } else {
                    window.location.href = redirect;
                }

                return;
            }
            showError(data.error || 'Invalid credentials.');
        } catch {
            showError('Network error. Try again.');
        } finally {
            loading.value = false;
            btnLabel.value = 'Sign In';
        }
    }

    function toggleTheme() {
        const next = document.documentElement.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
        document.documentElement.setAttribute('data-theme', next);
        localStorage.setItem('sst-theme', next);
        location.reload();
    }

    onMounted(() => {
        document.documentElement.classList.add('app-login-active');
        document.body.classList.add('app-login-active');
        reduceMotion.value = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        introPending.value = document.documentElement.classList.contains('login-intro-pending');
        nextTick(() => {
            if (!introPending.value) {
                introOverlay.value?.remove?.();
                runPreloader();

                return;
            }
            setupIntroVideo();
        });
        registerServiceWorker();
        pingHealth();
        healthTimer = setInterval(() => pingHealth(), 30000);
        window.addEventListener('online', () => pingHealth());
        window.addEventListener('offline', () => setStatus('offline', 'Offline'));
        tickClocks();
        clockTimer = setInterval(() => tickClocks(), 1000);
    });

    onUnmounted(() => {
        document.documentElement.classList.remove('app-login-active', 'login-intro-pending');
        document.body.classList.remove('app-login-active');
        if (healthTimer) {
            clearInterval(healthTimer);
        }
        if (clockTimer) {
            clearInterval(clockTimer);
        }
    });

    return {
        healthUrl,
        officeTz,
        introWebm,
        introMp4,
        swScope,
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
        reduceMotion,
        introPending,
        scanUsername,
        successVisible,
        introOverlay,
        introVideo,
        successOverlay,
        loginForm,
        usernameFieldClass,
        passwordFieldClass,
        clearError,
        showError,
        submitLogin,
        toggleTheme,
        finishIntro,
        userOk,
        passOk,
    };
}
