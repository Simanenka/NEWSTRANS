# NEWSTRANS
Развертывание проекта новостей на Хостер бай
newstrans-by/
├── README.md                          # Общая документация проекта
├── ARCHITECTURE.md                    # Архитектура и схема развёртывания
├── MIGRATION.md                       # План миграции на hoster.by (этот план)
├── docker-compose.yml                 # Единый файл для VPS (WordPress + n8n + MariaDB)
├── .gitignore                         # Исключения для Git
├── .env.example                       # Шаблон переменных окружения
├── wordpress/
│   ├── Dockerfile                     # Кастомный образ WordPress (если нужен)
│   └── wp-content/
│       └── plugins/
│           └── newstrans-routes/      # Плагин маршрутов
│               ├── newstrans-routes.php
│               └── README.md
├── n8n/
│   ├── workflows/
│   │   ├── news-pipeline.json         # Основной новостной конвейер
│   │   └── route-alerts.json          # Робот-актуализатор маршрутов
│   └── README.md                      # Инструкция по импорту workflows
├── scripts/
│   ├── sync_osm_minsk.py              # Синхронизация маршрутов из OSM
│   ├── fix_all_scheds.py              # Парсинг расписаний с kogda.by
│   ├── sync_schedules.py              # Альтернативный парсер расписаний
│   └── requirements.txt               # Python-зависимости
├── caddy/
│   └── Caddyfile                      # Конфигурация обратного прокси
└── docs/
    ├── setup-guide.md                 # Пошаговая инструкция развёртывания
    ├── api-reference.md               # REST API плагина NEWSTRANS Routes
    └── troubleshooting.md             # Решение типичных проблем
