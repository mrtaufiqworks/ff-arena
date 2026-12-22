/*
 * FF ARENA front-end behaviour. Progressive enhancement only: every form
 * works without JavaScript, and every rule here is re-enforced on the server.
 */
import Cropper from 'cropperjs';

const $ = (s, r = document) => r.querySelector(s);
const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
const csrf = () => $('meta[name="csrf-token"]')?.content ?? '';

/* ---------- Theme (light / dark / system) ---------- */
function applyTheme() {
    const pref = document.documentElement.dataset.theme || 'system';
    const dark = pref === 'dark' || (pref === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
    document.documentElement.classList.toggle('dark', dark);
}
window.matchMedia('(prefers-color-scheme: dark)').addEventListener?.('change', applyTheme);

/* ---------- Mobile navigation drawer ---------- */
function initDrawer() {
    $$('[data-drawer-toggle]').forEach((btn) => {
        const drawer = document.getElementById(btn.getAttribute('aria-controls'));
        if (!drawer) return;
        btn.addEventListener('click', () => {
            const open = drawer.hidden;
            drawer.hidden = !open;
            btn.setAttribute('aria-expanded', String(open));
            if (open) drawer.querySelector('a,button')?.focus();
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && !drawer.hidden) {
                drawer.hidden = true;
                btn.setAttribute('aria-expanded', 'false');
                btn.focus();
            }
        });
    });
}

/* ---------- Keep non-sensitive form input across language switches ---------- */
const PRESERVE_KEY = 'ff_form_preserve';
function initPreserve() {
    $$('form[data-locale-switch]').forEach((f) =>
        f.addEventListener('submit', () => {
            const data = {};
            $$('form[data-preserve] [name]').forEach((el) => {
                if (el.type === 'file' || el.type === 'password' || el.dataset.sensitive !== undefined || el.name === '_token' || el.name === '_method' || el.name.startsWith('cf-turnstile')) return;
                if ((el.type === 'checkbox' || el.type === 'radio') && !el.checked) return;
                data[el.name] = el.value;
            });
            try { sessionStorage.setItem(PRESERVE_KEY, JSON.stringify({ path: location.pathname, data })); } catch { /* storage unavailable */ }
        }),
    );
    let saved = null;
    try { saved = JSON.parse(sessionStorage.getItem(PRESERVE_KEY) || 'null'); sessionStorage.removeItem(PRESERVE_KEY); } catch { /* ignore */ }
    if (saved && saved.path === location.pathname) {
        Object.entries(saved.data).forEach(([name, value]) => {
            $$(`form[data-preserve] [name="${CSS.escape(name)}"]`).forEach((el) => {
                if (el.type === 'checkbox' || el.type === 'radio') el.checked = el.value === value;
                else if (!el.value) el.value = value;
            });
        });
    }
}

/* ---------- Input formatting ---------- */
export function formatMyKad(v) {
    const d = v.replace(/\D/g, '').slice(0, 12);
    return [d.slice(0, 6), d.slice(6, 8), d.slice(8, 12)].filter(Boolean).join('-');
}
export function formatPhone(v) {
    let d = v.replace(/[^\d+]/g, '');
    if (d.startsWith('+60')) d = '0' + d.slice(3);
    else if (d.startsWith('60') && d.length >= 11) d = '0' + d.slice(2);
    d = d.replace(/\D/g, '');
    if (d.length <= 3) return d;
    return d.slice(0, 3) + '-' + d.slice(3);
}
function initFormatters() {
    $$('[data-format]').forEach((el) => {
        el.addEventListener('input', () => {
            const kind = el.dataset.format;
            const pos = el.selectionStart === el.value.length;
            if (kind === 'mykad') {
                // Never silently truncate: if more than 12 digits were pasted, leave the raw value for the server to reject.
                const digits = el.value.replace(/\D/g, '');
                if (digits.length <= 12 && !/[^\d\s-]/.test(el.value)) el.value = formatMyKad(el.value);
            } else if (kind === 'phone') {
                if (!/[^\d\s+()-]/.test(el.value)) el.value = formatPhone(el.value);
            } else if (kind === 'upper') {
                const s = el.selectionStart;
                el.value = el.value.toUpperCase();
                if (!pos) el.setSelectionRange(s, s);
            }
        });
    });
}

/* ---------- Real-time eligibility check (server-authoritative) ---------- */
function initEligibility() {
    const form = $('form[data-eligibility-url]');
    if (!form) return;
    const mykad = $('[name="mykad"]', form);
    const out = $('#eligibility-result');
    const radios = $$('[data-category-option]', form);
    const gated = $('#gated-fields');
    const isEdit = !!form.dataset.playerId;
    const alumniYear = parseInt(form.dataset.alumniYear || '0', 10);
    let timer;
    let last = '';

    const chosen = () => (radios.find((r) => r.checked) || {}).value || '';

    // Show the blocks for the chosen category; hidden inputs are disabled so they are neither required nor sent.
    const applyCategory = () => {
        const cat = chosen();
        $$('[data-cat]', form).forEach((el) => {
            const on = el.dataset.cat === cat;
            el.hidden = !on;
            $$('input,select,textarea', el).forEach((i) => (i.disabled = !on));
        });
    };

    let prevAllowed = '';
    const setAllowed = (allowed) => {
        // A new MyKad that opens both choices must be chosen explicitly, not inherited from the previous result.
        const sig = allowed.join(',');
        if (allowed.length > 1 && prevAllowed !== '' && prevAllowed !== sig) radios.forEach((r) => (r.checked = false));
        prevAllowed = sig;
        radios.forEach((r) => {
            r.disabled = !allowed.includes(r.value);
            if (r.disabled) r.checked = false;
        });
        if (allowed.length === 1) radios.forEach((r) => (r.checked = r.value === allowed[0]));
        applyCategory();
    };

    const render = (r) => {
        out.innerHTML = '';
        const ok = r.status === 'BASIC_PASSED';
        const box = document.createElement('div');
        box.className = 'alert ' + (ok ? 'alert-ok' : 'alert-bad');
        box.setAttribute('role', 'status');
        const title = document.createElement('strong');
        title.textContent = ok ? out.dataset.passed : out.dataset.failed;
        box.appendChild(title);
        const ul = document.createElement('ul');
        ul.className = 'mt-1 list-disc pl-5 text-sm';
        (r.messages || []).forEach((m) => { const li = document.createElement('li'); li.textContent = m; ul.appendChild(li); });
        box.appendChild(ul);
        out.appendChild(box);
        setAllowed(ok ? (r.allowed_categories || []) : []);
        $$('[data-guardian-required]', form).forEach((el) => (el.hidden = !r.requires_guardian_consent));
        if (gated && !isEdit) gated.disabled = !ok;
    };

    const check = async () => {
        const digits = mykad.value.replace(/\D/g, '');
        if (digits.length !== 12) return;
        const key = digits + '|' + chosen();
        if (key === last) return;
        last = key;
        out.setAttribute('aria-busy', 'true');
        try {
            const res = await fetch(form.dataset.eligibilityUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                body: JSON.stringify({ mykad: mykad.value, category: chosen() || null, player_id: form.dataset.playerId || null }),
            });
            if (res.status === 429) { out.innerHTML = ''; out.textContent = out.dataset.slowDown; last = ''; return; }
            const json = await res.json();
            if (res.ok) render(json);
            else { last = ''; render({ status: 'NOT_ELIGIBLE', messages: Object.values(json.errors || {}).flat() }); }
        } catch {
            last = '';
            out.textContent = out.dataset.networkError;
        } finally {
            out.removeAttribute('aria-busy');
        }
    };
    const debounced = () => { clearTimeout(timer); timer = setTimeout(check, 450); };
    mykad?.addEventListener('input', debounced);
    radios.forEach((r) => r.addEventListener('change', () => { applyCategory(); debounced(); }));

    if (isEdit) {
        // Without a new MyKad, the stored birth year decides which categories are possible.
        const by = parseInt(form.dataset.birthYear || '0', 10);
        setAllowed(by === alumniYear ? ['ALUMNI', 'IMPORT'] : ['IMPORT']);
    } else {
        if (!mykad.value) { radios.forEach((r) => (r.disabled = true)); if (gated) gated.disabled = true; }
        applyCategory();
    }
    if (mykad?.value) debounced();
}

/* ---------- Optional deterrent: block right-click and DevTools shortcuts (Admin → Settings) ---------- */
function initInspectBlock() {
    if (document.documentElement.dataset.noInspect !== '1') return;
    const editable = (el) => !!el && (el.closest('input, textarea, select, [contenteditable="true"]') !== null);
    document.addEventListener('contextmenu', (e) => { if (!editable(e.target)) e.preventDefault(); });
    document.addEventListener('keydown', (e) => {
        const k = (e.key || '').toLowerCase();
        const ctrl = e.ctrlKey || e.metaKey;
        const blocked = k === 'f12'
            || (ctrl && e.shiftKey && ['i', 'j', 'c', 'k'].includes(k))   // DevTools / console / inspector
            || (e.metaKey && e.altKey && ['i', 'j', 'c', 'u'].includes(k)) // macOS variants
            || (ctrl && !e.shiftKey && k === 'u');                          // view source
        if (blocked) { e.preventDefault(); e.stopPropagation(); }
    }, true);
}

/* ---------- Match events: only list players of the selected team ---------- */
function initEventTeamFilter() {
    $$('select[data-event-team]').forEach((teamSel) => {
        const playerSel = teamSel.form?.querySelector('select[name="player_id"]');
        if (!playerSel) return;
        const apply = () => {
            [...playerSel.options].forEach((o) => {
                if (!o.dataset.team) return;
                const ok = o.dataset.team === teamSel.value;
                o.hidden = !ok;
                o.disabled = !ok;
            });
            if (playerSel.selectedOptions[0]?.disabled) playerSel.value = '';
        };
        teamSel.addEventListener('change', apply);
        apply();
    });
}

/* ---------- Upload previews and cropping ---------- */
function initUploads() {
    $$('input[type=file][data-preview]').forEach((input) => {
        const target = document.getElementById(input.dataset.preview);
        input.addEventListener('change', () => {
            if (!target) return;
            target.innerHTML = '';
            Array.from(input.files || []).forEach((file) => {
                const item = document.createElement('div');
                item.className = 'flex items-center gap-3 text-sm';
                if (file.type.startsWith('image/')) {
                    const img = document.createElement('img');
                    img.className = 'h-16 w-16 rounded object-cover border hairline';
                    img.alt = '';
                    img.src = URL.createObjectURL(file);
                    item.appendChild(img);
                }
                const name = document.createElement('span');
                name.textContent = `${file.name} (${Math.ceil(file.size / 1024)} KB)`;
                item.appendChild(name);
                target.appendChild(item);
            });
        });
    });

    const dialog = $('#crop-dialog');
    if (!dialog) return;
    const img = $('#crop-image', dialog);
    let cropper = null;
    let currentInput = null;

    $$('input[type=file][data-crop]').forEach((input) => {
        input.addEventListener('change', () => {
            const file = input.files?.[0];
            if (!file || !/^image\/(png|jpe?g)$/.test(file.type) || input.dataset.cropped === '1') { input.dataset.cropped = ''; return; }
            currentInput = input;
            img.src = URL.createObjectURL(file);
            dialog.showModal();
            cropper?.destroy();
            const ratio = input.dataset.crop === 'square' ? 1 : 3 / 4;
            img.onload = () => { cropper = new Cropper(img, { aspectRatio: ratio, viewMode: 1, autoCropArea: 1, background: false }); };
        });
    });
    $('#crop-confirm', dialog)?.addEventListener('click', () => {
        if (!cropper || !currentInput) return;
        const square = currentInput.dataset.crop === 'square';
        const type = square ? 'image/png' : 'image/jpeg';
        cropper.getCroppedCanvas({ maxWidth: square ? 1024 : 1200, maxHeight: square ? 1024 : 1600, imageSmoothingQuality: 'high' }).toBlob((blob) => {
            const ext = square ? 'png' : 'jpg';
            const dt = new DataTransfer();
            dt.items.add(new File([blob], `cropped.${ext}`, { type }));
            currentInput.dataset.cropped = '1';
            currentInput.files = dt.files;
            currentInput.dispatchEvent(new Event('change', { bubbles: true }));
            dialog.close();
        }, type, 0.9);
    });
    $('#crop-cancel', dialog)?.addEventListener('click', () => dialog.close());
}

/* ---------- Searchable select (filters options as you type) ---------- */
function initSelectFilter() {
    $$('input[data-filter-for]').forEach((input) => {
        const select = document.getElementById(input.dataset.filterFor);
        if (!select) return;
        const options = Array.from(select.options);
        input.addEventListener('input', () => {
            const q = input.value.trim().toUpperCase();
            options.forEach((o) => { o.hidden = !!q && o.value !== '' && !o.text.toUpperCase().includes(q); });
            const first = options.find((o) => !o.hidden && o.value !== '');
            if (q && first && select.selectedOptions[0]?.hidden !== false) { select.value = first.value; select.dispatchEvent(new Event('change')); }
        });
    });
}

/* ---------- Confirmation prompts for irreversible actions ---------- */
function initConfirm() {
    $$('form[data-confirm]').forEach((f) =>
        f.addEventListener('submit', (e) => { if (!window.confirm(f.dataset.confirm)) e.preventDefault(); }),
    );
}

/* ---------- Clear any browser caches on logout ---------- */
async function clearCachesIfRequested() {
    if (document.body.dataset.clearCaches === '1' && 'caches' in window) {
        const keys = await caches.keys();
        await Promise.all(keys.map((k) => caches.delete(k)));
        navigator.serviceWorker?.controller?.postMessage('clear');
    }
}

/* ---------- Optional PWA: static assets only (see public/sw.js) ---------- */
function registerServiceWorker() {
    if ('serviceWorker' in navigator && window.isSecureContext) {
        navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => { /* PWA is optional */ });
    }
}

applyTheme();
document.addEventListener('DOMContentLoaded', () => {
    initDrawer();
    initPreserve();
    initFormatters();
    initInspectBlock();
    initEventTeamFilter();
    initEligibility();
    initUploads();
    initConfirm();
    initSelectFilter();
    clearCachesIfRequested();
    registerServiceWorker();
});
