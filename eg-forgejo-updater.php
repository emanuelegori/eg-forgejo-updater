<?php
/**
 * Plugin Name: EG Forgejo Updater
 * Plugin URI:  https://git.emanuelegori.uno/emanuelegori/eg-forgejo-updater
 * Description: Automatic updates for WordPress plugins hosted on Forgejo. Supports auto-discovery via plugin headers and falls back to tags.
 * Forgejo Plugin URI: https://git.emanuelegori.uno/emanuelegori/eg-forgejo-updater
 * Gitea Plugin URI: https://git.emanuelegori.uno/emanuelegori/eg-forgejo-updater
 * Version:     2.12.0
 * Author:      Emanuele Gori
 * Author URI:  https://emanuelegori.uno
 * License:     GPL-2.0-or-later
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Text Domain: eg-forgejo-updater
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'EG_FU_VERSION', '2.12.0' );
define( 'EG_FU_PATH', plugin_dir_path( __FILE__ ) );

require_once EG_FU_PATH . 'includes/class-eg-forgejo-api.php';
require_once EG_FU_PATH . 'includes/class-eg-forgejo-updater.php';
require_once EG_FU_PATH . 'includes/class-eg-forgejo-admin.php';

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'eg_fu_action_links' );
function eg_fu_action_links( array $links ): array {
    $settings = '<a href="' . esc_url( admin_url( 'plugins.php?page=eg-forgejo-updater' ) ) . '">' . esc_html__( 'Settings', 'eg-forgejo-updater' ) . '</a>';
    $docs     = '<a href="https://git.emanuelegori.uno/emanuelegori/eg-forgejo-updater" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Documentation', 'eg-forgejo-updater' ) . '</a>';
    array_unshift( $links, $docs, $settings );
    return $links;
}

add_action( 'plugins_loaded', function () {
    $GLOBALS['eg_forgejo_updater'] = new EG_Forgejo_Updater();
    if ( is_admin() ) {
        new EG_Forgejo_Admin();
    }
} );
