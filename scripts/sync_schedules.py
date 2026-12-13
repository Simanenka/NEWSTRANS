import re, time, json, base64, urllib.request, urllib.parse, urllib.error

WP_BASE = "https://newstrans.by" + "/wp-json"
WP_USER = "admin_newstrans"
WP_APP_PASS = "fJZv 5vuD jCB4 RL4t BaQD cK4w"
KOGDA_BASE = "https://kogda.by"

SECTIONS = [
    ("/routes/minsk/autobus", "bus"),
    ("/routes/minsk/trolleybus", "trolleybus"),
    ("/routes/minsk/tram", "tram"),
    ("/routes/minsk/suburban", "bus"),
    ("/routes/minsk/marshrutka", "marshrutka"),
]

def get_html(u):
    req = urllib.request.Request(u, headers={"User-Agent": "Mozilla/5.0", "Accept-Language": "ru-RU,ru;q=0.9"})
    return urllib.request.urlopen(req, timeout=20).read().decode("utf-8", errors="ignore")

def extract_times(html):
    raw = re.findall(r"\b(?:[01]\d|2[0-3]):[0-5]\d\b", html)
    res = list(dict.fromkeys(raw))
    res.sort(key=lambda x: (int(x[:2]) < 4, x))
    return "  ".join(res)
print("1. Loading existing routes to preserve maps...")
existing = {}
for p in range(1, 6):
    try:
        items = json.loads(get_html(WP_BASE + f"/wp/v2/nt_route?per_page=100&page={p}&_fields=id,title,meta"))
        if not items: break
        for item in items:
            m = item.get("meta", {})
            num = str(m.get("_nt_number", "")).strip().upper()
            tt = str(m.get("_nt_transport_type", "bus")).strip()
            if num:
                existing[f"{tt}_{num}"] = {
                    "title": item.get("title", {}).get("rendered", ""),
                    "carrier": m.get("_nt_carrier", ""),
                    "stops_fwd": m.get("_nt_stops_fwd", ""),
                    "stops_bwd": m.get("_nt_stops_bwd", ""),
                    "coords_json": m.get("_nt_coords_json", "[]")
                }
    except Exception:
        break
print("Preserved cards:", len(existing))
auth = base64.b64encode(f"{WP_USER}:{WP_APP_PASS}".encode()).decode()
hdrs = {"Authorization": f"Basic {auth}", "Content-Type": "application/json", "User-Agent": "Mozilla/5.0"}
updated = 0

for sec_path, def_type in SECTIONS:
    try:
        sec_html = get_html(KOGDA_BASE + sec_path)
    except Exception:
        continue
    r_links = list(dict.fromkeys(re.findall(r'href=["\'](https?://kogda\.by' + re.escape(sec_path) + r'/[^"\'?#]+)["\']', sec_html)))
    print("Section", sec_path, "routes:", len(r_links))
    for r_url in r_links:
        try:
            slug = urllib.parse.unquote(r_url.rstrip("/").split("/")[-1]).upper()
            tt = "marshrutka" if ("\u0422\u041a" in slug or "\u0421\u041a" in slug or "TK" in slug) else def_type
            r_html = get_html(r_url)
            h1_m = re.search(r"<h1[^>]*>(.*?)</h1>", r_html, re.S)
            h1_txt = re.sub(r"\s+", " ", re.sub(r"<[^>]+>", " ", h1_m.group(1))).strip() if h1_m else slug
            title = re.sub(r"^[^\d]*" + re.escape(slug) + r"\s*[:\-–—]?\s*", "", h1_txt, flags=re.I).strip() or h1_txt
            s_links = list(dict.fromkeys(re.findall(r'href=["\'](' + re.escape(r_url) + r'/[^"\'?#]+)["\']', r_html)))
            if not s_links: continue
            stops = [urllib.parse.unquote(u.rstrip("/").split("/")[-1]).replace("-", " ") for u in s_links]
            wknd_html = get_html(s_links[0])
            t_wknd = extract_times(wknd_html)
            day_m = re.findall(r'href=["\']([^"\']*(?:day=|wd=|d=)[1-5][^"\']*)["\']', wknd_html)
            wk_url = urllib.parse.urljoin(s_links[0], day_m[0]) if day_m else (s_links[0] + "?day=1")
            t_work = extract_times(get_html(wk_url)) or t_wknd
            prev = existing.get(f"{tt}_{slug}", {})
            pl = {
                "number": slug, "type": tt, "title": prev.get("title") or title[:140],
                "carrier": prev.get("carrier") or ("GP Minsktrans" if tt != "marshrutka" else "GUSTS Minsk"),
                "stops_fwd": prev.get("stops_fwd") or "\n".join(stops[:40]),
                "stops_bwd": prev.get("stops_bwd") or "\n".join(reversed(stops[:40])),
                "sched_work": f"[{stops[0]}] {t_work}" if t_work else "minsktrans.by",
                "sched_wknd": f"[{stops[0]}] {t_wknd or t_work}" if (t_wknd or t_work) else "minsktrans.by",
                "coords_json": prev.get("coords_json") or "[]"
            }
            req = urllib.request.Request(WP_BASE + "/newstrans/v1/upsert-route", data=json.dumps(pl, ensure_ascii=False).encode("utf-8"), headers=hdrs, method="POST")
            urllib.request.urlopen(req, timeout=20)
            updated += 1
            if updated % 20 == 0 or updated == 1: print(f"Updated {updated}: {slug} ({tt})")
            time.sleep(0.2)
        except Exception:
            pass
print("DONE! Updated:", updated)
