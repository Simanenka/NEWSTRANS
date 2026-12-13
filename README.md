# Создание репозитория
mkdir newstrans-by
cd newstrans-by
git init

# Создание структуры папок
mkdir -p wordpress/wp-content/plugins/newstrans-routes
mkdir -p n8n/workflows
mkdir -p scripts
mkdir -p caddy
mkdir -p docs

# Инициализация файлов
touch README.md ARCHITECTURE.md MIGRATION.md
touch docker-compose.yml .gitignore .env.example
touch wordpress/Dockerfile
touch n8n/README.md
touch caddy/Caddyfile
touch scripts/requirements.txt
touch docs/setup-guide.md docs/api-reference.md docs/troubleshooting.md

# Первый коммит
git add .
git commit -m "Initial commit: проект NEWSTRANS.BY - структура репозитория"

# Подключение к GitHub (после создания репозитория в GitHub UI)
git remote add origin https://github.com/<ваш-username>/newstrans-by.git
git branch -M main
git push -u origin main
