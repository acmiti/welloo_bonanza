<?php
// admin/weekly_draw.php — admin sets up the weekly dealer draw that the draw manager runs.
require_once __DIR__ . '/../includes/auth.php';

check_access(['admin']);

$batches = $pdo->query(
    "SELECT b.id, b.batch_name, b.status, b.draw_datetime,
            (SELECT COUNT(*) FROM bonanza_entries e WHERE e.batch_id = b.id AND e.is_winner = 0) AS eligible
     FROM draw_batches b ORDER BY b.id DESC"
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php require __DIR__ . '/../includes/gtag.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Weekly Draw | Welloo Bonanza Admin</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', Roboto, sans-serif; }
        body { background: #0F0F0F; color: #FFF; padding: 20px; }
        .wrapper { max-width: 1100px; margin: 0 auto; }
        h1 { color: #FF6600; font-size: 24px; margin-bottom: 6px; }
        .sub { color: #888; font-size: 13px; margin-bottom: 22px; line-height: 1.5; }
        h2 { color: #FF9900; font-size: 16px; margin: 26px 0 12px; }
        .card { background: #1A1A1A; border: 1px solid #333; border-radius: 12px; padding: 18px; }
        label.lbl { display: block; color: #CCC; font-size: 11px; font-weight: 700; text-transform: uppercase; margin-bottom: 6px; }
        input[type=text], input[type=datetime-local] { width: 100%; background: #141414; border: 1px solid #333; color: #FFF; padding: 10px 12px; border-radius: 8px; font-size: 14px; }
        .row { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px; }
        .btn { background: #FF6600; color: #000; border: none; padding: 10px 18px; font-weight: bold; border-radius: 6px; font-size: 13px; cursor: pointer; }
        .btn.secondary { background: #262626; color: #DDD; border: 1px solid #444; }
        .btn.danger { background: #2A1212; color: #FF6B6B; border: 1px solid #FF3333; }
        .btn:disabled { opacity: 0.4; cursor: not-allowed; }
        .checklist { max-height: 220px; overflow-y: auto; background: #141414; border: 1px solid #333; border-radius: 8px; padding: 6px 10px; }
        .checklist label { display: flex; align-items: center; gap: 10px; padding: 6px 0; font-size: 13px; color: #DDD; cursor: pointer; border-bottom: 1px solid #1F1F1F; }
        .checklist label:last-child { border-bottom: none; }
        .checklist .count { margin-left: auto; color: #888; font-size: 12px; }
        .tools { display: flex; gap: 8px; margin-bottom: 8px; }
        .tools .btn { padding: 5px 12px; font-size: 12px; }
        .list-search { width: 100%; background: #141414; border: 1px solid #333; color: #FFF; padding: 7px 10px; border-radius: 8px; font-size: 12.5px; margin-bottom: 6px; }
        .opt { color: #777; font-weight: 600; text-transform: none; }
        .hint { color: #777; font-size: 11.5px; margin-top: 6px; }
        .msg { display: none; padding: 10px 12px; border-radius: 8px; font-size: 13px; font-weight: 600; margin-bottom: 14px; }
        .msg.ok { background: rgba(37,211,102,0.1); border: 1px solid #25D366; color: #25D366; }
        .msg.err { background: rgba(255,51,51,0.1); border: 1px solid #FF3333; color: #FF6B6B; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 10px 12px; text-align: left; font-size: 13px; border-bottom: 1px solid #2A2A2A; }
        th { color: #AAA; text-transform: uppercase; font-size: 11px; }
        .badge { display: inline-block; padding: 3px 9px; border-radius: 20px; font-size: 10px; font-weight: 800; text-transform: uppercase; }
        .b-ready { background: rgba(37,211,102,0.15); color: #25D366; }
        .b-completed { background: rgba(255,153,0,0.15); color: #FF9900; }
        .b-closed { background: #262626; color: #888; }
        .scroll { overflow-x: auto; }
        .event { font-size: 12px; color: #BBB; padding: 6px 0; border-bottom: 1px solid #222; }
        .event b { color: #FF9900; }
        @media (max-width: 700px) { .row { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/../includes/admin_nav.php'; ?>
<div class="wrapper">
    <h1>Weekly Dealer Draw</h1>
    <div class="sub">
        Choose the batches, set who the draw is for (any mix of districts, cities and dealers), and set the start time. The draw manager then gets a countdown and
        exactly one spin once the time arrives. The draw screen uses only the matching entries. Announce who the draw is for
        dealer to entrants in advance and keep it consistent with the Terms.
    </div>

    <div class="msg" id="msg"></div>

    <div class="card">
        <div class="row">
            <div>
                <label class="lbl" for="wd-title">Draw title</label>
                <input type="text" id="wd-title" placeholder="e.g. Week 17 Draw — Kinniya">
            </div>
            <div>
                <label class="lbl" for="wd-when">Draw starts (Sri Lanka time)</label>
                <input type="datetime-local" id="wd-when">
            </div>
        </div>

        <div class="row">
            <div>
                <label class="lbl">1. Batches included</label>
                <div class="tools">
                    <button type="button" class="btn secondary" onclick="setAllBatches(true)">Select All</button>
                    <button type="button" class="btn secondary" onclick="setAllBatches(false)">Clear All</button>
                </div>
                <div class="checklist" id="batch-list">
                    <?php foreach ($batches as $b): ?>
                        <label>
                            <input type="checkbox" class="wd-batch" value="<?= (int) $b['id'] ?>" onchange="loadOptions()">
                            <span><?= htmlspecialchars($b['batch_name']) ?> <span style="color:#888;">(<?= htmlspecialchars($b['status']) ?>)</span></span>
                            <span class="count"><?= (int) $b['eligible'] ?> entries</span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div>
                <label class="lbl">2. Districts <span class="opt">(optional)</span></label>
                <input type="text" class="list-search" placeholder="Search districts…" oninput="filterList('district-list', this.value)">
                <div class="checklist" id="district-list"><div class="hint" style="padding:8px 0;">Select batches first.</div></div>
            </div>
        </div>

        <div class="row">
            <div>
                <label class="lbl">3. Cities / towns <span class="opt">(optional)</span></label>
                <input type="text" class="list-search" placeholder="Search cities…" oninput="filterList('city-list', this.value)">
                <div class="checklist" id="city-list"><div class="hint" style="padding:8px 0;">Select batches first.</div></div>
            </div>
            <div>
                <label class="lbl">4. Dealers <span class="opt">(optional)</span></label>
                <input type="text" class="list-search" placeholder="Search dealers…" oninput="filterList('dealer-list', this.value)">
                <div class="checklist" id="dealer-list"><div class="hint" style="padding:8px 0;">Select batches first.</div></div>
            </div>
        </div>
        <div class="hint" style="margin:-4px 0 16px;">
            Tick any combination. Inside one list, any ticked value qualifies; across lists, an entry must match every list you used
            (for example: district Trincomalee AND dealers A or B). Tick nothing to open the draw to ALL entries in the chosen batches. Customers type dealer and city names by hand, so tick every spelling that belongs together.
        </div>

        <div class="row">
            <div>
                <label class="lbl" for="wd-label">Name shown on the draw screen (editable)</label>
                <input type="text" id="wd-label" placeholder="e.g. Kinniya &amp; Muttur Dealers — you can type anything">
            </div>
            <div style="display:flex; align-items:flex-end; gap:8px;">
                <button class="btn" id="btn-create" onclick="saveDraw()">Create Draw</button>
                <button class="btn secondary" id="btn-cancel-edit" style="display:none;" onclick="cancelEdit()">Cancel edit</button>
            </div>
        </div>
    </div>

    <h2>Draws</h2>
    <div class="card scroll">
        <table>
            <thead><tr><th>Title</th><th>Featured</th><th>Starts</th><th>Status</th><th>Winner</th><th>Re-draws</th><th></th></tr></thead>
            <tbody id="draws-body"><tr><td colspan="7" style="color:#777;">Loading…</td></tr></tbody>
        </table>
    </div>

    <h2>Audit log</h2>
    <div class="card" id="events"><div class="hint">Loading…</div></div>
</div>

<script>
    const API = '/api/weekly_draw.php';
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    function show(text, ok) {
        const el = document.getElementById('msg');
        el.className = 'msg ' + (ok ? 'ok' : 'err');
        el.innerText = text;
        el.style.display = 'block';
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function selectedBatches() {
        return [...document.querySelectorAll('.wd-batch:checked')].map(c => parseInt(c.value, 10));
    }

    function setAllBatches(on) {
        document.querySelectorAll('.wd-batch').forEach(c => { c.checked = on; });
        loadOptions();
    }

    const LISTS = [
        { key: 'districts', box: 'district-list', cls: 'wd-district' },
        { key: 'cities',    box: 'city-list',     cls: 'wd-city' },
        { key: 'dealers',   box: 'dealer-list',   cls: 'wd-dealer' }
    ];

    function checkedValues(cls) { return [...document.querySelectorAll('.' + cls + ':checked')].map(c => c.value); }

    function filterList(boxId, text) {
        const q = text.trim().toLowerCase();
        document.querySelectorAll('#' + boxId + ' label').forEach(l => { l.style.display = l.innerText.toLowerCase().includes(q) ? 'flex' : 'none'; });
    }

    // which: 'all' (batches changed / edit), 'cities' (a district was ticked -> cities + dealers),
    // 'dealers' (a city was ticked -> dealers only). Lists the admin is still choosing from are not re-drawn.
    async function loadOptions(keep, which) {
        which = which || 'all';
        const ids = selectedBatches();
        const sel = {};
        LISTS.forEach(l => { sel[l.key] = (keep && keep[l.key]) || checkedValues(l.cls); });

        if (!ids.length) {
            LISTS.forEach(l => { document.getElementById(l.box).innerHTML = '<div class="hint" style="padding:8px 0;">Select batches first.</div>'; });
            syncLabel();
            return;
        }
        const url = API + '?action=options&batch_ids=' + ids.join(',') +
            '&districts=' + encodeURIComponent(JSON.stringify(sel.districts)) +
            '&cities=' + encodeURIComponent(JSON.stringify(sel.cities));
        const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
        const data = await res.json();

        const redraw = which === 'all' ? ['districts', 'cities', 'dealers'] : which === 'cities' ? ['cities', 'dealers'] : ['dealers'];
        LISTS.filter(l => redraw.includes(l.key)).forEach(l => {
            const rows = data[l.key] || [];
            const box = document.getElementById(l.box);
            const search = box.previousElementSibling;
            const onChange = l.key === 'districts' ? "loadOptions(null,'cities')" : l.key === 'cities' ? "loadOptions(null,'dealers')" : 'syncLabel()';
            if (!rows.length) { box.innerHTML = '<div class="hint" style="padding:8px 0;">No matching entries.</div>'; return; }
            const keepSet = new Set(sel[l.key]);
            box.innerHTML = rows.map(r =>
                '<label><input type="checkbox" class="' + l.cls + '" value="' + esc(r.value) + '"' + (keepSet.has(r.value) ? ' checked' : '') + ' onchange="' + onChange + '"><span>' + esc(r.value) + '</span><span class="count">' + r.entries + '</span></label>'
            ).join('');
            if (search && search.classList.contains('list-search') && search.value) filterList(l.box, search.value);
        });
        syncLabel();
    }

    function syncLabel() {
        const labelEl = document.getElementById('wd-label');
        if (labelEl.dataset.edited) return;
        labelEl.value = [...checkedValues('wd-district'), ...checkedValues('wd-city'), ...checkedValues('wd-dealer')].join(' / ');
    }
    document.getElementById('wd-label').addEventListener('input', function () { this.dataset.edited = '1'; });

    let editingId = null;
    let drawsCache = [];

    function resetForm() {
        editingId = null;
        document.getElementById('wd-title').value = '';
        document.getElementById('wd-when').value = '';
        const label = document.getElementById('wd-label');
        label.value = '';
        delete label.dataset.edited;
        document.querySelectorAll('.wd-batch').forEach(c => { c.checked = false; });
        LISTS.forEach(l => { document.getElementById(l.box).innerHTML = '<div class="hint" style="padding:8px 0;">Select batches first.</div>'; });
        document.querySelectorAll('.list-search').forEach(i => { i.value = ''; });
        document.getElementById('btn-create').innerText = 'Create Draw';
        document.getElementById('btn-cancel-edit').style.display = 'none';
    }

    function cancelEdit() { resetForm(); }

    async function startEdit(id) {
        const d = drawsCache.find(x => x.id == id);
        if (!d) return;
        resetForm();
        editingId = d.id;
        document.getElementById('wd-title').value = d.title;
        document.getElementById('wd-when').value = String(d.scheduled_at).replace(' ', 'T').slice(0, 16);
        const batchIds = String(d.batch_ids).split(',').map(s => s.trim());
        document.querySelectorAll('.wd-batch').forEach(c => { c.checked = batchIds.includes(c.value); });
        const label = document.getElementById('wd-label');
        label.value = d.dealer_label;
        label.dataset.edited = '1';
        await loadOptions({
            districts: JSON.parse(d.districts || '[]'),
            cities: JSON.parse(d.cities || '[]'),
            dealers: JSON.parse(d.dealers || '[]')
        });
        label.value = d.dealer_label;
        document.getElementById('btn-create').innerText = 'Save Changes';
        document.getElementById('btn-cancel-edit').style.display = 'inline-block';
        show('Editing "' + d.title + '". Change what you need, then click Save Changes.', true);
    }

    async function saveDraw() {
        const dealers = checkedValues('wd-dealer');
        const districts = checkedValues('wd-district');
        const cities = checkedValues('wd-city');
        const body = {
            action: editingId ? 'update' : 'create',
            id: editingId,
            title: document.getElementById('wd-title').value.trim(),
            scheduled_at: document.getElementById('wd-when').value,
            batch_ids: selectedBatches(),
            dealers: dealers,
            districts: districts,
            cities: cities,
            dealer_label: document.getElementById('wd-label').value.trim()
        };
        const verb = editingId ? 'Save changes to' : 'Create';
        if (!confirm(verb + ' this draw for "' + (body.dealer_label || [...districts, ...cities, ...dealers].join(' / ') || 'ALL entries') + '"? The draw manager will get one spin at the scheduled time.')) return;
        const btn = document.getElementById('btn-create');
        btn.disabled = true;
        try {
            const res = await fetch(API, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify(body) });
            const data = await res.json();
            if (data.status === 'success') {
                show(editingId ? (data.message || 'Draw updated.') : 'Draw created with ' + data.eligible_entries + ' eligible entries.', true);
                resetForm();
                loadDraws();
            } else {
                show(data.message || 'Could not create the draw', false);
            }
        } finally { btn.disabled = false; }
    }

    async function act(action, id, promptText) {
        const reason = prompt(promptText);
        if (reason === null) return;
        if (!reason.trim()) { show('A reason is required.', false); return; }
        const res = await fetch(API, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify({ action, id, reason: reason.trim() }) });
        const data = await res.json();
        show(data.message || (data.status === 'success' ? 'Done' : 'Failed'), data.status === 'success');
        loadDraws();
    }

    async function loadDraws() {
        const res = await fetch(API, { headers: { 'Accept': 'application/json' } });
        const data = await res.json();
        if (data.status !== 'success') { show(data.message || 'Could not load draws', false); return; }

        drawsCache = data.draws;
        const body = document.getElementById('draws-body');
        if (!data.draws.length) {
            body.innerHTML = '<tr><td colspan="7" style="color:#777;">No draws yet.</td></tr>';
        } else {
            body.innerHTML = data.draws.map(d => {
                const winner = d.winner_name ? esc(d.winner_name) + ' <span style="color:#888;">(' + esc(d.winner_town) + ')</span>' : '—';
                let actions = '';
                if (d.status === 'completed') actions = '<button class="btn danger" onclick="act(\'reopen\',' + d.id + ',\'Reason for cancelling this result and re-opening the draw?\')">Cancel &amp; Re-open</button>';
                if (d.status === 'ready') actions = '<button class="btn secondary" onclick="startEdit(' + d.id + ')">Edit</button> <button class="btn secondary" onclick="act(\'close\',' + d.id + ',\'Reason for closing this draw?\')">Close</button>';
                return '<tr><td><strong>' + esc(d.title) + '</strong></td><td>' + esc(d.dealer_label) + '</td><td>' + esc(String(d.scheduled_at).slice(0, 16)) +
                    '</td><td><span class="badge b-' + esc(d.status) + '">' + esc(d.status) + '</span></td><td>' + winner + '</td><td>' + d.redraw_count + '</td><td>' + actions + '</td></tr>';
            }).join('');
        }

        const ev = document.getElementById('events');
        ev.innerHTML = data.events.length
            ? data.events.map(e => '<div class="event">' + esc(String(e.created_at).slice(0, 16)) + ' · draw #' + e.weekly_draw_id + ' · <b>' + esc(e.action) + '</b> · ' + esc(e.username || 'system') + (e.detail ? ' — ' + esc(e.detail) : '') + '</div>').join('')
            : '<div class="hint">No events yet.</div>';
    }

    loadDraws();
</script>
</body>
</html>
