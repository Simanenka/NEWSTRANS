import os, re, sys, time, json, base64, urllib.request, urllib.parse

for line in open("/opt/import_routes/.env", encoding="utf-8"):
    if "=" in line and not line.startswith("#"):
        k, v = line.strip().split("=", 1)
        os.environ.setdefault(k.strip(), v.strip())

BASE_API = os.environ.get("WP_BASE_URL", "https://newstrans.by").rstrip("/") + "/wp-json/newstrans/v1"
WP_USER = os.environ.get("WP_USER", "sync_admin")
WP_APP_PASS = os.environ.get("WP_APP_PASS", "")
KOGDA_BASE = "https://kogda.by"

CITIES = {
    "minsk": ("minsk", [("autobus", "bus"), ("trolleybus", "trolleybus"), ("tram", "tram"), ("marshrutka", "marshrutka")]),
    "brest": ("brest", [("autobus", "bus"), ("trolleybus", "trolleybus"), ("marshrutka", "marshrutka")]),
    "baranovichi": ("baranovichi", [("autobus", "bus")]),
    "pinsk": ("pinsk", [("autobus", "bus")]),
    "vitebsk": ("vitebsk", [("autobus", "bus"), ("trolleybus", "trolleybus"), ("tram", "tram"), ("marshrutka", "marshrutka")]),
    "orsha": ("orsha", [("autobus", "bus")]),
    "polotsk": ("polotsk", [("autobus", "bus")]),
    "novopolotsk": ("polotsk", [("autobus", "bus"), ("tram", "tram")]),
    "gomel": ("gomel", [("autobus", "bus"), ("trolleybus", "trolleybus"), ("marshrutka", "marshrutka")]),
    "zhlobin": ("zhlobin", [("autobus", "bus")]),
    "mozyr": ("mozyr", [("autobus", "bus"), ("tram", "tram")]),
    "grodno": ("grodno", [("autobus", "bus"), ("trolleybus", "trolleybus"), ("marshrutka", "marshrutka")]),
    "lida": ("lida", [("autobus", "bus")]),
    "mogilev": ("mogilev", [("autobus", "bus"), ("trolleybus", "trolleybus"), ("marshrutka", "marshrutka")]),
    "bobruisk": ("bobruisk", [("autobus", "bus"), ("trolleybus", "trolleybus")]),
    "borisov": ("borisov", [("autobus", "bus")]),
    "molodechno": ("molodechno", [("autobus", "bus")]),
    "soligorsk": ("soligorsk", [("autobus", "bus")]),
}

LAT_TO_CYR = str.maketrans({"A":"А","B":"В","C":"С","E":"Е","H":"Н","K":"К","M":"М","O":"О","P":"Р","T":"Т","X":"Х","Y":"У"})
def norm_num(s):
    return re.sub(r"[^А-ЯЁ0-9\-]", "", urllib.parse.unquote(s).upper().strip().translate(LAT_TO_CYR))

def get_html(u):
    req = urllib.request.Request(u, headers={"User-Agent": "Mozilla/5.0", "Accept-Language": "ru-RU,ru;q=0.9"})
    return urllib.request.urlopen(req, timeout=20).read().decode("utf-8", errors="ignore")

def extract_times(html):
    clean = re.sub(r"<(script|style)[^>]*>.*?</\1>", " ", html, flags=re.S | re.I)
    clean = re.sub(r"<[^>]+>", " ", clean)
    res = list(dict.fromkeys(re.findall(r"\b(?:[01]\d|2[0-3]):[0-5]\d\b", clean)))
    res.sort(key=lambda x: (int(x[:2]) < 4, x))
    return "  ".join(res)

def parse_stop(stop_url):
    h1 = get_html(stop_url)
    t1 = extract_times(h1)
    w_url, k_url = "", ""
    for m in re.finditer(r'<a[^>]+href=["\']([^"\']+)["\'][^>]*>([^<]+)</a>', h1, flags=re.I):
        lbl = m.group(2).strip().lower()
        fu = urllib.parse.urljoin(stop_url, m.group(1))
        if any(x in lbl for x in ("будн", "рабоч", "пн")): w_url = fu
        elif any(x in lbl for x in ("выход", "сб", "вс")): k_url = fu
    tw = extract_times(get_html(w_url)) if (w_url and w_url != stop_url) else t1
    tk = extract_times(get_html(k_url)) if (k_url and k_url != stop_url) else (t1 if w_url else "")
    return tw, tk

def main():
    targets = sys.argv[1:] if len(sys.argv) > 1 else ["minsk"]
    if targets == ["all"]: targets = list(CITIES.keys())
    auth = base64.b64encode(f"{WP_USER}:{WP_APP_PASS}".encode()).decode()
    hdrs = {"Authorization": f"Basic {auth}", "X-WP-Auth": auth, "Content-Type": "application/json", "User-Agent": "NewstransBot/1.4"}

    for ck in targets:
        if ck not in CITIES: continue
        reg, secs = CITIES[ck]
        for s_slug, w_type in secs:
            sp = f"/routes/{ck}/{s_slug}"
            try: sh = get_html(KOGDA_BASE + sp)
            except Exception: continue
            r_links = list(dict.fromkeys(re.findall(r'href=["\'](https?://kogda\.by' + re.escape(sp) + r'/[^"\'?#]+)["\']', sh)))
            print(f"[{reg}] {sp}: {len(r_links)}")
            cnt = 0
            for ru in r_links:
                try:
                    num = norm_num(ru.rstrip("/").split("/")[-1])
                    if not num: continue
                    rh = get_html(ru)
                    sm = re.findall(r'<a[^>]+href=["\'](' + re.escape(ru) + r'/[^"\'?#]+)["\'][^>]*>([^<]+)</a>', rh)
                    sl, sn = [], []
                    for u, n in sm:
                        nc = re.sub(r"\s+", " ", n).strip()
                        if u not in sl and len(nc) > 1: sl.append(u); sn.append(nc)
                    if not sl: continue
                    tw, tk = parse_stop(sl[0])
                    r_title = f"{sn[0]} – {sn[-1]}" if len(sn) > 1 else f"Маршрут № {num}"
                    ws = f"[{sn[0]}] {tw}" if tw else ""
                    ks = f"[{sn[0]}] {tk}" if tk else ""
                    if w_type == "marshrutka":
                        pl = {"region": reg, "source": "kogda", "number": num, "type": w_type, "title": r_title[:140], "stops_fwd": "\n".join(sn), "sched_work": ws, "sched_wknd": ks}
                        urllib.request.urlopen(urllib.request.Request(BASE_API + "/upsert-route", data=json.dumps(pl, ensure_ascii=False).encode(), headers=hdrs, method="POST"), timeout=25)
                    else:
                        pl = {"region": reg, "type": w_type, "number": num, "sched_work": ws, "sched_wknd": ks}
                        res = json.loads(urllib.request.urlopen(urllib.request.Request(BASE_API + "/upsert-schedules", data=json.dumps(pl, ensure_ascii=False).encode(), headers=hdrs, method="POST"), timeout=25).read().decode())
                        if res.get("updated", 0) == 0:
                            pl2 = {"region": reg, "source": "kogda", "number": num, "type": w_type, "title": r_title[:140], "stops_fwd": "\n".join(sn), "sched_work": ws, "sched_wknd": ks}
                            urllib.request.urlopen(urllib.request.Request(BASE_API + "/upsert-route", data=json.dumps(pl2, ensure_ascii=False).encode(), headers=hdrs, method="POST"), timeout=25)
                    cnt += 1
                    if cnt % 25 == 0: print(f"  {cnt}/{len(r_links)}")
                    time.sleep(0.15)
                except Exception: pass
            print(f"  Done {s_slug}: {cnt}")

if __name__ == "__main__": main()
