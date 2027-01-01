<?php
/*
Plugin Name: NEWSTRANS Routes
Description: Каталог маршрутов общественного, пригородного и междугороднего транспорта Беларуси с картами и REST API.
Version: 1.4
Author: NEWSTRANS.BY
*/
if (!defined("ABSPATH")) exit;

class Newstrans_Routes_Plugin {
    const CACHE_PREFIX = "nt_routes_cat_v2_";

    public function __construct() {
        add_action("init", array($this, "register_post_type"));
        add_action("init", array($this, "ensure_default_terms"), 20);
        add_action("rest_api_init", array($this, "register_api_routes"));
        add_action("save_post_nt_route", array($this, "clear_catalog_cache"));
        add_action("deleted_post", array($this, "clear_catalog_cache"));
        add_shortcode("newstrans_routes", array($this, "render_routes_shortcode"));
        add_filter("the_content", array($this, "render_single_route_content"));
    }

    public function clear_catalog_cache() {
        global $wpdb;
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
                '_transient_' . self::CACHE_PREFIX . '%',
                '_transient_timeout_' . self::CACHE_PREFIX . '%'
            )
        );
    }

    public function get_regions_map() {
        return array(
            "minsk"          => array("name" => "г. Минск", "city" => "Минск", "carrier" => "ГП «Минсктранс»"),
            "minsk-region"   => array("name" => "Минская область", "city" => "Минская область", "carrier" => "Миноблавтотранс"),
            "borisov"        => array("name" => "Борисов", "city" => "Борисов", "carrier" => "Автобусный парк № 3 г. Борисов"),
            "molodechno"     => array("name" => "Молодечно", "city" => "Молодечно", "carrier" => "Автобусный парк № 4 г. Молодечно"),
            "soligorsk"      => array("name" => "Солигорск", "city" => "Солигорск", "carrier" => "Автобусный парк № 1 г. Солигорск"),
            "brest"          => array("name" => "г. Брест", "city" => "Брест", "carrier" => "КУП «Брестский общественный транспорт»"),
            "brest-region"   => array("name" => "Брестская область", "city" => "Брестская область", "carrier" => "Брестоблавтотранс"),
            "baranovichi"    => array("name" => "Барановичи", "city" => "Барановичи", "carrier" => "Автобусный парк г. Барановичи"),
            "pinsk"          => array("name" => "Пинск", "city" => "Пинск", "carrier" => "Пинский автобусный парк"),
            "vitebsk"        => array("name" => "г. Витебск", "city" => "Витебск", "carrier" => "ОАО «Витебскоблавтотранс»"),
            "vitebsk-region" => array("name" => "Витебская область", "city" => "Витебская область", "carrier" => "ОАО «Витебскоблавтотранс»"),
            "orsha"          => array("name" => "Орша", "city" => "Орша", "carrier" => "Автобусный парк № 3 г. Орша"),
            "polotsk"        => array("name" => "Полоцк и Новополоцк", "city" => "Полоцк", "carrier" => "Автобусный парк № 2 г. Полоцка / АТП № 6 г. Новополоцка"),
            "gomel"          => array("name" => "г. Гомель", "city" => "Гомель", "carrier" => "ОАО «Гомельоблавтотранс»"),
            "gomel-region"   => array("name" => "Гомельская область", "city" => "Гомельская область", "carrier" => "ОАО «Гомельоблавтотранс»"),
            "zhlobin"        => array("name" => "Жлобин", "city" => "Жлобин", "carrier" => "Филиал «Жлобинавтотранс»"),
            "mozyr"          => array("name" => "Мозырь", "city" => "Мозырь", "carrier" => "Автобусный парк № 2 г. Мозырь"),
            "grodno"         => array("name" => "г. Гродно", "city" => "Гродно", "carrier" => "ОАО «Автобусный парк г. Гродно»"),
            "grodno-region"  => array("name" => "Гродненская область", "city" => "Гродненская область", "carrier" => "ОАО «Гроднооблавтотранс»"),
            "lida"           => array("name" => "Лида", "city" => "Лида", "carrier" => "Автобусный парк № 2 г. Лида"),
            "mogilev"        => array("name" => "г. Могилёв", "city" => "Могилёв", "carrier" => "ОАО «Могилёвоблавтотранс»"),
            "mogilev-region" => array("name" => "Могилёвская область", "city" => "Могилёвская область", "carrier" => "ОАО «Могилёвоблавтотранс»"),
            "bobruisk"       => array("name" => "Бобруйск", "city" => "Бобруйск", "carrier" => "Бобруйский филиал Автобусный парк № 2"),
            "intercity"      => array("name" => "Междугородние маршруты", "city" => "Беларусь", "carrier" => "Междугородний перевозчик"),
        );
    }

    public function get_types_map() {
        return array(
            "bus"        => "Автобус",
            "trolleybus" => "Троллейбус",
            "tram"       => "Трамвай",
            "marshrutka" => "Маршрутка ТК",
            "suburban"   => "Пригородный",
            "intercity"  => "Межгород",
        );
    }

    public function register_post_type() {
        register_post_type("nt_route", array(
            "labels"       => array("name" => "Маршруты транспорта", "singular_name" => "Маршрут"),
            "public"       => true,
            "has_archive"  => false,
            "show_in_rest" => true,
            "menu_icon"    => "dashicons-location-alt",
            "supports"     => array("title", "custom-fields"),
            "rewrite"      => array("slug" => "routes")
        ));
        register_taxonomy("nt_transport_type", "nt_route", array(
            "label"        => "Вид транспорта",
            "public"       => true,
            "show_in_rest" => true,
            "hierarchical" => true
        ));
        register_taxonomy("nt_region", "nt_route", array(
            "label"        => "Город / Регион",
            "public"       => true,
            "show_in_rest" => true,
            "hierarchical" => true
        ));
    }

    public function ensure_default_terms() {
        if (get_option("nt_terms_seeded_v14")) return;
        foreach ($this->get_regions_map() as $slug => $info) {
            if (!term_exists($slug, "nt_region")) {
                wp_insert_term($info["name"], "nt_region", array("slug" => $slug));
            }
        }
        foreach ($this->get_types_map() as $slug => $label) {
            if (!term_exists($slug, "nt_transport_type")) {
                wp_insert_term($label, "nt_transport_type", array("slug" => $slug));
            }
        }
        update_option("nt_terms_seeded_v14", 1);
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
                $tz  = $this->minsk_tz();
                $now = new DateTimeImmutable("now", $tz);
                $exp = preg_match('/^\d{4}-\d{2}-\d{2}$/', $until)
                    ? new DateTimeImmutable($until . " 23:59:59", $tz)
                    : new DateTimeImmutable($until, $tz);
                if ($exp < $now) return false;
            } catch (Exception $e) {}
        }

        return array(
            "text"   => $text,
            "until"  => $until,
            "source" => trim((string)get_post_meta($post_id, "_nt_alert_source", true)),
        );
    }

    private function normalize_route_number($num) {
        $s = mb_strtoupper(trim((string)$num), "UTF-8");
        $map = array(
            "A" => "А", "B" => "В", "C" => "С", "E" => "Е",
            "H" => "Н", "K" => "К", "M" => "М", "O" => "О",
            "P" => "Р", "T" => "Т", "X" => "Х", "Y" => "У",
        );
        return strtr($s, $map);
    }

    private function build_route_uid($region, $type, $num, $title) {
        $norm_num = $this->normalize_route_number($num);
        $base = $norm_num !== "" ? $norm_num : sanitize_title($title);
        return sanitize_key($region) . "_" . sanitize_key($type) . "_" . mb_strtolower($base, "UTF-8");
    }
    private function get_catalog_items($region_filter = "") {
        $cache_key = self::CACHE_PREFIX . ($region_filter ?: "all");
        $cached = get_transient($cache_key);
        if (is_array($cached)) return $cached;

        $args = array(
            "post_type"              => "nt_route",
            "post_status"            => "publish",
            "numberposts"            => -1,
            "orderby"                => "title",
            "order"                  => "ASC",
            "update_post_meta_cache" => true,
            "update_post_term_cache" => true,
        );

        if ($region_filter !== "") {
            $regions = array_map("sanitize_key", explode(",", $region_filter));
            $args["tax_query"] = array(
                array(
                    "taxonomy" => "nt_region",
                    "field"    => "slug",
                    "terms"    => $regions,
                )
            );
        }

        $routes = get_posts($args);
        $regions_map = $this->get_regions_map();
        $items = array();

        foreach ($routes as $r) {
            $num   = (string)get_post_meta($r->ID, "_nt_number", true);
            $terms = get_the_terms($r->ID, "nt_transport_type");
            $tt    = (!empty($terms) && !is_wp_error($terms))
                ? $terms[0]->slug
                : ((string)get_post_meta($r->ID, "_nt_transport_type", true) ?: "bus");

            $r_terms = get_the_terms($r->ID, "nt_region");
            $reg     = (!empty($r_terms) && !is_wp_error($r_terms))
                ? $r_terms[0]->slug
                : ((string)get_post_meta($r->ID, "_nt_region", true) ?: "minsk");

            $reg_name = isset($regions_map[$reg]["name"]) ? $regions_map[$reg]["name"] : "";
            $price    = (string)get_post_meta($r->ID, "_nt_price", true);
            $duration = (string)get_post_meta($r->ID, "_nt_duration", true);
            $st       = (string)get_post_meta($r->ID, "_nt_stops_fwd", true) . " " . (string)get_post_meta($r->ID, "_nt_stops_bwd", true);

            array_push($items, array(
                "id"       => $r->ID,
                "url"      => get_permalink($r->ID),
                "title"    => $r->post_title,
                "num"      => $num,
                "type"     => $tt,
                "region"   => $reg,
                "reg_name" => $reg_name,
                "price"    => $price,
                "duration" => $duration,
                "blob"     => mb_strtolower($num . " " . $r->post_title . " " . $reg_name . " " . $st, "UTF-8"),
            ));
        }

        set_transient($cache_key, $items, 15 * MINUTE_IN_SECONDS);
        return $items;
    }

    public function render_routes_shortcode($atts = array()) {
        $atts = shortcode_atts(array("region" => "", "type" => ""), $atts, "newstrans_routes");
        $region_filter = sanitize_text_field($atts["region"]);
        $default_type  = sanitize_key($atts["type"]) ?: "all";

        $items       = $this->get_catalog_items($region_filter);
        $labels      = $this->get_types_map();
        $regions_map = $this->get_regions_map();

        $counts = array("all" => count($items), "bus" => 0, "trolleybus" => 0, "tram" => 0, "marshrutka" => 0, "suburban" => 0, "intercity" => 0);
        $present_regions = array();

        foreach ($items as $it) {
            if (isset($counts[$it["type"]])) $counts[$it["type"]]++;
            if (!empty($it["region"])) {
                $present_regions[$it["region"]] = isset($regions_map[$it["region"]]["name"]) ? $regions_map[$it["region"]]["name"] : $it["region"];
            }
        }

        ob_start();
        echo '<style>.nt-wrap{max-width:1100px;margin:0 auto;font-family:system-ui,-apple-system,sans-serif}.nt-controls{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:14px}.nt-search{flex:1 1 280px;padding:12px 16px;font-size:16px;border:2px solid #cbd5e1;border-radius:10px;box-sizing:border-box}.nt-region-select{padding:12px 14px;font-size:15px;border:2px solid #cbd5e1;border-radius:10px;background:#fff;font-weight:600;color:#0f172a}.nt-filters{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:18px}.nt-type-btn{padding:8px 14px;border:1px solid #cbd5e1;background:#fff;border-radius:8px;cursor:pointer;font-weight:600}.nt-type-btn.active{background:#2563eb;color:#fff;border-color:#2563eb}.nt-route-list{display:grid;grid-template-columns:repeat(auto-fill,minmax(310px,1fr));gap:14px}.nt-route-card{display:block;padding:16px;border:1px solid #e2e8f0;border-radius:12px;text-decoration:none;color:#0f172a;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.05)}.nt-route-card:hover{border-color:#2563eb}.nt-badge{display:inline-block;padding:3px 9px;border-radius:6px;font-size:12px;font-weight:700;background:#dbeafe;color:#1e40af;margin-bottom:8px;margin-right:6px}.nt-badge-reg{background:#f1f5f9;color:#475569}.nt-meta-line{margin-top:6px;font-size:13px;color:#475569}.nt-alert-pill{margin-top:8px;padding:6px 10px;background:#fef3c7;color:#92400e;border-radius:6px;font-size:13px;font-weight:600}.nt-empty{display:none;padding:24px;text-align:center;color:#64748b;background:#f8fafc;border-radius:10px;border:1px dashed #cbd5e1}</style>';
        echo '<div class="nt-wrap"><div class="nt-controls"><input type="text" id="ntSearchInput" class="nt-search" placeholder="Поиск по номеру маршрута, городу или остановке...">';
        if ($region_filter === "" && count($present_regions) > 1) {
            echo '<select id="ntRegionSelect" class="nt-region-select"><option value="all">Все города и области</option>';
            foreach ($present_regions as $r_slug => $r_title) echo '<option value="' . esc_attr($r_slug) . '">' . esc_html($r_title) . '</option>';
            echo '</select>';
        }
        echo '</div><div class="nt-filters">';
        echo '<button type="button" class="nt-type-btn ' . ($default_type === "all" ? "active" : "") . '" data-type="all">Все (' . (int)$counts["all"] . ')</button>';
        foreach ($labels as $t_slug => $t_name) {
            if ($counts[$t_slug] > 0) {
                echo '<button type="button" class="nt-type-btn ' . ($default_type === $t_slug ? "active" : "") . '" data-type="' . esc_attr($t_slug) . '">' . esc_html($t_name) . ' (' . (int)$counts[$t_slug] . ')</button>';
            }
        }
        echo '</div><div class="nt-route-list" id="ntRouteList">';
        foreach ($items as $it) {
            $al = $this->get_active_alert($it["id"]);
            $type_txt = isset($labels[$it["type"]]) ? $labels[$it["type"]] : "Маршрут";
            $badge_txt = $it["num"] !== "" ? ($type_txt . " № " . $it["num"]) : $type_txt;
            echo '<a href="' . esc_url($it["url"]) . '" class="nt-route-card" data-type="' . esc_attr($it["type"]) . '" data-region="' . esc_attr($it["region"]) . '" data-search="' . esc_attr($it["blob"]) . '"><div><span class="nt-badge">' . esc_html($badge_txt) . '</span>';
            if ($region_filter === "" && $it["reg_name"] !== "") echo '<span class="nt-badge nt-badge-reg">' . esc_html($it["reg_name"]) . '</span>';
            echo '</div><div style="font-size:17px;font-weight:700;">' . esc_html($it["title"]) . '</div>';
            if ($it["duration"] !== "" || $it["price"] !== "") {
                echo '<div class="nt-meta-line">';
                if ($it["duration"] !== "") echo '⏱ ' . esc_html($it["duration"]) . ' ';
                if ($it["price"] !== "") echo '• 💳 ' . esc_html($it["price"]);
                echo '</div>';
            }
            if ($al) echo '<div class="nt-alert-pill">⚠️ Временное изменение маршрута</div>';
            echo '</a>';
        }
        echo '</div><div id="ntEmptyMsg" class="nt-empty">По вашему запросу маршруты не найдены.</div></div>';
        echo '<script>(function(){const inp=document.getElementById("ntSearchInput"),regSel=document.getElementById("ntRegionSelect"),btns=document.querySelectorAll(".nt-type-btn"),cards=Array.from(document.querySelectorAll(".nt-route-card")),empty=document.getElementById("ntEmptyMsg");let act=' . wp_json_encode($default_type) . ';function flt(){const q=(inp?inp.value:"").toLowerCase().trim(),reg=regSel?regSel.value:"all",tokens=q?q.split(/\s+/).filter(Boolean):new Array();let vis=0;for(const c of cards){const okType=(act==="all"||c.dataset.type===act),okReg=(reg==="all"||c.dataset.region===reg),hay=c.dataset.search||"",okQ=tokens.length===0||tokens.every(t=>hay.includes(t)),show=okType&&okReg&&okQ;c.style.display=show?"block":"none";if(show)vis++;}if(empty)empty.style.display=vis===0?"block":"none";}if(inp)inp.addEventListener("input",flt);if(regSel)regSel.addEventListener("change",flt);btns.forEach(b=>b.addEventListener("click",function(){btns.forEach(x=>x.classList.remove("active"));this.classList.add("active");act=this.dataset.type;flt();}));flt();})();</script>';
        return ob_get_clean();
    }

  public function render_single_route_content($content) {
        if (!is_singular("nt_route") || !in_the_loop() || !is_main_query()) return $content;
        $id = get_the_ID();
        $regions_map = $this->get_regions_map();
        $types_map = $this->get_types_map();
        $r_terms = get_the_terms($id, "nt_region");
        $reg_slug = (!empty($r_terms) && !is_wp_error($r_terms)) ? $r_terms[0]->slug : ((string)get_post_meta($id, "_nt_region", true) ?: "minsk");
        $reg_info = isset($regions_map[$reg_slug]) ? $regions_map[$reg_slug] : $regions_map["minsk"];
        $t_terms = get_the_terms($id, "nt_transport_type");
        $type_slug = (!empty($t_terms) && !is_wp_error($t_terms)) ? $t_terms[0]->slug : ((string)get_post_meta($id, "_nt_transport_type", true) ?: "bus");
        $type_label = isset($types_map[$type_slug]) ? $types_map[$type_slug] : "Маршрут";
        $num = (string)get_post_meta($id, "_nt_number", true);
	          $carrier = (string)get_post_meta($id, "_nt_carrier", true) ?: $reg_info["carrier"];
        $price = (string)get_post_meta($id, "_nt_price", true);
        $duration = (string)get_post_meta($id, "_nt_duration", true);
        $fwd = array_values(array_filter(array_map("trim", explode("\n", (string)get_post_meta($id, "_nt_stops_fwd", true)))));
        $bwd = array_values(array_filter(array_map("trim", explode("\n", (string)get_post_meta($id, "_nt_stops_bwd", true)))));
        $sw = trim((string)get_post_meta($id, "_nt_sched_work", true));
        $sk = trim((string)get_post_meta($id, "_nt_sched_wknd", true));
        $coords = (string)get_post_meta($id, "_nt_coords_json", true);
        $al = $this->get_active_alert($id);
        $decoded_coords = json_decode($coords, true);
        if (!is_array($decoded_coords)) $decoded_coords = array();

        ob_start();
        echo '<link rel="stylesheet" href="https://unpkg.com" crossorigin=""/>';
        echo '<script src="https://unpkg.com" crossorigin=""></script>';
        echo '<style>.nt-card-wrap{max-width:960px;margin:0 auto;font-family:system-ui,-apple-system,sans-serif}.nt-alert-box{padding:14px 16px;background:#fef3c7;border-left:4px solid #f59e0b;border-radius:8px;margin-bottom:16px;color:#78350f}.nt-sched-grid,.nt-stops-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px;margin:18px 0}.nt-sched-box{padding:16px;background:#f8fafc;border-radius:10px;border:1px solid #e2e8f0}</style>';
        echo '<div class="nt-card-wrap">';
        if ($al) {
            echo '<div class="nt-alert-box"><strong>⚠️ Изменение движения:</strong> ' . esc_html($al["text"]);
            if (!empty($al["until"])) echo '<div style="font-size:13px;margin-top:4px;opacity:.85">Актуально до: ' . esc_html($al["until"]) . '</div>';
            if (!empty($al["source"])) echo '<div style="margin-top:6px"><a href="' . esc_url($al["source"]) . '" style="color:#92400e;font-weight:600">Подробнее в новости →</a></div>';
            echo '</div>';
        }
        echo '<p style="color:#475569"><strong>' . esc_html($type_label . ($num !== "" ? " № " . $num : "")) . '</strong> • Регион: ' . esc_html($reg_info["name"]) . ' • Перевозчик: ' . esc_html($carrier);
        if ($duration !== "") echo ' • Время в пути: ' . esc_html($duration);
        if ($price !== "") echo ' • Стоимость: <strong>' . esc_html($price) . '</strong>';
        echo '</p>';
        echo '<div class="nt-sched-grid"><div class="nt-sched-box"><h3 style="margin-top:0">🕒 Будни</h3><div style="line-height:1.7;font-family:monospace;font-size:15px">' . esc_html($sw ?: "Уточняется") . '</div></div>';
        echo '<div class="nt-sched-box"><h3 style="margin-top:0">🗓 Выходные</h3><div style="line-height:1.7;font-family:monospace;font-size:15px">' . esc_html($sk ?: "Уточняется") . '</div></div></div>';
        echo '<div class="nt-stops-grid"><div><h3>➡️ Прямое направление</h3><ol class="nt-stops-list">';
        foreach ($fwd as $s) echo '<li>' . esc_html($s) . '</li>';
        echo '</ol></div>';
        if ($bwd) {
            echo '<div><h3>⬅️ Обратное направление</h3><ol>';
            foreach ($bwd as $s) echo '<li>' . esc_html($s) . '</li>';
            echo '</ol></div>';
        }
        echo '</div><h3>🗺 Схема маршрута на карте</h3><div id="nt-route-map" style="height:400px;border-radius:12px;border:1px solid #cbd5e1;margin-bottom:24px"></div></div>';
        echo '<script>document.addEventListener("DOMContentLoaded",function(){const el=document.getElementById("nt-route-map");if(!el||typeof L==="undefined")return;const map=L.map("nt-route-map").setView(new Array(53.7098,27.9534),7);L.tileLayer("https://openstreetmap.org{z}/{x}/{y}.png",{maxZoom:18,attribution:"© OpenStreetMap"}).addTo(map);setTimeout(()=>map.invalidateSize(),300);const pts=' . wp_json_encode($decoded_coords) . ';if(Array.isArray(pts)&&pts.length>0){const ll=new Array();pts.forEach(p=>{const lat=Array.isArray(p)?parseFloat(p[0]):parseFloat(p.lat),lon=Array.isArray(p)?parseFloat(p[1]):parseFloat(p.lon),name=Array.isArray(p)?(p[2]||""):(p.name||"");if(!isNaN(lat)&&!isNaN(lon)){ll.push(new Array(lat,lon));const m=L.circleMarker(new Array(lat,lon),{radius:5,color:"#1d4ed8"}).addTo(map);if(name)m.bindPopup(name);}});if(ll.length>1){const ln=L.polyline(ll,{color:"#2563eb",weight:4}).addTo(map);map.fitBounds(ln.getBounds(),{padding:new Array(20,20)});}else if(ll.length===1)map.setView(ll[0],14);}});</script>';
        return ob_get_clean();
    }

    public function register_api_routes() {
        $perm = function(){ return current_user_can("edit_posts"); };
        register_rest_route("newstrans/v1", "/upsert-route", array("methods" => "POST", "callback" => array($this, "api_upsert_route"), "permission_callback" => $perm));
        register_rest_route("newstrans/v1", "/upsert-schedules", array("methods" => "POST", "callback" => array($this, "api_upsert_schedules"), "permission_callback" => $perm));
        register_rest_route("newstrans/v1", "/route-alert", array("methods" => "POST", "callback" => array($this, "api_route_alert"), "permission_callback" => $perm));
    }

    private function find_route_post($uid, $region, $type, $num) {
        if ($uid !== "") {
            $by_uid = get_posts(array("post_type" => "nt_route", "post_status" => array("publish", "draft", "pending", "private"), "meta_key" => "_nt_route_uid", "meta_value" => $uid, "numberposts" => 1));
            if ($by_uid) return $by_uid[0]->ID;
        }
        if ($num !== "") {
            $mq = array(array("key" => "_nt_number", "value" => $num), array("key" => "_nt_transport_type", "value" => $type));
            if ($region === "minsk") {
                array_push($mq, array("relation" => "OR", array("key" => "_nt_region", "value" => "minsk"), array("key" => "_nt_region", "compare" => "NOT EXISTS")));
            } else {
                array_push($mq, array("key" => "_nt_region", "value" => $region));
            }
            $ex = get_posts(array("post_type" => "nt_route", "post_status" => array("publish", "draft", "pending", "private"), "meta_query" => $mq, "numberposts" => 1));
            if ($ex) return $ex[0]->ID;
        }
        return 0;
    }

    public function api_upsert_route($req) {
        $p = $req->get_json_params();
        $num = sanitize_text_field($p["number"] ?? "");
        $type = sanitize_key($p["type"] ?? "bus");
        $region = sanitize_key($p["region"] ?? "minsk");
        $title = sanitize_text_field($p["title"] ?? ($num !== "" ? "Маршрут № " . $num : ""));
        if ($num === "" && $title === "") return new WP_Error("missing_identifier", "Route number or title is required", array("status" => 400));

        $uid = sanitize_text_field($p["route_uid"] ?? $this->build_route_uid($region, $type, $num, $title));
        $post_id = $this->find_route_post($uid, $region, $type, $num);
        if (!$post_id) {
            $post_id = wp_insert_post(array("post_type" => "nt_route", "post_title" => $title, "post_status" => "publish"));
        } elseif (!empty($p["title"])) {
            wp_update_post(array("ID" => $post_id, "post_title" => $title));
        }
        if (is_wp_error($post_id)) return $post_id;

        update_post_meta($post_id, "_nt_route_uid", $uid);
        update_post_meta($post_id, "_nt_number", $num);
        update_post_meta($post_id, "_nt_transport_type", $type);
        update_post_meta($post_id, "_nt_region", $region);
        wp_set_object_terms($post_id, $type, "nt_transport_type");
        wp_set_object_terms($post_id, $region, "nt_region");

        foreach (array("source" => "_nt_source", "carrier" => "_nt_carrier", "price" => "_nt_price", "duration" => "_nt_duration") as $k => $mk) {
            if (!empty($p[$k])) update_post_meta($post_id, $mk, sanitize_text_field($p[$k]));
        }
        if (!empty($p["stops_fwd"])) update_post_meta($post_id, "_nt_stops_fwd", sanitize_textarea_field($p["stops_fwd"]));
        if (!empty($p["stops_bwd"])) update_post_meta($post_id, "_nt_stops_bwd", sanitize_textarea_field($p["stops_bwd"]));
        if (!empty($p["sched_work"]) && strpos($p["sched_work"], "Schedule:") === false) update_post_meta($post_id, "_nt_sched_work", sanitize_textarea_field($p["sched_work"]));
        if (!empty($p["sched_wknd"]) && strpos($p["sched_wknd"], "Schedule:") === false) update_post_meta($post_id, "_nt_sched_wknd", sanitize_textarea_field($p["sched_wknd"]));
        if (!empty($p["coords_json"])) {
            $cv = is_array($p["coords_json"]) ? wp_json_encode($p["coords_json"]) : (string)$p["coords_json"];
            update_post_meta($post_id, "_nt_coords_json", wp_slash($cv));
        }
        $this->clear_catalog_cache();
        return array("status" => "ok", "post_id" => $post_id, "route_uid" => $uid);
    }
    public function api_upsert_schedules($req) {
        $p = $req->get_json_params();
        $items = (isset($p["items"]) && is_array($p["items"])) ? $p["items"] : array($p);
        $updated = 0;
        $not_found = array();
        foreach ($items as $item) {
            $num = sanitize_text_field($item["number"] ?? "");
            $type = sanitize_key($item["type"] ?? "bus");
            $region = sanitize_key($item["region"] ?? "minsk");
            $title = sanitize_text_field($item["title"] ?? "");
            $uid = sanitize_text_field($item["route_uid"] ?? $this->build_route_uid($region, $type, $num, $title));
            $post_id = $this->find_route_post($uid, $region, $type, $num);
            if (!$post_id) {
                array_push($not_found, $uid);
                continue;
            }
            if (isset($item["sched_work"])) {
                update_post_meta($post_id, "_nt_sched_work", sanitize_textarea_field((string)$item["sched_work"]));
            }
            if (isset($item["sched_wknd"])) {
                update_post_meta($post_id, "_nt_sched_wknd", sanitize_textarea_field((string)$item["sched_wknd"]));
            }
            if (!empty($item["price"])) {
                update_post_meta($post_id, "_nt_price", sanitize_text_field((string)$item["price"]));
            }
            if (!empty($item["duration"])) {
                update_post_meta($post_id, "_nt_duration", sanitize_text_field((string)$item["duration"]));
            }
            $updated++;
        }
        $this->clear_catalog_cache();
        return array("status" => "ok", "updated" => $updated, "not_found" => $not_found);
    }

    public function api_route_alert($req) {
        $p = $req->get_json_params();
        $routes = (array)($p["nt_route"] ?? $p["routes"] ?? array());
        $text = sanitize_textarea_field($p["alert_text"] ?? "");
        $until = sanitize_text_field($p["valid_until"] ?? "");
        $type = sanitize_key($p["transport_type"] ?? "");
        $region = sanitize_key($p["region"] ?? "minsk");
        $source = esc_url_raw($p["source_url"] ?? "");
        $args = array(
            "post_type" => "nt_route",
            "post_status" => "publish",
            "numberposts" => -1,
            "update_post_meta_cache" => true,
        );
        if ($region !== "" && $region !== "all") {
            $args["tax_query"] = array(
                array("taxonomy" => "nt_region", "field" => "slug", "terms" => array($region))
            );
        }
        $all_routes = get_posts($args);
        $targets = array();
        foreach ($routes as $r) {
            $norm = $this->normalize_route_number($r);
            if ($norm !== "") {
                $targets[$norm] = true;
            }
        }
        $cnt = 0;
        foreach ($all_routes as $item) {
            $item_num = $this->normalize_route_number(get_post_meta($item->ID, "_nt_number", true));
            if (!isset($targets[$item_num])) {
                continue;
            }
            if ($type !== "") {
                $it = (string)get_post_meta($item->ID, "_nt_transport_type", true);
                if ($it !== "" && $it !== $type) {
                    continue;
                }
            }
            update_post_meta($item->ID, "_nt_alert_text", $text);
            update_post_meta($item->ID, "_nt_alert_until", $until);
            update_post_meta($item->ID, "_nt_alert_source", $source);
            $cnt++;
        }
        $this->clear_catalog_cache();
        return array("status" => "ok", "updated" => $cnt);
    }
}
new Newstrans_Routes_Plugin();

    
