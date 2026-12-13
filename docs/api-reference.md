   # REST API плагина NEWSTRANS Routes

   Базовый URL: https://newstrans.by/wp-json/newstrans/v1

   ## Аутентификация

   Basic Auth:
   - User: admin_newstrans
   - Password: Application Password (из профиля пользователя WordPress)

   ## Эндпоинты

   ### POST /upsert-route
   Создание или обновление карточки маршрута.

   Тело запроса (JSON):
   - number (string, обязательно): номер маршрута, напр. "100"
   - transport_type (string, обязательно): bus | trolleybus | tram | marshrutka
   - carrier (string, опционально): перевозчик
   - stops_fwd (string, опционально): список остановок туда, через запятую
   - stops_bwd (string, опционально): список остановок обратно
   - sched_work (string, опционально): расписание будни, построчно
   - sched_wknd (string, опционально): расписание выходные
   - coords_json (string, опционально): GPS-координаты в JSON
   - alert_text (string, опционально): текст предупреждения
   - alert_until (string, опционально): дата окончания предупреждения

   Пример:
   ```json
   {
     "number": "100",
     "transport_type": "bus",
     "carrier": "Минсктранс",
     "stops_fwd": "ДС Серова, ул. Козлова, пл. Якуба Коласа",
     "sched_work": "06:00\n06:15\n06:30",
     "sched_wknd": "07:00\n07:30"
   }
