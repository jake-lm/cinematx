"""Draws the logo candidates as SVG and PNG. Run from the project root: python3 brand/build.py"""
import math
from PIL import Image, ImageDraw

PAPER, INK, RED, DARK = '#F4F1EB', '#1A1813', '#922E32', '#14120F'
S = 1000

def bez(p, n=40):
    k = len(p) - 1
    return [tuple(sum(math.comb(k, i) * (1-t)**(k-i) * t**i * p[i][d] for i in range(k+1)) for d in (0, 1))
            for t in (j / n for j in range(n + 1))]

def comma(cx, cy, r):
    """Our comma, after Bevan's: heavy shoulder, tail snipped square like a strip of film. The left
    of the head is a true half circle, so anything cut into it sits dead centre."""
    P = lambda x, y: (cx + x*r, cy + y*r)
    a = math.acos(-0.10)   # where the tail's inner edge meets the head
    pts  = [P(math.cos(t), math.sin(t)) for t in (a + (1.5*math.pi - a) * i / 90 for i in range(91))]
    pts += bez([P(0, -1), P(0.76, -1), P(1.2, -0.42), P(1.2, 0.5)])
    pts += bez([P(1.2, 0.5), P(1.2, 1.66), P(0.42, 2.42), P(-0.9, 2.42)])
    pts += bez([P(-0.9, 1.56), P(-0.36, 1.54), P(-0.12, 1.36), P(-0.10, 0.995)])
    return [pts]

def star(cx, cy, r):
    return [[(cx + q*math.cos(math.radians(36*i - 90)), cy + q*math.sin(math.radians(36*i - 90)))
             for i in range(10) for q in [r if i % 2 == 0 else r*0.40]]]

def disc(cx, cy, r):
    return [(cx + r*math.cos(math.tau*i/72), cy + r*math.sin(math.tau*i/72)) for i in range(72)]

def reel(cx, cy, r, n=5):
    return [disc(cx, cy, r*0.11)] + [disc(cx + r*0.56*math.cos(math.radians(360/n*i - 90)),
                                          cy + r*0.56*math.sin(math.radians(360/n*i - 90)), r*0.225) for i in range(n)]

def save(name, bg, layers):
    d = lambda polys: ''.join('M' + 'L'.join(f'{x:.1f} {y:.1f}' for x, y in p) + 'Z' for p in polys)
    open(f'brand/{name}.svg', 'w').write(
        f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {S} {S}" role="img" aria-label="Cinema Texas"><rect width="{S}" height="{S}" fill="{bg}"/>'
        + ''.join(f'<path fill="{c}" d="{d(p)}"/>' for c, p in layers) + '</svg>\n')
    k = 4.32; im = Image.new('RGB', (int(S*k),) * 2, bg); dr = ImageDraw.Draw(im)
    for c, polys in layers:
        for p in polys: dr.polygon([(x*k, y*k) for x, y in p], fill=c)
    im.resize((1080, 1080), Image.LANCZOS).save(f'brand/{name}.png')

R = 205
head = (S/2 - R*0.10, S/2 - R*0.71)   # centres the whole comma, not just its head
for v, bg, fg in (('paper', PAPER, RED), ('red', RED, PAPER), ('dark', DARK, '#C4494E')):
    mark = (fg, comma(*head, R))
    save(f'comma-{v}', bg, [mark])
    save(f'reel-{v}',  bg, [mark, (bg, reel(*head, R*0.97))])
    save(f'star-{v}',  bg, [mark, (bg, star(head[0], head[1] + R*0.05, R*0.72))])
