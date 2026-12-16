import osmium
import json
import yaml
import os
from typing import List, Dict, Any

class RouteHandler(osmium.SimpleHandler):
    """Обработчик для извлечения маршрутов из OSM данных"""
    
    def __init__(self, region_config: Dict[str, Any]):
        super().__init__()
        self.routes = []
        self.region_name = region_config.get('name', 'Unknown')
        self.pbf_filter = region_config.get('pbf_filter', '')
        
    def relation(self, r):
        tags = {tag.k: tag.v for tag in r.tags}
        route_type = tags.get('route', '')
        
        # Проверяем, относится ли маршрут к нужному типу транспорта
        valid_types = ['bus', 'trolleybus', 'tram', 'share_taxi']
        if route_type not in valid_types:
            return
            
        # Извлекаем базовую информацию
        ref = tags.get('ref', tags.get('name', str(r.id)))
        operator = tags.get('operator', tags.get('network', ''))
        
        # Парсим остановки из members
        stops_fwd = []
        stops_bwd = []
        for m in r.members:
            if m.type == 'n' and m.role in ['', 'stop', 'platform', 'forward']:
                # Для узлов (остановок) имя обычно хранится в самом узле, 
                # но в SimpleHandler мы видим только ID. 
                # В полной версии нужно использовать locations=True и получать имена.
                # Здесь пока используем заглушку или ID.
                stop_id = m.ref
                if m.role == 'backward':
                    stops_bwd.append(str(stop_id))
                else:
                    stops_fwd.append(str(stop_id))
                    
        self.routes.append({
            'osm_id': r.id,
            'ref': ref,
            'type': route_type,
            'region': self.region_name,
            'operator': operator,
            'stops_fwd_count': len(stops_fwd),
            'stops_bwd_count': len(stops_bwd),
            # Координаты и полные данные остановок добавим на этапе enrichment
            'tags': tags 
        })

def load_routes_from_pbf(pbf_path: str, region_config: Dict[str, Any]) -> List[Dict]:
    """Загрузка маршрутов из локального PBF файла"""
    print(f"[LOADER] Reading {pbf_path} for {region_config['name']}...")
    
    handler = RouteHandler(region_config)
    try:
        # flex_mem позволяет работать с большими файлами при ограниченной RAM
        handler.apply_file(pbf_path, locations=False, idx='flex_mem')
        print(f"[LOADER] Found {len(handler.routes)} routes in {region_config['name']}")
        return handler.routes
    except Exception as e:
        print(f"[LOADER] Error reading PBF: {e}")
        return []

def load_config(config_path: str) -> Dict:
    """Загрузка конфигурации регионов"""
    with open(config_path, 'r', encoding='utf-8') as f:
        return yaml.safe_load(f)

if __name__ == '__main__':
    # Тестовый запуск
    config = load_config('../config/regions.yaml')
    minsk_cfg = config['regions']['minsk']
    
    # Пример использования (путь к файлу нужно будет передавать динамически)
    # routes = load_routes_from_pbf('/opt/import_routes/belarus-latest.osm.pbf', minsk_cfg)
    print("OSM Loader module initialized successfully.")
