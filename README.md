# NEWSTRANS.BY — новостной портал + справочник транспорта Минска

Приватный репозиторий проекта. Документация ведётся здесь, код — источник истины.

## Архитектура (вариант Б — раздельное размещение)

- **newstrans.by** — WordPress на виртуальном хостинге hoster.by (Беларусь).
  Плагин `newstrans-routes`: тип записей `nt_route`, таксономия `nt_transport_type`,
  витрина через шорткод `[newstrans_routes]`, REST API `/wp-json/newstrans/v1/*`.
- **newstrans.online** — n8n в Docker на облачном VPS hoster.by (Беларусь).
  Сценарии: новостной конвейер (35 RSS + 50 TG → DeepSeek → черновик в Telegram →
  публикация в @newstrans_by и на сайт) и робот-актуализатор маршрутов.
- **Python-парсеры** на VPS (`scripts/`): OSM-маршруты и расписания kogda.by.
  Запись на сайт **только через REST API** (на виртуальном хостинге MySQL извне закрыт).
- **DNS/SSL**: NS переводим на hoster.by (ns1/ns2.hoster.by), Let's Encrypt в панели
  хостинга; Cloudflare — только если прокси отключён (серое облако) либо не используется
  (требования по .by — размещение в РБ).

## Структура репозитория

```
newstrans-by/
├── README.md
├── ARCHITECTURE.md
├── MIGRATION.md
├── docker-compose.yml      # только n8n (для VPS)
├── .env.example
├── .gitignore
├── caddy/Caddyfile         # прокси newstrans.online на VPS
├── wordpress/
│   └── plugins/newstrans-routes/   # копия плагина
├── n8n/workflows/          # JSON-экспорт сценариев
├── scripts/                # sync_osm_minsk.py, sync_schedules.py, requirements.txt
└── docs/                   # setup-guide.md, api-reference.md, troubleshooting.md
```

## Быстрый старт

### VPS (n8n)

```bash
git clone https://github.com/Simanenka/NEWSTRANS.git /opt/newstrans
cd /opt/newstrans
cp .env.example .env && nano .env
docker compose up -d
sudo cp caddy/Caddyfile /etc/caddy/Caddyfile && sudo systemctl restart caddy
```

### Виртуальный хостинг (WordPress)

1. Панель hoster.by → «Установка CMS» → WordPress в 1 клик.
2. Настройки → Постоянные ссылки → «Название записи» (`/%postname%/`).
3. Плагины: загрузить `newstrans-routes.zip`, установить Cyr-To-Lat.
4. Пользователи → Профиль → создать **Application Password** (для n8n и скриптов).
5. Создать страницу «Маршруты Минска» со шорткодом `[newstrans_routes]`.

### Наполнение маршрутов

```bash
cd /opt/newstrans/scripts
python3 -m venv venv && source venv/bin/activate
pip install -r requirements.txt
python3 sync_osm_minsk.py      # маршруты/остановки из Overpass API
python3 sync_schedules.py      # расписания с kogda.by
```

### Cron на VPS

```bash
crontab -e
30 3 * * * cd /opt/newstrans/scripts && ./venv/bin/python3 sync_schedules.py >> /var/log/nt-sched.log 2>&1
15 4 * * * cd /opt/newstrans/scripts && ./venv/bin/python3 sync_osm_minsk.py  >> /var/log/nt-routes.log 2>&1
```

## Статус проекта

- [x] Новостной конвейер работает (черновики в Telegram, публикация на сайт)
- [ ] Google Sheets: токен сбрасывается каждые 7 дней → **Service Account** или Publish app
- [ ] `upsert-route`: расширить приёмом `_nt_sched_work/_nt_sched_wknd` (нужно для варианта Б)
- [ ] Проверка карт OSM и расписаний в карточках на новом хостинге
- [ ] Догрузить экспресс-маршрутки ТК
- [ ] Виджет поиска маршрутов на главной
