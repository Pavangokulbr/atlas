/* Atlas > Connect. Vanilla JS. Typed credentials live in memory only: no storage, no network except the
 * optional "Create an Application Password" call to this site's own REST API. */
(function () {
    'use strict';

    var cfg = window.atlasConnect;
    var root = document.getElementById('atlas-connect-app');
    if (!cfg || !root) { return; }
    var t = cfg.i18n;
    var TOKEN = cfg.secretToken;
    var MASK = '••••••••••••';

    var userEl = document.getElementById('atlas-username');
    var passEl = document.getElementById('atlas-app-password');
    var revealEl = document.getElementById('atlas-reveal');
    var clearEl = document.getElementById('atlas-clear');
    var createEl = document.getElementById('atlas-create-password');
    var live = document.getElementById('atlas-live');
    var tabs = Array.prototype.slice.call(root.querySelectorAll('[role="tab"]'));

    document.documentElement.classList.add('atlas-js');
    root.closest('.atlas-connect').classList.add('atlas-js');

    function announce(msg) {
        // Clear first so repeating the same message is still read out.
        live.textContent = '';
        window.setTimeout(function () { live.textContent = msg; }, 30);
    }

    /* ---- credentials -> base64 (UTF-8 safe), in memory ---- */
    function basicValue() {
        var user = userEl.value.trim();
        var pass = passEl.value.replace(/\s+/g, '');
        if (!user || !pass) { return ''; }
        var bytes = new TextEncoder().encode(user + ':' + pass);
        var bin = '';
        bytes.forEach(function (b) { bin += String.fromCharCode(b); });
        return window.btoa(bin);
    }

    function refreshSecrets() {
        var value = basicValue();
        var show = revealEl.checked;
        root.querySelectorAll('[data-secret]').forEach(function (el) {
            if (!value) {
                el.textContent = TOKEN;
                el.classList.remove('is-set');
            } else {
                el.textContent = show ? value : MASK;
                el.classList.add('is-set');
            }
        });
        clearEl.hidden = !passEl.value;
    }

    [userEl, passEl].forEach(function (el) { el.addEventListener('input', refreshSecrets); });
    revealEl.addEventListener('change', function () {
        refreshSecrets();
        announce(revealEl.checked ? t.hide : t.show);
    });
    clearEl.addEventListener('click', function () {
        passEl.value = '';
        refreshSecrets();
        announce(t.cleared);
        passEl.focus();
    });
    passEl.addEventListener('change', function () { if (basicValue()) { announce(t.ready); } });

    /* ---- create an Application Password through core's REST endpoint (admin's own cookie + nonce) ---- */
    if (createEl) {
        createEl.setAttribute('data-label', createEl.textContent);
        createEl.addEventListener('click', function () {
            createEl.disabled = true;
            createEl.textContent = t.creating;
            window.fetch(cfg.restUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.restNonce },
                body: JSON.stringify({ name: 'Atlas MCP ' + new Date().toISOString().slice(0, 10) })
            }).then(function (res) {
                return res.json().then(function (data) { return { ok: res.ok, data: data }; });
            }).then(function (r) {
                if (!r.ok || !r.data || !r.data.password) { throw new Error('create'); }
                passEl.value = r.data.password;
                refreshSecrets();
                announce(t.created);
            }).catch(function () {
                announce(t.createFailed);
            }).then(function () {
                createEl.disabled = false;
                createEl.textContent = createEl.getAttribute('data-label');
            });
        });
    }

    /* ---- editor tabs (arrow keys, Home/End) ---- */
    function selectTab(tab, focus) {
        tabs.forEach(function (other) {
            var on = other === tab;
            other.setAttribute('aria-selected', on ? 'true' : 'false');
            other.tabIndex = on ? 0 : -1;
            document.getElementById(other.getAttribute('aria-controls')).hidden = !on;
        });
        if (focus) { tab.focus(); }
    }
    tabs.forEach(function (tab, i) {
        tab.addEventListener('click', function () { selectTab(tab, false); });
        tab.addEventListener('keydown', function (e) {
            var next = null;
            if (e.key === 'ArrowRight' || e.key === 'ArrowDown') { next = tabs[(i + 1) % tabs.length]; }
            else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') { next = tabs[(i - 1 + tabs.length) % tabs.length]; }
            else if (e.key === 'Home') { next = tabs[0]; }
            else if (e.key === 'End') { next = tabs[tabs.length - 1]; }
            if (next) { e.preventDefault(); selectTab(next, true); }
        });
    });
    selectTab(tabs[0], false);

    /* ---- scope radios: show the chosen scope's detail ---- */
    root.querySelectorAll('.atlas-panel').forEach(function (panel) {
        function showScope(announceIt) {
            var chosen = panel.querySelector('input[type="radio"]:checked');
            panel.querySelectorAll('.atlas-scope-detail').forEach(function (d) {
                var on = chosen && d.getAttribute('data-scope') === chosen.value;
                d.hidden = !on;
                if (on && announceIt) { announce(t.scopeChanged.replace('%s', d.getAttribute('data-label'))); }
            });
        }
        panel.addEventListener('change', function (e) {
            if (e.target.matches('input[type="radio"]')) { showScope(true); }
        });
        showScope(false);
    });

    /* ---- copy ---- */
    function copyText(text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text);
        }
        return new Promise(function (resolve, reject) {
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.setAttribute('readonly', '');
            ta.style.cssText = 'position:fixed;top:0;left:-9999px';
            document.body.appendChild(ta);
            ta.select();
            var ok = false;
            try { ok = document.execCommand('copy'); } catch (err) { ok = false; }
            document.body.removeChild(ta);
            ok ? resolve() : reject(new Error('copy'));
        });
    }

    root.addEventListener('click', function (e) {
        var btn = e.target.closest('.atlas-copy');
        if (!btn) { return; }
        var code = document.getElementById(btn.getAttribute('data-copy-target'));
        var raw = code.getAttribute('data-raw');
        var value = basicValue();
        var hasToken = raw.indexOf(TOKEN) !== -1;
        var text = hasToken && value ? raw.split(TOKEN).join(value) : raw;
        var label = btn.querySelector('.atlas-copy-text');
        copyText(text).then(function () {
            label.textContent = t.copied;
            btn.classList.add('is-done');
            announce(hasToken && !value ? t.copiedPlaceholder : t.copiedReal);
            window.setTimeout(function () {
                label.textContent = t.copy;
                btn.classList.remove('is-done');
            }, 2000);
        }).catch(function () { announce(t.copyFailed); });
    });

    refreshSecrets();
}());
