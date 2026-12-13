# Сценарии n8n

Сюда кладём JSON-экспорт обоих workflow.

## Как экспортировать со СТАРОГО n8n (Timeweb)
1. Открыть https://newstrans.online (старый сервер).
2. Открыть сценарий → меню «…» сверху → **Download**.
3. Сохранить файл. Повторить для второго сценария.

## Как импортировать в НОВЫЙ n8n (hoster.by VPS)
1. Открыть новый https://newstrans.online.
2. **Workflows → Import from File** → выбрать JSON.
3. После импорта обновить credentials (см. ниже) и нажать **Publish**.

## Файлы (догрузить с сервера)
- news-pipeline.json      — новостной конвейер (35 RSS + 50 TG → DeepSeek → Telegram → сайт)
- route-alerts.json       — робот-актуализатор маршрутов

## Credentials, которые нужно пересоздать на новом n8n
- Google Sheets (Service Account — чтобы токен не сбрасывался каждые 7 дней)
- DeepSeek API (ключ из .env)
- Telegram Bot (токен)
- WordPress REST API (admin_newstrans + Application Password нового хостинга)
