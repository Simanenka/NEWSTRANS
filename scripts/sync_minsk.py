import re, time, json, base64, urllib.request, urllib.error
from urllib.parse import urljoin
from html.parser import HTMLParser

WP_URL = "https://newstrans.by" + "/wp-json/newstrans/v1/upsert-route"
WP_USER = "admin_newstrans"
WP_APP_PASS = "fJZv 5vuD jCB4 RL4t BaQD cK4w"
BASE = "https://gusts." + "minsk.by"

SECTIONS = [
    ("/transport/city_bus/", "bus"),
    ("/transport/trolleybus/", "trolleybus"),
    ("/transport/tram/", "tram"),
    ("/transport/raspisanie-obshchestvennogo-transporta/", "marshrutka"),
]

class P(HTMLParser):
    def __init__(self):
        super().__init__()
        self.lines, self.links, self.buf, self.skip = [], [], [], False
    def handle_starttag(self, t, a):
        if t in ("script", "style"): self.skip = True
        if t == "a":
            href = dict(a).get("href", "")
            if href: self.links.append(href)
        if t in ("tr", "li", "p", "div", "br", "td", "h1", "h2", "h3", "a"): self.flush()
    def handle_endtag(self, t):
        if t in ("script", "style"): self.skip = False
        if t in ("tr", "li", "p", "div", "td", "h1", "h2", "h3", "a"): self.flush()
    def handle_data(self, d):
        if not self.skip and d.strip(): self.buf.append(d.strip())
    def flush(self):
        if self.buf:
            s = re.sub(r"\s+", " ", " ".join(self.buf)).strip()
            if s: self.lines.append(s)
            self.buf = []

def get_html(u):
    req = urllib.request.Request(u, headers={"User-Agent": "Mozilla/5.0"})
    return urllib.request.urlopen(req, timeout=25).read().decode("utf-8", errors="ignore")

routes = {}
for path, def_type in SECTIONS:
    u = urljoin(BASE, path)
    print("Scan:", u)
    try:
        p = P()
        p.feed(get_html(u))
        p.flush()
    except Exception as e:
        print("Skip:", path, e)
        continue

    for i, line in enumerate(p.lines):
        m = re.match(r"^(?:\u2116\s*)?(\d{1,4}[A-Za-z\u0410-\u042f\u0430-\u044f]?(?:[- ]?(?:\u0422\u041a|\u0421\u041a|TK|SK))?)$", line)
        if m and i + 1 < len(p.lines):
            num = re.sub(r"\s+", "", m.group(1).upper())
            rest = p.lines[i + 1].strip()
        else:
            m2 = re.match(r"^(?:\u2116\s*)?(\d{1,4}[A-Za-z\u0410-\u042f\u0430-\u044f]?(?:[- ]?(?:\u0422\u041a|\u0421\u041a|TK|SK))?)\b\s*[-–—:]\s*(.+)$", line)
            if not m2: continue
            num = re.sub(r"\s+", "", m2.group(1).upper())
            rest = m2.group(2).strip()

        if len(rest) < 6 or rest.isdigit() or len(rest) > 160: continue
        tt = "marshrutka" if ("\u0422\u041a" in num or "\u0421\u041a" in num or "TK" in num or "SK" in num) else def_type
        key = f"{tt}_{num}"
        if key in routes: continue

        extra = " | ".join(p.lines[i+2:i+5])
        stops = [s.strip(" .;-") for s in re.split(r"[,;–—>]", rest) if len(s.strip()) > 2]
        routes[key] = {
            "number": num,
            "type": tt,
            "title": rest[:140],
            "carrier": "GP Minsktrans" if tt != "marshrutka" else "GUSTS Minsk",
            "stops_fwd": "\n".join(stops) if stops else rest,
            "stops_bwd": "\n".join(reversed(stops)) if len(stops) > 1 else "",
            "sched_work": extra[:250] if extra else "gusts.minsk.by",
            "sched_wknd": extra[:250] if extra else "gusts.minsk.by",
            "coords_json": "[]"
        }

print("Found routes:", len(routes))
auth = base64.b64encode(f"{WP_USER}:{WP_APP_PASS}".encode()).decode()
hdrs = {"Authorization": f"Basic {auth}", "Content-Type": "application/json", "User-Agent": "Mozilla/5.0"}

sent = 0
for k, pl in routes.items():
    req = urllib.request.Request(WP_URL, data=json.dumps(pl, ensure_ascii=False).encode("utf-8"), headers=hdrs, method="POST")
    try:
        urllib.request.urlopen(req, timeout=20)
        sent += 1
        if sent % 25 == 0 or sent == 1: print(f"Uploaded {sent}/{len(routes)}: {pl['number']}")
    except urllib.error.HTTPError as e:
        print("HTTP ERR:", pl["number"], e.code, e.read().decode("utf-8", errors="ignore")[:150])
        if sent == 0: break
    except Exception as e:
        print("ERR:", pl["number"], e)
    time.sleep(0.1)

print("DONE! Uploaded:", sent)
