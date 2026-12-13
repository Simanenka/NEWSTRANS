   # Плагин NEWSTRANS Routes

   Кастомный плагин WordPress для справочника транспорта Минска.

   ## Функциональность
   - Тип записей: nt_route
   - Таксономия: nt_transport_type (bus, trolleybus, tram, marshrutka)
   - Витрина каталога: шорткод [newstrans_routes]
   - REST API: /wp-json/newstrans/v1/upsert-route, /route-alert

   ## Метаполя карточки маршрута
   - _nt_number — номер маршрута
   - _nt_carrier — перевозчик
   - _nt_stops_fwd / _nt_stops_bwd — остановки туда/обратно
   - _nt_sched_work / _nt_sched_wknd — расписание будни/выходные
   - _nt_coords_json — GPS-координаты (JSON)
   - _nt_alert_text / _nt_alert_until — предупреждение

   ## Установка
   1. Загрузить newstrans-routes.zip в WordPress → Плагины → Добавить новый.
   2. Активировать.
   3. Создать страницу «Маршруты Минска» со шорткодом [newstrans_routes].

   ## TODO
   - Расширить upsert-route приёмом sched_work/sched_wknd (нужно для варианта Б)
   - Добавить виджет поиска маршрутов на главную

   ## Файл плагина
   Основной файл: newstrans-routes.php (догрузить с сервера)
