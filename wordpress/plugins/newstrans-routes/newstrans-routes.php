<?php
/*
Plugin Name: NEWSTRANS Routes
Description: Каталог маршрутов общественного транспорта Минска и Минского района с картами и API.
Version: 1.3
Author: NEWSTRANS.BY
*/
if (!defined("ABSPATH")) exit;

class Newstrans_Routes_Plugin {
    const CACHE_KEY = "nt_routes_catalog_v1";

    public function __construct() {
        add_action("init", [$this, "register_post_type"]);
        add_action("rest_api_init", [$this, "register_api_routes"]);
        add_action("save_post_nt_route", [$this, "clear_catalog_cache"]);
        add_action("deleted_post", [$this, "clear_catalog_cache"]);
        add_shortcode("newstrans_routes", [$this, "render_routes_shortcode"]);
        add_filter("the_content", [$this, "render_single_route_content"]);
    }

    public function clear_catalog_cache() {
        delete_transient(self::CACHE_KEY);
    }

    public function register_post_type() {
        register_post_type("nt_route", [
            "labels" => ["name" => "Маршруты Минска", "singular_name" => "Маршрут"],
            "public" => true,
            "has_archive" => false,
            "show_in_rest" => true,
            "menu_icon" => "dashicons-location-alt",
            "supports" => ["title", "custom-fields"],
            "rewrite" => ["slug" => "routes"]
        ]);
        register_taxonomy("nt_transport_type", "nt_route", [
            "label" => "Вид транспорта",
            "public" => true,
            "show_in_rest" => true,
            "hierarchical" => true
        ]);
    }

    private function minsk_tz() {
        return new DateTimeZone("Europe/Minsk");
    }

    private function get_active_alert($post_id) {
        $text = trim((string)get_post_meta($post_id, "_nt_alert_text", true));
        if ($text === "") return false;

        $until = trim((string)get_post_meta($post_id, "_nt_alert_until", true));
        if ($until !== "") {
            try {
                $tz = $this->minsk_tz();
                $now = new DateTimeImmutable("now", $tz);
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $until)) {
                    $exp = new DateTimeImmutable($until . " 23:59:59", $tz);
                } else {
                    $exp = new DateTimeImmutable($until, $tz);
                }
                if ($exp < $now) {
                    return false;
                }
            } catch (Exception $e) {
                // Если формат даты нестандартный, не скрываем предупреждение молча
            }
        }

        return [
            "text"   => $text,
            "until"  => $until,
            "source" => trim((string)get_post_meta($post_id, "_nt_alert_source", true)),
        ];
    }

    private function normalize_route_number($num) {
        $s = mb_strtoupper(trim((string)$num), "UTF-8");
        // Приводим визуально похожие латинские буквы к кириллице для точного сопоставления
        $map = [
            "A" => "А", "B" => "В", "C" => "С", "E" => "Е",
            "H" => "Н", "K" => "К", "M" => "М", "O" => "О",
            "P" => "Р", "T" => "Т", "X" => "Х", "Y" => "У",
        ];
        return strtr($s, $map);
    }

    private function get_catalog_items() {
        $cached = get_transient(self::CACHE_KEY);
        if (is_array($cached)) {
            return $cached;
        }

        $routes = get_posts([
            "post_type"              => "nt_route",
            "post_status"            => "publish",
            "numberposts"            => -1,
            "orderby"                => "title",
            "order"                  => "ASC",
            "update_post_meta_cache" => true,
            "update_post_term_cache" => true,
        ]);

        $items = [];
        foreach ($routes as $r) {
            $num   = (string)get_post_meta($r->ID, "_nt_number", true);
            $terms = get_the_terms($r->ID, "nt_transport_type");
            $tt    = (!empty($terms) && !is_wp_error($terms))
                ? $terms[0]->slug
                : ((string)get_post_meta($r->ID, "_nt_transport_type", true) ?: "bus");
            $st    = (string)get_post_meta($r->ID, "_nt_stops_fwd", true) . " " . (string)get_post_meta($r->ID, "_nt_stops_bwd", true);
            $items[] = [
                "id"    => $r->ID,
                "url"   => get_permalink($r->ID),
                "title" => $r->post_title,
                "num"   => $num,
                "type"  => $tt,
                "blob"  => mb_strtolower($num . " " . $r->post_title . " " . $st, "UTF-8"),
            ];
        }

        set_transient(self::CACHE_KEY, $items, 15 * MINUTE_IN_SECONDS);
        return $items;
    }

    public function render_routes_shortcode() {
        $items  = $this->get_catalog_items();
        $labels = ["bus" => "Автобус", "trolleybus" => "Троллейбус", "tram" => "Трамвай", "marshrutka" => "Маршрутка ТК"];

        $counts = ["all" => count($items), "bus" => 0, "trolleybus" => 0, "tram" => 0, "marshrutka" => 0];
        foreach ($items as $it) {
            if (isset($counts[$it["type"]])) $counts[$it["type"]]++;
        }

        ob_start(); ?>
        <style>
            .nt-wrap{max-width:1100px;margin:0 auto;font-family:system-ui,-apple-system,sans-serif}
            .nt-search{width:100%;padding:12px 16px;font-size:16px;border:2px solid #cbd5e1;border-radius:10px;margin-bottom:14px;box-sizing:border-box}
            .nt-filters{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:18px}
            .nt-type-btn{padding:8px 14px;border:1px solid #cbd5e1;background:#fff;border-radius:8px;cursor:pointer;font-weight:600}
            .nt-type-btn.active{background:#2563eb;color:#fff;border-color:#2563eb}
            .nt-route-list{display:grid;grid-template-columns:repeat(auto-fill,minmax(310px,1fr));gap:14px}
            .nt-route-card{display:block;padding:16px;border:1px solid #e2e8f0;border-radius:12px;text-decoration:none;color:#0f172a;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.05)}
            .nt-route-card:hover{border-color:#2563eb}
            .nt-badge{display:inline-block;padding:3px 9px;border-radius:6px;font-size:12px;font-weight:700;background:#dbeafe;color:#1e40af;margin-bottom:8px}
            .nt-alert-pill{margin-top:8px;padding:6px 10px;background:#fef3c7;color:#92400e;border-radius:6px;font-size:13px;font-weight:600}
            .nt-empty{display:none;padding:24px;text-align:center;color:#64748b;background:#f8fafc;border-radius:10px;border:1px dashed #cbd5e1}
        </style>
        <div class="nt-wrap">
            <input type="text" id="ntSearchInput" class="nt-search" placeholder="Поиск по номеру маршрута или остановке (например: 100, Гатово, Вокзал)...">
            <div class="nt-filters">
                <button type="button" class="nt-type-btn active" data-type="all">Все (<?php echo (int)$counts["all"]; ?>)</button>
                <button type="button" class="nt-type-btn" data-type="bus">Автобусы (<?php echo (int)$counts["bus"]; ?>)</button>
                <button type="button" class="nt-type-btn" data-type="trolleybus">Троллейбусы (<?php echo (int)$counts["trolleybus"]; ?>)</button>
                <button type="button" class="nt-type-btn" data-type="tram">Трамваи (<?php echo (int)$counts["tram"]; ?>)</button>
                <button type="button" class="nt-type-btn" data-type="marshrutka">Маршрутки ТК (<?php echo (int)$counts["marshrutka"]; ?>)</button>
            </div>
            <div class="nt-route-list" id="ntRouteList">
                <?php foreach ($items as $it):
                    $al = $this->get_active_alert($it["id"]);
                ?>
                <a href="<?php echo esc_url($it["url"]); ?>" class="nt-route-card" data-type="<?php echo esc_attr($it["type"]); ?>" data-search="<?php echo esc_attr($it["blob"]); ?>">
                    <span class="nt-badge"><?php echo esc_html(($labels[$it["type"]] ?? "Маршрут") . " № " . $it["num"]); ?></span>
                    <div style="font-size:17px;font-weight:700;"><?php echo esc_html($it["title"]); ?></div>
                    <?php if ($al): ?><div class="nt-alert-pill">⚠️ Временное изменение маршрута</div><?php endif; ?>
                </a>
                <?php endforeach; ?>
            </div>
            <div id="ntEmptyMsg" class="nt-empty">По вашему запросу маршруты не найдены.</div>
        </div>
        <script>
        (function(){
            const inp=document.getElementById("ntSearchInput");
            const btns=document.querySelectorAll(".nt-type-btn");
            const cards=Array.from(document.querySelectorAll(".nt-route-card"));
            const empty=document.getElementById("ntEmptyMsg");
            let act="all";
            function flt(){
                const q=(inp?inp.value:"").toLowerCase().trim();
                const tokens=q?q.split(/\s+/).filter(Boolean):[];
                let vis=0;
                for(const c of cards){
                    const okType=(act==="all"||c.dataset.type===act);
                    const hay=c.dataset.search||"";
                    const okQ=tokens.length===0||tokens.every(t=>hay.includes(t));
                    const show=okType&&okQ;
                    c.style.display=show?"block":"none";
                    if(show) vis++;
                }
                if(empty) empty.style.display=vis===0?"block":"none";
            }
            if(inp) inp.addEventListener("input",flt);
            btns.forEach(b=>b.addEventListener("click",function(){
                btns.forEach(x=>x.classList.remove("active"));
                this.classList.add("active");
                act=this.dataset.type;
                flt();
            }));
        })();
        </script>
        <?php return ob_get_clean();
    }

    public function render_single_route_content($content) {
        if (!is_singular("nt_route") || !in_the_loop() || !is_main_query()) return $content;

        $id      = get_the_ID();
        $num     = (string)get_post_meta($id, "_nt_number", true);
        $carrier = (string)get_post_meta($id, "_nt_carrier", true);
        $fwd     = array_values(array_filter(array_map("trim", explode("\n", (string)get_post_meta($id, "_nt_stops_fwd", true)))));
        $bwd     = array_values(array_filter(array_map("trim", explode("\n", (string)get_post_meta($id, "_nt_stops_bwd", true)))));
        $sw      = trim((string)get_post_meta($id, "_nt_sched_work", true));
        $sk      = trim((string)get_post_meta($id, "_nt_sched_wknd", true));
        $coords  = (string)get_post_meta($id, "_nt_coords_json", true);
        $al      = $this->get_active_alert($id);

        $decoded_coords = json_decode($coords, true);
        if (!is_array($decoded_coords)) $decoded_coords = [];

        ob_start(); ?>
        <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin=""/>
        <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
        <style>
            .nt-card-wrap{max-width:960px;margin:0 auto;font-family:system-ui,-apple-system,sans-serif}
            .nt-alert-box{padding:14px 16px;background:#fef3c7;border-left:4px solid #f59e0b;border-radius:8px;margin-bottom:16px;color:#78350f}
            .nt-next-box{padding:12px 16px;background:#eff6ff;border:1px solid #bfdbfe;border-radius:10px;margin:14px 0;color:#1e3a8a}
            .nt-next-pill{display:inline-block;padding:3px 9px;margin:3px 6px 3px 0;background:#2563eb;color:#fff;border-radius:6px;font-weight:700;font-family:monospace;font-size:14px}
            .nt-sched-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px;margin:18px 0}
            .nt-sched-box{padding:16px;background:#f8fafc;border-radius:10px;border:1px solid #e2e8f0}
            .nt-stops-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px;margin:18px 0}
        </style>
        <div class="nt-card-wrap">
            <?php if ($al): ?>
                <div class="nt-alert-box">
                    <strong>⚠️ Изменение движения:</strong> <?php echo esc_html($al["text"]); ?>
                    <?php if (!empty($al["until"])): ?>
                        <div style="font-size:13px;margin-top:4px;opacity:.85">Актуально до: <?php echo esc_html($al["until"]); ?></div>
                    <?php endif; ?>
                    <?php if (!empty($al["source"])): ?>
                        <div style="margin-top:6px"><a href="<?php echo esc_url($al["source"]); ?>" style="color:#92400e;font-weight:600">Подробнее в новости →</a></div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <p style="color:#475569"><strong>Маршрут № <?php echo esc_html($num); ?></strong> • Перевозчик: <?php echo esc_html($carrier ?: "ГП «Минсктранс»"); ?></p>

            <div id="nt-next-departures" class="nt-next-box" style="display:none"></div>

            <div class="nt-sched-grid">
                <div class="nt-sched-box">
                    <h3 style="margin-top:0">🕒 Будни</h3>
                    <div id="nt-sched-work" style="line-height:1.7;font-family:monospace;font-size:15px"><?php echo esc_html($sw ?: "Уточняется"); ?></div>
                </div>
                <div class="nt-sched-box">
                    <h3 style="margin-top:0">🗓 Выходные</h3>
                    <div id="nt-sched-wknd" style="line-height:1.7;font-family:monospace;font-size:15px"><?php echo esc_html($sk ?: "Уточняется"); ?></div>
                </div>
            </div>

            <div class="nt-stops-grid">
                <div>
                    <h3>➡️ Прямое направление</h3>
                    <ol class="nt-stops-list"><?php foreach ($fwd as $s) echo "<li>" . esc_html($s) . "</li>"; ?></ol>
                </div>
                <?php if ($bwd): ?>
                    <div>
                        <h3>⬅️ Обратное направление</h3>
                        <ol><?php foreach ($bwd as $s) echo "<li>" . esc_html($s) . "</li>"; ?></ol>
                    </div>
                <?php endif; ?>
            </div>

            <h3>🗺 Схема маршрута на карте</h3>
            <div id="nt-route-map" style="height:400px;border-radius:12px;border:1px solid #cbd5e1;margin-bottom:24px"></div>
        </div>

        <script>
        (function(){
            // 1. Ближайшие отправления по минскому времени
            const box = document.getElementById("nt-next-departures");
            const workRaw = <?php echo wp_json_encode($sw); ?>;
            const wkndRaw = <?php echo wp_json_encode($sk); ?>;
            try {
                const now = new Date();
                const parts = new Intl.DateTimeFormat("en-GB", {
                    timeZone: "Europe/Minsk",
                    weekday: "short", hour: "2-digit", minute: "2-digit", hour12: false
                }).formatToParts(now);
                const getPart = (t) => (parts.find(p => p.type === t) || {}).value || "";
                const wd = getPart("weekday");
                const isWknd = (wd === "Sat" || wd === "Sun");
                const curMin = parseInt(getPart("hour"), 10) * 60 + parseInt(getPart("minute"), 10);
                const src = isWknd ? (wkndRaw || workRaw) : workRaw;
                const times = Array.from(new Set((src || "").match(/\b([01]?\d|2[0-3]):[0-5]\d\b/g) || []))
                    .map(t => {
                        const [h, m] = t.split(":").map(Number);
                        return { label: String(h).padStart(2, "0") + ":" + String(m).padStart(2, "0"), mins: h * 60 + m };
                    })
                    .sort((a, b) => a.mins - b.mins);

                if (times.length && box) {
                    const upcoming = times.filter(t => t.mins >= curMin).slice(0, 4);
                    if (upcoming.length) {
                        const firstDiff = upcoming[0].mins - curMin;
                        const diffTxt = firstDiff === 0 ? "сейчас" : ("через " + firstDiff + " мин");
                        box.innerHTML = "<strong>⏱ Ближайшие отправления (" + (isWknd ? "выходной" : "будни") + ", Минск):</strong> " +
                            upcoming.map((t, i) => '<span class="nt-next-pill">' + t.label + (i === 0 ? " (" + diffTxt + ")" : "") + "</span>").join("");
                        box.style.display = "block";
                    }
                }
            } catch (e) {}
        })();

        document.addEventListener("DOMContentLoaded", async function(){
            const el = document.getElementById("nt-route-map");
            if (!el || typeof L === "undefined") return;

            const map = L.map("nt-route-map").setView([53.9023, 27.5619], 11);
            L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", {
                maxZoom: 18,
                attribution: "© OpenStreetMap"
            }).addTo(map);
            setTimeout(() => map.invalidateSize(), 300);

            const pts = <?php echo wp_json_encode($decoded_coords); ?>;
            if (Array.isArray(pts) && pts.length > 0) {
                const ll = [];
                pts.forEach(p => {
                    const lat = Array.isArray(p) ? parseFloat(p[0]) : parseFloat(p.lat);
                    const lon = Array.isArray(p) ? parseFloat(p[1]) : parseFloat(p.lon);
                    const name = Array.isArray(p) ? (p[2] || "") : (p.name || "");
                    if (!isNaN(lat) && !isNaN(lon)) {
                        ll.push([lat, lon]);
                        const m = L.circleMarker([lat, lon], {radius: 5, color: "#1d4ed8"}).addTo(map);
                        if (name) m.bindPopup(name);
                    }
                });
                if (ll.length > 1) {
                    const ln = L.polyline(ll, {color: "#2563eb", weight: 4}).addTo(map);
                    map.fitBounds(ln.getBounds(), {padding: [20, 20]});
                } else if (ll.length === 1) {
                    map.setView(ll[0], 14);
                }
            } else {
                const stops = Array.from(document.querySelectorAll(".nt-stops-list li"))
                    .slice(0, 12)
                    .map(x => x.textContent.replace(/["'«»]/g, "").trim())
                    .filter(s => s.length > 2);
                const gpts = [];
                for (const st of stops) {
                    try {
                        const r = await fetch("https://nominatim.openstreetmap.org/search?format=json&limit=1&q=" + encodeURIComponent(st + ", Минск, Беларусь"));
                        const d = await r.json();
                        if (d && d[0]) {
                            const c = [parseFloat(d[0].lat), parseFloat(d[0].lon)];
                            gpts.push(c);
                            L.circleMarker(c, {radius: 6, color: "#1d4ed8"}).addTo(map).bindPopup(st);
                        }
                    } catch (e) {}
                }
                if (gpts.length > 1) {
                    const ln = L.polyline(gpts, {color: "#2563eb", weight: 4}).addTo(map);
                    map.fitBounds(ln.getBounds(), {padding: [25, 25]});
                } else if (gpts.length === 1) {
                    map.setView(gpts[0], 14);
                }
            }
        });
        </script>
        <?php return ob_get_clean();
    }

    public function register_api_routes() {
        register_rest_route("newstrans/v1", "/upsert-route", [
            "methods" => "POST",
            "callback" => [$this, "api_upsert_route"],
            "permission_callback" => function(){ return current_user_can("edit_posts"); }
        ]);
        register_rest_route("newstrans/v1", "/route-alert", [
            "methods" => "POST",
            "callback" => [$this, "api_route_alert"],
            "permission_callback" => function(){ return current_user_can("edit_posts"); }
        ]);
    }

    public function api_upsert_route($req) {
        $p = $req->get_json_params();
        $num = sanitize_text_field($p["number"] ?? "");
        if (!$num) return new WP_Error("missing_number", "No route number", ["status" => 400]);

        $type  = sanitize_text_field($p["type"] ?? "bus");
        $title = sanitize_text_field($p["title"] ?? ("Маршрут № " . $num));

        $ex = get_posts([
            "post_type"   => "nt_route",
            "post_status" => ["publish", "draft", "pending", "private"],
            "meta_query"  => [
                ["key" => "_nt_number", "value" => $num],
                ["key" => "_nt_transport_type", "value" => $type]
            ],
            "numberposts" => 1
        ]);

        $post_id = $ex
            ? $ex[0]->ID
            : wp_insert_post(["post_type" => "nt_route", "post_title" => $title, "post_status" => "publish"]);

        if (is_wp_error($post_id)) return $post_id;
        if ($ex && !empty($p["title"])) {
            wp_update_post(["ID" => $post_id, "post_title" => $title]);
        }

        update_post_meta($post_id, "_nt_number", $num);
        update_post_meta($post_id, "_nt_transport_type", $type);
        wp_set_object_terms($post_id, $type, "nt_transport_type");

        if (!empty($p["carrier"])) update_post_meta($post_id, "_nt_carrier", sanitize_text_field($p["carrier"]));
        if (!empty($p["stops_fwd"])) update_post_meta($post_id, "_nt_stops_fwd", sanitize_textarea_field($p["stops_fwd"]));
        if (!empty($p["stops_bwd"])) update_post_meta($post_id, "_nt_stops_bwd", sanitize_textarea_field($p["stops_bwd"]));
        if (!empty($p["sched_work"]) && strpos($p["sched_work"], "Schedule:") === false) {
            update_post_meta($post_id, "_nt_sched_work", sanitize_textarea_field($p["sched_work"]));
        }
        if (!empty($p["sched_wknd"]) && strpos($p["sched_wknd"], "Schedule:") === false) {
            update_post_meta($post_id, "_nt_sched_wknd", sanitize_textarea_field($p["sched_wknd"]));
        }
        if (!empty($p["coords_json"]) && $p["coords_json"] !== "[]") {
            $coords_val = is_array($p["coords_json"]) ? wp_json_encode($p["coords_json"]) : (string)$p["coords_json"];
            update_post_meta($post_id, "_nt_coords_json", wp_slash($coords_val));
        }

        $this->clear_catalog_cache();
        return ["status" => "ok", "post_id" => $post_id];
    }

    public function api_route_alert($req) {
        $p = $req->get_json_params();
        $routes = (array)($p["nt_route"] ?? $p["routes"] ?? []);
        $text   = sanitize_textarea_field($p["alert_text"] ?? "");
        $until  = sanitize_text_field($p["valid_until"] ?? "");
        $type   = sanitize_text_field($p["transport_type"] ?? "");
        $source = esc_url_raw($p["source_url"] ?? "");

        $all_routes = get_posts([
            "post_type"              => "nt_route",
            "post_status"            => "publish",
            "numberposts"            => -1,
            "update_post_meta_cache" => true,
        ]);

        $targets = [];
        foreach ($routes as $r) {
            $norm = $this->normalize_route_number($r);
            if ($norm !== "") $targets[$norm] = true;
        }

        $cnt = 0;
        foreach ($all_routes as $item) {
            $item_num = $this->normalize_route_number(get_post_meta($item->ID, "_nt_number", true));
            if (!isset($targets[$item_num])) continue;

            if ($type !== "") {
                $item_type = (string)get_post_meta($item->ID, "_nt_transport_type", true);
                if ($item_type !== "" && $item_type !== $type) continue;
            }

            update_post_meta($item->ID, "_nt_alert_text", $text);
            update_post_meta($item->ID, "_nt_alert_until", $until);
            update_post_meta($item->ID, "_nt_alert_source", $source);
            $cnt++;
        }

        $this->clear_catalog_cache();
        return ["status" => "ok", "updated" => $cnt];
    }
}
new Newstrans_Routes_Plugin();