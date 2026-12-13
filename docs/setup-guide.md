   # Инструкция по развёртыванию (вариант Б)

   ## 1. VPS (n8n) — newstrans.online
   ```bash
   sudo apt update && sudo apt upgrade -y
   curl -fsSL https://get.docker.com | sh
   sudo apt install -y docker-compose-plugin
   git clone https://github.com/Simanenka/NEWSTRANS.git /opt/newstrans
   cd /opt/newstrans
   cp .env.example .env && nano .env      # заполнить пароли и ключи
   docker compose up -d
   sudo cp caddy/Caddyfile /etc/caddy/Caddyfile && sudo systemctl restart caddy
   ```
   Открыть https://newstrans.online → войти (user/pass из .env) →
   **Workflows → Import from File** → оба JSON из n8n/workflows/.

   ## 2. Виртуальный хостинг (WordPress) — newstrans.by
   - Панель hoster.by → WordPress в 1 клик.
   - Настройки → Постоянные ссылки → «Название записи».
   - Плагины: загрузить newstrans-routes.zip + установить Cyr-To-Lat.
   - Пользователи → Профиль → создать **Application Password** (для n8n и скриптов).
   - Страница «Маршруты Минска» со шорткодом [newstrans_routes].

   ## 3. Python-парсеры (на VPS, запись через REST API)
   ```bash
   cd /opt/newstrans/scripts
   python3 -m venv venv && source venv/bin/activate
   pip install -r requirements.txt
   python3 sync_osm_minsk.py
   python3 sync_schedules.py
   ```

   ## 4. Cron (на VPS)
   ```bash
   crontab -e
   30 3 * * * cd /opt/newstrans/scripts && ./venv/bin/python3 sync_schedules.py >> /var/log/nt-sched.log 2>&1
   15 4 * * * cd /opt/newstrans/scripts && ./venv/bin/python3 sync_osm_minsk.py  >> /var/log/nt-routes.log 2>&1
   ```

   ## 5. DNS / SSL
   - NS домена .by → ns1.hoster.by, ns2.hoster.by.
   - Let's Encrypt — в панели хостинга (для newstrans.by) и в Caddy (для newstrans.online).
   - Cloudflare-прокси для .by не включать (требование размещения в РБ).

   ## 6. Проверка перед отключением Timeweb
   - [ ] Сайт открывается по HTTPS, маршруты + карты + расписания видны.
   - [ ] n8n собирает источники, шлёт черновик в закрытый канал.
   - [ ] Кнопка «Опубликовать» → пост в @newstrans_by + статья на сайте.
   - [ ] REST API upsert-route / route-alert отвечает 200.
