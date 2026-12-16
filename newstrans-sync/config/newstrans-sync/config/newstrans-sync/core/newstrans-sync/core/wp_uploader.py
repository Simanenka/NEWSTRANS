import requests
import time
import json
import os
from typing import List, Dict, Any
from dotenv import load_dotenv

# Загружаем переменные окружения из .env файла
load_dotenv()

class WordPressUploader:
    """Клиент для отправки маршрутов в WordPress через REST API"""
    
    def __init__(self):
        self.base_url = os.getenv('WP_URL', 'https://newstrans.by')
        self.user = os.getenv('WP_USER', 'admin_newstrans')
        self.app_password = os.getenv('WP_APP_PASSWORD', '')
        self.api_endpoint = f"{self.base_url}/wp-json/newstrans/v1/upsert-route"
        
        if not self.app_password:
            raise ValueError("WP_APP_PASSWORD not set in environment variables")
            
        self.session = requests.Session()
        self.session.auth = (self.user, self.app_password)
        self.session.headers.update({'Content-Type': 'application/json'})
        
    def upload_route(self, route_data: Dict[str, Any]) -> bool:
        """Отправка одного маршрута в WordPress"""
        payload = {
            'number': route_data.get('ref', ''),
            'transport_type': route_data.get('type', 'bus'),
            'carrier': route_data.get('operator', ''),
            'region': route_data.get('region', ''),
            'osm_id': route_data.get('osm_id', 0),
            # В будущем здесь будут полные данные остановок и координат
        }
        
        max_retries = 3
        for attempt in range(max_retries):
            try:
                response = self.session.post(self.api_endpoint, json=payload, timeout=30)
                
                if response.status_code == 200:
                    return True
                elif response.status_code == 401:
                    print(f"[WP] Auth failed for route {payload['number']}. Check credentials.")
                    return False
                else:
                    print(f"[WP] HTTP {response.status_code} for route {payload['number']}")
                    
            except requests.exceptions.RequestException as e:
                print(f"[WP] Request error (attempt {attempt+1}/{max_retries}): {e}")
                if attempt < max_retries - 1:
                    time.sleep(2 ** attempt)  # Экспоненциальная задержка
                    
        return False
        
    def upload_batch(self, routes: List[Dict[str, Any]], batch_size: int = 50) -> Dict[str, int]:
        """Пакетная загрузка маршрутов с прогрессом"""
        stats = {'uploaded': 0, 'failed': 0, 'total': len(routes)}
        
        print(f"[WP] Starting upload of {stats['total']} routes...")
        
        for i in range(0, len(routes), batch_size):
            batch = routes[i:i + batch_size]
            batch_num = i // batch_size + 1
            
            print(f"[WP] Processing batch {batch_num} ({len(batch)} routes)...")
            
            for route in batch:
                if self.upload_route(route):
                    stats['uploaded'] += 1
                else:
                    stats['failed'] += 1
                    
            # Небольшая пауза между батчами, чтобы не нагрузить хостинг
            time.sleep(1)
            
            print(f"[WP] Progress: {stats['uploaded']}/{stats['total']} uploaded, {stats['failed']} failed")
            
        return stats

if __name__ == '__main__':
    # Тестовый запуск
    try:
        uploader = WordPressUploader()
        print("WordPress Uploader initialized successfully.")
        print(f"Target: {uploader.api_endpoint}")
    except Exception as e:
        print(f"Initialization failed: {e}")
