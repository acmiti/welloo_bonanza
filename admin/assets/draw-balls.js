// admin/assets/draw-balls.js — tumbling ball-drum draw animation for the draw manager screen.
// The server decides and records the winner; this file only animates it. Balls carry real
// eligible entries (repeated to fill the drum) with tiny, unreadable names; one ball is drawn out.
(function () {
    const COLORS = ['#FF6600', '#FF9900', '#D64F00', '#B8860B', '#FFB347', '#E8590C'];
    const MAX_BALLS = 1000;
    const RN = 0.022;                 // ball radius in drum units (drum radius = 1)
    const GRAV = 7, E_WALL = 0.55, E_BALL = 0.7, SUBSTEPS = 3, VMAX = 6;
    const CELL = RN * 2;
    const GRID = Math.ceil(2 / CELL) + 2;
    const gridHead = new Int32Array(GRID * GRID);
    const gridNext = new Int32Array(MAX_BALLS);
    const sprites = {};               // pre-rendered ball images, one per colour
    const MIX_MS = 12000, PICK_A_MS = 1400, PICK_B_MS = 1700, HOLD_MS = 1300;
    const GATE = { x: 0, y: -0.62 };

    let canvas = null, ctx = null, hooks = {};
    let balls = [], mode = 'idle', modeT0 = 0, intensity = 0.16;
    let winner = null, picked = null, pickFrom = null, lastTs = 0, running = false;
    let audioCtx = null, lastClack = 0;

    /* ---------- audio / confetti ---------- */

    function getAudio() {
        const Ctor = window.AudioContext || window.webkitAudioContext;
        if (!Ctor) return null;
        if (!audioCtx) audioCtx = new Ctor();
        if (audioCtx.state === 'suspended') audioCtx.resume();
        return audioCtx;
    }

    function clack(strength) {
        const now = performance.now();
        if (!audioCtx || now - lastClack < 55) return;
        lastClack = now;
        try {
            const osc = audioCtx.createOscillator();
            const gain = audioCtx.createGain();
            osc.type = 'triangle';
            osc.frequency.value = 520 + Math.random() * 380;
            gain.gain.setValueAtTime(Math.min(0.09, 0.02 + strength * 0.012), audioCtx.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.0008, audioCtx.currentTime + 0.07);
            osc.connect(gain).connect(audioCtx.destination);
            osc.start();
            osc.stop(audioCtx.currentTime + 0.08);
        } catch (e) { /* silent fallback */ }
    }

    function fanfare() {
        const a = getAudio();
        if (!a) return;
        try {
            [523.25, 659.25, 783.99, 1046.5].forEach((freq, i) => {
                const osc = a.createOscillator();
                const gain = a.createGain();
                osc.type = 'triangle';
                osc.frequency.value = freq;
                const t = a.currentTime + i * 0.12;
                gain.gain.setValueAtTime(0.0001, t);
                gain.gain.exponentialRampToValueAtTime(0.25, t + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.0001, t + 0.5);
                osc.connect(gain).connect(a.destination);
                osc.start(t);
                osc.stop(t + 0.55);
            });
        } catch (e) { /* silent fallback */ }
    }

    function confetti() {
        const layer = document.getElementById('confetti-layer');
        if (!layer) return;
        const colors = ['#FF6600', '#FF9900', '#25D366', '#4DA6FF', '#FFFFFF'];
        for (let i = 0; i < 60; i++) {
            const piece = document.createElement('div');
            piece.className = 'confetti-piece';
            piece.style.left = Math.random() * 100 + 'vw';
            piece.style.background = colors[Math.floor(Math.random() * colors.length)];
            piece.style.animationDuration = (2 + Math.random() * 1.5) + 's';
            layer.appendChild(piece);
            setTimeout(() => piece.remove(), 4000);
        }
    }

    /* ---------- physics (drum radius = 1, y points down) ---------- */

    function step(h) {
        for (const b of balls) {
            if (b === picked) continue;
            b.vy += GRAV * h;
            // Blower under the drum: lifts balls through the middle so they tumble back down the sides.
            if (intensity > 0.2 && b.y > -0.35 && Math.abs(b.x) < 0.55) {
                b.vy -= 34 * intensity * (0.5 + Math.random() * 0.9) * h;
            }
            b.vx += (Math.random() - 0.5) * 60 * intensity * h;
            b.vx += -b.x * 3.0 * intensity * h * (b.y < -0.2 ? 1 : 0);

            const sp = Math.hypot(b.vx, b.vy);
            if (sp > VMAX) { b.vx *= VMAX / sp; b.vy *= VMAX / sp; }
            b.x += b.vx * h;
            b.y += b.vy * h;
            b.a += b.vx * h * 2;

            const d = Math.hypot(b.x, b.y);
            if (d > 1 - RN) {
                const nx = b.x / d, ny = b.y / d;
                b.x = nx * (1 - RN);
                b.y = ny * (1 - RN);
                const vn = b.vx * nx + b.vy * ny;
                if (vn > 0) {
                    b.vx -= (1 + E_WALL) * vn * nx;
                    b.vy -= (1 + E_WALL) * vn * ny;
                    if (vn > 2) clack(vn);
                }
            }
        }

        gridHead.fill(-1);
        for (let i = 0; i < balls.length; i++) {
            const b = balls[i];
            if (b === picked) continue;
            const cx = Math.min(GRID - 1, Math.max(0, Math.floor((b.x + 1) / CELL)));
            const cy = Math.min(GRID - 1, Math.max(0, Math.floor((b.y + 1) / CELL)));
            b.cell = cx + cy * GRID;
            gridNext[i] = gridHead[b.cell];
            gridHead[b.cell] = i;
        }

        for (let i = 0; i < balls.length; i++) {
            const a = balls[i];
            if (a === picked) continue;
            const acx = a.cell % GRID, acy = (a.cell - acx) / GRID;
            for (let oy = -1; oy <= 1; oy++) {
                const cy = acy + oy;
                if (cy < 0 || cy >= GRID) continue;
                for (let ox = -1; ox <= 1; ox++) {
                    const cx = acx + ox;
                    if (cx < 0 || cx >= GRID) continue;
                    for (let j = gridHead[cx + cy * GRID]; j !== -1; j = gridNext[j]) {
                        if (j <= i) continue;
                        const b = balls[j];
                        const dx = b.x - a.x, dy = b.y - a.y;
                        const min = RN * 2;
                        const d2 = dx * dx + dy * dy;
                        if (d2 >= min * min || d2 === 0) continue;
                        const d = Math.sqrt(d2);
                        const nx = dx / d, ny = dy / d;
                        const push = (min - d) / 2;
                        a.x -= nx * push; a.y -= ny * push;
                        b.x += nx * push; b.y += ny * push;
                        const vn = (a.vx - b.vx) * nx + (a.vy - b.vy) * ny;
                        if (vn > 0) {
                            const j2 = (1 + E_BALL) * vn / 2;
                            a.vx -= j2 * nx; a.vy -= j2 * ny;
                            b.vx += j2 * nx; b.vy += j2 * ny;
                            if (vn > 2.5) clack(vn);
                        }
                    }
                }
            }
        }
    }

    function update(now, dt) {
        const e = now - modeT0;

        if (mode === 'idle') {
            intensity = 0.16;
        } else if (mode === 'mixing') {
            const ramp = Math.min(1, e / 900);
            const tail = e > MIX_MS - 1800 ? Math.max(0, (MIX_MS - e) / 1800) : 1;
            intensity = 0.15 + 0.85 * ramp * tail;
            if (e >= MIX_MS) startPick(now);
        } else if (mode === 'pickA' || mode === 'pickB' || mode === 'reveal') {
            intensity = 0.15;
            if (mode === 'pickA' && e >= PICK_A_MS) { mode = 'pickB'; modeT0 = now; }
            else if (mode === 'pickB' && e >= PICK_B_MS) { mode = 'reveal'; modeT0 = now; fanfare(); confetti(); }
            else if (mode === 'reveal' && e >= HOLD_MS) {
                mode = 'done';
                if (hooks.onComplete) hooks.onComplete(winner);
            }
        }

        const h = Math.min(dt, 0.033) / SUBSTEPS;
        for (let s = 0; s < SUBSTEPS; s++) step(h);
    }

    function startPick(now) {
        let candidates = balls.filter(b => b.entry.id === winner.id);
        if (!candidates.length) {
            const b = balls[Math.floor(Math.random() * balls.length)];
            b.entry = { id: winner.id, name: winner.name, town: winner.town, district: winner.district };
            candidates = [b];
        }
        picked = candidates.reduce((best, b) => (Math.hypot(b.x - GATE.x, b.y - GATE.y) < Math.hypot(best.x - GATE.x, best.y - GATE.y) ? b : best));
        picked.entry = { id: winner.id, name: winner.name, town: winner.town, district: winner.district };
        pickFrom = { x: picked.x, y: picked.y };
        mode = 'pickA';
        modeT0 = now;
    }

    function ease(t) { return t < 0.5 ? 2 * t * t : 1 - Math.pow(-2 * t + 2, 2) / 2; }

    /* ---------- drawing ---------- */

    function fitText(text, maxW) {
        if (ctx.measureText(text).width <= maxW) return text;
        let t = text;
        while (t.length > 1 && ctx.measureText(t + '…').width > maxW) t = t.slice(0, -1);
        return t + '…';
    }

    function getSprite(color) {
        if (sprites[color]) return sprites[color];
        const c = document.createElement('canvas');
        c.width = c.height = 48;
        const g2 = c.getContext('2d');
        const g = g2.createRadialGradient(18, 18, 3, 24, 24, 24);
        g.addColorStop(0, '#FFFFFF');
        g.addColorStop(0.25, color);
        g.addColorStop(1, '#3A1600');
        g2.beginPath();
        g2.arc(24, 24, 24, 0, Math.PI * 2);
        g2.fillStyle = g;
        g2.fill();
        sprites[color] = c;
        return c;
    }

    function drawBall(b, r, opts) {
        const base = opts && opts.color ? opts.color : b.color;
        const g = ctx.createRadialGradient(b.x - r * 0.35, b.y - r * 0.35, r * 0.1, b.x, b.y, r);
        g.addColorStop(0, '#FFFFFF');
        g.addColorStop(0.25, base);
        g.addColorStop(1, '#3A1600');
        ctx.beginPath();
        ctx.arc(b.x, b.y, r, 0, Math.PI * 2);
        ctx.fillStyle = g;
        ctx.fill();

        ctx.save();
        ctx.translate(b.x, b.y);
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        if (opts && opts.reveal && r > 0.3) {
            ctx.fillStyle = '#1A0F00';
            let size = r * 0.34;
            ctx.font = 'bold ' + size + 'px Segoe UI, sans-serif';
            while (ctx.measureText(b.entry.name).width > r * 1.6 && size > r * 0.14) {
                size *= 0.92;
                ctx.font = 'bold ' + size + 'px Segoe UI, sans-serif';
            }
            ctx.fillText(fitText(b.entry.name, r * 1.7), 0, -r * 0.08);
            ctx.font = (r * 0.15) + 'px Segoe UI, sans-serif';
            ctx.fillText(fitText(b.entry.town || '', r * 1.5), 0, r * 0.26);
        } else {
            ctx.rotate(b.a);
            ctx.font = (r * 0.36) + 'px Segoe UI, sans-serif';
            ctx.fillStyle = 'rgba(255,255,255,0.45)';
            ctx.fillText(String(b.entry.name || '').slice(0, 9), 0, 0);
        }
        ctx.restore();
    }

    function draw(now) {
        if (!canvas) return;
        const size = canvas.width;
        const R = size / 2 - 4;
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.clearRect(0, 0, size, size);
        ctx.translate(size / 2, size / 2);
        ctx.scale(R, R);

        const bg = ctx.createRadialGradient(-0.2, -0.3, 0.1, 0, 0, 1);
        bg.addColorStop(0, '#242424');
        bg.addColorStop(1, '#0A0A0A');
        ctx.beginPath();
        ctx.arc(0, 0, 1, 0, Math.PI * 2);
        ctx.fillStyle = bg;
        ctx.fill();

        for (const b of balls) {
            if (b !== picked) ctx.drawImage(getSprite(b.color), b.x - RN, b.y - RN, RN * 2, RN * 2);
        }

        // gate marker at the top of the drum
        ctx.beginPath();
        ctx.moveTo(-0.07, -0.995);
        ctx.lineTo(0.07, -0.995);
        ctx.lineTo(0, -0.88);
        ctx.closePath();
        ctx.fillStyle = '#FF9900';
        ctx.fill();

        // glass highlight
        ctx.beginPath();
        ctx.arc(0, 0, 0.93, Math.PI * 1.08, Math.PI * 1.42);
        ctx.strokeStyle = 'rgba(255,255,255,0.10)';
        ctx.lineWidth = 0.035;
        ctx.lineCap = 'round';
        ctx.stroke();

        if (picked) {
            const e = now - modeT0;
            let dim = 0, x, y, r;
            if (mode === 'pickA') {
                const p = ease(Math.min(1, e / PICK_A_MS));
                x = pickFrom.x + (GATE.x - pickFrom.x) * p;
                y = pickFrom.y + (GATE.y - pickFrom.y) * p;
                r = RN + (0.09 - RN) * p;
            } else {
                const p = mode === 'pickB' ? ease(Math.min(1, e / PICK_B_MS)) : 1;
                x = GATE.x * (1 - p);
                y = GATE.y * (1 - p);
                r = 0.09 + (0.42 - 0.09) * p;
                dim = 0.7 * p;
            }
            picked.x = x; picked.y = y;

            if (dim > 0) {
                ctx.beginPath();
                ctx.arc(0, 0, 1, 0, Math.PI * 2);
                ctx.fillStyle = 'rgba(0,0,0,' + dim.toFixed(3) + ')';
                ctx.fill();
            }
            ctx.save();
            if (mode !== 'pickA') {
                ctx.shadowColor = 'rgba(255,153,0,0.9)';
                ctx.shadowBlur = 40 * (r / 0.42);
            }
            drawBall(picked, r, { color: '#FFB300', reveal: mode !== 'pickA' });
            ctx.restore();
        }

        // rim
        ctx.beginPath();
        ctx.arc(0, 0, 1, 0, Math.PI * 2);
        ctx.strokeStyle = '#FF6600';
        ctx.lineWidth = 0.02;
        ctx.stroke();
    }

    /* ---------- loop / sizing ---------- */

    function loop(ts) {
        if (!running) return;
        const dt = lastTs ? (ts - lastTs) / 1000 : 0.016;
        lastTs = ts;
        update(ts, dt);
        draw(ts);
        requestAnimationFrame(loop);
    }

    function resize() {
        if (!canvas) return;
        const rect = canvas.getBoundingClientRect();
        if (!rect.width) return;
        const dpr = Math.min(window.devicePixelRatio || 1, 2);
        const target = Math.max(240, Math.round(rect.width * dpr));
        if (canvas.width !== target) {
            canvas.width = target;
            canvas.height = target;
        }
    }

    /* ---------- public API ---------- */

    function init(opts) {
        hooks = opts || {};
        canvas = document.getElementById(hooks.canvasId || 'ball-canvas');
        if (!canvas) return;
        ctx = canvas.getContext('2d');
        window.addEventListener('resize', () => { clearTimeout(resize._t); resize._t = setTimeout(resize, 120); });
        resize();
        if (!running) {
            running = true;
            requestAnimationFrame(loop);
        }
    }

    function load(pool) {
        resize();
        balls = [];
        picked = null;
        winner = null;
        mode = 'idle';
        const source = (pool || []).slice(0, MAX_BALLS);
        if (!source.length) return;
        const count = MAX_BALLS;
        for (let i = 0; i < count; i++) {
            const entry = source[i % source.length];
            const ang = Math.random() * Math.PI * 2;
            const rad = Math.sqrt(Math.random()) * 0.94;
            balls.push({
                x: Math.cos(ang) * rad, y: Math.sin(ang) * rad,
                vx: (Math.random() - 0.5) * 0.5, vy: 0,
                a: Math.random() * Math.PI * 2,
                color: COLORS[i % COLORS.length],
                entry: { id: entry.id, name: entry.name, town: entry.town, district: entry.district }
            });
        }
        intensity = 0.16;
        for (let i = 0; i < 260; i++) step(1 / 180);
        if (hooks.onReady) hooks.onReady(balls.length);
    }

    async function spin(requestFn) {
        if (mode !== 'idle' || !balls.length) return;
        getAudio();
        if (hooks.onSpinStart) hooks.onSpinStart();
        mode = 'requesting';
        let data = null;
        try {
            data = await requestFn();
        } catch (e) {
            mode = 'idle';
            if (hooks.onRejected) hooks.onRejected('Connection problem — please check with the admin before trying again');
            return;
        }
        if (!data || data.status !== 'success' || !data.winner) {
            mode = 'idle';
            if (hooks.onRejected) hooks.onRejected((data && data.message) || 'The draw could not be started');
            return;
        }
        winner = data.winner;
        mode = 'mixing';
        modeT0 = performance.now();
    }

    window.DrawBalls = { init, load, spin };
})();
