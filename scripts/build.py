#!/usr/bin/env python3
"""Baut die generierten Teile des KeyHelp-Styles und das Installationspaket.

  python3 build.py assets --lucide <lucide-static/icons> --prosilver <styles/prosilver/theme>
      erzeugt theme/kh-icons.css und theme/kh-reset.css (nur nötig, wenn Icons
      dazukommen oder prosilver in einer neuen phpBB-Version neue Regeln hat)
  python3 build.py check --prosilver <styles/prosilver/template>
      prüft, dass jedes überschriebene Template alle Events des Originals enthält
  python3 build.py zip
      schreibt dist/keyhelp-<version>.zip
"""
import argparse, re, sys, zipfile
from pathlib import Path
from urllib.parse import quote

ROOT = Path(__file__).resolve().parent.parent
STYLE = ROOT / "keyhelp"

# Eigene Icons des Styles: .kh-i-<name>
OWN = ["messages-square", "megaphone", "sliders-horizontal", "bug", "lightbulb",
       "coffee", "moon", "sun", "pin", "lock", "external-link", "menu", "x",
       "chevron-down", "folder", "eye", "log-in", "user-plus", "bell", "mail",
       "search", "user", "link", "folder-input", "check"]

# Font-Awesome-4-Klassen aus prosilver -> Lucide
FA = {
 "angle-left":"chevron-left","angle-right":"chevron-right","arrow-circle-down":"circle-arrow-down",
 "arrow-circle-up":"circle-arrow-up","asterisk":"asterisk","bar-chart":"chart-column","bars":"menu",
 "bell":"bell","bold":"bold","bookmark-o":"bookmark","check-circle":"circle-check",
 "check-square-o":"square-check","chevron-circle-up":"arrow-up","chevron-left":"chevron-left",
 "chevron-right":"chevron-right","clone":"files","code":"code","cog":"sliders-horizontal","cogs":"settings",
 "commenting-o":"message-circle","ellipsis-h":"ellipsis","envelope":"mail","envelope-o":"mail",
 "exclamation":"flag","exclamation-triangle":"triangle-alert","external-link":"external-link",
 "external-link-square":"arrow-right-to-line","file":"link","file-o":"folder","flash":"zap","gavel":"gavel",
 "group":"users","home":"house","image":"image","inbox":"mail","info":"info","italic":"italic",
 "level-down":"corner-right-down","level-up":"corner-right-up","link":"link","list":"list",
 "list-ol":"list-ordered","lock":"lock","mail-forward":"forward","paperclip":"paperclip","pencil":"pencil",
 "pencil-square-o":"square-pen","power-off":"power","print":"printer","question":"circle-question-mark",
 "question-circle":"circle-question-mark","quote-left":"quote","recycle":"recycle","refresh":"refresh-cw",
 "reply":"reply","rss-square":"rss","search":"search","shield":"shield","sliders":"sliders-horizontal",
 "sort-amount-asc":"arrow-down-narrow-wide","sort-down":"chevron-down","square-o":"square","times":"trash-2",
 "times-circle":"x","tint":"droplet","trash":"trash-2","underline":"underline","user":"user","wrench":"wrench",
}

def svg_uri(icons, name):
    raw = (icons / f"{name}.svg").read_text()
    body = re.sub(r"\s+", " ", re.search(r"<svg.*?>(.*)</svg>", raw, re.S).group(1)).strip()
    svg = ("<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='#000' "
           "stroke-width='2' stroke-linecap='round' stroke-linejoin='round'>" + body.replace('"', "'") + "</svg>")
    return 'url("data:image/svg+xml,' + quote(svg, safe=" ='/:;,.()-") + '")'

def assets(a):
    icons, theme = Path(a.lucide), Path(a.prosilver)
    out = ["/* GENERIERT von scripts/build.py - Icons: Lucide (ISC), https://lucide.dev */\n:root {"]
    for n in sorted(set(OWN) | set(FA.values())):
        out.append(f"\t--i-{n}: {svg_uri(icons, n)};")
    out.append("}\n")
    out += [f".kh-i-{n} {{ --i: var(--i-{n}); }}" for n in OWN]
    out += [f".icon.fa-{k} {{ --i: var(--i-{v}); }}" for k, v in FA.items()]
    out.append("\n" + ",\n".join(f".icon.fa-{k}:before" for k in FA) + """ {
	content: "";
	display: inline-block;
	width: 1.15em;
	height: 1.15em;
	padding: 0;
	vertical-align: -.2em;
	background: currentColor;
	-webkit-mask: var(--i) center / contain no-repeat;
	mask: var(--i) center / contain no-repeat;
}""")
    (STYLE / "theme/kh-icons.css").write_text("\n".join(out) + "\n")

    # Setzt die verschachtelten em-Schriftgrößen von prosilver zurück, damit die
    # Typografie dieses Styles von einer sauberen Basis ausgeht.
    rules = {"font-size|line-height": [], "font-family|text-transform": []}
    for f in ["base", "utilities", "common", "links", "content", "buttons", "cp", "forms"]:
        css = re.sub(r"/\*.*?\*/", "", (theme / f"{f}.css").read_text(), flags=re.S)
        for sel, body in re.findall(r"([^{}@]+)\{([^{}]*)\}", css):
            if re.search(r"\.icon|^\s*(html|body)\s*$|fa-|code|pre|sr-only", sel):
                continue
            names = [x.strip() for x in sel.split(",") if ":-" not in x]
            if re.search(r"font-size:\s*[\d.]+(em|px|%)|line-height", body):
                rules["font-size|line-height"] += names
            if re.search(r"font-family|text-transform:\s*uppercase|font:", body):
                rules["font-family|text-transform"] += names
    out = ["/* GENERIERT von scripts/build.py: nimmt die Typografie von prosilver zurück */"]
    for props, sels in rules.items():
        a1, a2 = props.split("|")
        out.append(",\n".join(dict.fromkeys(sels)) + f" {{\n\t{a1}: inherit;\n\t{a2}: {'none' if a2 == 'text-transform' else 'inherit'};\n}}")
    (STYLE / "theme/kh-reset.css").write_text("\n".join(out) + "\n")
    sels = sum(rules.values(), [])
    print(len(OWN) + len(FA), "Icons,", len(sels), "Resets")

EV = re.compile(r"(?:<!--|{%)\s*EVENT\s+(\w+)")
def check(a):
    bad = 0
    for f in sorted((STYLE / "template").glob("*.html")):
        src = Path(a.prosilver) / f.name
        if not src.exists():
            continue
        text = f.read_text()
        # Die Brotkrumen aus navbar_header.html liegen hier in einer eigenen Datei
        if f.name == "navbar_header.html":
            text += (STYLE / "template/kh_breadcrumbs.html").read_text()
        if f.name == "overall_header.html":
            text = text.replace("INCLUDE kh_breadcrumbs.html", "")
        for inc in re.findall(r"INCLUDE (kh_\w+\.html)", text):
            text += (STYLE / "template" / inc).read_text()
        want, have = EV.findall(src.read_text()), EV.findall(text)
        miss = [e for e in dict.fromkeys(want) if e not in have]
        extra = [e for e in dict.fromkeys(have) if have.count(e) > want.count(e)]
        print(("FEHLT " if miss or extra else "ok    ") + f.name, f"{len(set(want))} Events", miss or "", extra and f"doppelt/neu: {extra}" or "")
        bad += bool(miss or extra)
    sys.exit(bool(bad))

def zip_(a):
    ver = re.search(r"style_version\s*=\s*(\S+)", (STYLE / "style.cfg").read_text()).group(1)
    dst = ROOT / "dist" / f"keyhelp-{ver}.zip"
    dst.parent.mkdir(exist_ok=True)
    with zipfile.ZipFile(dst, "w", zipfile.ZIP_DEFLATED) as z:
        for f in sorted(STYLE.rglob("*")):
            if f.is_file():
                z.write(f, Path("keyhelp") / f.relative_to(STYLE))
    print(dst.relative_to(ROOT), dst.stat().st_size // 1024, "KB")

p = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
s = p.add_subparsers(required=True)
x = s.add_parser("assets"); x.add_argument("--lucide", required=True); x.add_argument("--prosilver", required=True); x.set_defaults(fn=assets)
x = s.add_parser("check"); x.add_argument("--prosilver", required=True); x.set_defaults(fn=check)
x = s.add_parser("zip"); x.set_defaults(fn=zip_)
a = p.parse_args(); a.fn(a)
