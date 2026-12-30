"""Draws the logo candidates as SVG and PNG. Run from the project root: python3 brand/build.py"""
import math
from PIL import Image, ImageDraw
from fontTools.ttLib import TTFont
from fontTools.pens.recordingPen import DecomposingRecordingPen
from fontTools.pens.boundsPen import BoundsPen

PAPER, INK, RED, DARK = '#F4F1EB', '#1A1813', '#922E32', '#14120F'
S = 1000

def bez(p, n=40):
    k = len(p) - 1
    return [tuple(sum(math.comb(k, i) * (1-t)**(k-i) * t**i * p[i][d] for i in range(k+1)) for d in (0, 1))
            for t in (j / n for j in range(n + 1))]

def comma(cx, cy, r):
    """Our comma: a true circle with a tail, so anything cut into the head sits dead centre."""
    P = lambda x, y: (cx + x*r, cy + y*r)
    a = math.acos(0.22)   # where the tail's inner edge meets the head
    pts  = [P(math.cos(t), math.sin(t)) for t in (a + (2*math.pi - a) * i / 90 for i in range(91))]
    pts += bez([P(1, 0), P(1.02, 1.12), P(0.42, 1.82), P(-0.42, 2.12)])
    pts += bez([P(-0.42, 2.12), P(-0.60, 2.17), P(-0.68, 1.95), P(-0.52, 1.88)], 14)
    pts += bez([P(-0.52, 1.88), P(0.02, 1.62), P(0.26, 1.34), P(0.22, 0.976)])
    return [pts]

def star(cx, cy, r):
    return [[(cx + q*math.cos(math.radians(36*i - 90)), cy + q*math.sin(math.radians(36*i - 90)))
             for i in range(10) for q in [r if i % 2 == 0 else r*0.40]]]

def disc(cx, cy, r):
    return [(cx + r*math.cos(math.tau*i/72), cy + r*math.sin(math.tau*i/72)) for i in range(72)]

def reel(cx, cy, r, n=5):
    return [disc(cx, cy, r*0.11)] + [disc(cx + r*0.56*math.cos(math.radians(360/n*i - 90)),
                                          cy + r*0.56*math.sin(math.radians(360/n*i - 90)), r*0.225) for i in range(n)]

def letter_c(h, x, base):
    f = TTFont('assets/fonts/Fraunces-Bold.ttf'); gs = f.getGlyphSet(); g = gs[f.getBestCmap()[ord('C')]]
    b = BoundsPen(gs); g.draw(b); x0, y0, x1, y1 = b.bounds; k = h / (y1 - y0)
    pen = DecomposingRecordingPen(gs); g.draw(pen); out, cur = [], []
    T = lambda p: (x + (p[0]-x0)*k, base - (p[1]-y0)*k)
    for op, a in pen.value:
        if op == 'moveTo': cur = [a[0]]
        elif op == 'lineTo': cur.append(a[0])
        elif op == 'curveTo': cur += bez([cur[-1], *a], 16)[1:]
        elif op == 'qCurveTo':
            q = list(a)
            for i in range(len(q) - 1):
                end = q[i+1] if i == len(q) - 2 else tuple((q[i][d] + q[i+1][d]) / 2 for d in (0, 1))
                cur += bez([cur[-1], q[i], end], 12)[1:]
        else: out.append([T(p) for p in cur])
    return out, (x1 - x0) * k

def save(name, bg, layers):
    d = lambda polys: ''.join('M' + 'L'.join(f'{x:.1f} {y:.1f}' for x, y in p) + 'Z' for p in polys)
    open(f'brand/{name}.svg', 'w').write(
        f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {S} {S}" role="img" aria-label="Cinema, TX"><rect width="{S}" height="{S}" fill="{bg}"/>'
        + ''.join(f'<path fill="{c}" d="{d(p)}"/>' for c, p in layers) + '</svg>\n')
    k = 4.32; im = Image.new('RGB', (int(S*k),) * 2, bg); dr = ImageDraw.Draw(im)
    for c, polys in layers:
        for p in polys: dr.polygon([(x*k, y*k) for x, y in p], fill=c)
    im.resize((1080, 1080), Image.LANCZOS).save(f'brand/{name}.png')

R = 205
head = (S/2 + 6, S/2 - R*0.60)
for v, bg, fg in (('paper', PAPER, RED), ('red', RED, PAPER), ('dark', DARK, '#C4494E')):
    mark = (fg, comma(*head, R))
    save(f'comma-{v}', bg, [mark])
    save(f'reel-{v}',  bg, [mark, (bg, reel(*head, R*0.97))])
    save(f'star-{v}',  bg, [mark, (bg, star(head[0], head[1] + R*0.05, R*0.72))])

for v, bg, ink, red in (('paper', PAPER, INK, RED), ('red', RED, PAPER, DARK), ('dark', DARK, '#F2EEE5', '#C4494E')):
    h, r = 440, 74; polys, w = letter_c(h, 0, 0); total = w + r*2 - 6
    x = S/2 - total/2; base = S/2 + h/2 - 30
    polys = [[(px + x, py + base) for px, py in p] for p in polys]
    save(f'monogram-{v}', bg, [(ink, polys), (red, comma(x + w + r - 6, base - r + 8, r))])
