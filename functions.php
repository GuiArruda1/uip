<?php
/**
 * UIP Theme Functions & Definitions
 * Child theme of Hello Elementor
 *
 * Theme Name: UIP
 * Author: Sanzza
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

define( 'UIP_THEME_VERSION', '1.0.0' );
define( 'UIP_THEME_DIR', get_stylesheet_directory() );
define( 'UIP_THEME_URI', get_stylesheet_directory_uri() );

/**
 * Resolve theme asset path, URI, and version, preferring minified files unless SCRIPT_DEBUG is enabled.
 *
 * @param string $relative_path Path relative to theme root (e.g. '/css/custom.css').
 * @return array|false Array with 'path', 'uri', 'ver', or false if missing.
 */
function uip_get_asset( $relative_path ) {
    $use_min = ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG );
    if ( $use_min ) {
        $min_path = preg_replace( '/\.(css|js)$/', '.min.$1', $relative_path );
        if ( $min_path && file_exists( UIP_THEME_DIR . $min_path ) ) {
            $relative_path = $min_path;
        }
    }

    $full_path = UIP_THEME_DIR . $relative_path;
    if ( ! file_exists( $full_path ) ) {
        return false;
    }

    return array(
        'path' => $full_path,
        'uri'  => UIP_THEME_URI . $relative_path,
        'ver'  => filemtime( $full_path ),
    );
}

/**
 * Enqueue child theme scripts and styles
 */
function uip_enqueue_scripts() {
    // Parent theme style
    wp_enqueue_style( 'hello-elementor', get_template_directory_uri() . '/style.css' );

    // Child theme stylesheet
    wp_enqueue_style( 'uip-style', get_stylesheet_uri(), array( 'hello-elementor' ), UIP_THEME_VERSION );

    // Modular custom CSS if present
    $custom_css = uip_get_asset( '/css/custom.css' );
    if ( $custom_css ) {
        wp_enqueue_style( 'uip-custom', $custom_css['uri'], array( 'uip-style' ), $custom_css['ver'] );
    }

    // Modular custom Vanilla JS if present
    $custom_js = uip_get_asset( '/js/custom.js' );
    if ( $custom_js ) {
        wp_enqueue_script( 'uip-custom', $custom_js['uri'], array(), $custom_js['ver'], true );
    }
}
add_action( 'wp_enqueue_scripts', 'uip_enqueue_scripts', 99 );

/**
 * Include modular helpers and custom logic from /inc/
 */
$uip_inc_files = glob( UIP_THEME_DIR . '/inc/*.php' );
if ( ! empty( $uip_inc_files ) ) {
    foreach ( $uip_inc_files as $file ) {
        if ( basename( $file ) !== 'index.php' ) {
            require_once $file;
        }
    }
}
