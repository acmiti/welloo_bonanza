<?php
// admin/draw_winners.php — winners log for the draw manager: contact numbers, awarded tick,
// and a shareable social media post (no contact details on the post).
require_once __DIR__ . '/../includes/auth.php';

check_access(['admin', 'draw_manager']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php require __DIR__ . '/../includes/gtag.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Winners | Welloo Bonanza</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', Roboto, sans-serif; }
        body { background: #0F0F0F; color: #FFF; padding: 20px; }
        .wrapper { max-width: 1150px; margin: 0 auto; }
        h1 { color: #FF6600; font-size: 24px; margin-bottom: 6px; }
        .sub { color: #888; font-size: 13px; margin-bottom: 18px; }
        .toolbar { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin-bottom: 14px; }
        .toolbar input { flex: 1; min-width: 200px; background: #141414; border: 1px solid #333; color: #FFF; padding: 10px 12px; border-radius: 8px; font-size: 14px; }
        .pill { background: #1A1A1A; border: 1px solid #333; border-radius: 20px; padding: 6px 14px; font-size: 12px; color: #AAA; }
        .card { background: #1A1A1A; border: 1px solid #333; border-radius: 12px; overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 860px; }
        th, td { padding: 11px 12px; text-align: left; font-size: 13px; border-bottom: 1px solid #2A2A2A; vertical-align: middle; }
        th { color: #AAA; text-transform: uppercase; font-size: 11px; background: #222; }
        td.name { font-weight: 800; }
        a.tel { color: #4DA6FF; text-decoration: none; font-weight: 700; }
        .muted { color: #777; font-size: 11.5px; }
        .awd { display: flex; align-items: center; gap: 8px; }
        .awd input { width: 18px; height: 18px; accent-color: #25D366; cursor: pointer; }
        .awd input:disabled { cursor: not-allowed; }
        tr.done td { opacity: 0.75; }
        .btn { background: #FF6600; color: #000; border: none; padding: 8px 14px; font-weight: bold; border-radius: 6px; font-size: 12px; cursor: pointer; }
        .btn.secondary { background: #262626; color: #DDD; border: 1px solid #444; }
        .btn.danger { background: #2A1212; color: #FF6B6B; border: 1px solid #FF3333; }
        .vbadge { display: inline-block; padding: 3px 9px; border-radius: 20px; font-size: 10px; font-weight: 800; text-transform: uppercase; cursor: pointer; border: none; }
        .vbadge.verified { background: rgba(37,211,102,0.15); color: #25D366; }
        .vbadge.pending { background: rgba(255,153,0,0.15); color: #FF9900; }
        .msg { display: none; background: rgba(255,51,51,0.1); border: 1px solid #FF3333; color: #FF6B6B; padding: 10px 12px; border-radius: 8px; font-size: 13px; font-weight: 600; margin-bottom: 12px; }

        .modal-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.88); display: none; justify-content: center; align-items: flex-start; z-index: 400; padding: 20px; overflow-y: auto; }
        .modal-overlay.open { display: flex; }
        .modal-box { background: #1A1A1A; border: 2px solid #FF6600; border-radius: 14px; max-width: 560px; width: 100%; padding: 22px; margin: auto; }
        .modal-box h2 { color: #FF9900; font-size: 18px; margin-bottom: 12px; }
        #poster { width: 100%; max-width: 480px; display: block; margin: 0 auto 14px; border-radius: 10px; border: 1px solid #333; }
        textarea { width: 100%; min-height: 170px; background: #141414; border: 1px solid #333; color: #FFF; padding: 10px 12px; border-radius: 8px; font-size: 13px; line-height: 1.5; margin-bottom: 12px; }
        .row { display: flex; gap: 8px; flex-wrap: wrap; }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/../includes/admin_nav.php'; ?>
<div class="wrapper">
    <h1>Winners</h1>
    <div class="sub">Contact numbers are for locating and awarding winners. The social media post never includes a contact number.</div>

    <div class="msg" id="msg"></div>

    <div class="toolbar">
        <input type="text" id="search" placeholder="Search name, phone, town, dealer…" oninput="render()">
        <span class="pill" id="count-pill">—</span>
        <span class="pill" id="awarded-pill">—</span>
        <a class="btn secondary" id="btn-export" href="/api/export_winners.php" style="display:none; text-decoration:none;">Export CSV</a>
    </div>

    <div class="card">
        <table>
            <thead>
                <tr><th>Awarded</th><th>Winner</th><th>Contact</th><th>Location</th><th>Dealer</th><th>Draw</th><th>Won</th><th id="th-admin"></th></tr>
            </thead>
            <tbody id="body"><tr><td colspan="8" style="color:#777;">Loading…</td></tr></tbody>
        </table>
    </div>
</div>

<div class="modal-overlay" id="postModal">
    <div class="modal-box">
        <h2>Social media post</h2>
        <canvas id="poster" width="1080" height="1080"></canvas>
        <label style="color:#AAA; font-size:11px; text-transform:uppercase; font-weight:700;">Caption (edit before sharing)</label>
        <textarea id="caption"></textarea>
        <div class="row">
            <button class="btn" onclick="downloadPoster()">Download image</button>
            <button class="btn secondary" onclick="copyCaption()">Copy caption</button>
            <button class="btn secondary" id="btn-share" onclick="sharePost()" style="display:none;">Share…</button>
            <button class="btn secondary" onclick="closePost()" style="margin-left:auto;">Close</button>
        </div>
    </div>
</div>

<div class="modal-overlay" id="removeModal">
    <div class="modal-box" style="max-width:460px;">
        <h2>Remove winner</h2>
        <p style="font-size:13px; color:#AAA; margin-bottom:12px;">Removing <strong id="remove-name"></strong> clears their win and awarded mark and closes the draw they won, so a new one can be run.</p>
        <label style="color:#AAA; font-size:11px; text-transform:uppercase; font-weight:700;">Reason (required)</label>
        <textarea id="remove-reason" style="min-height:80px;" placeholder="e.g. Test draw / could not verify the winner"></textarea>
        <label style="display:flex; gap:8px; align-items:center; font-size:13px; color:#DDD; margin-bottom:14px; cursor:pointer;">
            <input type="checkbox" id="remove-delete"> Also delete the entry itself (cannot be undone)
        </label>
        <div class="row">
            <button class="btn danger" onclick="confirmRemove()">Remove winner</button>
            <button class="btn secondary" onclick="document.getElementById('removeModal').classList.remove('open')" style="margin-left:auto;">Cancel</button>
        </div>
    </div>
</div>

<script>
    const API = '/api/draw_winners.php';
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    let winners = [];
    let canUnaward = false;
    let currentWinner = null;

    function showMsg(text) {
        const el = document.getElementById('msg');
        el.innerText = text || '';
        el.style.display = text ? 'block' : 'none';
    }

    function fmt(s) {
        const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(String(s || ''));
        if (!m) return '—';
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        const h = parseInt(m[4], 10);
        return months[parseInt(m[2], 10) - 1] + ' ' + parseInt(m[3], 10) + ', ' + m[1] + ' ' + ((h % 12) || 12) + ':' + m[5] + ' ' + (h >= 12 ? 'PM' : 'AM');
    }

    async function load() {
        try {
            const res = await fetch(API, { headers: { 'Accept': 'application/json' }, cache: 'no-store' });
            const data = await res.json();
            if (data.status !== 'success') { showMsg(data.message || 'Could not load winners'); return; }
            winners = data.winners;
            canUnaward = data.can_unaward;
            document.getElementById('btn-export').style.display = canUnaward ? 'inline-block' : 'none';
            showMsg('');
            render();
        } catch (e) { showMsg('Connection problem — please refresh.'); }
    }

    function render() {
        const q = document.getElementById('search').value.trim().toLowerCase();
        const list = winners.filter(w => !q || [w.name, w.phone, w.town, w.district, w.dealer, w.draw_title, w.batch_name].join(' ').toLowerCase().includes(q));
        document.getElementById('count-pill').innerText = list.length + ' winner' + (list.length === 1 ? '' : 's');
        document.getElementById('awarded-pill').innerText = winners.filter(w => w.awarded == 1).length + ' awarded / ' + winners.length;

        const body = document.getElementById('body');
        if (!list.length) { body.innerHTML = '<tr><td colspan="8" style="color:#777;">No winners found.</td></tr>'; return; }
        body.innerHTML = list.map(w => {
            const done = w.awarded == 1;
            const locked = done && !canUnaward;
            const awardedInfo = done ? '<div class="muted">' + esc(fmt(w.awarded_at)) + (w.awarded_by_name ? ' · ' + esc(w.awarded_by_name) : '') + '</div>' : '';
            return '<tr class="' + (done ? 'done' : '') + '">' +
                '<td><div class="awd"><input type="checkbox" ' + (done ? 'checked ' : '') + (locked ? 'disabled ' : '') + 'onchange="toggleAwarded(' + w.id + ', this)"><span>' + (done ? 'Awarded' : 'Pending') + '</span></div>' + awardedInfo + '</td>' +
                '<td class="name">' + esc(w.name) + '</td>' +
                '<td><a class="tel" href="tel:' + esc(w.phone) + '">' + esc(w.phone) + '</a></td>' +
                '<td>' + esc(w.town) + '<div class="muted">' + esc(w.district) + ' District</div></td>' +
                '<td>' + esc(w.dealer) + '</td>' +
                '<td>' + esc(w.draw_title || w.batch_name || '—') + '</td>' +
                '<td>' + esc(fmt(w.won_at)) + '</td>' +
                '<td><div class="row"><button class="btn" onclick="openPost(' + w.id + ')">Create post</button>' +
                (canUnaward ? '<button class="vbadge ' + esc(w.verification_status) + '" title="Toggle verification" onclick="toggleVerified(' + w.id + ')">' + esc(w.verification_status) + '</button>' +
                    '<button class="btn danger" onclick="openRemove(' + w.id + ')">Remove</button>' : '') +
                '</div></td></tr>';
        }).join('');
    }

    async function toggleAwarded(id, box) {
        const w = winners.find(x => x.id == id);
        const want = box.checked;
        if (!confirm(want ? 'Mark ' + w.name + ' as AWARDED? This means the winner has been located and has received the prize.' : 'Remove the awarded mark for ' + w.name + '?')) {
            box.checked = !want;
            return;
        }
        try {
            const res = await fetch(API, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify({ action: 'award', entry_id: id, awarded: want }) });
            const data = await res.json();
            if (data.status !== 'success') { showMsg(data.message || 'Could not update'); box.checked = !want; return; }
            showMsg('');
        } catch (e) { showMsg('Connection problem — please try again.'); box.checked = !want; return; }
        load();
    }

    /* ---------- admin: verify / remove ---------- */

    let removingId = null;

    async function adminPost(url, body) {
        const res = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify(body) });
        return res.json();
    }

    async function toggleVerified(id) {
        const data = await adminPost('/api/winners.php', { action: 'toggle_verification', entry_id: id });
        if (data.status !== 'success') { showMsg(data.message || 'Could not update verification'); return; }
        load();
    }

    function openRemove(id) {
        const w = winners.find(x => x.id == id);
        if (!w) return;
        removingId = id;
        document.getElementById('remove-name').innerText = w.name;
        document.getElementById('remove-reason').value = '';
        document.getElementById('remove-delete').checked = false;
        document.getElementById('removeModal').classList.add('open');
    }

    async function confirmRemove() {
        const reason = document.getElementById('remove-reason').value.trim();
        if (!reason) { alert('Please enter a reason.'); return; }
        const del = document.getElementById('remove-delete').checked;
        if (del && !confirm('This will permanently delete the entry as well. Continue?')) return;

        const data = await adminPost('/api/winners.php', { action: 'disqualify', entry_id: removingId, reason });
        if (data.status !== 'success') { showMsg(data.message || 'Could not remove the winner'); return; }
        if (del) {
            const d = await adminPost('/api/delete_entries.php', { entry_ids: [removingId] });
            if (d.status !== 'success') showMsg(d.message || 'Winner removed, but the entry could not be deleted');
        }
        document.getElementById('removeModal').classList.remove('open');
        load();
    }

    /* ---------- social media post (no contact details) ---------- */

    function fitFont(ctx, text, weight, startSize, maxWidth) {
        let size = startSize;
        ctx.font = weight + ' ' + size + 'px "Segoe UI", Arial, sans-serif';
        while (ctx.measureText(text).width > maxWidth && size > 28) {
            size -= 2;
            ctx.font = weight + ' ' + size + 'px "Segoe UI", Arial, sans-serif';
        }
        return size;
    }

    function loadLogo() {
        return new Promise(resolve => {
            const img = new Image();
            img.onload = () => resolve(img);
            img.onerror = () => resolve(null);
            img.src = '/welloo-always-dinum-logo.webp';
        });
    }

    async function drawPoster(w) {
        const c = document.getElementById('poster');
        const ctx = c.getContext('2d');
        const W = 1080, H = 1080, cx = W / 2;

        const bg = ctx.createLinearGradient(0, 0, 0, H);
        bg.addColorStop(0, '#1A0A00');
        bg.addColorStop(1, '#0A0A0A');
        ctx.fillStyle = bg;
        ctx.fillRect(0, 0, W, H);

        const glow = ctx.createRadialGradient(cx, 520, 40, cx, 520, 560);
        glow.addColorStop(0, 'rgba(255,102,0,0.28)');
        glow.addColorStop(1, 'rgba(255,102,0,0)');
        ctx.fillStyle = glow;
        ctx.fillRect(0, 0, W, H);

        ctx.strokeStyle = '#FF6600';
        ctx.lineWidth = 10;
        ctx.strokeRect(28, 28, W - 56, H - 56);

        const logo = await loadLogo();
        let y = 100;
        if (logo) {
            const lh = 180, lw = logo.width * (lh / logo.height);
            ctx.drawImage(logo, cx - lw / 2, y - 30, lw, lh);
            y += lh - 10;
        } else {
            ctx.fillStyle = '#FF6600';
            ctx.font = '900 44px "Segoe UI", Arial, sans-serif';
            ctx.textAlign = 'center';
            ctx.fillText('WELLOO ALWAYS DINUM BONANZA', cx, y + 40);
            y += 90;
        }

        ctx.textAlign = 'center';
        ctx.fillStyle = '#FF9900';
        ctx.font = '800 38px "Segoe UI", Arial, sans-serif';
        ctx.fillText('CONGRATULATIONS TO OUR WINNER', cx, y + 40);

        ctx.fillStyle = '#FFFFFF';
        const nameSize = fitFont(ctx, w.name, '900', 110, W - 160);
        ctx.shadowColor = 'rgba(255,153,0,0.8)';
        ctx.shadowBlur = 30;
        ctx.fillText(w.name, cx, y + 190);
        ctx.shadowBlur = 0;

        ctx.fillStyle = '#DDDDDD';
        fitFont(ctx, 'From ' + w.town + ', ' + w.district + ' District', '600', 48, W - 160);
        ctx.fillText('From ' + w.town + ', ' + w.district + ' District', cx, y + 270);

        // dealer badge + name
        const badge = 'NOMINATED DEALER / STORE';
        ctx.font = '800 26px "Segoe UI", Arial, sans-serif';
        const bw = ctx.measureText(badge).width + 60;
        ctx.fillStyle = 'rgba(255,153,0,0.16)';
        ctx.strokeStyle = '#FF9900';
        ctx.lineWidth = 3;
        const bx = cx - bw / 2, by = y + 330;
        ctx.beginPath();
        ctx.roundRect ? ctx.roundRect(bx, by, bw, 54, 27) : ctx.rect(bx, by, bw, 54);
        ctx.fill();
        ctx.stroke();
        ctx.fillStyle = '#FF9900';
        ctx.fillText(badge, cx, by + 37);

        ctx.fillStyle = '#FFFFFF';
        fitFont(ctx, w.dealer, '900', 76, W - 160);
        ctx.shadowColor = 'rgba(255,153,0,0.85)';
        ctx.shadowBlur = 24;
        ctx.fillText(w.dealer, cx, by + 140);
        ctx.shadowBlur = 0;

        ctx.fillStyle = '#AAAAAA';
        ctx.font = '600 30px "Segoe UI", Arial, sans-serif';
        const drawLabel = (w.draw_title || w.batch_name || '') + (w.won_at ? ' · ' + fmt(w.won_at).replace(/ \d+:\d+ [AP]M$/, '') : '');
        ctx.fillText(drawLabel, cx, H - 170);

        ctx.fillStyle = '#FF6600';
        ctx.font = '800 30px "Segoe UI", Arial, sans-serif';
        ctx.fillText('Everyone is a winner  |  Register FREE', cx, H - 110);
        ctx.fillStyle = '#777777';
        ctx.font = '600 24px "Segoe UI", Arial, sans-serif';
        ctx.fillText('Welloo Sri Lanka  ·  RIT Distributors', cx, H - 66);
    }

    function captionFor(w) {
        const site = location.origin + '/';
        return '🎉 CONGRATULATIONS! 🎉\n\n' +
            w.name + ' from ' + w.town + ', ' + w.district + ' District is our Welloo Always Dinum Bonanza winner' +
            (w.draw_title ? ' for ' + w.draw_title : '') + '!\n\n' +
            'Nominated dealer / store: ' + w.dealer + '\n\n' +
            'Every week another lucky winner. Register FREE and you could be next 👉 ' + site + '\n\n' +
            '#Welloo #AlwaysDinum #Bonanza #SriLanka';
    }

    async function openPost(id) {
        currentWinner = winners.find(x => x.id == id);
        if (!currentWinner) return;
        document.getElementById('caption').value = captionFor(currentWinner);
        document.getElementById('postModal').classList.add('open');
        document.getElementById('btn-share').style.display = (navigator.share && navigator.canShare) ? 'inline-block' : 'none';
        await drawPoster(currentWinner);
    }

    function closePost() { document.getElementById('postModal').classList.remove('open'); }

    function posterBlob() {
        return new Promise(resolve => document.getElementById('poster').toBlob(resolve, 'image/png'));
    }

    async function downloadPoster() {
        const blob = await posterBlob();
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = 'welloo-winner-' + currentWinner.id + '.png';
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(a.href), 2000);
    }

    async function copyCaption() {
        const ta = document.getElementById('caption');
        try { await navigator.clipboard.writeText(ta.value); }
        catch (e) { ta.select(); document.execCommand('copy'); }
        alert('Caption copied');
    }

    async function sharePost() {
        const blob = await posterBlob();
        const file = new File([blob], 'welloo-winner.png', { type: 'image/png' });
        const data = { files: [file], text: document.getElementById('caption').value };
        try {
            if (navigator.canShare(data)) await navigator.share(data);
            else await navigator.share({ text: data.text });
        } catch (e) { /* cancelled */ }
    }

    load();
</script>
</body>
</html>
