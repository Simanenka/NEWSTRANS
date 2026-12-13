import re, time, json, urllib.request, urllib.parse, subprocess

KOGDA_BASE = "https://kogda.by"
SECTIONS = [
    ("/routes/minsk/autobus", "bus"),
    ("/routes/minsk/trolleybus", "trolleybus"),
    ("/routes/minsk/tram", "tram"),
]

def norm_num(s):
    s = s.upper().strip()
    tr = str.maketrans("\u0410\u0412\u0421\u0415\u041d\u041a\u041c\u041e\u0420\u0422\u0425", "ABCEHKMOPTX")
    return re.sub(r"[^A-Z0-9]", "", s.translate(tr))

def get_html(u):
    req = urllib.request.Request(u, headers={"User-Agent": "Mozilla/5.0", "Accept-Language": "ru-RU,ru;q=0.9"})
    return urllib.request.urlopen(req, timeout=18).read().decode("utf-8", errors="ignore")

def extract_times(html):
    raw = re.findall(r"\b(?:[01]\d|2[0-3]):[0-5]\d\b", html)
    res = list(dict.fromkeys(raw))
    res.sort(key=lambda x: (int(x[:2]) < 4, x))
    return "  ".join(res)
php_get = 'require "/var/www/html/wp-load.php"; $out=[]; foreach(get_posts(["post_type"=>"nt_route","numberposts"=>-1]) as $p){ $out[]=["id"=>$p->ID,"num"=>get_post_meta($p->ID,"_nt_number",true)]; } echo json_encode($out);'
wp_posts = json.loads(subprocess.check_output(["docker", "exec", "wordpress-wordpress-1", "php", "-r", php_get]).decode("utf-8"))

by_norm = {}
for item in wp_posts:
    nk = norm_num(str(item["num"]))
    if nk: by_norm.setdefault(nk, []).append(item["id"])
print("Loaded existing WP route cards:", len(wp_posts))

updates = {}
for sec_path, _ in SECTIONS:
    try: sec_html = get_html(KOGDA_BASE + sec_path)
    except Exception: continue
    r_links = list(dict.fromkeys(re.findall(r'href=["\'](https?://kogda\.by' + re.escape(sec_path) + r'/[^"\'?#]+)["\']', sec_html)))
    print("Fetching:", sec_path, len(r_links))
    for r_url in r_links:
        try:
            slug = urllib.parse.unquote(r_url.rstrip("/").split("/")[-1])
            nk = norm_num(slug)
            if nk not in by_norm: continue
            r_html = get_html(r_url)
            s_links = list(dict.fromkeys(re.findall(r'href=["\'](' + re.escape(r_url) + r'/[^"\'?#]+)["\']', r_html)))
            if not s_links: continue
            stop_name = urllib.parse.unquote(s_links[0].rstrip("/").split("/")[-1]).replace("-", " ")
            wknd_html = get_html(s_links[0])
            t_wknd = extract_times(wknd_html)
            day_m = re.findall(r'href=["\']([^"\']*(?:day=|wd=|d=)[1-5][^"\']*)["\']', wknd_html)
            wk_url = urllib.parse.urljoin(s_links[0], day_m[0]) if day_m else (s_links[0] + "?day=1")
            t_work = extract_times(get_html(wk_url)) or t_wknd
            if t_work:
                for pid in by_norm[nk]:
                    updates[str(pid)] = {"w": f"[{stop_name}] {t_work}", "k": f"[{stop_name}] {t_wknd or t_work}"}
            if len(updates) % 30 == 0 and len(updates) > 0: print("Collected:", len(updates))
            time.sleep(0.15)
        except Exception:
            pass

json.dump(updates, open("/tmp/sched_updates.json", "w", encoding="utf-8"), ensure_ascii=False)
subprocess.run(["docker", "cp", "/tmp/sched_updates.json", "wordpress-wordpress-1:/tmp/sched_updates.json"], check=True)
php_save = 'require "/var/www/html/wp-load.php"; $d=json_decode(file_get_contents("/tmp/sched_updates.json"),true); $c=0; foreach($d as $id=>$v){ update_post_meta((int)$id,"_nt_sched_work",$v["w"]); update_post_meta((int)$id,"_nt_sched_wknd",$v["k"]); $c++; } echo "Saved schedules to DB: ".$c."\n";'
subprocess.run(["docker", "exec", "wordpress-wordpress-1", "php", "-r", php_save], check=True)
