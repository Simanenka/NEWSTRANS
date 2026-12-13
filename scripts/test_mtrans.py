import re, time, json, base64, urllib.request

WP_URL = "https://newstrans.by/wp-json/newstrans/v1/upsert-route"
WP_USER = "admin_newstrans"
WP_APP_PASS = "ВАШ_ПАРОЛЬ_ПРИЛОЖЕНИЯ"

CANDIDATE_URLS = [
    "https://minsktrans.by/lookout_yard/Files/minsk/routes.txt",
    "https://minsktrans.by/lookout_yard/Files/region/routes.txt",
    "https://www.minsktrans.by/lookout_yard/Files/minsk/routes.txt",
    "https://minsktrans.by/lookout_yard/Home/GetRoutes",
    "https://minsktrans.by/lookout_yard/Home/GetRoutes?city=minsk"
]

def fetch(url):
    req = urllib.request.Request(url, headers={"User-Agent": "Mozilla/5.0", "Referer": "https://minsktrans.by/lookout_yard"})
    with urllib.request.urlopen(req, timeout=20) as r:
        return r.read().decode("utf-8", errors="ignore")

print("Проверка сервера Minsktrans...")
for u in CANDIDATE_URLS:
    try:
        data = fetch(u)
        print(f"OK: {u} -> {len(data)} байт")
        print(data[:200].replace("\n", " "))
    except Exception as e:
        print(f"ERR: {u} -> {e}")
