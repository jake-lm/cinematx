// Props and materials every set shares.
import * as THREE from 'three';
import { RoundedBoxGeometry } from 'three/addons/geometries/RoundedBoxGeometry.js';
import { TTFLoader } from 'three/addons/loaders/TTFLoader.js';
import { Font } from 'three/addons/loaders/FontLoader.js';
import { GradientEquirectTexture } from 'three-gpu-pathtracer';
export { THREE, RoundedBoxGeometry };

export const RED = '#922E32', CREAM = '#F4EBD8', INK = '#14120F';
const FILES = {
  hanken: 'https://fonts.gstatic.com/s/hankengrotesk/v12/ieVq2YZDLWuGJpnzaiwFXS9tYvBRzyFLlZg_f_NcVGFa4Q.ttf',
  anton: '/assets/fonts/Anton-Regular.ttf',
};
const fonts = {};
export async function ready(tries = 4) { for (;;) try { return await fetchFonts(); } catch (e) { if (!--tries) throw e; await new Promise(r => setTimeout(r, 600)); } }
async function fetchFonts() {
  const load = new TTFLoader();
  await Promise.all(Object.entries(FILES).map(async ([k, u]) => { fonts[k] = new Font(await load.loadAsync(u)); }));
  await Promise.all(Object.entries({ Elite: 'SpecialElite-Regular.ttf' }).map(async ([k, f]) => document.fonts.add(await new FontFace(k, `url(/assets/fonts/${f})`).load())));
  await Promise.all(['700 80px "Hanken Grotesk"', '500 80px "Hanken Grotesk"', '800 80px "Hanken Grotesk"', '80px Anton', '80px "Permanent Marker"'].map(f => document.fonts.load(f, 'Aa')));
}

let seed = 11;
export const rnd = (a = 0, b = 1) => { seed = (seed * 16807) % 2147483647; return a + (b - a) * (seed / 2147483647); };
export const reseed = s => { seed = s; };

export const mat = (color, roughness = 0.6, x = {}) => new THREE.MeshPhysicalMaterial({ color, roughness, ...x });      // no clearcoat: the path tracer draws it black
export const glow = (color, k = 1, x = {}) => new THREE.MeshPhysicalMaterial({ color: '#000', emissive: color, emissiveIntensity: k, roughness: 1, ...x });
export const mesh = (g, m, x = 0, y = 0, z = 0) => { const o = new THREE.Mesh(g, m); o.position.set(x, y, z); return o; };
export const box = (w, h, d, m, r = 0.02, s = 3) => new THREE.Mesh(new RoundedBoxGeometry(w, h, d, s, Math.min(r, w / 2.01, h / 2.01, d / 2.01)), m);

/** A drawing on canvas, as a texture. */
export function paint(w, h, draw, color = true) {
  const c = document.createElement('canvas'); c.width = w; c.height = h;
  draw(c.getContext('2d'), w, h);
  const t = new THREE.CanvasTexture(c);
  if (color) t.colorSpace = THREE.SRGBColorSpace;
  t.wrapS = t.wrapT = THREE.RepeatWrapping; t.anisotropy = 8;
  return t;
}
/** Grey noise: `cells` across, soft; for bump and roughness. */
export const grain = (size = 512, lo = 90, hi = 165, blur = 0, streak = 1) => paint(size, size, (g) => {
  const im = g.createImageData(size, size);
  for (let i = 0; i < size * size; i++) { const v = rnd(lo, hi); im.data.set([v, v, v, 255], i * 4); }
  g.putImageData(im, 0, 0);
  if (blur || streak !== 1) { g.filter = `blur(${blur}px)`; g.drawImage(g.canvas, 0, 0, size, size, 0, 0, size * streak, size); }
}, false);

/** Solid letters. Returns a group centred on x, standing on y = 0, `size` tall in capitals. */
export function letters(text, font, size, depth, material, { track = 0, bevel = 0.012, each } = {}) {
  const f = fonts[font], k = size / capHeight(font), g = new THREE.Group(); let x = 0;
  [...text].forEach((ch, i) => {
    const adv = f.data.glyphs[ch].ha * k / f.data.resolution;
    if (ch !== ' ') {
      const geo = new THREE.ExtrudeGeometry(f.generateShapes(ch, k), { depth, curveSegments: 10, bevelEnabled: bevel > 0, bevelSize: bevel, bevelThickness: bevel, bevelSegments: 3 });
      const o = new THREE.Mesh(geo, each?.(ch, i) ?? material); o.position.x = x; g.add(o);
    }
    x += adv + track * size;
  });
  g.userData.width = x - track * size;
  g.children.forEach(o => { o.position.x -= g.userData.width / 2; });
  return g;
}
const caps = {};
function capHeight(font) {
  if (!caps[font]) { const s = fonts[font].generateShapes('H', 1); caps[font] = Math.max(...s[0].getPoints().map(p => p.y)); }
  return caps[font];
}

export function lamp(scene, color, k, w, h, at, to) {
  const l = new THREE.RectAreaLight(color, k, w, h); l.position.set(...at); l.lookAt(...to); scene.add(l); return l;
}
export function sky(scene, top, bottom, k = 1, seen = true) {
  const e = new GradientEquirectTexture(); e.topColor.set(top); e.bottomColor.set(bottom); e.update();
  scene.environment = e; scene.environmentIntensity = k; if (seen) { scene.background = e; scene.backgroundIntensity = k; }
}
export function aim(cam, fov, at, to, focus = null, fstop = 0) {
  cam.fov = fov; cam.position.set(...at); cam.lookAt(...to); cam.updateProjectionMatrix();
  if (fstop) { cam.fStop = fstop; cam.focusDistance = focus ?? cam.position.distanceTo(new THREE.Vector3(...to)); }
}

/** Text on a canvas, one line under another. o: font, size, lh, color, track, align, weight */
export function write(g, lines, x, y, { font = 'Hanken Grotesk', weight = 700, size = 60, lh = 1.05, color = INK, track = -0.03, align = 'left' } = {}) {
  g.font = `${weight} ${size}px "${font}"`; g.letterSpacing = `${track * size}px`; g.fillStyle = color; g.textAlign = align; g.textBaseline = 'alphabetic';
  [].concat(lines).forEach((l, i) => g.fillText(l, x, y + i * size * lh));
}
/** Speckle, for paper and tape. */
export function fleck(g, w, h, n, colors, max = 2) { for (let i = 0; i < n; i++) { g.globalAlpha = rnd(0.03, 0.2); g.fillStyle = colors[Math.floor(rnd(0, colors.length))]; g.fillRect(rnd(0, w), rnd(0, h), rnd(0.5, max), rnd(0.5, max)); } g.globalAlpha = 1; }
/** A flat piece of card of any shape, lying in x/y, with a drawing on its face. */
export function card(shape, w, h, tex, thick = 0.02, side = '#d9cdb4', x = {}) {
  const g = new THREE.Group();
  g.add(new THREE.Mesh(new THREE.ExtrudeGeometry(shape, { depth: thick, bevelEnabled: false, curveSegments: 16 }), mat(side, 0.9)));
  const face = new THREE.ShapeGeometry(shape, 16), p = face.attributes.position, uv = face.attributes.uv;
  for (let i = 0; i < p.count; i++) uv.setXY(i, p.getX(i) / w + 0.5, p.getY(i) / h + 0.5);
  g.add(mesh(face, mat('#fff', 0.82, { map: tex, ...x }), 0, 0, thick + 0.002));
  return g;
}
export const rect = (w, h) => { const s = new THREE.Shape(); s.moveTo(-w / 2, -h / 2); s.lineTo(w / 2, -h / 2); s.lineTo(w / 2, h / 2); s.lineTo(-w / 2, h / 2); s.closePath(); return s; };
/** A sheet bent by fn(u, v) -> [x, y, z]. */
export function cloth(fn, m, nx = 160, ny = 120) {
  const g = new THREE.PlaneGeometry(1, 1, nx, ny), p = g.attributes.position;
  for (let i = 0; i < p.count; i++) p.setXYZ(i, ...fn(p.getX(i) + 0.5, p.getY(i) + 0.5));
  g.computeVertexNormals(); return new THREE.Mesh(g, m);
}
/** A rod between two points. */
export function rod(a, b, r, m, seg = 16) {
  const A = new THREE.Vector3(...a), B = new THREE.Vector3(...b), o = new THREE.Mesh(new THREE.CylinderGeometry(r, r, A.distanceTo(B), seg), m);
  o.position.copy(A).add(B).multiplyScalar(0.5); o.quaternion.setFromUnitVectors(new THREE.Vector3(0, 1, 0), B.clone().sub(A).normalize()); return o;
}
export const wood = (base, dark, w = 1024, h = 1024) => paint(w, h, (g) => {
  g.fillStyle = base; g.fillRect(0, 0, w, h); g.strokeStyle = dark;
  for (let i = 0; i < 150; i++) { g.globalAlpha = rnd(0.04, 0.28); g.lineWidth = rnd(0.6, 4); const y = rnd(0, h), a = rnd(2, 12), k = rnd(0.002, 0.006); g.beginPath(); for (let x = 0; x <= w; x += 16) g.lineTo(x, y + Math.sin(x * k + i) * a); g.stroke(); }
});
