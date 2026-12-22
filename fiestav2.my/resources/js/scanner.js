/*
 * Matchday QR scanner (spec §18). Camera frames are decoded locally with the
 * bundled jsQR library (or the native BarcodeDetector when available). The
 * decoded credential is sent to the server, which validates it; attendance is
 * recorded only after the staff member confirms the player's identity.
 */
import jsQR from 'jsqr';

const app = document.getElementById('scanner-app');
if (app) {
    const $ = (s) => app.querySelector(s);
    const video = $('#scan-video');
    const statusEl = $('#scan-status');
    const resultEl = $('#scan-result');
    const startBtn = $('#scan-start');
    const stopBtn = $('#scan-stop');
    const cameraSel = $('#scan-camera');
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const t = app.dataset;
    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    const detector = 'BarcodeDetector' in window ? new window.BarcodeDetector({ formats: ['qr_code'] }) : null;
    let stream = null;
    let raf = null;
    let busy = false;
    let last = { text: '', at: 0 };

    const say = (msg) => { statusEl.textContent = msg; };

    const post = async (url, body) => {
        const res = await fetch(url, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(body),
        });
        const json = await res.json().catch(() => ({}));
        return { ok: res.ok, status: res.status, json };
    };

    const el = (tag, cls, text) => { const e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; };

    const render = (r) => {
        resultEl.innerHTML = '';
        const box = el('div', 'card card-pad space-y-3 ' + (r.ok ? 'border-[var(--ok)]' : 'border-[var(--bad)]'));
        box.style.borderWidth = '3px';
        box.appendChild(el('div', 'alert ' + (r.ok ? 'alert-ok' : 'alert-bad'), r.message || ''));
        if (r.player) {
            const p = r.player;
            const row = el('div', 'grid grid-cols-[120px_1fr] gap-3 items-start');
            if (p.photo_url) {
                const img = el('img', 'w-[120px] aspect-[3/4] object-cover rounded border hairline');
                img.src = p.photo_url; img.alt = t.lName + ': ' + p.name;
                row.appendChild(img);
            } else row.appendChild(el('div', 'w-[120px] aspect-[3/4] rounded border hairline'));
            const dl = el('dl', 'grid gap-1 text-sm');
            [[t.lName, p.name], ['ID', p.code], [t.lTeam, p.team], [t.lSchool, p.school], [t.lCategory, p.category],
             [t.lBirth, p.birth_year], [t.lHome + ' / ' + t.lAway, p.home + ' / ' + p.away], [t.lStatus, p.status]].forEach(([k, v]) => {
                const d = el('div'); d.appendChild(el('dt', 'stat-label', k)); d.appendChild(el('dd', 'font-semibold break-words', String(v ?? '—'))); dl.appendChild(d);
            });
            row.appendChild(dl);
            box.appendChild(row);
        }
        if (r.ok && r.token) {
            const actions = el('div', 'grid grid-cols-2 gap-2');
            const yes = el('button', 'btn btn-ok !min-h-14 text-lg', t.tConfirm); yes.type = 'button';
            const no = el('button', 'btn btn-danger !min-h-14', t.tReject); no.type = 'button';
            yes.addEventListener('click', async () => {
                yes.disabled = no.disabled = true;
                try {
                    const c = await post(t.confirmUrl, { token: r.token });
                    resultEl.innerHTML = '';
                    resultEl.appendChild(el('div', 'alert ' + (c.ok ? 'alert-ok' : 'alert-bad'), c.json.message || (c.json.errors ? Object.values(c.json.errors).flat()[0] : t.tNetwork)));
                } catch { resultEl.appendChild(el('div', 'alert alert-bad', t.tNetwork)); }
                busy = false;
            });
            no.addEventListener('click', () => { resultEl.innerHTML = ''; resultEl.appendChild(el('div', 'alert alert-warn', t.tRejected)); busy = false; });
            actions.append(yes, no);
            box.appendChild(actions);
            yes.focus();
        } else {
            busy = false;
        }
        resultEl.appendChild(box);
        if (navigator.vibrate) navigator.vibrate(r.ok ? 80 : [60, 60, 60]);
    };

    const check = async (text) => {
        const now = Date.now();
        if (busy || (text === last.text && now - last.at < 5000)) return; // duplicate-scan suppression
        last = { text, at: now };
        busy = true;
        say('…');
        try {
            const r = await post(t.scanUrl, { credential: text });
            if (r.status === 429) { busy = false; say(t.tNetwork); return; }
            render(r.ok ? r.json : { ok: false, message: r.json.message || t.tNetwork });
            say('');
        } catch {
            busy = false;
            say(t.tNetwork);
        }
    };

    const tick = async () => {
        if (!stream) return;
        if (!busy && video.readyState >= 2) {
            try {
                let text = null;
                if (detector) {
                    const codes = await detector.detect(video);
                    text = codes[0]?.rawValue ?? null;
                } else {
                    const w = video.videoWidth, h = video.videoHeight;
                    const scale = Math.min(1, 640 / Math.max(w, h));
                    canvas.width = Math.round(w * scale); canvas.height = Math.round(h * scale);
                    ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
                    const img = ctx.getImageData(0, 0, canvas.width, canvas.height);
                    text = jsQR(img.data, img.width, img.height, { inversionAttempts: 'dontInvert' })?.data ?? null;
                }
                if (text) check(text.trim());
            } catch { /* frame not ready */ }
        }
        raf = requestAnimationFrame(tick);
    };

    const listCameras = async () => {
        const devices = (await navigator.mediaDevices.enumerateDevices()).filter((d) => d.kind === 'videoinput');
        cameraSel.innerHTML = '';
        devices.forEach((d, i) => { const o = el('option', null, d.label || `Camera ${i + 1}`); o.value = d.deviceId; cameraSel.appendChild(o); });
        cameraSel.hidden = devices.length < 2;
        const current = stream?.getVideoTracks()[0]?.getSettings().deviceId;
        if (current) cameraSel.value = current;
    };

    const start = async (deviceId) => {
        if (!window.isSecureContext) { say(t.tHttps); return; }
        if (!navigator.mediaDevices?.getUserMedia) { say(t.tNoCamera); return; }
        stop();
        try {
            stream = await navigator.mediaDevices.getUserMedia({
                video: deviceId ? { deviceId: { exact: deviceId } } : { facingMode: { ideal: 'environment' } }, audio: false,
            });
            video.srcObject = stream;
            await video.play();
            startBtn.disabled = true; stopBtn.disabled = false;
            say('');
            await listCameras();
            raf = requestAnimationFrame(tick);
        } catch (e) {
            say(e && e.name === 'NotAllowedError' ? t.tCameraDenied : t.tNoCamera);
        }
    };

    const stop = () => {
        if (raf) cancelAnimationFrame(raf);
        stream?.getTracks().forEach((tr) => tr.stop());
        stream = null; video.srcObject = null;
        startBtn.disabled = false; stopBtn.disabled = true;
    };

    startBtn.addEventListener('click', () => start());
    stopBtn.addEventListener('click', stop);
    cameraSel.addEventListener('change', () => start(cameraSel.value));
    document.addEventListener('visibilitychange', () => { if (document.hidden) stop(); });
    $('#manual-form').addEventListener('submit', (e) => {
        e.preventDefault();
        const input = $('#manual-credential');
        last = { text: '', at: 0 };
        check(input.value.trim());
        input.value = '';
    });
}
