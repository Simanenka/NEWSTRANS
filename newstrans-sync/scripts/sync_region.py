import os
import sys
import argparse
from dotenv import load_dotenv

sys.path.append(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))

from core.osm_loader import load_routes_from_pbf, load_config
from core.wp_uploader import WordPressUploader

def main():
    parser = argparse.ArgumentParser(description='Sync routes for a region')
    parser.add_argument('--region', type=str, required=True, help='Region key (minsk, gomel, etc)')
    parser.add_argument('--limit', type=int, default=0, help='Limit routes (0 = all)')
    args = parser.parse_args()

    env_path = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), '.env')
    load_dotenv(env_path)

    pbf_path = os.getenv('PBF_PATH')
    if not pbf_path or not os.path.exists(pbf_path):
        print(f"ERROR: PBF not found at {pbf_path}")
        sys.exit(1)

    config_path = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'config', 'regions.yaml')
    config = load_config(config_path)

    if args.region not in config['regions']:
        print(f"ERROR: Region '{args.region}' not found. Available: {list(config['regions'].keys())}")
        sys.exit(1)

    region_cfg = config['regions'][args.region]
    print(f"--- Syncing: {region_cfg['name']} ---")

    routes = load_routes_from_pbf(pbf_path, region_cfg)
    
    if args.limit > 0:
        routes = routes[:args.limit]
        print(f"LIMIT: {args.limit} routes")

    if not routes:
        print("No routes found.")
        return

    uploader = WordPressUploader()
    stats = uploader.upload_batch(routes)
    print(f"--- Done: {stats} ---")

if __name__ == '__main__':
    main()
