// The studio: one renderer, one set at a time (sets.js), lit and photographed.
// ?n=1..7  &samples=300  &scale=0.5 for a quick proof  &flat=1 for an instant one with no real light
import * as THREE from 'three';
import { WebGLPathTracer, PhysicalCamera } from 'three-gpu-pathtracer';
import { sets } from './sets.js';
import { ready } from './kit.js';

const q = new URLSearchParams(location.search), n = q.get('n') || '1', flat = q.has('flat');
const N = +(q.get('samples') || 200), scale = +(q.get('scale') || 1);
window.shot = 'fonts';
const renderer = new THREE.WebGLRenderer({ antialias: true, preserveDrawingBuffer: true });
const big = +(q.get('big') || 1);      // 2: shot at twice the size and brought down, which evens out the sampler's checkerboard
renderer.setSize(1080 * big, 1350 * big, false);
renderer.toneMapping = THREE.ACESFilmicToneMapping;
document.body.prepend(renderer.domElement);

await ready();
const scene = new THREE.Scene();
const cam = new PhysicalCamera(34, 0.8, 0.05, 200);
cam.bokehSize = 0;
window.shot = 'building';
const opt = await sets[n](scene, cam, document.getElementById('type')) || {};
renderer.toneMappingExposure = opt.exposure ?? 1;
scene.updateMatrixWorld(true); cam.updateMatrixWorld(true);
if (flat) { renderer.render(scene, cam); finish(opt); window.shot = 'done'; }
else {
  const pt = new WebGLPathTracer(renderer);
  pt.renderScale = scale; pt.bounces = opt.bounces ?? 5; pt.transmissiveBounces = 4; pt.filterGlossyFactor = 0.6;
  pt.tiles.set(1, 1); pt.fadeDuration = 0; pt.minSamples = 1; pt.rasterizeScene = false;
  pt.setScene(scene, cam);
  const t = performance.now();
  (function go() {
    pt.renderSample();
    window.shot = `${pt.samples} passes, ${Math.round((performance.now() - t) / Math.max(1, pt.samples))}ms each`;
    if (pt.samples < N) requestAnimationFrame(go); else setTimeout(() => { finish(opt); window.shot = 'done'; }, 300);
  })();
}

// What a lens and film would add: light spilling round the brightest things, darker corners, grain.
function finish({ bloom = 0.5, vignette = 0.35, noise = 0.05 }) {
  const src = renderer.domElement, c = document.createElement('canvas'); c.width = 1080; c.height = 1350; const g = c.getContext('2d'); g.imageSmoothingQuality = 'high';
  g.drawImage(src, 0, 0, 1080, 1350);
  const spill = (blur, k) => { g.save(); g.globalCompositeOperation = 'screen'; g.globalAlpha = k; g.filter = `brightness(.62) contrast(3) blur(${blur}px)`; g.drawImage(src, 0, 0, 1080, 1350); g.restore(); };
  if (bloom) { spill(10, bloom * 0.5); spill(46, bloom); }
  const v = g.createRadialGradient(540, 640, 480, 540, 675, 960); v.addColorStop(0, 'rgba(0,0,0,0)'); v.addColorStop(1, `rgba(0,0,0,${vignette})`); g.fillStyle = v; g.fillRect(0, 0, 1080, 1350);
  const t = document.createElement('canvas'); t.width = t.height = 540; const tg = t.getContext('2d'), im = tg.createImageData(540, 540);
  for (let i = 0; i < im.data.length; i += 4) { const n = 128 + (Math.random() + Math.random() - 1) * 127; im.data[i] = im.data[i + 1] = im.data[i + 2] = n; im.data[i + 3] = 255; }
  tg.putImageData(im, 0, 0); g.globalCompositeOperation = 'overlay'; g.globalAlpha = noise; g.fillStyle = g.createPattern(t, 'repeat'); g.fillRect(0, 0, 1080, 1350);
  src.style.display = 'none'; c.style.filter = 'contrast(1.09) saturate(1.03)'; document.body.prepend(c);
}
