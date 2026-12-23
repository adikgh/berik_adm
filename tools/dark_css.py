#!/usr/bin/env python3
"""Қараңғы режимнің CSS-ін жасайды: assets/css/dark/ (әр CSS файлдың жұбы)

Барлық admin CSS файлдарын (және PHP беттердегі <style> блоктарын) оқып, түсі бар
ережелерді `html.bp-dark ...` астында қараңғы түстермен қайта жазады.
Түс рөлі бойынша өзгереді: фон/жиек қараяды, мәтін ағарады, жасыл/қызыл акцент сол қалады.

CSS өзгерген соң қайта іске қосыңыз:  python3 tools/dark_css.py
(тек Python 3, бөтен кітапхана керек емес)
"""
import colorsys, os, re, sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
SKIP_CSS = {'theme.css', 'lg.css', 'wb_scan.css'}
SKIP_PHP = ('config/app_only.php', 'order_print', '/print.php', 'tools/')

# ---------- түстер ----------
NAMED = {'white': (255, 255, 255), 'black': (0, 0, 0)}
COLOR_RE = re.compile(r'#[0-9a-fA-F]{8}\b|#[0-9a-fA-F]{6}\b|#[0-9a-fA-F]{3,4}\b|rgba?\([^)]*\)|\b(?:white|black)\b')

# негізгі шкала: қолмен таңдалған мәндер (берик_admin.css :root токендерімен бірдей)
SURF = {  # фон
    'ffffff': '#171c19', 'fafafa': '#1a1f1c', 'fafbf9': '#1a1f1c', 'f7f8f6': '#0f1311', 'f6f7f5': '#0f1311',
    'f5f5f5': '#1d2320', 'f4f4f5': '#212824', 'f3f4f3': '#212824', 'f1f3f0': '#212824', 'eef0ec': '#242b27',
    'eef0ed': '#242b27', 'ececec': '#262d29', 'e8eaed': '#29302c', 'e6e8e4': '#2a322d', 'e5e5e5': '#2a322d',
    'dfe3df': '#303833', 'd5d9d5': '#363f3a', 'd6d9d4': '#363f3a', 'e3f5ec': '#14301f', 'eef6f1': '#152a1e',
    'fdecec': '#3a1c1c', 'fde8e8': '#3a1c1c', 'fff6f6': '#2e1b1b',
}
LINE = {'e6e8e4': '#2a322d', 'e5e5e5': '#2a322d', 'eef0ec': '#262d29', 'dfe3df': '#333b36', 'f1f3f0': '#262d29',
        'ececec': '#2a322d', 'd5d9d5': '#3a433e', 'd6d9d4': '#3a433e', 'ffffff': '#2a322d'}
TEXT = {'1c1f1d': '#e7ebe8', '171717': '#e7ebe8', '000000': '#f1f4f2', '2a2e2b': '#dde2de', '1d2421': '#dde2de',
        '1d2433': '#dde1ea', '4a4f4c': '#c3c9c5', '545a56': '#b4bcb7', '525252': '#b4bcb7', '767c78': '#8c958f',
        '737373': '#8c958f', '08794b': '#3fd08f', '0b6b43': '#3fc486', '1f7a4d': '#47c98d'}


def parse_color(s):
    s = s.strip()
    low = s.lower()
    if low in NAMED:
        return NAMED[low] + (1.0,)
    if low.startswith('#'):
        h = low[1:]
        if len(h) in (3, 4):
            h = ''.join(c * 2 for c in h)
        a = 1.0
        if len(h) == 8:
            a = int(h[6:8], 16) / 255
            h = h[:6]
        return (int(h[0:2], 16), int(h[2:4], 16), int(h[4:6], 16), a)
    m = re.match(r'rgba?\(([^)]*)\)', low)
    if m:
        parts = [p for p in re.split(r'[\s,/]+', m.group(1).strip()) if p]
        if len(parts) < 3 or any('var' in p for p in parts):
            return None
        try:
            rgb = [float(p[:-1]) * 2.55 if p.endswith('%') else float(p) for p in parts[:3]]
            a = 1.0
            if len(parts) > 3:
                a = float(parts[3][:-1]) / 100 if parts[3].endswith('%') else float(parts[3])
        except ValueError:
            return None
        return (int(round(rgb[0])), int(round(rgb[1])), int(round(rgb[2])), a)
    return None


def fmt(r, g, b, a=1.0):
    r, g, b = [max(0, min(255, int(round(x)))) for x in (r, g, b)]
    if a >= 0.999:
        return '#%02x%02x%02x' % (r, g, b)
    return 'rgba(%d,%d,%d,%s)' % (r, g, b, ('%.3f' % a).rstrip('0').rstrip('.'))


def hls(r, g, b):
    return colorsys.rgb_to_hls(r / 255, g / 255, b / 255)


def from_hls(h, l, s, a):
    r, g, b = colorsys.hls_to_rgb(h, max(0, min(1, l)), max(0, min(1, s)))
    return fmt(r * 255, g * 255, b * 255, a)


def key(r, g, b):
    return '%02x%02x%02x' % (r, g, b)


def map_surface(c):
    r, g, b, a = c
    h, l, s = hls(r, g, b)
    if a < 0.999:
        if l > 0.85:  # ақ мөлдір: шыны панель қараяды, түрлі батырмадағы жылтыр қалады
            return fmt(23, 28, 25, a) if a > 0.3 else None
        if l < 0.25 and a < 0.2:  # күңгірт ховер реңі → ақ реңк
            return fmt(255, 255, 255, a * 0.9)
        return None
    k = key(r, g, b)
    if k in SURF:
        return SURF[k]
    if l > 0.6:
        if s < 0.15:
            return from_hls(h, 0.10 + (1 - l) * 0.55, min(s, 0.08), 1)
        return from_hls(h, 0.12 + (1 - l) * 0.45, min(s, 0.45), 1)
    if l < 0.16 and s < 0.2:  # қара батырма (ақ мәтінмен) → ашығырақ сұр
        return '#3a433e'
    return None


def map_line(c):
    r, g, b, a = c
    h, l, s = hls(r, g, b)
    if a < 0.999:
        if l < 0.3:
            return fmt(255, 255, 255, min(1, a * 1.2))
        if l > 0.85 and a > 0.3:
            return fmt(255, 255, 255, 0.1)
        return None
    k = key(r, g, b)
    if k in LINE:
        return LINE[k]
    if l > 0.6:
        if s < 0.15:
            return from_hls(h, 0.17 + (1 - l) * 0.6, min(s, 0.08), 1)
        return from_hls(h, 0.2 + (1 - l) * 0.5, min(s, 0.5), 1)
    if l < 0.3:
        return map_text(c)
    return None


def map_text(c):
    r, g, b, a = c
    h, l, s = hls(r, g, b)
    if a < 0.999:
        if l < 0.3:
            return fmt(255, 255, 255, a)
        return None
    k = key(r, g, b)
    if k in TEXT:
        return TEXT[k]
    if l >= 0.5:
        return None
    if s < 0.2:
        return from_hls(h, 0.95 - l * 0.75, min(s, 0.06), 1)
    return from_hls(h, max(l, 0.62 if l < 0.3 else 0.6), min(s, 0.75), 1)


def split_top(s, sep=','):
    out, depth, cur = [], 0, ''
    for ch in s:
        if ch == '(':
            depth += 1
        elif ch == ')':
            depth -= 1
        if ch == sep and depth == 0:
            out.append(cur)
            cur = ''
        else:
            cur += ch
    out.append(cur)
    return out


def map_value(v, fn):
    changed = [False]

    def rep(m):
        c = parse_color(m.group(0))
        if not c:
            return m.group(0)
        n = fn(c)
        if n is None:
            return m.group(0)
        changed[0] = True
        return n
    if 'url(' in v:  # сурет ішіндегі түстерге тимейміз
        parts = re.split(r'(url\([^)]*\))', v)
        nv = ''.join(p if p.startswith('url(') else COLOR_RE.sub(rep, p) for p in parts)
    else:
        nv = COLOR_RE.sub(rep, v)
    return nv if changed[0] else None


def map_shadow(v):
    segs = split_top(v)
    out, changed = [], False
    for seg in segs:
        cm = COLOR_RE.search(seg)
        c = parse_color(cm.group(0)) if cm else None
        if not c:
            out.append(seg)
            continue
        nums = re.findall(r'-?\d*\.?\d+(?:px)?', COLOR_RE.sub('', seg).replace('inset', ''))
        blur = float(re.sub('px', '', nums[2])) if len(nums) > 2 else 0
        r, g, b, a = c
        _, l, sat = hls(r, g, b)
        n = None
        if 'inset' in seg or blur == 0:
            n = map_line(c)
        elif l < 0.4 and sat < 0.25:  # сұр көлеңке қоюланады, түсті жарқыл сол қалады
            n = fmt(0, 0, 0, min(0.6, a * 2.2))
        if n:
            changed = True
            seg = seg[:cm.start()] + n + seg[cm.end():]
        out.append(seg)
    return ','.join(out) if changed else None


TEXT_PROPS = {'color', '-webkit-text-fill-color', 'caret-color', 'text-decoration-color', 'fill', 'stroke'}
SURF_PROPS = {'background', 'background-color', 'background-image'}
LINE_PROPS = {'border', 'border-color', 'border-top', 'border-bottom', 'border-left', 'border-right',
              'border-top-color', 'border-bottom-color', 'border-left-color', 'border-right-color',
              'border-block', 'border-inline', 'border-block-start', 'border-block-end', 'border-inline-start',
              'border-inline-end', 'outline', 'outline-color', 'column-rule', 'column-rule-color'}


ALL_PROPS = TEXT_PROPS | SURF_PROPS | LINE_PROPS | {'box-shadow', '-webkit-box-shadow'}


ROOT_VARS = {}  # norm.css :root түстері (--wh, --bl, --cl ...): var() орнына нақты түс қойып, рөліне қарай аударамыз


def load_root_vars():
    with open(os.path.join(ROOT, 'assets', 'css', 'norm.css'), encoding='utf-8', errors='ignore') as fh:
        src = strip_comments(fh.read())
    for pre, body in blocks(src):
        if pre.strip() != ':root':
            continue
        for d in body.split(';'):
            if ':' in d:
                k, v = d.split(':', 1)
                k, v = k.strip(), v.strip()
                if k.startswith('--') and parse_color(v):
                    ROOT_VARS[k] = v


def subst_vars(val):
    return re.sub(r'var\(\s*(--[\w-]+)\s*(?:,[^()]*)?\)', lambda m: ROOT_VARS.get(m.group(1), m.group(0)), val)


def map_decl(prop, val):
    p = prop.strip().lower()
    if not p.startswith('--') and 'var(' in val:
        sv = subst_vars(val)
        if sv != val:
            return map_decl(prop, sv) or sv
    if p.startswith('--'):
        cm = COLOR_RE.search(val)
        c = parse_color(cm.group(0)) if cm else None
        if not c or len(COLOR_RE.findall(val)) != 1 or val.strip() != cm.group(0):
            return None
        l = hls(*c[:3])[1]
        return map_value(val, map_text if l < 0.5 and c[3] >= 0.999 else map_surface)
    if p in TEXT_PROPS:
        return map_value(val, map_text)
    if p in SURF_PROPS:
        return map_value(val, map_surface)
    if p in LINE_PROPS:
        return map_value(val, map_line)
    if p in ('box-shadow', '-webkit-box-shadow'):
        return map_shadow(val)
    return None


# ---------- CSS талдау ----------
def strip_comments(s):
    return re.sub(r'/\*.*?\*/', '', s, flags=re.S)


def blocks(s):
    """(prelude, body) жұптары, жақшаны санап."""
    i, n = 0, len(s)
    while i < n:
        j = s.find('{', i)
        if j < 0:
            return
        semi = s.rfind(';', i, j)
        pre_start = i
        if semi >= 0 and s[i:semi].lstrip().startswith('@'):  # @import ...; @charset
            pre_start = semi + 1
        prelude = s[pre_start:j].strip()
        depth, k = 1, j + 1
        while k < n and depth:
            if s[k] == '{':
                depth += 1
            elif s[k] == '}':
                depth -= 1
            k += 1
        yield prelude, s[j + 1:k - 1]
        i = k


def prefix_sel(sel):
    sel = sel.strip()
    if not sel or sel.startswith(':root'):
        return None
    if re.match(r'html\b', sel):
        rest = sel[4:]
        if rest.startswith('.') or rest.startswith(':') or rest.startswith('['):
            return 'html.bp-dark' + rest
        return 'html.bp-dark' + rest
    return 'html.bp-dark ' + sel


def convert(css):
    out = []
    for pre, body in blocks(css):
        low = pre.lower()
        if low.startswith('@media') or low.startswith('@supports') or low.startswith('@layer') or low.startswith('@container'):
            if 'print' in low and 'screen' not in low:
                continue
            inner = convert(body)
            if inner:
                out.append(pre + '{\n' + inner + '}\n')
            continue
        if low.startswith('@'):
            continue
        decls = []
        for d in split_top(body, ';'):
            if ':' not in d:
                continue
            prop, val = d.split(':', 1)
            imp = ''
            if re.search(r'!\s*important\s*$', val, re.I):
                val = re.sub(r'!\s*important\s*$', '', val, flags=re.I)
                imp = ' !important'
            nv = map_decl(prop, val.strip())
            if nv is None and prop.strip().lower() in ALL_PROPS and 'url(' not in val:
                nv = val.strip()  # өзгермесе де қайталаймыз: каскад тәртібі сақталсын (.btn ақ → .btn_g жасыл)
            if nv:
                decls.append('%s: %s%s' % (prop.strip(), nv, imp))
        if not decls:
            continue
        sels = [x for x in (prefix_sel(s) for s in split_top(pre)) if x]
        if sels:
            out.append(', '.join(sels) + '{ ' + '; '.join(decls) + '; }\n')
    return ''.join(out)


BASE_CSS = ('berik_admin.css', 'berik_mobile.css', 'onboard.css', 'account.css', 'qa_pop.css', 'prep_pop.css')
HEAD = '/* АВТОМАТ ЖАСАЛҒАН: python3 tools/dark_css.py — қолмен өзгертпеңіз, қолмен түзету assets/css/theme.css */\n'


def write(path, parts):
    body = ''.join(parts)
    if not body.strip():
        return 0
    os.makedirs(os.path.dirname(path), exist_ok=True)
    with open(path, 'w', encoding='utf-8') as fh:
        fh.write(HEAD + '@media screen{\n' + body + '}\n')
    return 1


def main():
    """Әр CSS файлының қараңғы жұбы бөлек: assets/css/dark/<аты>.css. Бет тек өзі жүктеген файлдың жұбын алады
    (block/head.php), басқа беттің ережесі араласпайды. Әрдайым жүктелетіндер мен block/*.php <style> → dark/_base.css,
    беттің өз <style> блоктары → dark/_page/<бет жолы>.css."""
    load_root_vars()
    out_dir = os.path.join(ROOT, 'assets', 'css', 'dark')
    if os.path.isdir(out_dir):
        for dp, dn, fn in os.walk(out_dir, topdown=False):
            for f in fn:
                os.remove(os.path.join(dp, f))
            for d in dn:
                os.rmdir(os.path.join(dp, d))
    css_dir = os.path.join(ROOT, 'assets', 'css')
    n = 0
    base = []
    for dp, dn, fn in os.walk(css_dir):
        dn[:] = sorted(d for d in dn if d not in ('-', 'arh', 'dark'))
        for f in sorted(fn):
            if not f.endswith('.css') or f in SKIP_CSS:
                continue
            src = os.path.join(dp, f)
            rel = os.path.relpath(src, css_dir)
            with open(src, encoding='utf-8', errors='ignore') as fh:
                part = convert(strip_comments(fh.read()))
            if rel in BASE_CSS:
                continue
            n += write(os.path.join(out_dir, rel), [part])
    for f in BASE_CSS:  # head.php-дағы тәртіппен
        with open(os.path.join(css_dir, f), encoding='utf-8', errors='ignore') as fh:
            base.append('/* %s */\n' % f + convert(strip_comments(fh.read())))
    pages = {}
    for dp, dn, fn in os.walk(ROOT):
        dn[:] = sorted(d for d in dn if not d.startswith('.') and d not in ('assets', 'tools', 'vendor'))
        for f in sorted(fn):
            if not f.endswith('.php'):
                continue
            p = os.path.join(dp, f)
            rel = os.path.relpath(p, ROOT).replace(os.sep, '/')
            if any(x in rel for x in SKIP_PHP):
                continue
            with open(p, encoding='utf-8', errors='ignore') as fh:
                src = fh.read()
            parts = []
            for st in re.findall(r'<style[^>]*>(.*?)</style>', src, flags=re.S | re.I):
                st = re.sub(r'<\?.*?\?>', '', st, flags=re.S)
                part = convert(strip_comments(st))
                if part:
                    parts.append(part)
            if not parts:
                continue
            if rel.startswith('block/') or 'block/header.php' not in src:  # бөлшек файлдар (include) әр бетте болуы мүмкін
                base.append('/* %s */\n' % rel + ''.join(parts))
            else:
                pages[rel] = parts
    n += write(os.path.join(out_dir, '_base.css'), base)
    for rel, parts in pages.items():
        n += write(os.path.join(out_dir, '_page', rel[:-4] + '.css'), parts)
    print('ok', n, 'files in', out_dir)


if __name__ == '__main__':
    sys.exit(main())
