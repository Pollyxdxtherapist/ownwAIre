#!/usr/bin/env python3
"""Builds the whole website in every language. Run: python3 build.py

pages/home.html, pages/about.html   the page designs; {{name}} marks where a text goes
pages/content/<language>.txt        the texts, one "name|text" per line, the same names in every language
blog/                               Chai Break, see blog/build.py

Edit those, never website/index.html, website/about.html or website/<language>/, which this overwrites.
In diagram texts, "/" starts a new line. {n}, {amt} and the like are filled in by the sample.
"""
import importlib.util, json, pathlib, re
from urllib.parse import quote

ROOT = pathlib.Path(__file__).resolve().parent
spec = importlib.util.spec_from_file_location("chai", ROOT / "blog/build.py")
chai = importlib.util.module_from_spec(spec)
spec.loader.exec_module(chai)
UI, SITE = chai.UI, chai.SITE
LANGS = list(UI)
EN_NAME = dict(hi="Hindi", gu="Gujarati", mr="Marathi", bn="Bengali", ta="Tamil", te="Telugu", kn="Kannada")
SCRIPTS = ["Devanagari", "Gujarati", "Bangla", "Tamil", "Telugu", "Kannada"]
# Values the sample fills in while it runs
FILL = {"n": "S.dues.length", "amt": "rs(t)", "no": "quote.no", "d": "d[2]", "who": "S.dues[m[1]][0]", "amt2": "rs(S.dues[m[1]][1])",
        "d2": "S.dues[m[1]][2]", "sv": "rs(S.saved)", "who2": "S.dues[i][0]"}
# Diagram letter size: some scripts need more room
SIZE = {"en": 1, "hi": .95, "gu": .92, "mr": .92, "bn": .92, "ta": .74, "te": .84, "kn": .8}
DONE = {"bn": .8, "te": .62, "ta": .6, "kn": .8}  # the word "Done." in the wide drawing, where it is smaller than SIZE
TEL = {"<1>": '<a href="tel:+917980371510">', "</1>": "</a>", "<2>": '<a href="https://wa.me/917980371510">', "</2>": "</a>"}
INDIC = """
/* Indian scripts need more height, no tightening, and room to wrap */
body{line-height:1.6}h1,h2,h3,.one b,.four h3,.steps b{letter-spacing:0;overflow-wrap:anywhere}
h1{font-size:clamp(31px,4.3vw,50px);line-height:1.26}h2{font-size:clamp(28px,3.5vw,42px);line-height:1.28;max-width:24ch}h3{line-height:1.4}
.btn{white-space:normal;text-align:center;line-height:1.3}.one b{font-size:clamp(34px,3.8vw,46px);line-height:1.35}
.duo h2,.pile{line-height:1.35}.four p{line-height:1.45}.four h3{font-size:clamp(28px,3.2vw,40px);line-height:1.3}
.steps b{font-size:clamp(28px,3.2vw,40px);line-height:1.35;white-space:normal}.qs dt{line-height:1.45}.ten li{padding:7px 16px 5px 46px}.ten li::before{margin-left:-30px}
html:lang(ta) h1,html:lang(ta) h2,html:lang(ta) .four h3,html:lang(ta) .steps b{line-height:1.42}
.tel a{display:inline}.tel{line-height:1.9}.asks button{line-height:1.4}.st{white-space:normal}
@media(max-width:600px){.tabs{justify-content:flex-start}.app th,.app td{overflow-wrap:anywhere}}
"""


def load(code):
    t = {}
    for n, line in enumerate((ROOT / "pages/content" / f"{code}.txt").read_text("utf-8").splitlines(), 1):
        if line.strip():
            k, v = line.split("|", 1)
            assert k not in t, f"{code}.txt:{n} repeats {k}"
            assert v.strip() and not re.search(r"[\"'`\\$&]", v), f"{code}.txt:{n}: empty text, or a mark that would break the page"
            t[k] = v.strip()
    return t


def fonts(code):
    own = UI[code]["font"]
    fam = "Anek+Latin:wght@400;500;600;700;800" + (f"&family=Anek+{own}:wght@400;500;600;700;800" if own else "")
    names = quote("".join(sorted(set("".join(v["lang"] for v in UI.values())))))
    menu = "&".join(f"family=Anek+{f}:wght@500" for f in SCRIPTS if f != own)
    return ('<link rel="preconnect" href="https://fonts.googleapis.com">\n<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>\n'
            f'<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family={fam}&display=swap">\n'
            f'<link rel="stylesheet" href="https://fonts.googleapis.com/css2?{menu}&text={names}&display=swap">')


def font_rule(code):
    own = UI[code]["font"]
    order = ["Latin"] + ([own] if own else []) + [f for f in SCRIPTS if f != own]
    return "\nbody{font-family:" + ",".join(f'"Anek {f}"' for f in order) + ",system-ui,sans-serif}\n"


def langbar(code, url):
    links = "".join(f'<a href="{url(c)}" lang="{c}" hreflang="{c}"{" aria-current=page" if c == code else ""}>{v["lang"]}</a>' for c, v in UI.items())
    return f'<nav class="langbar" aria-label="{UI[code]["pick"]}"><div>{links}</div></nav>'


def diagram(t, k, kd):
    """How Nemi works: a wide drawing, and a tall one for phones. k scales the letters, kd the word "Done."."""
    K, W, M, I, ST = "#000", "#fff", "#90ebb2", "#3b40d0", "#d9d9cd"
    L = lambda key: t[key].split("/")
    one = lambda key: [t[key].replace("/", " ")]
    lh = 1.15 if k == 1 else 1.4

    def bub(x, y, w, h, f, side):
        R = 16
        bl, br = (R, 4) if side == "r" else (4, R)
        return f'<path fill="{f}" d="M{x+R} {y}h{w-2*R}a{R} {R} 0 0 1 {R} {R}v{h-R-br}a{br} {br} 0 0 1 -{br} {br}h-{w-bl-br}a{bl} {bl} 0 0 1 -{bl} -{bl}v-{h-R-bl}a{R} {R} 0 0 1 {R} -{R}z"/>'

    def tx(x, y, lines, size, f, wt=600, anchor="start", s=None):
        size = round(size * ((max(k, .9) if size < 20 else k) if s is None else s), 1)
        size = int(size) if size == int(size) else size
        y0 = y - (len(lines) - 1) * size * lh / 2 + size * .36
        return f'<text x="{x}" fill="{f}" font-size="{size}" font-weight="{wt}" text-anchor="{anchor}">' + "".join(f'<tspan x="{x}" y="{y0+i*size*lh:.1f}">{l}</tspan>' for i, l in enumerate(lines)) + "</text>"

    rect = lambda x, y, w, h, f, rx=6: f'<rect x="{x}" y="{y}" width="{w}" height="{h}" rx="{rx}" fill="{f}"/>'
    photo = lambda x, y: f'<g transform="rotate(-6 {x+22} {y+28})">' + rect(x, y, 44, 56, ST, 3) + "".join(rect(x + 8, y + 10 + i * 11, w, 5, K, 2.5) for i, w in enumerate([18, 28, 24, 28])) + "</g>"
    ln = lambda d, m: f'<path d="{d}" marker-end="url(#{m})"/>'
    mk = lambda i: f'<defs><marker id="{i}" viewBox="0 0 10 10" refX="8.5" refY="5" markerWidth="5.5" markerHeight="5.5" orient="auto-start-reverse"><path d="M0 0l10 5-10 5z" fill="{K}"/></marker></defs>'
    tilt = lambda e, a, x, y: f'<g transform="rotate({a} {x} {y})">{e}</g>'
    G = lambda b: f'<g fill="none" stroke="{K}" stroke-width="3" stroke-linecap="round">{b}</g>'
    erps = list(zip(["Tally", "SAP", "Zoho"], [-1, 1, -.6]))
    C = [54, 194, 334]
    o = [mk("na")]
    o.append(G("".join(ln(f"M250 {c}C296 {c} 280 {194+(c-194)*.25:.0f} 326 {194+(c-194)*.25:.0f}", "na") for c in C)
               + "".join(ln(f"M530 {194+(c-194)*.25:.0f}C576 {194+(c-194)*.25:.0f} 550 {c} 594 {c}", "na") for c in C)
               + ln("M820 194C860 194 846 252 884 252", "na") + ln("M820 334C860 334 846 276 884 276", "na") + ln("M1016 264H1056", "na") + ln("M430 398V316", "na")))
    for i, c in enumerate(C):
        o.append(bub(0, c - 44, 250, 88, W, "r"))
        o.append(photo(20, c - 28) + tx(84, c, L("a2"), 22, K) if i == 1 else tx(20, c, L(f"a{i+1}"), 22, K))
        o.append(rect(600, c - 44, 220, 88, I, 6) + tx(620, c, L(f"r{i+1}"), 22, W))
    o.append(bub(332, 82, 198, 224, K, "r") + tx(431, 180, ["Nemi"], 64, M, 800, "middle", 1) + tx(431, 232 + 9 * (len(L("work")) - 1), L("work"), 19.9 if k < 1 else 20, W, 500, "middle"))
    for i, (n, a) in enumerate(erps):
        o.append(tilt(rect(340, 404 + i * 43, 182, 40, W, 4) + tx(431, 424 + i * 43, [n], 20, K, 700, "middle", 1), a, 431, 424 + i * 43))
    o.append(tx(446, 356, L("reads"), 18, K, 500))
    o.append(bub(890, 216, 126, 96, W, "l") + tx(953, 264, L("yes"), 24, K, 800, "middle"))
    o.append(rect(1062, 206, 138, 116, M, 6) + tx(1131, 246 - 8 * (len(L("undo")) - 1), L("done"), 38, K, 800, "middle", kd) + tx(1131, 290, L("undo"), 17, K, 500, "middle"))
    wide = f'<svg class="w" viewBox="0 0 1200 536" aria-hidden="true">{"".join(o)}</svg>'

    H, yA, yN, yR, yY, yD = 72, [0, 80, 160], 286, [450, 538, 612], 732, 850
    o = [mk("nb")]
    o.append(G(ln(f"M110 {yA[2]+H}V{yN-8}", "nb") + ln(f"M110 {yN+120}V{yR[0]-8}", "nb") + ln(f"M250 {yN+60}H226", "nb") + ln(f"M110 {yR[2]+H}V{yY-8}", "nb") + ln(f"M110 {yY+72}V{yD-8}", "nb")))
    for i, y in enumerate(yA):
        x = [0, 30, 60][i]
        o.append(bub(x, y, 280, H, W, "r"))
        if i == 1:
            o.append(photo(x + 18, y + 8) + tx(x + 80, y + H / 2, one("a2") if k == 1 else L("a2"), 20, K))
        else:
            o.append(tx(x + 18, y + H / 2, (one("a1") if i == 0 else ["“Add transport name", "to orders.”"]) if k == 1 else L(f"a{i+1}"), 20, K))
    o.append(bub(0, yN, 218, 120, K, "r") + tx(109, yN + 50, ["Nemi"], 50, M, 800, "middle", 1) + tx(109, yN + 92, one("work"), 19, W, 500, "middle", .82 if len(t["work"]) > 16 else None))
    for i, (n, a) in enumerate(erps):
        o.append(tilt(rect(256, yN + 3 + i * 39, 104, 36, W, 4) + tx(308, yN + 21 + i * 39, [n], 19, K, 700, "middle", 1), a, 308, yN + 21 + i * 39))
    o.append(tx(360, yN + 138, one("reads"), 16, K, 500, "end"))
    for i, y in enumerate(yR):
        o.append(rect(0, y, 360, H, I, 6) + tx(18, y + H / 2, one(f"r{i+1}"), 20, W))
    o.append(bub(0, yY, 218, 72, W, "l") + tx(109, yY + 36, one("yes"), 26, K, 800, "middle"))
    o.append(rect(0, yD, 360, 84, M, 6) + tx(18, yD + 42, L("done"), 36, K, 800) + tx(342, yD + 42, one("undo"), 18, K, 500, "end"))
    return wide + f'\n  <svg class="t" viewBox="0 0 360 936" aria-hidden="true">{"".join(o)}</svg>'


def build(code, template, url, t):
    en = code == "en"
    s = (ROOT / "pages" / template).read_text("utf-8")
    s = s.replace("{{EN}}", "").replace("{{/EN}}", "") if en else re.sub(r"\{\{EN\}\}.*?\{\{/EN\}\}\n", "", s, flags=re.S)
    alt = "".join(f'<link rel="alternate" hreflang="{c}" href="{SITE}{url(c)}">\n' for c in LANGS) + f'<link rel="alternate" hreflang="x-default" href="{SITE}{url("en")}">'
    v = {**UI[code], **t, "LANG": code, "URL": SITE + url(code), "ALT": alt, "FONTS": fonts(code), "FONTRULE": font_rule(code),
         "INDIC": font_rule(code) + ("" if en else INDIC), "LANGBAR": langbar(code, url), "HOME": chai.home(code), "ABOUT": chai.about(code), "CHAI": chai.path(code),
         "DIAGRAM": diagram(t, SIZE[code], DONE.get(code, SIZE[code])) if template == "home.html" else "", "SPEAKS": "" if en else f",'Language: {EN_NAME[code]}'"}
    for key in t:
        v[key] = re.sub(r"\{(\w+)\}", lambda m: "${" + FILL[m[1]] + "}", v[key])
    for a, b in TEL.items():
        v["tel"] = v["tel"].replace(a, b)
    s = re.sub(r"\{\{(\w+)\}\}", lambda m: v[m[1]], s)
    f = ROOT / "website" / (url(code).lstrip("/") + ("index.html" if url(code).endswith("/") else ""))
    f.parent.mkdir(parents=True, exist_ok=True)
    f.write_text(s, "utf-8")


def main():
    texts = {c: load(c) for c in LANGS}
    marks = lambda x: sorted(re.findall(r"\{\w+\}|</?[12b]>", x))
    for c, t in texts.items():
        assert list(t) == list(texts["en"]), f"{c}.txt: names differ from en.txt: {set(t) ^ set(texts['en']) or 'order'}"
        for k in t:
            assert marks(t[k]) == marks(texts["en"][k]), f"{c}.txt {k}: must keep {marks(texts['en'][k])}"
    for c in LANGS:
        build(c, "home.html", chai.home, texts[c])
        build(c, "about.html", chai.about, texts[c])
    chai.main()
    print(len(LANGS), "home pages and", len(LANGS), "About pages")


main()
