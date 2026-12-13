import time, json, base64, urllib.request, urllib.parse, urllib.error

WP_URL = "https://newstrans.by" + "/wp-json/newstrans/v1/upsert-route"
WP_USER = "admin_newstrans"
WP_APP_PASS = "fJZv 5vuD jCB4 RL4t BaQD cK4w"

OVERPASS_URL = "https://overpass-api.de" + "/api/interpreter"
QUERY = """
[out:json][timeout:60];
area["name:ru"~"^(Минск|Минский район)$"]["admin_level"~"^(4|6)$"]->.minsk;
(
  relation["type"="route"]["route"~"^(bus|trolleybus|tram|share_taxi)$"](area.minsk);
);
out body;
>;
out skel qt;
"""

def map_type(osm_route, ref):
    r = ref.upper()
    if osm_route == "share_taxi" or "ТК" in r or "СК" in r or "TK" in r:
        return "marshrutka"
    if osm_route == "trolleybus":
        return "trolleybus"
    if osm_route == "tram":
        return "tram"
    return "bus"

print("1. Downloading Minsk routes and stops from OpenStreetMap...")
data_enc = urllib.parse.urlencode({"data": QUERY}).encode("utf-8")
req = urllib.request.Request(OVERPASS_URL, data=data_enc, headers={"User-Agent": "NewstransBot/1.0", "Accept": "*/*"})
raw = urllib.request.urlopen(req, timeout=90).read().decode("utf-8")
osm = json.loads(raw)

nodes = {}
ways = {}
relations = []
for el in osm.get("elements", []):
    t = el.get("type")
    if t == "node":
        nodes[el["id"]] = el
    elif t == "way":
        ways[el["id"]] = el
    elif t == "relation":
        relations.append(el)

print(f"Loaded nodes: {len(nodes)}, relations: {len(relations)}")

grouped = {}
for rel in relations:
    tags = rel.get("tags", {})
    ref = tags.get("ref", "").strip()
    if not ref:
        continue
    osm_r = tags.get("route", "bus")
    tt = map_type(osm_r, ref)
    key = f"{tt}_{ref}"

    stops = []
    coords = []
    for m in rel.get("members", []):
        if m.get("type") == "node" and "stop" in m.get("role", ""):
            nd = nodes.get(m["ref"])
            if nd:
                sname = nd.get("tags", {}).get("name:ru") or nd.get("tags", {}).get("name") or ""
                if sname:
                    stops.append(sname)
                if "lat" in nd and "lon" in nd:
                    coords.append([nd["lat"], nd["lon"], sname or ref])

    # Fallback: collect way nodes for line geometry if stop nodes had few coords
    if len(coords) < 3:
        coords = []
        for m in rel.get("members", []):
            if m.get("type") == "way" and not m.get("role"):
                w = ways.get(m["ref"])
                if w:
                    for nid in w.get("nodes", [])[::3]:
                        nd = nodes.get(nid)
                        if nd and "lat" in nd and "lon" in nd:
                            coords.append([nd["lat"], nd["lon"], ""])

    frm = tags.get("from", "")
    to = tags.get("to", "")
    title = f"{frm} - {to}" if (frm and to) else (tags.get("name:ru") or tags.get("name") or f"Route {ref}")
    title = title.replace(f"{ref}:", "").replace(f"{ref} ", "").strip()
    operator = tags.get("operator", "GP Minsktrans" if tt != "marshrutka" else "GUSTS Minsk")
    interval = tags.get("interval", "")
    opening = tags.get("opening_hours", "")
    sched = f"Interval: {interval} | Hours: {opening}" if (interval or opening) else "Schedule: minsktrans.by / gusts.minsk.by"

    if key not in grouped:
        grouped[key] = {
            "number": ref,
            "type": tt,
            "title": title[:140],
            "carrier": operator,
            "stops_fwd": "\n".join(stops) if stops else title,
            "stops_bwd": "",
            "sched_work": sched,
            "sched_wknd": sched,
            "coords_json": json.dumps(coords[:250], ensure_ascii=False)
        }
    else:
        if stops and not grouped[key]["stops_bwd"]:
            grouped[key]["stops_bwd"] = "\n".join(stops)
        if len(coords) > len(json.loads(grouped[key]["coords_json"])):
            grouped[key]["coords_json"] = json.dumps(coords[:250], ensure_ascii=False)

print(f"Unique routes ready to upload: {len(grouped)}")

auth = base64.b64encode(f"{WP_USER}:{WP_APP_PASS}".encode()).decode()
hdrs = {"Authorization": f"Basic {auth}", "Content-Type": "application/json", "User-Agent": "NewstransBot/1.0", "Accept": "*/*"}

sent = 0
saved=json.load(open("/opt/import_routes/saved_scheds.json"))
for k, pl in grouped.items():
    if k.upper() in saved and saved[k.upper()][0]: pl["sched_work"],pl["sched_wknd"]=saved[k.upper()]
    if not pl["stops_bwd"] and "\n" in pl["stops_fwd"]:
        pl["stops_bwd"] = "\n".join(reversed(pl["stops_fwd"].split("\n")))
    req = urllib.request.Request(WP_URL, data=json.dumps(pl, ensure_ascii=False).encode("utf-8"), headers=hdrs, method="POST")
    try:
        urllib.request.urlopen(req, timeout=20)
        sent += 1
        if sent % 25 == 0 or sent == 1:
            print(f"Uploaded {sent}/{len(grouped)}: {pl['number']} ({pl['type']})")
    except Exception as e:
        print("ERR:", pl["number"], e)
    time.sleep(0.1)

print("DONE! Updated routes with maps and stops:", sent)
