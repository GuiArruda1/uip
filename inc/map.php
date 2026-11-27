<?php
/**
 * UIP Leaflet Map Replacement for JetElements Google Maps (jet-map)
 * Replaces Google Maps (which requires Google Cloud Billing) with a free,
 * lightweight Leaflet + CartoDB Positron minimal greyscale map across all
 * pages and templates (Contactos, Empreendimentos, Imóveis, PT/EN).
 *
 * @package UIP
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Resolve known UIP coordinates or parse numeric lat/lng string.
 *
 * @param string $lat_lng Raw lat;lng string.
 * @param string $address Human-readable address or label.
 * @return array|null [lat, lng] or null if unresolved.
 */
function uip_resolve_map_coords( $lat_lng, $address = '' ) {
    $london_default = '51.503399;-0.119519';

    if ( ! empty( $lat_lng ) && $lat_lng !== $london_default ) {
        if ( preg_match( '/^\s*(-?\d+(?:\.\d+)?)\s*[;,]\s*(-?\d+(?:\.\d+)?)\s*$/', $lat_lng, $m ) ) {
            return array( (float) $m[1], (float) $m[2] );
        }
    }

    $haystack = strtolower( trim( $address . ' ' . $lat_lng ) );

    $known = array(
        'junqueira'          => array( 38.6987, -9.1932 ),
        'belem'              => array( 38.6975, -9.2064 ),
        'belém'              => array( 38.6975, -9.2064 ),
        'hyatt'              => array( 38.6987, -9.1932 ),
        'lisboa'             => array( 38.7223, -9.1393 ),
        'pinhal do concelho' => array( 37.0908, -8.1774 ),
        'pine cliffs'        => array( 37.0908, -8.1774 ),
        'albufeira'          => array( 37.0891, -8.2479 ),
        'algarve'            => array( 37.0908, -8.1774 ),
        'quinta marques'     => array( 41.1239, -8.6521 ),
        'canidelo'           => array( 41.1239, -8.6521 ),
        'vila nova de gaia'  => array( 41.1239, -8.6521 ),
        'porto'              => array( 41.1579, -8.6291 ),
        'cascais'            => array( 38.6979, -9.4215 ),
    );

    foreach ( $known as $needle => $coords ) {
        if ( false !== strpos( $haystack, $needle ) ) {
            return $coords;
        }
    }

    if ( ! empty( $address ) ) {
        $cache_key = 'uip_geo_' . md5( $address );
        $cached    = get_transient( $cache_key );
        if ( is_array( $cached ) && 2 === count( $cached ) ) {
            return $cached;
        }

        $url  = add_query_arg(
            array(
                'q'      => $address,
                'format' => 'json',
                'limit'  => 1,
            ),
            'https://nominatim.openstreetmap.org/search'
        );
        $resp = wp_remote_get(
            $url,
            array(
                'timeout'    => 3,
                'user-agent' => 'UIPRealEstate/1.0 (+https://uip.pt)',
            )
        );
        if ( ! is_wp_error( $resp ) ) {
            $body = json_decode( wp_remote_retrieve_body( $resp ), true );
            if ( ! empty( $body[0]['lat'] ) && ! empty( $body[0]['lon'] ) ) {
                $coords = array( (float) $body[0]['lat'], (float) $body[0]['lon'] );
                set_transient( $cache_key, $coords, 30 * DAY_IN_SECONDS );
                return $coords;
            }
        }
    }

    return null;
}

/**
 * Enqueue Leaflet assets only when a map is rendered on the page.
 */
function uip_enqueue_leaflet_assets() {
    if ( wp_style_is( 'uip-leaflet', 'enqueued' ) ) {
        return;
    }

    wp_enqueue_style(
        'uip-leaflet',
        'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css',
        array(),
        '1.9.4'
    );
    wp_enqueue_script(
        'uip-leaflet',
        'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js',
        array(),
        '1.9.4',
        true
    );

    // Prevent Google Maps JS API from loading and triggering billing errors
    wp_dequeue_script( 'google-maps-api' );
    wp_deregister_script( 'google-maps-api' );
}

/**
 * Replace JetElements jet-map output with a minimal styled Leaflet map.
 *
 * @param string                 $content Rendered widget HTML.
 * @param \Elementor\Widget_Base $widget  Elementor widget instance.
 * @return string
 */
function uip_replace_jet_map_with_leaflet( $content, $widget ) {
    if ( 'jet-map' !== $widget->get_name() ) {
        return $content;
    }

    uip_enqueue_leaflet_assets();

    $settings      = $widget->get_settings_for_display();
    $widget_id     = esc_attr( $widget->get_id() );
    $map_dom_id    = 'uip-leaflet-map-' . $widget_id;
    $height_desk   = ! empty( $settings['map_height'] ) ? absint( $settings['map_height'] ) : 500;
    $height_mobile = ! empty( $settings['map_height_mobile'] ) ? absint( $settings['map_height_mobile'] ) : 340;
    $zoom          = ! empty( $settings['zoom']['size'] ) ? (float) $settings['zoom']['size'] : 7;

    $markers = array();
    $pins    = ! empty( $settings['pins'] ) && is_array( $settings['pins'] ) ? $settings['pins'] : array();

    foreach ( $pins as $pin ) {
        $address = $pin['pin_address'] ?? '';
        $lat_lng = $pin['pin_address_lat_lng'] ?? '';
        $coords  = uip_resolve_map_coords( $lat_lng, $address );

        if ( $coords ) {
            $icon_url = ! empty( $pin['pin_image']['url'] ) ? esc_url_raw( $pin['pin_image']['url'] ) : '';
            $icon_w   = ! empty( $pin['pin_icon_width']['size'] ) ? absint( $pin['pin_icon_width']['size'] ) : 30;
            $icon_h   = ! empty( $pin['pin_icon_height']['size'] ) ? absint( $pin['pin_icon_height']['size'] ) : 30;

            $markers[] = array(
                'lat'    => $coords[0],
                'lng'    => $coords[1],
                'title'  => wp_strip_all_tags( $address ),
                'desc'   => wp_kses_post( $pin['pin_desc'] ?? '' ),
                'icon'   => $icon_url,
                'width'  => $icon_w,
                'height' => $icon_h,
            );
        }
    }

    $center = uip_resolve_map_coords(
        $settings['map_center_lat_lng'] ?? '',
        $settings['map_center'] ?? ''
    );

    // Default center on Portugal if multi-pin or unresolved
    if ( count( $markers ) > 1 ) {
        $center = array( 39.15, -8.75 );
        $zoom   = min( $zoom, 6.6 );
    } elseif ( ! $center && ! empty( $markers ) ) {
        $center = array( $markers[0]['lat'], $markers[0]['lng'] );
        $zoom   = max( $zoom, 13 );
    } elseif ( ! $center ) {
        $center = array( 38.7223, -9.1393 );
    }

    $map_config = wp_json_encode(
        array(
            'id'      => $map_dom_id,
            'center'  => $center,
            'zoom'    => $zoom,
            'markers' => $markers,
        )
    );

    ob_start();
    ?>
    <style>
        .elementor-widget-jet-map,
        .elementor-widget-jet-map .elementor-widget-container {
            width: 100%;
            max-width: 100%;
            overflow: hidden;
            position: relative;
            z-index: 0;
        }
        #<?php echo esc_attr( $map_dom_id ); ?> {
            width: 100%;
            max-width: 100%;
            height: <?php echo esc_attr( $height_desk ); ?>px;
            background-color: #f5f5f5;
            position: relative;
            z-index: 0;
            isolation: isolate;
            overflow: hidden;
        }
        @media (max-width: 767px) {
            #<?php echo esc_attr( $map_dom_id ); ?> {
                height: <?php echo esc_attr( $height_mobile ); ?>px;
            }
        }
        #<?php echo esc_attr( $map_dom_id ); ?> .leaflet-tile-pane {
            filter: grayscale(100%) contrast(1.03);
        }
        .uip-map-pin-icon {
            background: transparent;
            border: none;
        }
    </style>
    <div id="<?php echo esc_attr( $map_dom_id ); ?>" class="uip-leaflet-map"></div>
    <script>
    (function() {
        var cfg = <?php echo $map_config; ?>;
        function initUipMap() {
            if (typeof L === 'undefined') {
                setTimeout(initUipMap, 100);
                return;
            }
            var el = document.getElementById(cfg.id);
            if (!el || el.dataset.uipMapInit) return;
            el.dataset.uipMapInit = '1';

            var map = L.map(cfg.id, {
                center: cfg.center,
                zoom: cfg.zoom,
                scrollWheelZoom: false
            });

            L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Light_Gray_Base/MapServer/tile/{z}/{y}/{x}', {
                attribution: '&copy; Esri &copy; OpenStreetMap',
                maxZoom: 16
            }).addTo(map);

            L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Light_Gray_Reference/MapServer/tile/{z}/{y}/{x}', {
                maxZoom: 16
            }).addTo(map);

            var goldPinIcon = L.divIcon({
                className: 'uip-map-pin-icon',
                html: '<svg xmlns="http://www.w3.org/2000/svg" width="28" height="36" viewBox="0 0 28 36" fill="none"><path d="M14 0C6.268 0 0 6.268 0 14c0 10.5 14 22 14 22s14-11.5 14-22C28 6.268 21.732 0 14 0z" fill="#B89658"/><circle cx="14" cy="14" r="5" fill="#FFFFFF"/></svg>',
                iconSize: [28, 36],
                iconAnchor: [14, 36],
                popupAnchor: [0, -36]
            });

            cfg.markers.forEach(function(m) {
                var marker = L.marker([m.lat, m.lng], { icon: goldPinIcon }).addTo(map);
                if (m.title || m.desc) {
                    var html = '<strong>' + m.title + '</strong>' + (m.desc ? '<br>' + m.desc : '');
                    marker.bindPopup(html);
                }
            });
        }
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initUipMap);
        } else {
            initUipMap();
        }
    })();
    </script>
    <?php
    return ob_get_clean();
}
add_filter( 'elementor/widget/render_content', 'uip_replace_jet_map_with_leaflet', 20, 2 );
