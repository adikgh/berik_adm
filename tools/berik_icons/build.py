#!/usr/bin/env python3
"""Berik иконка қарпін жинайды: svg/*.svg + codes.json -> assets/font/berik-icons-{300,400}.woff2, assets/css/berik_icons.css ішіндегі атаулар

Жаңа иконка: svg/<атауы>.svg салып (24x24 тор, тек сызық, fill жоқ), codes.json-ға код қосып, осыны іске қосыңыз, сосын berik_icons.css ішіндегі woff2 ?v= санын көбейтіңіз.
  pip install picosvg fonttools brotli && python3 tools/berik_icons/build.py
"""
import json, os, re
from picosvg.svg import SVG
from fontTools.fontBuilder import FontBuilder
from fontTools.pens.t2CharStringPen import T2CharStringPen
from fontTools.pens.transformPen import TransformPen
from fontTools.svgLib.path import parse_path

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(os.path.dirname(HERE))
EM, SCALE, PAD, MID = 1000, 1000 / 24 * 1.17, 40, 375   # MID: сызық ортасының биіктігі
WEIGHTS = {300: (1.5, 'Light'), 400: (2.0, 'Regular')}
codes = json.load(open(os.path.join(HERE, 'codes.json')))

def outline(name, w):
    t = open(os.path.join(HERE, 'svg', name + '.svg')).read()
    t = re.sub(r'<!--.*?-->', '', t).replace('class="dot"', 'stroke-width="%s"' % (w + .8))
    t = t.replace('<svg ', '<svg stroke-width="%s" ' % w, 1).replace('currentColor', '#000')
    return [s.as_path().d for s in SVG.fromstring(t).topicosvg().shapes()]

def build(weight):
    w, style = WEIGHTS[weight]
    order, cmap, glyphs, metrics = ['.notdef'], {}, {}, {'.notdef': (EM, 0)}
    glyphs['.notdef'] = T2CharStringPen(EM, None).getCharString()
    for n, c in codes.items():
        ds = outline(n, w)
        x0, y0, x1, y1 = _bounds(ds)
        # ені екі қалыңдықта бірдей болуы керек (таңдалғанда мәтін жылжымасын), сондықтан 400-ден есептеледі
        bx0, _, bx1, _ = _bounds(outline(n, 2.0))
        adv = round((bx1 - bx0) * SCALE + PAD * 2)
        pen = T2CharStringPen(adv, None)
        # y төмен қарайды: айналдырамыз
        tp = TransformPen(pen, (SCALE, 0, 0, -SCALE, PAD - bx0 * SCALE, MID + 12 * SCALE))
        for d in ds: parse_path(d, tp)
        g = 'fa-' + n
        order.append(g); cmap[int(c, 16)] = g; glyphs[g] = pen.getCharString(); metrics[g] = (adv, 0)
    fb = FontBuilder(EM, isTTF=False)
    fb.setupGlyphOrder(order); fb.setupCharacterMap(cmap)
    fb.setupCFF('BerikIcons-' + style, {'FullName': 'Berik Icons ' + style}, glyphs, {})
    fb.setupHorizontalMetrics(metrics)
    fb.setupHorizontalHeader(ascent=875, descent=-125)
    fb.setupNameTable({'familyName': 'Berik Icons', 'styleName': style, 'licenseDescription': 'Based in part on Lucide (ISC), see tools/berik_icons/LICENSE'})
    fb.setupOS2(sTypoAscender=875, sTypoDescender=-125, sTypoLineGap=0, usWinAscent=875, usWinDescent=125, usWeightClass=weight)
    fb.setupPost(); fb.font.flavor = 'woff2'
    out = os.path.join(ROOT, 'assets/font'); os.makedirs(out, exist_ok=True)
    fb.save(os.path.join(out, 'berik-icons-%d.woff2' % weight))

def _bounds(ds):
    from fontTools.pens.boundsPen import BoundsPen
    p = BoundsPen(None)
    for d in ds: parse_path(d, p)
    return p.bounds

def css():
    p = os.path.join(ROOT, 'assets/css/berik_icons.css'); t = open(p).read()
    a, b = '/* == атаулар: build.py жазады == */', '/* == атаулар соңы == */'
    rows = '\n'.join('.fa-%s:before{content:"\\%s"}' % (n, c) for n, c in codes.items())
    i, j = t.index(a) + len(a), t.index(b)
    open(p, 'w').write(t[:i] + '\n' + rows + '\n' + t[j:])

if __name__ == '__main__':
    for k in WEIGHTS: build(k)
    css()
    print(len(codes), 'иконка')
