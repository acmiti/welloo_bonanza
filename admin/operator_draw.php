<?php
// admin/operator_draw.php — the draw manager's single screen: countdown until the scheduled
// time, then one spin of the wheel. The draw setup (dealer, entries, time) is fixed by the admin.
require_once __DIR__ . '/../includes/auth.php';

check_access(['draw_manager']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php require __DIR__ . '/../includes/gtag.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Live Draw | Welloo Bonanza</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', Roboto, sans-serif; }
        body { background: #0F0F0F; color: #FFF; padding: 20px; min-height: 100vh; }
        .stage { width: 100%; max-width: 520px; margin: 0 auto; text-align: center; }
        .stage-brand { color: #FF6600; font-weight: 900; font-size: 15px; letter-spacing: 0.4px; margin-bottom: 14px; text-transform: uppercase; }

        .info-bar { background: #141414; border: 1px solid #2A2A2A; border-radius: 12px; padding: 12px 16px; margin-bottom: 16px; }
        .info-bar .label { color: #888; font-size: 11px; text-transform: uppercase; letter-spacing: 0.4px; }
        .info-bar .title { color: #FF9900; font-weight: 800; font-size: 15px; margin-top: 2px; }
        .info-bar .dealer { color: #FFF; font-weight: 800; font-size: 18px; margin-top: 4px; }
        .info-bar .meta { color: #AAA; font-size: 12px; margin-top: 4px; }

        .card { background: #1A1A1A; border: 1px solid #333; border-radius: 14px; padding: 28px 22px; }
        .card h2 { color: #FF9900; font-size: 1.2rem; margin-bottom: 8px; }
        .card p { color: #BBB; font-size: 14px; line-height: 1.5; }

        .countdown { display: flex; justify-content: center; gap: 10px; margin: 18px 0 6px; }
        .cd-unit { background: #0F0F0F; border: 1px solid #333; border-radius: 10px; min-width: 70px; padding: 12px 6px; }
        .cd-num { color: #25D366; font-weight: 900; font-size: 2rem; font-variant-numeric: tabular-nums; }
        .cd-lbl { color: #888; font-size: 10px; text-transform: uppercase; letter-spacing: 0.4px; margin-top: 2px; }

        .wheel-stage { position: relative; width: 420px; max-width: 100%; aspect-ratio: 1 / 1; margin: 0 auto 22px; }
        #ball-canvas { display: block; width: 100%; height: 100%; border-radius: 50%; box-shadow: 0 0 0 6px #1A1A1A, 0 0 0 8px #FF6600, 0 10px 40px rgba(0,0,0,0.6); }
        .btn-wheel { background: linear-gradient(180deg, #FF6600 0%, #D64F00 100%); color: #000; border: none; font-weight: bold; font-size: 18px; padding: 18px 34px; border-radius: 8px; text-transform: uppercase; cursor: pointer; box-shadow: 0 4px 20px rgba(255,102,0,0.4); }
        .btn-wheel:disabled { opacity: 0.4; cursor: not-allowed; }
        .one-chance { color: #FF9900; font-size: 12px; font-weight: 700; margin-top: 12px; }
        .error-box { background: rgba(255,51,51,0.1); border: 1px solid #FF3333; color: #FF6B6B; border-radius: 8px; padding: 10px 12px; font-size: 13px; font-weight: 600; margin-bottom: 14px; display: none; }

        .modal-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.9); display: none; justify-content: center; align-items: center; z-index: 400; padding: 20px; }
        .modal-overlay.open { display: flex; }
        .winner-modal-box { background: #1A1A1A; border: 2px solid #FF6600; border-radius: 14px; max-width: 560px; width: 100%; padding: 34px; text-align: center; box-shadow: 0 0 60px rgba(255,102,0,0.45); }
        .winner-modal-box .emoji { font-size: 48px; margin-bottom: 8px; }
        .winner-modal-box h2 { color: #FF9900; font-size: 1.75rem; margin-bottom: 8px; }
        .winner-modal-box .winner-meta { color: #DDD; font-size: 16px; margin-bottom: 26px; line-height: 1.7; }
        .winner-modal-box .dealer-badge { display: inline-block; background: rgba(255,153,0,0.15); border: 1px solid #FF9900; color: #FF9900; font-size: 13px; font-weight: 700; letter-spacing: 1.5px; padding: 4px 12px; border-radius: 20px; margin: 18px 0 4px; }
        .winner-modal-box .dealer-name { font-size: 1.75rem; font-weight: 800; color: #FFFFFF; line-height: 1.15; text-shadow: 0 0 20px rgba(255,153,0,0.9), 0 0 4px rgba(255,255,255,0.6); word-break: break-word; overflow-wrap: anywhere; }
        .btn-done { background: #262626; color: #DDD; border: 1px solid #444; padding: 14px 28px; border-radius: 8px; font-size: 14px; font-weight: 700; cursor: pointer; }

        #confetti-layer { position: fixed; inset: 0; pointer-events: none; overflow: hidden; z-index: 500; }
        .confetti-piece { position: absolute; top: -20px; width: 8px; height: 14px; opacity: 0.95; animation: confetti-fall linear forwards; }
        @keyframes confetti-fall { to { transform: translateY(110vh) rotate(720deg); opacity: 0.2; } }
        #toast { position: fixed; bottom: 20px; left: 50%; transform: translateX(-50%) translateY(80px); background: #1A1A1A; border: 1px solid #FF6600; border-radius: 8px; padding: 10px 18px; font-size: 13px; opacity: 0; transition: 0.3s ease; z-index: 300; }
        #toast.show { transform: translateX(-50%) translateY(0); opacity: 1; }

        /* Presentation (full screen) mode: nothing but the draw — no admin menu, user name or browser bar. */
        .fs-toggle { position: fixed; top: 12px; right: 14px; z-index: 250; background: #262626; color: #DDD; border: 1px solid #444; border-radius: 8px; padding: 8px 14px; font-size: 13px; font-weight: 700; cursor: pointer; transition: opacity 0.4s; }
        .fs-toggle:hover { background: #333; }
        body.presenting { padding: 24px; display: flex; align-items: center; justify-content: center; cursor: default; }
        body.presenting .admin-nav { display: none; }
        body.presenting .stage { max-width: 980px; }
        body.presenting .stage-brand { font-size: clamp(16px, 2.4vh, 26px); margin-bottom: 2vh; }
        body.presenting .info-bar .dealer { font-size: clamp(20px, 4vh, 40px); }
        body.presenting .info-bar .title { font-size: clamp(14px, 2.2vh, 22px); }
        body.presenting .wheel-stage { width: min(68vh, 90vw); }
        body.presenting .card { padding: 2.4vh 22px; }
        body.presenting .fs-toggle.idle { opacity: 0; }
        body.presenting.hide-cursor { cursor: none; }

        @media (max-width: 520px) {
            body { padding: 14px; }
            .cd-unit { min-width: 58px; }
            .cd-num { font-size: 1.6rem; }
            .btn-wheel { width: 100%; font-size: 16px; padding: 16px 20px; }
        }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/../includes/admin_nav.php'; ?>
<button class="fs-toggle" id="fs-toggle" type="button">⛶ Full screen</button>
<div class="stage">
    <div class="stage-brand">Welloo Bonanza — Live Draw</div>

    <div class="info-bar" id="info-bar" style="display:none;">
        <div class="label">This week's draw</div>
        <div class="title" id="info-title"></div>
        <div class="dealer" id="info-dealer"></div>
        <div class="meta" id="info-meta"></div>
    </div>

    <div class="error-box" id="error-box"></div>

    <div class="card" id="view-loading"><p>Loading…</p></div>

    <div class="card" id="view-none" style="display:none;">
        <h2>No draw scheduled</h2>
        <p>There is no draw open right now. The admin will set up the next draw.</p>
    </div>

    <div class="card" id="view-empty" style="display:none;">
        <h2>No eligible entries</h2>
        <p>This draw has no eligible entries left. Please contact the admin.</p>
    </div>

    <div class="card" id="view-waiting" style="display:none;">
        <h2>The draw starts in</h2>
        <div class="countdown">
            <div class="cd-unit"><div class="cd-num" id="cd-d">00</div><div class="cd-lbl">Days</div></div>
            <div class="cd-unit"><div class="cd-num" id="cd-h">00</div><div class="cd-lbl">Hours</div></div>
            <div class="cd-unit"><div class="cd-num" id="cd-m">00</div><div class="cd-lbl">Mins</div></div>
            <div class="cd-unit"><div class="cd-num" id="cd-s">00</div><div class="cd-lbl">Secs</div></div>
        </div>
        <p id="cd-when" style="margin-top:12px;"></p>
        <p style="margin-top:8px;">The wheel opens automatically at the scheduled time.</p>
    </div>

    <div class="card" id="view-ready" style="display:none;">
        <div class="wheel-stage"><canvas id="ball-canvas" width="420" height="420"></canvas></div>
        <button class="btn-wheel" id="spin-btn" disabled>🎰 START DRAW</button>
        <div class="one-chance">One spin only — the result is final.</div>
    </div>

    <div class="card" id="view-completed" style="display:none;">
        <h2>🎉 Draw completed</h2>
        <p id="done-winner" style="font-size:18px; color:#FFF; font-weight:800; margin:10px 0 4px;"></p>
        <p id="done-loc"></p>
    </div>
</div>

<div class="modal-overlay" id="winnerModal">
    <div class="winner-modal-box">
        <div class="emoji">🎉</div>
        <h2 id="winner-modal-name">Winner Name</h2>
        <div class="winner-meta">
            <div id="winner-modal-line1"></div>
            <div id="winner-modal-line2"></div>
        </div>
        <button class="btn-done" id="btn-done">Done</button>
    </div>
</div>

<div class="modal-overlay" id="confirmModal">
    <div class="winner-modal-box" style="max-width:440px; padding:28px;">
        <h2 style="font-size:1.4rem;">Start the draw?</h2>
        <p style="color:#CCC; margin:10px 0 22px; line-height:1.5;">You only get <strong>ONE</strong> draw and the result is final.</p>
        <div style="display:flex; gap:10px; justify-content:center; flex-wrap:wrap;">
            <button class="btn-wheel" id="confirm-yes" style="font-size:15px; padding:14px 26px;">Start draw</button>
            <button class="btn-done" id="confirm-no">Not yet</button>
        </div>
    </div>
</div>

<div id="confetti-layer"></div>
<div id="toast"></div>

<script src="/admin/assets/draw-balls.js"></script>
<script>
    const API = '/api/operator_draw.php';
    const VIEWS = ['loading', 'none', 'empty', 'waiting', 'ready', 'completed'];
    let current = null;
    let countdownTimer = null;
    let wheelLoadedFor = null;

    function showView(name) {
        VIEWS.forEach(v => { document.getElementById('view-' + v).style.display = v === name ? 'block' : 'none'; });
    }

    function showError(msg) {
        const box = document.getElementById('error-box');
        box.innerText = msg || '';
        box.style.display = msg ? 'block' : 'none';
    }

    function setInfo(d, meta) {
        const bar = document.getElementById('info-bar');
        if (!d.title) { bar.style.display = 'none'; return; }
        document.getElementById('info-title').innerText = d.title;
        document.getElementById('info-dealer').innerText = d.dealer_label || '';
        document.getElementById('info-meta').innerText = meta || '';
        bar.style.display = 'block';
    }

    async function fetchState() {
        const res = await fetch(API, { headers: { 'Accept': 'application/json' }, cache: 'no-store' });
        return res.json();
    }

    function pad(n) { return String(n).padStart(2, '0'); }

    // "2026-12-10 16:00:00" -> "Dec 10, 2026, 4:00 PM" (the server value is already Sri Lanka time).
    function formatWhen(s) {
        const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(String(s || ''));
        if (!m) return '';
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        const h = parseInt(m[4], 10);
        return months[parseInt(m[2], 10) - 1] + ' ' + parseInt(m[3], 10) + ', ' + m[1] + ', ' + ((h % 12) || 12) + ':' + m[5] + ' ' + (h >= 12 ? 'PM' : 'AM');
    }

    function startCountdown(seconds) {
        clearInterval(countdownTimer);
        const end = performance.now() + seconds * 1000;
        function tick() {
            const left = Math.max(0, Math.ceil((end - performance.now()) / 1000));
            document.getElementById('cd-d').innerText = pad(Math.floor(left / 86400));
            document.getElementById('cd-h').innerText = pad(Math.floor((left % 86400) / 3600));
            document.getElementById('cd-m').innerText = pad(Math.floor((left % 3600) / 60));
            document.getElementById('cd-s').innerText = pad(left % 60);
            if (left <= 0) {
                clearInterval(countdownTimer);
                // The server decides when the draw opens; keep asking until it agrees.
                setTimeout(refresh, 600);
            }
        }
        tick();
        countdownTimer = setInterval(tick, 250);
    }

    async function refresh() {
        let d;
        try {
            d = await fetchState();
        } catch (e) {
            showError('Connection problem — retrying…');
            setTimeout(refresh, 3000);
            return;
        }
        if (d.status !== 'success') {
            showError(d.message || 'Could not load the draw');
            return;
        }
        showError('');
        current = d;

        if (d.state === 'waiting') {
            setInfo(d, '');
            document.getElementById('cd-when').innerText = 'Scheduled for ' + d.scheduled_at.replace(' ', ' at ').slice(0, 19);
            showView('waiting');
            startCountdown(d.seconds_until);
        } else if (d.state === 'ready') {
            clearInterval(countdownTimer);
            setInfo(d, 'Entries submitted until ' + formatWhen(d.cutoff) + ' loaded');
            showView('ready');
            if (wheelLoadedFor !== d.draw_id) {
                wheelLoadedFor = d.draw_id;
                DrawBalls.load(d.pool);
            }
        } else if (d.state === 'completed') {
            clearInterval(countdownTimer);
            setInfo(d, 'Drawn ' + (d.drawn_at || ''));
            document.getElementById('done-winner').innerText = d.winner.name;
            document.getElementById('done-loc').innerText = 'From ' + d.winner.town + ', ' + d.winner.district + ' District';
            showView('completed');
        } else if (d.state === 'empty') {
            setInfo(d, '');
            showView('empty');
        } else {
            setInfo({}, '');
            showView('none');
        }
    }

    function showWinnerModal(w) {
        document.getElementById('winner-modal-name').innerText = w.name;
        document.getElementById('winner-modal-line1').innerText = 'From ' + w.town + ', ' + w.district + ' District';
        const line2 = document.getElementById('winner-modal-line2');
        line2.innerHTML = '';
        const badge = document.createElement('div');
        badge.className = 'dealer-badge';
        badge.innerText = 'Nominated Dealer / Store';
        const name = document.createElement('div');
        name.className = 'dealer-name';
        name.innerText = w.dealer;
        line2.appendChild(badge);
        line2.appendChild(name);
        document.getElementById('winnerModal').classList.add('open');
    }

    DrawBalls.init({
        canvasId: 'ball-canvas',
        onReady: function () { document.getElementById('spin-btn').disabled = false; },
        onSpinStart: function () { document.getElementById('spin-btn').disabled = true; },
        onRejected: function (message) {
            showError(message);
            setTimeout(refresh, 2500);
        },
        onComplete: showWinnerModal
    });

    async function requestSpin() {
        const res = await fetch(API, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify({ action: 'spin', draw_id: current.draw_id })
        });
        return res.json();
    }

    // In-page confirmation (a browser confirm() would show the site address on a public screen).
    document.getElementById('spin-btn').addEventListener('click', function () {
        document.getElementById('confirmModal').classList.add('open');
    });
    document.getElementById('confirm-no').addEventListener('click', function () {
        document.getElementById('confirmModal').classList.remove('open');
    });
    document.getElementById('confirm-yes').addEventListener('click', function () {
        document.getElementById('confirmModal').classList.remove('open');
        showError('');
        DrawBalls.spin(requestSpin);
    });

    /* ---------- full screen / presentation mode ---------- */
    const fsBtn = document.getElementById('fs-toggle');
    let idleTimer = null;

    function isFull() { return !!(document.fullscreenElement || document.webkitFullscreenElement); }

    function applyPresenting(on) {
        document.body.classList.toggle('presenting', on);
        fsBtn.innerText = on ? '✕ Exit full screen' : '⛶ Full screen';
        wake();
    }

    function wake() {
        // Hide the button and the cursor shortly after the mouse stops, so the screen is clean.
        fsBtn.classList.remove('idle');
        document.body.classList.remove('hide-cursor');
        clearTimeout(idleTimer);
        if (document.body.classList.contains('presenting')) {
            idleTimer = setTimeout(function () {
                fsBtn.classList.add('idle');
                document.body.classList.add('hide-cursor');
            }, 2500);
        }
    }

    function toggleFull() {
        if (isFull() || document.body.classList.contains('presenting')) {
            if (isFull()) (document.exitFullscreen || document.webkitExitFullscreen).call(document);
            applyPresenting(false);
            return;
        }
        const el = document.documentElement;
        const req = el.requestFullscreen || el.webkitRequestFullscreen;
        // Browsers without the Fullscreen API (iPhone) still get the clean layout.
        if (req) req.call(el).catch(function () {});
        applyPresenting(true);
    }

    fsBtn.addEventListener('click', toggleFull);
    document.addEventListener('fullscreenchange', function () { if (!isFull()) applyPresenting(false); });
    document.addEventListener('webkitfullscreenchange', function () { if (!isFull()) applyPresenting(false); });
    document.addEventListener('mousemove', wake);
    document.addEventListener('keydown', function (e) {
        if ((e.key === 'f' || e.key === 'F') && !e.ctrlKey && !e.metaKey && !e.altKey) toggleFull();
    });

    document.getElementById('btn-done').addEventListener('click', function () {
        document.getElementById('winnerModal').classList.remove('open');
        refresh();
    });

    refresh();
</script>
</body>
</html>
