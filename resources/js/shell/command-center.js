/**
 * Command Center — Global search bar with Ctrl+K / Cmd+K
 */
(function () {
    'use strict';

    var _cfg = typeof window !== 'undefined' ? window.__FLOWOS_SHELL__ : null;
    if (!_cfg || !_cfg.features || !_cfg.features.command_center) {
        return;
    }

    const DEBOUNCE_MS = 200;
    let debounceTimer = null;
    let abortController = null;
    let selectedIndex = -1;

    function init() {
        const wrap = document.querySelector('.command-center-wrap');
        const input = document.querySelector('.command-input');
        const results = document.getElementById('commandResults');
        if (!wrap || !input || !results) return;
        if (wrap.dataset.ccInit === '1') return;
        wrap.dataset.ccInit = '1';

        input.addEventListener('input', onInput);
        input.addEventListener('keydown', onKeydown);
        input.addEventListener('focus', onFocus);
        document.addEventListener('click', function (e) {
            if (!wrap.contains(e.target)) hideResults();
        });

        document.addEventListener('keydown', function (e) {
            var mod = e.ctrlKey || e.metaKey;
            if (mod && (e.key === 'k' || e.key === 'K')) {
                e.preventDefault();
                input.focus();
                input.select();
                if (input.value.trim()) fetchSuggestions(input.value.trim());
                else showQuickActions();
            }
        });
    }

    function apiUrl() {
        const input = document.querySelector('.command-input');
        const wrap = document.querySelector('.command-center-wrap');
        const raw = (input && input.dataset.apiUrl) || (wrap && wrap.dataset.apiUrl) || '';
        if (raw) return raw;
        return '/internal/command-search';
    }

    function onInput() {
        clearTimeout(debounceTimer);
        const q = document.querySelector('.command-input').value.trim();
        if (q.length === 0) {
            hideResults();
            return;
        }
        debounceTimer = setTimeout(function () {
            fetchSuggestions(q);
        }, DEBOUNCE_MS);
    }

    function onFocus() {
        const q = document.querySelector('.command-input').value.trim();
        if (q) fetchSuggestions(q);
        else showQuickActions();
    }

    function onKeydown(e) {
        const results = document.getElementById('commandResults');
        const items = results.querySelectorAll('.cc-item');
        if (!results.classList.contains('visible') || items.length === 0) {
            if (e.key === 'Escape') hideResults();
            return;
        }
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            selectedIndex = Math.min(selectedIndex + 1, items.length - 1);
            updateFocus(items);
            return;
        }
        if (e.key === 'ArrowUp') {
            e.preventDefault();
            selectedIndex = Math.max(selectedIndex - 1, -1);
            updateFocus(items);
            return;
        }
        if (e.key === 'Enter') {
            e.preventDefault();
            const active = items[selectedIndex >= 0 ? selectedIndex : 0];
            if (active && active.href) {
                window.location.href = active.href;
            }
            return;
        }
        if (e.key === 'Escape') {
            e.preventDefault();
            hideResults();
        }
    }

    function updateFocus(items) {
        items.forEach(function (el, i) {
            el.classList.toggle('focused', i === selectedIndex);
        });
        const active = items[selectedIndex];
        if (active) active.scrollIntoView({ block: 'nearest' });
    }

    function showQuickActions() {
        fetchSuggestions('');
    }

    function fetchSuggestions(q) {
        const input = document.querySelector('.command-input');
        const results = document.getElementById('commandResults');
        const role = input.dataset.role || 'employee';

        if (abortController) abortController.abort();
        abortController = new AbortController();

        results.innerHTML = '<div class="cc-loading">Loading…</div>';
        results.classList.add('visible');
        selectedIndex = -1;

        const url = apiUrl() + '?q=' + encodeURIComponent(q) + '&role=' + encodeURIComponent(role);
        fetch(url, {
            signal: abortController.signal,
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then(function (r) {
                return r.json();
            })
            .then(function (data) {
                var suggestions = [];
                if (data && data.success === true && data.data && Array.isArray(data.data.suggestions)) {
                    suggestions = data.data.suggestions;
                } else if (data && Array.isArray(data.suggestions)) {
                    suggestions = data.suggestions;
                }
                renderResults(suggestions, q);
            })
            .catch(function (err) {
                if (err.name === 'AbortError') return;
                results.innerHTML = '<div class="cc-empty">Search unavailable</div>';
            });
    }

    function renderResults(suggestions, q) {
        const results = document.getElementById('commandResults');
        if (!suggestions.length) {
            results.innerHTML = q
                ? '<div class="cc-empty">No results for "' + escapeHtml(q) + '"</div>'
                : '<div class="cc-empty">Type to search jobs, customers, or commands</div>';
            results.classList.add('visible');
            return;
        }

        const byType = { action: [], job: [], customer: [] };
        suggestions.forEach(function (s) {
            const t = s.type || 'action';
            if (byType[t]) byType[t].push(s);
            else byType.action.push(s);
        });

        let html = '';
        const labels = { action: 'Quick actions', job: 'Jobs', customer: 'Customers' };
        ['action', 'job', 'customer'].forEach(function (type) {
            const list = byType[type];
            if (!list.length) return;
            html += '<div class="cc-section">';
            html += '<div class="cc-section-title">' + escapeHtml(labels[type]) + '</div>';
            list.forEach(function (s) {
                const icon = s.icon || '•';
                const label = s.label || 'Item';
                const url = s.url || '#';
                html += '<a class="cc-item" href="' + escapeHtml(url) + '" data-type="' + escapeHtml(type) + '">';
                html += '<span class="cc-icon">' + escapeHtml(icon) + '</span>';
                html += '<span class="cc-label">' + escapeHtml(label) + '</span>';
                html += '</a>';
            });
            html += '</div>';
        });

        results.innerHTML = html;
        results.classList.add('visible');
        selectedIndex = -1;
    }

    function hideResults() {
        const results = document.getElementById('commandResults');
        if (!results) return;
        results.classList.remove('visible');
        selectedIndex = -1;
    }

    function escapeHtml(s) {
        const div = document.createElement('div');
        div.textContent = s;
        return div.innerHTML;
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
