import os, re, time, json, base64, urllib.request, urllib.parse

def load_env(path="/opt/import_routes/.env"):
    if not os.path.exists(path): return
    with open(path, "r", encoding="utf-8") as f:
        for line in f:
            line = line.strip()
            if line and not line.startswith("#") and "=" in line:
                k, v = line.split("=", 1)
                os.environ.setdefault(k.strip(), v.strip())

load_env()
WP_URL = os.environ.get("WP_BASE_URL", "https://newstrans.by").rstrip("/") + "/wp-json/newstrans/v1/upsert-route"
WP_USER = os.environ.get("WP_USER", "sync_admin")
WP_APP_PASS = os.environ.get("WP_APP_PASS", "")
OVERPASS_URL = "https://overpass-api.de" + "/api/interpreter"
QUERY = '[out:json][timeout:60];area["name:ru"~"^(Минск|Минский район)$"]["admin_level"~"^(4|6)$"]->.minsk;(relation["type"="route"]["route"~"^(bus|trolleybus|tram|share_taxi)$"](area.minsk););out body;>;out skel qt;'

LAT_TO_CYR = str.maketrans({"A":"А","B":"В","C":"С","E":"Е","H":"Н","K":"К","M":"М","O":"О","P":"Р","T":"Т","X":"Х","Y":"У"})
def norm_ref(ref): return ref.strip().upper().translate(LAT_TO_CYR)
def map_type(osm_r, ref):
    r = norm_ref(ref)
    if osm_r == "share_taxi" or "ТК" in r or "СК" in r: return "marshrutka"
    if osm_r == "trolleybus": return "trolleybus"
    if osm_r == "tram": return "tram"
    return "bus"

print("1. Downloading Minsk routes from OpenStreetMap...")
req = urllib.request.Request(OVERPASS_URL, data=urllib.parse.urlencode({"data": QUERY}).encode("utf-8"), headers={"User-Agent": "NewstransBot/1.4"})
osm = json.loads(urllib.request.urlopen(req, timeout=90).read().decode("utf-8"))

nodes, ways, relations = {}, {}, []
for el in osm.get("elements", []):
    t = el.get("type")
    if t == "node": nodes[el["id"]] = el
    elif t == "way": ways[el["id"]] = el
    elif t == "relation": relations.append(el)

grouped = {}
for rel in relations:
    tags = rel.get("tags", {})
    ref = norm_ref(tags.get("ref", ""))
    if not ref: continue
    tt = map_type(tags.get("route", "bus"), ref)
    key = f"{tt}_{ref}"
    stops, coords = [], []
    for m in rel.get("members", []):
        if m.get("type") == "node" and ("stop" in m.get("role", "") or "platform" in m.get("role", "")):
            nd = nodes.get(m["ref"])
            if nd:
                sname = nd.get("tags", {}).get("name:ru") or nd.get("tags", {}).get("name") or ""
                if sname and (not stops or stops[-1] != sname): stops.append(sname)
                if "lat" in nd and "lon" in nd: coords.append([nd["lat"], nd["lon"], sname or ref])
    if len(coords) < 3:
        coords = []
        for m in rel.get("members", []):
            if m.get("type") == "way" and not m.get("role"):
                w = ways.get(m["ref"])
                if w:
                    for nid in w.get("nodes", [])[::3]:
                        nd = nodes.get(nid)
                        if nd and "lat" in nd and "lon" in nd: coords.append([nd["lat"], nd["lon"], ""])

    frm, to = tags.get("from", "").strip(), tags.get("to", "").strip()
    if frm and to:
        title = f"{frm} – {to}"
    else:
        raw_t = tags.get("name:ru") or tags.get("name") or f"Маршрут № {ref}"
        title = re.sub(r"^(Автобус|Троллейбус|Трамвай|Маршрутка)\s*№?\s*" + re.escape(ref) + r"[:\s–—-]*", "", raw_t, flags=re.I).strip()
        if not title: title = f"Маршрут № {ref}"

    op = tags.get("operator") or ("ГП «Минсктранс»" if tt != "marshrutka" else "ГП «Столичный транспорт и связь»")
    if key not in grouped:
        grouped[key] = {"region":"minsk","source":"osm_minsk","number":ref,"type":tt,"title":title[:140],"carrier":op,"stops_fwd":"\n".join(stops),"stops_bwd":"","sched_work":"","sched_wknd":"","coords_json":json.dumps(coords[:250],ensure_ascii=False)}
    else:
        if len(stops) > len(grouped[key]["stops_fwd"].splitlines()) and not grouped[key]["stops_fwd"]:
            grouped[key]["stops_fwd"] = "\n".join(stops)
        elif stops and not grouped[key]["stops_bwd"] and "\n".join(stops) != grouped[key]["stops_fwd"]:
            grouped[key]["stops_bwd"] = "\n".join(stops)
        if len(coords) > len(json.loads(grouped[key]["coords_json"])):
            grouped[key]["coords_json"] = json.dumps(coords[:250],ensure_ascii=False)
        if frm and to and " – " not in grouped[key]["title"]:
            grouped[key]["title"] = f"{frm} – {to}"[:140]

auth = base64.b64encode(f"{WP_USER}:{WP_APP_PASS}".encode()).decode()
hdrs = {"Authorization": f"Basic {auth}", "X-WP-Auth": auth, "Content-Type": "application/json", "User-Agent": "NewstransBot/1.4"}

sent = 0
for k, pl in grouped.items():
    if not pl["stops_fwd"]: pl["stops_fwd"] = pl["title"]
    if not pl["stops_bwd"] and "\n" in pl["stops_fwd"]:
        pl["stops_bwd"] = "\n".join(reversed(pl["stops_fwd"].split("\n")))
    data_b = json.dumps(pl, ensure_ascii=False).encode("utf-8")
    try:
        urllib.request.urlopen(urllib.request.Request(WP_URL, data=data_b, headers=hdrs, method="POST"), timeout=25)
        sent += 1
        if sent % 30 == 0 or sent == 1: print(f"Uploaded {sent}/{len(grouped)}: {pl['number']} ({pl['type']})")
    except Exception as e:
        print("ERR:", pl["number"], e)
    time.sleep(0.2)
print("DONE! Uploaded Minsk routes:", sent)
