import re
import time
import json
import base64
import urllib.request
from urllib.parse import urljoin
from html.parser import HTMLParser

WP_URL = "https://newstrans.by"
WP_USER = "admin_newstrans"
WP_APP_PASS = "eBJ4 LaL2 ifIz pa5J jWUb N1zc"

GUSTS_BASE = "https://minsk.by"
START_PATHS = [
    "/transport/gorodskie-avtobusnye-marshruty/",
    "/transport/prigorodnye-avtobusnye-marshruty/",
    "/transport/raspisanie-obshchestvennogo-transporta/"
]

class LinkAndTextParser(HTMLParser):
    def __init__(self):
        super().__init__()
        self.links = []
        self.text_parts = []
        self._in_script = False

    def handle_starttag(self, tag, attrs):
        if tag in ("script", "style"):
            self._in_script = True
        if tag == "a":
            for k, v in attrs:
                if k == "href" and v:
                    self.links.append(v)

    def handle_endtag(self, tag):
        if tag in ("script", "style"):
            self._in_script = False
        if tag in ("p", "div", "tr", "li", "br", "h1", "h2", "h3", "td"):
            self.text_parts.append("\n")

    def handle_data(self, data):
        if not self._in_script:
            cleaned = data.strip()
            if cleaned:
                self.text_parts.append(cleaned + " ")

def fetch_html(url):
    req = urllib.request.Request(
        url,
        headers={
            "User-Agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36",
            "Accept-Language": "ru-RU,ru;q=0.9"
        }
    )
    with urllib.request.urlopen(req, timeout=25) as resp:
        raw = resp.read()
        for enc in ("utf-8", "windows-1251"):
            try:
                return raw.decode(enc)
            except UnicodeDecodeError:
                continue
        return raw.decode("utf-8", errors="ignore")

def parse_page(html):
    parser = LinkAndTextParser()
    parser.feed(html)
    full_text = "".join(parser.text_parts)
    full_text = re.sub(r"[ \t]+", " ", full_text)
    full_text = re.sub(r"\n\s*\n+", "\n", full_text)
    return parser.links, full_text

def extract_tk_routes_from_text(text):
    """Ищет упоминания экспресс-маршрутов формата 1056-ТК, 1547-СК и описание трассы рядом."""
    found = {}
    lines = [l.strip() for l in text.splitlines() if l.strip()]

    # Паттерн номера маршрутки: 3-4 цифры + опционально буква + -ТК / -СК / ТК
    route_rx = re.compile(r"\b(\d{3,4}[А-Яа-яA-Za-z]?(?:[-\s]?(?:ТК|СК|TK|SK)))\b", re.IGNORECASE)

    for idx, line in enumerate(lines):
        matches = route_rx.findall(line)
        if not matches:
            continue

        # Собираем контекст из текущей и 3 соседних строк
        context_block = " | ".join(lines[max(0, idx):min(len(lines), idx + 4)])

        for raw_num in matches:
            norm_num = re.sub(r"\s+", "", raw_num.upper())
            if "-" not in norm_num and (norm_num.endswith("ТК") or norm_num.endswith("СК")):
                norm_num = norm_num[:-2] + "-" + norm_num[-2:]

            if norm_num in found:
                continue

            # Пытаемся выделить название маршрута (обычно содержит тире между конечными)
            title_match = re.search(r"([А-ЯЁA-Z0-9«»\"().\s]{4,45}\s*[–—-]\s*[А-ЯЁA-Z0-9«»\"().\s]{4,45})", context_block)
            route_title = title_match.group(1).strip() if title_match else f"Экспресс-маршрут {norm_num}"

            # Ищем перевозчика
            op_match = re.search(r"((?:ООО|ОДО|ЧТУП|ЧПУП|УП|ОАО|ИП)\s*[«\"][^»\"]+[»\"])", context_block)
            operator = op_match.group(1).strip() if op_match else "Негосударственный перевозчик (реестр ГУ «Столичный транспорт и связь»)"

            # Ищем интервал или режим работы
            sched_match = re.search(r"((?:интервал|время работы|будн|ежедневно)[^|]{5,90})", context_block, re.IGNORECASE)
            schedule = sched_match.group(1).strip() if sched_match else "По расписанию / интервалу перевозчика (реестр gusts.minsk.by)"

            # Формируем список улиц/остановок из текста трассы
            stops_clean = re.sub(re.escape(norm_num), "", context_block)
            stops_list = [s.strip(" .;-") for s in re.split(r"[,;–—>|]", stops_clean) if len(s.strip()) > 3]
            stops_forward = "\n".join(stops_list[:25]) if stops_list else route_title

            found[norm_num] = {
                "route_number": norm_num,
                "route_title": route_title[:120],
                "transport_type": "marshrutka",
                "operator": operator,
                "stops_forward": stops_forward,
                "stops_backward": "\n".join(reversed(stops_list[:25])) if len(stops_list) > 1 else "",
                "schedule_workdays": schedule,
                "schedule_weekends": schedule,
                "route_coords": "[]"
            }
    return found

def main():
    print("1. Подключаюсь к сайту ГУ «Столичный транспорт и связь» (gusts.minsk.by)...")
    visited = set()
    queue = [urljoin(GUSTS_BASE, p) for p in START_PATHS]
    all_routes = {}

    while queue and len(visited) < 45:
        url = queue.pop(0)
        if url in visited:
            continue
        visited.add(url)

        try:
            html = fetch_html(url)
            links, text = parse_page(html)
            extracted = extract_tk_routes_from_text(text)
            for k, v in extracted.items():
                if k not in all_routes:
                    all_routes[k] = v

            # Собираем вложенные ссылки раздела /transport/ и /news/ (реестры маршрутов)
            for href in links:
                full_url = urljoin(url, href).split("#")[0]
                if full_url.startswith(GUSTS_BASE) and full_url not in visited:
                    if any(seg in full_url for seg in ("/transport/", "marshrut", "tk", "ekspress")):
                        queue.append(full_url)

            time.sleep(0.4)
        except Exception as e:
            print(f"Пропуск страницы {url}: {e}")

    print(f"Найдено уникальных маршруток ТК/СК: {len(all_routes)}")

    if not all_routes:
        print("Не удалось извлечь маршруты — проверьте доступность gusts.minsk.by с сервера.")
        return

    auth_str = base64.b64encode(f"{WP_USER}:{WP_APP_PASS}".encode()).decode()
    headers = {
        "Authorization": f"Basic {auth_str}",
        "Content-Type": "application/json"
    }

    sent = 0
    for num, payload in all_routes.items():
        req = urllib.request.Request(
            WP_URL,
            data=json.dumps(payload, ensure_ascii=False).encode("utf-8"),
            headers=headers,
            method="POST"
        )
        try:
            with urllib.request.urlopen(req, timeout=20) as resp:
                sent += 1
                if sent % 15 == 0 or sent == 1:
                    print(f"[{sent}/{len(all_routes)}] Загружена маршрутка {num}")
        except Exception as e:
            print(f"Ошибка при отправке {num}: {e}")
        time.sleep(0.15)

    print(f"Готово! Загружено/обновлено маршруток ТК: {sent}")

if __name__ == "__main__":
    main()
