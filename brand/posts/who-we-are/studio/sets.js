import { THREE, RED, CREAM, INK, mat, glow, mesh, box, paint, grain, letters, lamp, sky, aim, rnd, reseed, write, fleck, card, rect, cloth, rod, wood } from './kit.js';
window.COMMA = (await (await fetch('/brand/comma-red.svg')).text()).match(/<path[^>]* d="([^"]+)"/)[1];
export const sets = {};
const PI = Math.PI;

// ── 1. The marquee, from the pavement ─────────────────────────────────────
sets[1] = (scene, cam) => {
  reseed(5); sky(scene, '#141b33', '#07070c', 0.8);
  const bricks = (tone) => paint(1024, 1024, (g, w, h) => {
    g.fillStyle = tone ? '#2b2321' : '#555'; g.fillRect(0, 0, w, h);
    for (let r = 0; r < 16; r++) { const row = Array.from({ length: 8 }, () => rnd(0.75, 1.15)); for (let c = 0; c <= 8; c++) { const v = row[c % 8]; g.fillStyle = tone ? `rgb(${104 * v},${58 * v},${46 * v})` : `rgb(${190 * v},${190 * v},${190 * v})`; g.fillRect((c - (r % 2) / 2) * 128 + 4, r * 64 + 5, 120, 54); } }      // comes back round to where it began, so the tiles don't show
    fleck(g, w, h, 9000, tone ? ['#000', '#caa'] : ['#000', '#fff'], 4);
  }, tone);
  const map = bricks(true), bump = bricks(false); [map, bump].forEach(t => { t.repeat.set(5, 4); t.offset.set(0.31, 0.2); });
  scene.add(mesh(new THREE.PlaneGeometry(26, 26), mat('#fff', 0.85, { map, bumpMap: bump, bumpScale: 3 }), 0, 0, -1.3));
  const W = 5.5, H = 5.5, sign = new THREE.Group(); scene.add(sign);
  const enamel = mat('#a3161d', 0.3, { bumpMap: grain(256, 110, 150, 2), bumpScale: 0.3 }), chrome = mat('#e6dcc6', 0.2, { metalness: 1 });
  const lit = paint(1024, 1024, (g, w, h) => {
    g.fillStyle = '#ffe9bf'; g.fillRect(0, 0, w, h);
    for (let i = 0; i < 6; i++) { const y = h * (i + 0.5) / 6, r = g.createLinearGradient(0, y - h / 12, 0, y + h / 12); r.addColorStop(0, 'rgba(170,95,30,.38)'); r.addColorStop(0.5, 'rgba(255,255,240,.25)'); r.addColorStop(1, 'rgba(170,95,30,.38)'); g.fillStyle = r; g.fillRect(0, y - h / 12, w, h / 6); }   // tubes behind the glass
  });
  sign.add(mesh(new THREE.PlaneGeometry(W, H), new THREE.MeshPhysicalMaterial({ color: '#fff4dc', roughness: 0.4, emissive: '#ffffff', emissiveMap: lit, emissiveIntensity: 1.0 })));
  const metal = mat('#a8977a', 0.35, { metalness: 0.7 });
  const rail = y => { const r = box(W, 0.035, 0.05, metal, 0.01); r.position.set(0, y, 0.03); sign.add(r); };
  const ink = mat('#15100e', 0.3), red = mat('#d5121b', 0.3, { emissive: '#d5121b', emissiveIntensity: 0.5 });
  const row = (t, size, y, o = {}) => {
    const g = letters(t, 'anton', size, 0.05, ink, { track: 0.03, bevel: 0.008, each: c => c === ',' ? red : null, ...o }); g.position.set(0, y, 0.06);
    g.children.forEach(l => { l.rotation.z = rnd(-0.007, 0.007); l.position.y += rnd(-0.008, 0.008); }); sign.add(g); rail(y - 0.02); rail(y + size + 0.02);
  };
  row('CINEMA,', 1.5, 1.0, { track: 0.012 }); row('TEXAS', 1.72, -1.0, { track: 0.05 });
  row('THE HOME BASE FOR', 0.44, -1.78, { track: 0.09, bevel: 0.002 }); row('FILM CULTURE IN AUSTIN', 0.44, -2.45, { track: 0.055, bevel: 0.002 });
  const F = 0.6, D = 0.6;
  [[0, H / 2 + F / 2, W + 2 * F, F], [0, -H / 2 - F / 2, W + 2 * F, F], [-W / 2 - F / 2, 0, F, H + 0.02], [W / 2 + F / 2, 0, F, H + 0.02]].forEach(([x, y, w, h]) => { const b = box(w, h, D, enamel, 0.05); b.position.set(x, y, 0.1); sign.add(b); });
  [[0, H / 2 + 0.03, W + 0.1, 0.07], [0, -H / 2 - 0.03, W + 0.1, 0.07], [-W / 2 - 0.03, 0, 0.07, H], [W / 2 + 0.03, 0, 0.07, H], [0, H / 2 + F, W + 2 * F + 0.1, 0.1], [0, -H / 2 - F, W + 2 * F + 0.1, 0.1], [-W / 2 - F, 0, 0.1, H + 2 * F], [W / 2 + F, 0, 0.1, H + 2 * F]].forEach(([x, y, w, h]) => { const b = box(w, h, 0.1, chrome, 0.03); b.position.set(x, y, 0.41); sign.add(b); });
  const bulb = new THREE.SphereGeometry(0.1, 24, 16), cup = new THREE.CylinderGeometry(0.16, 0.12, 0.08, 24), hot = glow('#ffb95a', 7);
  const put = (x, y) => { sign.add(mesh(bulb, hot, x, y, 0.52)); const c = mesh(cup, chrome, x, y, 0.42); c.rotation.x = PI / 2; sign.add(c); };
  const nx = 13, ny = 13, bx = W / 2 + F / 2, by = H / 2 + F / 2;
  for (let i = 0; i <= nx; i++) { const x = -bx + 2 * bx * i / nx; put(x, by); put(x, -by); }
  for (let i = 1; i < ny; i++) { const y = -by + 2 * by * i / ny; put(-bx, y); put(bx, y); }
  sign.rotation.y = 0.2;
  lamp(scene, '#ffcf8f', 14, 5, 1.5, [0, -6, 6], [0, 0, 0]); lamp(scene, '#5f7dff', 60, 3, 5, [-9, 6, 5], [0, 0, -1]); lamp(scene, '#ffb56a', 30, 6, 1, [0, 7, 3], [0, 2, -1.3]);
  aim(cam, 34, [0.5, -2.4, 15.6], [0.05, -0.02, 0]);
  return { exposure: 1.0, bloom: 0.42 };
};

// ── 2. One page, and a ticket from each theatre ───────────────────────────
sets[2] = (scene, cam) => {
  reseed(23); sky(scene, '#4a3a30', '#1a1210', 0.5);
  const table = wood('#3a1f17', '#0e0504'); table.repeat.set(2, 2);
  scene.add(mesh(new THREE.PlaneGeometry(24, 24), mat('#fff', 0.42, { map: table, bumpMap: grain(512, 100, 150, 1), bumpScale: 0.3 }), 0, 0, 0));
  const PW = 6.5, PH = 8.6;
  const page = paint(1300, 1720, (g, w, h) => {
    g.fillStyle = '#f3ead6'; g.fillRect(0, 0, w, h); fleck(g, w, h, 16000, ['#8a6', '#643', '#fff', '#a97'], 3);
    write(g, ['Every screening', 'we can find,', 'on one page'], 82, 200, { size: 168, lh: 0.97, track: -0.045, weight: 800, color: INK });
  });
  const sheet = cloth((u, v) => { const x = (u - 0.5) * PW, y = (v - 0.5) * PH, c = Math.max(0, (x + y * 0.75 - 4.7)); return [x, y, 0.03 + c * c * 0.18 + 0.008 * Math.sin(x * 1.3 + y)]; }, mat('#fff', 0.88, { map: page, side: THREE.DoubleSide, bumpMap: grain(512, 110, 146, 1), bumpScale: 0.4 }));
  sheet.rotation.z = 0.028; scene.add(sheet);
  const ticket = (name, small, bg, ink, x, y, a, w = 2.86, h = 1.36) => {
    const s = new THREE.Shape(), r = 0.13, X = w / 2, Y = h / 2;      // corners bitten out, like the real ones
    s.moveTo(-X + r, -Y); s.lineTo(X - r, -Y); s.absarc(X, -Y, r, PI, PI / 2, true); s.lineTo(X, Y - r); s.absarc(X, Y, r, -PI / 2, -PI, true); s.lineTo(-X + r, Y); s.absarc(-X, Y, r, 0, -PI / 2, true); s.lineTo(-X, -Y + r); s.absarc(-X, -Y, r, PI / 2, 0, true);
    const no = String(Math.floor(rnd(100000, 999999)));
    const t = paint(860, 409, (g, W, H) => {
      g.fillStyle = bg; g.fillRect(0, 0, W, H); fleck(g, W, H, 5000, ['#fff', '#000', '#643'], 2.5);
      g.strokeStyle = ink; g.lineWidth = 5; g.strokeRect(46, 30, W - 92, H - 60); g.lineWidth = 2; g.strokeRect(56, 40, W - 112, H - 80);
      g.save(); g.translate(112, H / 2); g.rotate(-PI / 2); write(g, no, 0, 10, { font: 'Elite', weight: 400, size: 40, color: ink, align: 'center', track: 0.06 }); g.restore();
      g.setLineDash([7, 9]); g.lineWidth = 3; g.beginPath(); g.moveTo(148, 40); g.lineTo(148, H - 40); g.stroke();
      const cx = (148 + W - 56) / 2, fit = (l, max) => { let z = max; do { g.font = `400 ${z}px Anton`; g.letterSpacing = `${z * 0.015}px`; z -= 2; } while (g.measureText(l).width > 590); return z + 2; };
      const sz = Math.min(...name.map(l => fit(l, name.length > 1 ? 112 : 150)));
      write(g, name, cx, name.length > 1 ? H / 2 - sz * 0.12 - 4 : H / 2 + sz * 0.36, { font: 'Anton', weight: 400, size: sz, lh: 1.06, color: ink, align: 'center', track: 0.015 });
      write(g, small, cx, H - 56, { font: 'Hanken Grotesk', weight: 700, size: 25, color: ink, align: 'center', track: 0.12 });
    });
    const c = card(s, w, h, t, 0.018, bg); c.position.set(x, y, 0.07 + rnd(0, 0.02)); c.rotation.set(rnd(-0.012, 0.012), rnd(-0.02, 0.02), a); scene.add(c);
  };
  ticket(['ALAMO', 'DRAFTHOUSE'], 'ADMIT ONE', '#e8b43c', '#3b1410', -1.5, 0.3, 0.05);
  ticket(['AFS', 'CINEMA'], 'ADMIT ONE', '#c94436', '#fff0d2', 1.52, 0.14, -0.045);
  ticket(['HYPERREAL', 'FILM CLUB'], 'ADMIT ONE', '#e79ab0', '#43112c', -1.44, -1.42, -0.04);
  ticket(['PARAMOUNT', 'THEATRE'], 'ADMIT ONE', '#7fb0a4', '#10302c', 1.5, -1.6, 0.04);
  ticket(['WE LUV', 'VIDEO'], 'ADMIT ONE', '#6d8fd0', '#10163f', -1.52, -3.12, 0.035);
  ticket(['FLICK', 'CLIQUE'], 'ADMIT ONE', '#efe3c4', '#922E32', 1.42, -3.3, -0.06);
  // corn, and the shadow of someone's cup
  const corn = mat('#ffeec0', 0.7), butter = mat('#f2b63e', 0.6);
  [[3.3, 4.2], [3.7, 3.7], [3.2, 3.55], [-3.6, -4.0], [-3.75, -3.4]].forEach(([x, y]) => { for (let i = 0; i < 9; i++) scene.add(mesh(new THREE.SphereGeometry(rnd(0.07, 0.13), 14, 10), i % 5 ? corn : butter, x + rnd(-0.12, 0.12), y + rnd(-0.12, 0.12), 0.13 + rnd(0, 0.14))); });
  lamp(scene, '#ffe2b8', 150, 1.8, 1.8, [-6, 6, 9], [0, 0, 0]); lamp(scene, '#ffd9b0', 9, 6, 6, [7, -6, 8], [0, 0, 0]);
  aim(cam, 30, [0.0, -2.2, 18.2], [0.02, 0.0, 0]);
  return { exposure: 1.18, bloom: 0.08, vignette: 0.45 };
};

// ── 3. Film cans, labelled ────────────────────────────────────────────────
sets[3] = (scene, cam) => {
  reseed(77); sky(scene, '#2a2f3a', '#0d0c0d', 0.6, false); scene.background = new THREE.Color('#0b0a0b');
  const bench = wood('#5a3a26', '#1b0d07'); bench.repeat.set(2, 1);
  const top = box(20, 0.3, 9, mat('#fff', 0.5, { map: bench }), 0.03); top.position.set(0, -0.15, 0); scene.add(top);
  scene.add(mesh(new THREE.PlaneGeometry(40, 24), mat('#2f6a68', 0.95), 0, 5, -4.2));
  const tin = (tone) => mat(tone, 0.34, { metalness: 0.9, bumpMap: grain(512, 90, 165, 1, 6), bumpScale: 0.35 });
  const R = 3, T = 1.0;
  const can = (y, tone, turn) => {
    const m = tin(tone), P = (r, h) => new THREE.Vector2(r, h), g = new THREE.Group();
    const pts = [P(0, 0.03), P(R - 0.22, 0.03), P(R - 0.16, 0), P(R - 0.07, 0), P(R - 0.03, 0.03), P(R - 0.03, 0.08), P(R - 0.05, 0.1), P(R - 0.05, T - 0.17), P(R, T - 0.15), P(R + 0.015, T - 0.12), P(R + 0.015, T - 0.05), P(R - 0.03, T), P(R - 0.14, T), P(R - 0.2, T - 0.04), P(0, T - 0.04)];
    g.add(new THREE.Mesh(new THREE.LatheGeometry(pts, 160), m)); g.position.set(rnd(-0.12, 0.12), y, rnd(-0.08, 0.08)); g.rotation.y = turn; scene.add(g); return g;
  };
  const items = [['COMMUNITY', 'every theatre and club, on a map', '#e8dcc0', '#1a1411'], ['DIRECTOR SPOTLIGHT', 'a Texas filmmaker, and what to watch', '#1d6b5b', '#fdf3dc'], ['IN THE NEWS', 'film stories from Austin and Texas', '#2b57a8', '#fdf3dc'], ['ON FILM', 'everything showing on an actual print', '#d9641f', '#fff3d8'], ['FILM SPOTLIGHT', 'one to go see, every day', '#f2cf3f', '#1a1411']];
  items.forEach(([a, b, bg, ink], i) => {
    const c = can(i * T, ['#b9b6ae', '#a9a7a2', '#c4beb0', '#9f9f9f', '#bdb7aa'][i], 0);
    const arc = 1.98, tex = paint(1760, 222, (g, w, h) => {
      g.fillStyle = bg; g.fillRect(0, 0, w, h); for (let x = 0; x < w; x += 4) { g.globalAlpha = rnd(0, 0.09); g.fillStyle = x % 8 ? '#000' : '#fff'; g.fillRect(x, 0, 2, h); } g.globalAlpha = 1; fleck(g, w, h, 4000, ['#000', '#fff'], 2);
      write(g, a, w / 2, 108, { font: 'Permanent Marker', weight: 400, size: 104, color: ink, align: 'center', track: 0.005 });
      write(g, b, w / 2, 186, { weight: 700, size: 70, color: ink, align: 'center', track: -0.01 });
    });
    const tape = mesh(new THREE.CylinderGeometry(R - 0.035, R - 0.035, 0.745, 120, 1, true, -arc / 2 + rnd(-0.03, 0.03), arc), mat('#fff', 0.8, { map: tex }), 0, T / 2 - 0.05, 0); c.add(tape);
  });
  // a lid stood up behind, with the title on its label
  const lid = new THREE.Group(), LR = 2.45, Pt = (r, h) => new THREE.Vector2(r, h);
  const face = new THREE.Mesh(new THREE.LatheGeometry([Pt(0, 0.02), Pt(LR - 0.5, 0.02), Pt(LR - 0.45, 0.07), Pt(LR - 0.33, 0.07), Pt(LR - 0.27, 0.02), Pt(LR - 0.1, 0.02), Pt(LR, 0.09), Pt(LR, -0.3)].reverse(), 160), tin('#c9c3b4')); face.rotation.x = PI / 2; lid.add(face);
  const disc = paint(1200, 1200, (g, w) => {
    g.fillStyle = '#f3ead6'; g.fillRect(0, 0, w, w); fleck(g, w, w, 9000, ['#643', '#fff', '#a97'], 3);
    g.strokeStyle = RED; g.lineWidth = 14; g.beginPath(); g.arc(600, 600, 560, 0, 7); g.stroke(); g.lineWidth = 4; g.beginPath(); g.arc(600, 600, 538, 0, 7); g.stroke();
    write(g, ['What', 'else', 'you’ll', 'find'], 600, 338, { size: 252, lh: 0.94, track: -0.045, weight: 800, color: RED, align: 'center' });
  });
  const label = mesh(new THREE.CircleGeometry(LR - 0.53, 96), mat('#fff', 0.85, { map: disc }), 0, 0, 0.035); lid.add(label);
  lid.position.set(0.0, 5 * T + LR - 0.12, -0.35); lid.rotation.x = -0.1; lid.rotation.z = 0.05; scene.add(lid);
  lamp(scene, '#ffe0b2', 34, 2.4, 4, [-7, 8, 8], [0, 3, 0]); lamp(scene, '#ff9a5c', 20, 1, 6, [8, 5, 2], [0, 3, 0]); lamp(scene, '#c8d6ff', 12, 9, 3, [0, 13, 8], [0, 4, 0]); lamp(scene, '#fff0d8', 2.6, 5, 9, [3.5, 10.5, 16], [0, 6, 0]);
  aim(cam, 32, [0.0, 5.6, 19.4], [0, 4.6, 0]);
  return { exposure: 1.0, bloom: 0.12, vignette: 0.4 };
};

// ── 4. The slate ──────────────────────────────────────────────────────────
sets[4] = (scene, cam) => {
  reseed(41); sky(scene, '#31405c', '#0c0b10', 0.7, false); scene.background = new THREE.Color('#07080c');
  const W = 6.1, H = 5.7, slate = new THREE.Group(); scene.add(slate);
  const face = paint(1220, 1140, (g, w, h) => {
    g.fillStyle = '#f4f1e8'; g.fillRect(0, 0, w, h); fleck(g, w, h, 2500, ['#999', '#fff', '#667'], 3);
    for (let i = 0; i < 26; i++) { g.globalAlpha = rnd(0.02, 0.06); g.fillStyle = '#445'; g.save(); g.translate(rnd(0, w), rnd(0, h)); g.rotate(rnd(-0.6, 0.1)); g.fillRect(0, 0, rnd(80, 340), rnd(8, 34)); g.restore(); } g.globalAlpha = 1;      // wiped, but not very well
    const line = (x1, y1, x2, y2, t = 7) => { g.strokeStyle = '#15120f'; g.lineWidth = t; g.beginPath(); g.moveTo(x1, y1); g.lineTo(x2, y2); g.stroke(); };
    const tag = (t, x, y) => write(g, t, x, y, { size: 29, weight: 800, track: 0.05, color: '#15120f' });
    const hand = (t, x, y, size, c = '#1b2f8f') => { g.save(); g.translate(x, y); g.rotate(-0.012); write(g, t, 0, 0, { font: 'Permanent Marker', weight: 400, size, color: c, track: 0, lh: 0.95 }); g.restore(); };
    line(0, 360, w, 360); line(0, 750, w, 750); line(610, 360, 610, h);
    tag('PROD.', 30, 48); hand(['Want to make', 'your own?'], 40, 178, 160, '#b3161c');
    const cell = (x, y, t, a, b) => { tag(t, x + 30, y + 46); hand(a, x + 34, y + 176, 118); write(g, b, x + 34, y + 252, { size: 53, weight: 600, lh: 1.12, track: -0.025, color: '#2a2622' }); };
    cell(0, 360, 'SCENE', 'Classes', ['cameras, editing', 'and studio work']); cell(610, 360, 'ROLL', 'Gear', ['where to rent a', 'camera or a light']);
    cell(0, 750, 'TAKE', 'Jobs', ['crew calls, casting,', 'editing']); cell(610, 750, 'CREW', 'People', ['a directory of who', 'does what in town']);
  });
  const back = box(W + 0.16, H + 0.16, 0.16, mat('#1a1715', 0.45), 0.06); back.position.z = -0.09; slate.add(back);
  slate.add(mesh(new THREE.PlaneGeometry(W, H), mat('#fff', 0.28, { map: face }), 0, 0, 0.002));
  const stripes = (flip) => paint(1220, 160, (g, w, h) => { g.fillStyle = '#f4f1e8'; g.fillRect(0, 0, w, h); const cs = ['#15120f', '#d9281f', '#15120f', '#efc12c', '#15120f', '#2a8f55', '#15120f', '#2f63c0']; for (let i = -1; i < 9; i++) { g.fillStyle = cs[(i + 8) % 8]; g.beginPath(); const x = i * 152, s = flip ? -76 : 76; g.moveTo(x, h); g.lineTo(x + 76, h); g.lineTo(x + 76 + s, 0); g.lineTo(x + s, 0); g.fill(); } });
  const stick = (flip) => { const s = new THREE.Group(), b = box(W + 0.16, 0.8, 0.2, mat('#15120f', 0.4), 0.05); s.add(b); s.add(mesh(new THREE.PlaneGeometry(W + 0.04, 0.68), mat('#fff', 0.3, { map: stripes(flip) }), 0, 0, 0.102)); return s; };
  const low = stick(false); low.position.set(0, H / 2 + 0.5, 0); slate.add(low);
  const arm = new THREE.Group(), high = stick(true); high.position.set((W + 0.16) / 2 - 0.2, 0.42, 0); arm.add(high); arm.position.set(-W / 2 + 0.12, H / 2 + 0.92, 0.0); arm.rotation.z = 0.24; slate.add(arm);
  const steel = mat('#d9d9d9', 0.25, { metalness: 1 });
  const hinge = box(0.62, 1.3, 0.06, steel, 0.03); hinge.position.set(-W / 2 + 0.26, H / 2 + 0.72, 0.13); slate.add(hinge);
  [[-0.14, 0.2], [0.14, 0.2], [-0.14, -0.4], [0.14, -0.4], [0, 0.46]].forEach(([x, y]) => { const r = mesh(new THREE.SphereGeometry(0.055, 16, 10), steel, -W / 2 + 0.26 + x, H / 2 + 0.72 + y, 0.16); slate.add(r); });
  slate.rotation.set(-0.05, -0.17, 0.035); slate.position.set(0.02, -0.72, 0);
  // the set behind it, out of focus
  const bulb = (x, y, z, r, c, k) => scene.add(mesh(new THREE.SphereGeometry(r, 20, 14), glow(c, k), x, y, z));
  for (let i = 0; i < 34; i++) bulb(rnd(-13, 13), rnd(-2, 13), rnd(-24, -13), rnd(0.22, 0.4), ['#ffb45a', '#ffcf8a', '#ff7a4a', '#7fa8ff'][Math.floor(rnd(0, 4))], rnd(2, 5));
  const key = mesh(new THREE.PlaneGeometry(3.4, 3.4), glow('#ffd9a0', 2.6), 6.2, 6.6, -13); key.rotation.y = -0.4; scene.add(key);
  scene.add(rod([6.2, 5, -13.2], [6.2, -12, -13.2], 0.1, mat('#222', 0.5, { metalness: 0.6 })));
  scene.add(mesh(new THREE.PlaneGeometry(70, 40), mat('#1c2c3a', 1), 0, 5, -28));
  lamp(scene, '#ffe6c4', 30, 3, 3, [-6, 6, 9], [0, 0, 0]); lamp(scene, '#7fa0ff', 16, 1.5, 6, [8, 2, -2], [0, 0, 0]); lamp(scene, '#ffb060', 30, 2, 6, [-7, 2, -5], [0, 1, 0]);
  aim(cam, 32, [0.08, 0.1, 16.2], [0.08, 0.1, 0], 16.2, 0.13);
  return { exposure: 1.12, bloom: 0.3 };
};

// ── 5. A bedsheet in a backyard ───────────────────────────────────────────
sets[5] = (scene, cam) => {
  reseed(19); sky(scene, '#26376e', '#1a2036', 0.8, false); scene.background = new THREE.Color('#0b1230');
  const dusk = paint(64, 1024, (g, w, h) => { const v = g.createLinearGradient(0, 0, 0, h); [[0, '#070b20'], [0.42, '#121b46'], [0.66, '#3a3468'], [0.82, '#9a4f63'], [0.93, '#e08a54'], [1, '#f0b066']].forEach(([t, c]) => v.addColorStop(t, c)); g.fillStyle = v; g.fillRect(0, 0, w, h); });
  scene.add(mesh(new THREE.PlaneGeometry(90, 26), glow('#fff', 0.62, { emissiveMap: dusk }), 0, 11, -36));
  const W = 6.4, H = 4.9, Y = 3.35;
  const film = paint(1536, 1176, (g, w, h) => {
    g.fillStyle = '#5b5a68'; g.fillRect(0, 0, w, h);
    const v = g.createRadialGradient(w / 2, h / 2, 100, w / 2, h / 2, 900); v.addColorStop(0, '#fff2d2'); v.addColorStop(1, '#dfbd8a'); g.fillStyle = v; g.fillRect(60, 60, w - 120, h - 120);
    write(g, ['Showing', 'something?'], w / 2, 420, { size: 268, lh: 0.92, weight: 800, track: -0.045, align: 'center', color: '#7d1217' });
    write(g, ['Anyone can send in', 'a screening.'], w / 2, 850, { size: 116, lh: 1.04, weight: 700, track: -0.03, align: 'center', color: '#2a1a14' });
  });
  const fold = (u, v) => { const x = (u - 0.5) * W, d = 1 - v; return [x + 0.05 * Math.sin(v * 7), Y - H / 2 + v * H - 0.16 * Math.pow(Math.abs(Math.sin(u * PI * 4)), 1.4) * v * v, 0.085 * Math.sin(u * 27 + v * 2.2) * (0.35 + 0.65 * d) + 0.07 * Math.sin(u * 11 - v * 4) + 0.22 * d * d * Math.sin(u * 3 + 0.6)]; };
  scene.add(cloth(fold, new THREE.MeshPhysicalMaterial({ color: '#2a2826', roughness: 0.95, side: THREE.DoubleSide, emissive: '#fff', emissiveMap: film, emissiveIntensity: 1.05 }), 260, 120));
  const rope = mat('#cbb994', 0.9), post = mat('#4a3426', 0.9), peg = mat('#c99a5b', 0.8);
  scene.add(rod([-5.6, Y + H / 2 + 0.12, 0], [5.6, Y + H / 2 + 0.12, 0], 0.022, rope)); [-4.3, 4.3].forEach(x => scene.add(rod([x, -0.3, 0], [x, 6.4, 0], 0.085, post)));
  for (let i = 0; i <= 4; i++) { const x = -W / 2 + 0.06 + (W - 0.12) * i / 4; for (const s of [-1, 1]) { const p = box(0.07, 0.36, 0.05, peg, 0.015); p.position.set(x, Y + H / 2 + 0.04, 0.04 * s + 0.02); p.rotation.x = 0.06 * s; scene.add(p); } }
  // fence
  for (let i = -20; i <= 20; i++) { const h = rnd(3.0, 3.16), b = box(0.56, h, 0.08, mat(['#8a664c', '#775641', '#96714f'][Math.floor(rnd(0, 3))], 0.9), 0.02); b.position.set(i * 0.6, h / 2, -4.2); scene.add(b); }
  // grass: three points a blade, one mesh for each green
  for (const green of ['#5f8f35', '#477a2e', '#7da545']) {
    const N = 11000, pos = new Float32Array(N * 9);
    for (let i = 0; i < N; i++) { const x = rnd(-8, 8), z = -4 + Math.pow(rnd(), 0.8) * 13, a = rnd(0, PI), w = 0.03, h = rnd(0.12, 0.34), lx = rnd(-0.1, 0.1), lz = rnd(-0.1, 0.1); pos.set([x - Math.cos(a) * w, 0, z - Math.sin(a) * w, x + Math.cos(a) * w, 0, z + Math.sin(a) * w, x + lx, h, z + lz], i * 9); }
    const gg = new THREE.BufferGeometry(); gg.setAttribute('position', new THREE.BufferAttribute(pos, 3)); gg.computeVertexNormals();
    scene.add(new THREE.Mesh(gg, mat(green, 0.8, { side: THREE.DoubleSide })));
  }
  const dirt = new THREE.Mesh(new THREE.PlaneGeometry(40, 40), mat('#1a2412', 1)); dirt.rotation.x = -PI / 2; scene.add(dirt);
  // lawn chairs, from behind
  const tube = mat('#d8d8d4', 0.3, { metalness: 0.9 });
  const chair = (x, z, turn, c1, c2) => {
    const g = new THREE.Group(), w = 0.72;
    for (const s of [-1, 1]) { g.add(rod([s * w, 0, 0.35], [s * w, 0.95, -0.55], 0.035, tube)); g.add(rod([s * w, 0, -0.65], [s * w, 0.92, 0.35], 0.035, tube)); g.add(rod([s * w, 0.62, 0.4], [s * w, 1.98, 0.86], 0.035, tube)); g.add(rod([s * w, 0.95, -0.55], [s * w, 1.0, 0.55], 0.04, mat('#e9e4d6', 0.5))); }
    g.add(rod([-w, 1.98, 0.86], [w, 1.98, 0.86], 0.035, tube)); g.add(rod([-w, 0.62, 0.4], [w, 0.62, 0.4], 0.035, tube));
    const up = Math.atan2(0.46, 1.36);
    for (let i = 0; i < 6; i++) { const b = box(0.215, 1.46, 0.02, mat(i % 2 ? c1 : c2, 0.8), 0.008); b.position.set(-w + 0.12 + i * 0.24, 1.3, 0.64 + (i % 2) * 0.012); b.rotation.x = up; g.add(b); }
    for (let i = 0; i < 6; i++) { const t = (i + 0.5) / 6, b = box(w * 2, 0.2, 0.02, mat(i % 2 ? c2 : c1, 0.8), 0.008); b.position.set(0, 0.62 + 1.36 * t, 0.415 + 0.46 * t + (i % 2 ? 0.02 : -0.004)); b.rotation.x = up; g.add(b); }
    g.position.set(x, 0, z); g.rotation.y = turn; g.scale.setScalar(0.86); scene.add(g);
  };
  chair(-1.95, 4.9, 0.2, '#e2492f', '#f6ecd4'); chair(1.75, 5.3, -0.2, '#2f9c92', '#f6ecd4');
  // lights strung over the yard
  const wire = mat('#151515', 0.8), hot = glow('#ffbd66', 9), bulb = new THREE.SphereGeometry(0.075, 16, 12), cap = new THREE.CylinderGeometry(0.035, 0.045, 0.1, 12);
  const string = (a, b, sag, n) => { let q = null; for (let i = 0; i <= n; i++) { const t = i / n, P = a.map((v, k) => v + (b[k] - v) * t); P[1] -= sag * 4 * t * (1 - t); if (q) scene.add(rod(q, P, 0.012, wire, 6)); if (i % 2 === 1) { scene.add(mesh(cap, wire, P[0], P[1] - 0.05, P[2])); scene.add(mesh(bulb, hot, P[0], P[1] - 0.15, P[2])); } q = P; } };
  string([-6.5, 7.9, -3], [6.5, 8.5, -2.4], 1.0, 26); string([-6, 9.0, 1.5], [6, 8.0, 0.8], 0.75, 22);
  for (let i = 0; i < 60; i++) scene.add(mesh(new THREE.SphereGeometry(rnd(0.02, 0.05), 6, 5), glow('#dfe8ff', rnd(1, 4)), rnd(-20, 20), rnd(7, 24), -34));
  lamp(scene, '#ffca86', 20, 12, 4, [0, 9.4, 4.5], [0, 0, 4]); lamp(scene, '#ffd9a6', 90, 1.6, 1.6, [-6, 5, 14], [0, 0.3, 4.5]); lamp(scene, '#ffe9c4', 12, 6, 3.4, [0, 3.2, 0.6], [0, 0.4, 6]);
  aim(cam, 34, [0, 3.5, 16.6], [0, 3.75, 0]);
  return { exposure: 1.05, bloom: 0.4, bounces: 4 };
};

// ── 6. Two chairs, and whose they are ─────────────────────────────────────
sets[6] = (scene, cam) => {
  reseed(31); sky(scene, '#2c2a34', '#100d0d', 0.6, false); scene.background = new THREE.Color('#080708');
  const floor = wood('#3b2a20', '#120a06'); floor.repeat.set(4, 4);
  const fl = new THREE.Mesh(new THREE.PlaneGeometry(60, 60), mat('#fff', 0.3, { map: floor })); fl.rotation.x = -PI / 2; scene.add(fl);
  const oak = mat('#fff', 0.42, { map: wood('#a5703f', '#4a2811') }), steel = mat('#cfcac0', 0.3, { metalness: 1 });
  const chair = (x, turn, first, last, role, c) => {
    const g = new THREE.Group(), w = 1.42, bar = (a, b, d, y, z, r = 0) => { const o = box(a, b, d, oak, 0.03); o.position.set(0, y, z); o.rotation.z = r; return o; };
    for (const z of [-0.62, 0.62]) { for (const s of [-1, 1]) { const l = bar(0.13, 3.75, 0.1, 1.62, z + 0.05 * s, s * 0.79); g.add(l); } const pin = mesh(new THREE.CylinderGeometry(0.06, 0.06, 0.28, 16), steel, 0, 1.62, z); pin.rotation.x = PI / 2; g.add(pin); }
    for (const s of [-1, 1]) { const f = box(0.16, 0.14, 1.75, oak, 0.03); f.position.set(s * 1.3, 0.3, 0); g.add(f); const t = box(0.14, 0.12, 1.5, oak, 0.03); t.position.set(s * 1.3, 2.95, 0); g.add(t); const a = box(0.3, 0.1, 1.75, oak, 0.04); a.position.set(s * w, 3.95, 0); g.add(a); for (const z of [-0.6, 0.66]) { const p = box(0.12, z > 0 ? 2.75 : 1.0, 0.13, oak, 0.03); p.position.set(s * w, z > 0 ? 4.32 : 3.45, z); g.add(p); } }
    const canvas = (draw) => paint(1200, 560, (q, W, H) => { q.fillStyle = c; q.fillRect(0, 0, W, H); for (let i = 0; i < W; i += 5) { q.globalAlpha = rnd(0.02, 0.1); q.fillStyle = i % 10 ? '#000' : '#fff'; q.fillRect(i, 0, 2, H); } for (let i = 0; i < H; i += 5) { q.globalAlpha = rnd(0.02, 0.1); q.fillStyle = i % 10 ? '#000' : '#fff'; q.fillRect(0, i, W, 2); } q.globalAlpha = 1; draw?.(q, W, H); });
    const seat = cloth((u, v) => [(u - 0.5) * 2.6, 3.0 - 0.34 * Math.sin(u * PI), (v - 0.5) * 1.35], mat('#8a8a8a', 0.9, { map: canvas(), side: THREE.DoubleSide }), 40, 10); g.add(seat);
    const back = canvas((q, W, H) => {
      q.strokeStyle = 'rgba(255,240,215,.5)'; q.lineWidth = 4; q.setLineDash([14, 9]); for (const y of [26, H - 26]) { q.beginPath(); q.moveTo(0, y); q.lineTo(W, y); q.stroke(); }
      const z = Math.min(...[first, last].map(l => { let k = 212; do { q.font = `800 ${k}px "Hanken Grotesk"`; q.letterSpacing = `${-0.035 * k}px`; k -= 3; } while (q.measureText(l).width > W - 170); return k; }));
      write(q, [first, last], W / 2, 198, { size: z, lh: 0.92, weight: 800, track: -0.035, align: 'center', color: '#fff3da' });
      write(q, role, W / 2, H - 58, { size: 98, weight: 600, track: -0.015, align: 'center', color: '#ffd9a4' });
    });
    g.add(cloth((u, v) => [(u - 0.5) * 3.06, 4.36 + v * 1.36, 0.76 + 0.1 * Math.sin(u * PI) - 0.02 + 0.012 * Math.sin(v * 9 + u * 5)], mat('#fff', 0.92, { map: back, side: THREE.DoubleSide }), 60, 20));
    for (const s of [-1, 1]) { const e = mesh(new THREE.CylinderGeometry(0.12, 0.12, 1.36, 24), mat('#fff', 0.9, { map: canvas() }), s * w, 5.04, 0.68); g.add(e); }
    g.position.x = x; g.position.z = Math.abs(turn) * 0; g.rotation.y = turn; scene.add(g);
  };
  chair(-1.9, 0.12, 'Jake', 'Martinez', 'Editor in Chief', '#a32a30'); chair(1.9, -0.12, 'Courtney', 'Thomas', 'President', '#2a6b63');
  // what they're looking at
  const show = paint(1400, 1000, (g, w, h) => { const v = g.createRadialGradient(w / 2, h / 2, 100, w / 2, h / 2, 900); v.addColorStop(0, '#fff3d6'); v.addColorStop(1, '#e2bf8d'); g.fillStyle = v; g.fillRect(0, 0, w, h); write(g, ['The people', 'behind the', 'madness'], w / 2, 350, { size: 226, lh: 0.98, weight: 800, track: -0.045, align: 'center', color: '#1b1411' }); });
  scene.add(mesh(new THREE.PlaneGeometry(9.8, 7.0), glow('#fff', 1.0, { emissiveMap: show }), 0, 10.3, -7));
  const trim = mat('#0c0a0a', 0.9); [[0, 13.9, 10.2, 0.2], [0, 6.7, 10.2, 0.2], [-5.0, 10.3, 0.2, 7.4], [5.0, 10.3, 0.2, 7.4]].forEach(([x, y, w, h]) => { const b = box(w, h, 0.2, trim); b.position.set(x, y, -6.95); scene.add(b); });
  const drape = cloth((u, v) => [(u - 0.5) * 44, v * 24 - 1, -8 + 0.35 * Math.sin(u * 190) + 0.12 * Math.sin(u * 77)], mat('#7a1c21', 0.85, { side: THREE.DoubleSide }), 900, 2); scene.add(drape);
  lamp(scene, '#ffe3b8', 26, 9, 6, [0, 10, -6.5], [0, 3, 4]); lamp(scene, '#ffe0b4', 95, 3, 3, [-6, 9, 13], [0, 4.4, 0]); lamp(scene, '#8fb0ff', 9, 4, 6, [10, 7, 9], [0, 4, 0]);
  aim(cam, 34, [0, 4.6, 17.2], [0, 6.1, 0]);
  return { exposure: 0.95, bloom: 0.25 };
};

// ── 7. The revolution ─────────────────────────────────────────────────────
sets[7] = (scene, cam) => {
  reseed(67); sky(scene, '#ff9d8f', '#8a2a2a', 0.35, false); scene.background = new THREE.Color('#922E32');
  scene.add(mesh(new THREE.PlaneGeometry(60, 60), mat('#b3282d', 0.95), 0, 0, -2.6));
  const pine = mat('#fff', 0.7, { map: wood('#d8ac74', '#8a5a2c') }), staple = mat('#c9c9c9', 0.3, { metalness: 1 });
  const star = c => (q, W, H) => { q.fillStyle = c; q.beginPath(); for (let i = 0; i < 10; i++) { const a = PI * i / 5 - PI / 2, d = (i % 2 ? 0.165 : 0.42) * W; q.lineTo(W / 2 + d * Math.cos(a), H / 2 + 14 + d * Math.sin(a)); } q.fill(); };
  const sign = (w, h, x, y, z, a, tilt, draw, bg) => {
    const g = new THREE.Group(), t = paint(Math.round(w * 230), Math.round(h * 230), (q, W, H) => { q.fillStyle = bg; q.fillRect(0, 0, W, H); fleck(q, W, H, 9000, ['#000', '#fff', '#a86'], 3); draw(q, W, H); });
    const s = card(rect(w, h), w, h, t, 0.07, '#cdb48a', { bumpMap: grain(512, 105, 150, 1.5), bumpScale: 0.5 }); g.add(s);
    const st = box(0.24, 12, 0.14, pine, 0.02); st.position.set(0, -6 + h * 0.28, -0.08); g.add(st);
    for (const sx of [-0.07, 0.07]) { const p = box(0.025, 0.16, 0.02, staple, 0.008); p.position.set(sx, h / 2 - 0.16, 0.08); g.add(p); }
    g.position.set(x, y, z); g.rotation.set(tilt, a * 0.8, a); scene.add(g);
  };
  sign(5.5, 5.1, -0.1, 1.35, 0.3, 0.055, -0.05, (q, W, H) => write(q, ['Join the', 'Texas', 'cinematic', 'revolution!'], W / 2, 290, { size: 256, lh: 0.98, weight: 850, track: -0.05, align: 'center', color: '#a51e24' }), '#fbf1dc');
  sign(3.7, 1.72, 1.02, -2.72, 1.0, -0.075, 0.03, (q, W, H) => { write(q, 'It’s free.', W / 2, 168, { size: 138, weight: 700, track: -0.03, align: 'center', color: '#fbf1dc' }); write(q, 'cinematx.net', W / 2, 316, { size: 140, weight: 850, track: -0.045, align: 'center', color: '#fbf1dc' }); }, '#17120f');
  // the rest of the crowd
  sign(2.6, 2.6, 3.0, 3.6, -1.3, -0.24, 0, star('#fbf1dc'), '#2f6a68'); sign(2.9, 2.2, -3.1, 3.9, -1.5, 0.27, 0, star('#17120f'), '#f2c63f');
  sign(2.4, 2.4, -3.5, -0.4, -1.2, -0.16, 0, star('#a51e24'), '#fbf1dc'); sign(2.4, 2.0, 3.5, -0.3, -1.4, 0.2, 0, star('#fbf1dc'), '#2b57a8');
  // the comma, on a sign of its own
  sign(1.62, 2.0, -2.45, -2.75, 0.75, 0.12, 0.02, (q, W, H) => { q.save(); q.translate(W / 2 - 88, 62); q.scale(0.5, 0.5); q.translate(-274, -149); q.fillStyle = '#a51e24'; q.fill(new Path2D(window.COMMA)); q.restore(); }, '#f2c63f');
  lamp(scene, '#fff0d6', 150, 1.4, 1.4, [-5.5, 7, 10], [0, 0, 0]); lamp(scene, '#ffe9d0', 9, 6, 6, [7, -3, 9], [0, 0, 0]);
  aim(cam, 32, [0, -0.9, 16.2], [0, 0.0, 0]);
  return { exposure: 1.2, bloom: 0.1, vignette: 0.35 };
};
