"""Reads the English articles in blog/articles/*.md and turns them into page parts.

The top of each file, between two --- lines, holds: title, desc, topic, published, updated, short, cta, related, one or more source lines,
and if useful "also": other words people may search for.
The text below it is a small part of Markdown: ## and ### headings, paragraphs, - and 1. lists, | tables |, > boxes, **bold**,
[links](/chai-break/...) and {{calc:name}} for a calculator. The last part must be "## Quick questions" with ### questions.
"""
import html, pathlib, re

ROOT = pathlib.Path(__file__).resolve().parent
esc = html.escape
TOPICS = {"money": "Money", "rules": "Tax and rules", "people": "People", "software": "Software and AI", "growth": "Growth"}
FIRST = "profit-but-no-cash"  # shown large at the top of the start page
MONTHS = "January February March April May June July August September October November December".split()


def day(iso):
    y, m, d = iso.split("-")
    return f"{int(d)} {MONTHS[int(m) - 1]} {y}"


def rupees(n):
    s = str(round(n))
    head, tail = s[:-3], s[-3:]
    while head:
        tail, head = head[-2:] + "," + tail, head[:-2]
    return "₹" + tail


# Calculators. The start values and results are written into the page, so it reads well without JavaScript; calc.js has the same sums.
def _calcs():
    return {
        "interest": ("Work out the interest", [("a", "Bill that is late (₹)", 500000), ("m", "Full months late", 4), ("r", "RBI Bank Rate (%)", 6.25)],
                     lambda a, m, r: [("Interest you can claim", rupees(a * ((1 + 3 * r / 1200) ** m - 1))), ("Bill plus interest", rupees(a * (1 + 3 * r / 1200) ** m))],
                     "An estimate for full months. The Bank Rate can change while a bill is late."),
        "cashgap": ("Work out your cash gap", [("s", "Stock days", 45), ("c", "Customer days", 60), ("p", "Supplier days", 30), ("b", "Spent on goods each month (₹)", 800000)],
                    lambda s, c, p, b: [("Your cash gap", f"{round(s + c - p)} days"), ("Money always stuck", rupees(max(0, s + c - p) * b / 30))],
                    "Use averages from the last three months."),
        "price": ("Work out your price", [("c", "Full cost of one unit (₹)", 400), ("m", "Margin you want (%)", 25)],
                  lambda c, m: [("Price before GST", rupees(c / (1 - m / 100))), ("Profit on each unit", rupees(c / (1 - m / 100) - c)), ("Same as adding to cost", f"{round(m / (100 - m) * 100)}%")],
                  "Include rent, salaries and interest in the cost, not only material."),
        "reorder": ("Work out your reorder level", [("a", "Average sales a day", 10), ("x", "Highest sales in a day", 15), ("d", "Usual delivery days", 7), ("l", "Longest delivery days", 10)],
                    lambda a, x, d, l: [("Order when stock falls to", f"{round(x * l)} pieces"), ("Buffer inside that", f"{round(x * l - a * d)} pieces")],
                    "One item at a time. Start with your best sellers."),
    }


CALCS = _calcs()


def calculator(name):
    title, fields, sums, note = CALCS[name]
    inputs = "".join(f'<label>{esc(label)}<input name="{k}" type="number" inputmode="decimal" min="0" step="any" value="{v}"></label>' for k, label, v in fields)
    out = "".join(f"<div><dt>{esc(k)}</dt><dd>{esc(v)}</dd></div>" for k, v in sums(*[v for _, _, v in fields]))
    return f'<form class="calc" data-calc="{name}"><h3>{esc(title)}</h3><div class="ins">{inputs}</div><dl aria-live="polite">{out}</dl><p>{esc(note)}</p></form>'


def inline(t):
    t = esc(t, quote=False)
    t = re.sub(r"\*\*(.+?)\*\*", r"<strong>\1</strong>", t)
    return re.sub(r"\[([^\]]+)\]\(([^)\s]+)\)", lambda m: f'<a href="{m[2]}">{m[1]}</a>', t)


def plain(t):
    return re.sub(r"\[([^\]]+)\]\([^)]+\)", r"\1", t).replace("**", "")


def anchor(t):
    return re.sub(r"[^a-z0-9]+", "-", plain(t).lower().replace("’", "")).strip("-")


def render(text):
    """Returns the HTML and the list of ## headings."""
    out, heads, lines, i = [], [], text.strip().split("\n"), 0
    while i < len(lines):
        s = lines[i].rstrip()
        if not s:
            i += 1
        elif s.startswith("### "):
            out.append(f"<h3>{inline(s[4:])}</h3>"); i += 1
        elif s.startswith("## "):
            heads.append(s[3:]); out.append(f'<h2 id="{anchor(s[3:])}">{inline(s[3:])}</h2>'); i += 1
        elif m := re.fullmatch(r"\{\{calc:(\w+)\}\}", s):
            out.append(calculator(m[1])); i += 1
        elif s.startswith("|"):
            rows = []
            while i < len(lines) and lines[i].startswith("|"):
                rows.append([c.strip() for c in lines[i].strip().strip("|").split("|")]); i += 1
            head, body = rows[0], rows[2:]
            assert all(len(r) == len(head) for r in body), f"table row does not match its heading: {rows[0]}"
            # The labels let a phone show each row as a small card
            out.append('<table><thead><tr>' + "".join(f"<th>{inline(c)}</th>" for c in head) + "</tr></thead><tbody>"
                       + "".join("<tr>" + "".join(f'<td data-l="{esc(plain(head[k]))}">{inline(c)}</td>' for k, c in enumerate(r)) + "</tr>" for r in body) + "</tbody></table>")
        elif s.startswith(">"):
            part = []
            while i < len(lines) and lines[i].startswith(">"):
                part.append(lines[i][1:].strip()); i += 1
            out.append("<blockquote>" + "".join(f"<p>{inline(p)}</p>" for p in part if p) + "</blockquote>")
        elif re.match(r"- |\d+\. ", s):
            pat, tag, start = (r"- ", "ul", "") if s.startswith("- ") else (r"\d+\. ", "ol", "")
            if tag == "ol" and not s.startswith("1. "):
                start = f' start="{s.split(".")[0]}"'
            part = []
            while i < len(lines) and re.match(pat, lines[i]):
                part.append(re.sub("^" + pat, "", lines[i].rstrip())); i += 1
            out.append(f"<{tag}{start}>" + "".join(f"<li>{inline(p)}</li>" for p in part) + f"</{tag}>")
        else:
            part = []
            while i < len(lines) and lines[i].strip() and not re.match(r"#|\||>|- |\d+\. |\{\{", lines[i]):
                part.append(inline(lines[i].rstrip())); i += 1
            out.append("<p>" + "<br>".join(part) + "</p>")
    return "\n".join(out), heads


def load():
    arts = {}
    for f in sorted((ROOT / "articles").glob("*.md")):
        _, top, text = f.read_text("utf-8").split("---\n", 2)
        a = {"slug": f.stem, "text": text.strip(), "sources": []}
        for line in top.strip().split("\n"):
            k, v = [x.strip() for x in line.split(":", 1)]
            if k == "source":
                name, url = [x.strip() for x in v.rsplit("|", 1)]
                assert url.startswith("https://"), f"{f.name}: a source needs an https link"
                a["sources"].append((name, url))
            else:
                a[k] = v
        need = "title desc topic published updated short cta related".split()
        assert all(a.get(k) for k in need), f"{f.name}: needs {need}"
        assert a["sources"], f"{f.name}: needs at least one source"
        assert a["topic"] in TOPICS, f"{f.name}: unknown topic {a['topic']}"
        assert len(a["desc"]) <= 175, f"{f.name}: desc is {len(a['desc'])} letters, keep it under 175"
        a["cta"] = [x.strip() for x in a["cta"].split("|", 1)]
        assert a["cta"][0] in ("call", "ask"), f"{f.name}: cta starts with call or ask"
        a["related"] = [x.strip() for x in a["related"].split(",")]
        a["body"], a["heads"] = render(a["text"])
        a["words"] = len(plain(a["text"]).split())
        a["minutes"] = max(1, round(a["words"] / 200))
        faq = a["text"].split("## Quick questions\n", 1)
        assert len(faq) == 2, f"{f.name}: needs a Quick questions part at the end"
        a["faq"] = [(q.strip(), plain(" ".join(t.split()))) for q, t in (p.split("\n", 1) for p in faq[1].strip()[4:].split("\n### "))]
        arts[a["slug"]] = a
    for a in arts.values():
        for s in a["related"] + re.findall(r"\]\(/chai-break/([a-z0-9-]+)/", a["text"]):
            assert s in arts and s != a["slug"], f"{a['slug']}: links to {s}, which is not another article"
    return dict(sorted(arts.items(), key=lambda x: (x[0] != FIRST, x[1]["published"] == "2026-12-27", x[1]["title"])))


def markdown(a, site):
    """The same article as plain Markdown, for AI tools and readers that prefer it."""
    def calc(m):
        title, fields, sums, note = CALCS[m[1]]
        return f"**{title} (example):** " + "; ".join(f"{l}: {v:,}" if isinstance(v, int) else f"{l}: {v}" for _, l, v in fields) + ". Result: " + "; ".join(f"{k}: {v}" for k, v in sums(*[v for _, _, v in fields])) + "."
    text = re.sub(r"\{\{calc:(\w+)\}\}", calc, a["text"]).replace("](/", f"]({site}/")
    src = "\n".join(f"- [{n}]({u})" for n, u in a["sources"])
    return f"""# {a['title']}

> {a['short']}

By ownwAIre. Published {day(a['published'])}, updated {day(a['updated'])}. Page: {site}/chai-break/{a['slug']}/

{text}

## Sources

{src}

This is general information, not legal, tax or financial advice. You may quote it with a link to the page.
"""
