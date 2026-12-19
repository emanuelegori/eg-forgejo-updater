<?php
/**
 * Plugin Name: EG Forgejo Updater
 * Plugin URI:  https://git.emanuelegori.uno/emanuelegori/eg-forgejo-updater
 * Description: Automatic updates and installation of WordPress plugins hosted on Forgejo or Gitea, from the latest release of each repository.
 * Forgejo Plugin URI: https://git.emanuelegori.uno/emanuelegori/eg-forgejo-updater
 * Gitea Plugin URI: https://git.emanuelegori.uno/emanuelegori/eg-forgejo-updater
 * Version:     3.5.0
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

define( 'EG_FORGEJO_UPDATER_VERSION', '3.5.0' );
define( 'EG_FORGEJO_UPDATER_REPO_URL', 'https://git.emanuelegori.uno/emanuelegori/eg-forgejo-updater' );
define( 'EG_FORGEJO_UPDATER_PATH', plugin_dir_path( __FILE__ ) );

require_once EG_FORGEJO_UPDATER_PATH . 'includes/class-eg-forgejo-updater-api.php';
require_once EG_FORGEJO_UPDATER_PATH . 'includes/class-eg-forgejo-updater.php';
require_once EG_FORGEJO_UPDATER_PATH . 'includes/class-eg-forgejo-updater-admin.php';
require_once EG_FORGEJO_UPDATER_PATH . 'includes/class-eg-forgejo-updater-health.php';

function eg_forgejo_updater_docs_url(): string {
    /* translators: documentation page of the plugin. Translate with the localized page, if any; otherwise leave unchanged. */
    return __( 'https://emanuelegori.uno/en/plugins/eg-forgejo-updater/', 'eg-forgejo-updater' );
}

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'eg_forgejo_updater_action_links' );
function eg_forgejo_updater_action_links( array $links ): array {
    $settings = '<a href="' . esc_url( admin_url( 'plugins.php?page=eg-forgejo-updater' ) ) . '">' . esc_html__( 'Settings', 'eg-forgejo-updater' ) . '</a>';
    $docs     = '<a href="' . esc_url( eg_forgejo_updater_docs_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Documentation', 'eg-forgejo-updater' ) . '</a>';
    array_unshift( $links, $docs, $settings );
    return $links;
}

add_action( 'plugins_loaded', function () {
    $GLOBALS['eg_forgejo_updater'] = new EG_Forgejo_Updater();
    // Anche fuori dall'admin: WordPress esegue i test di Salute del sito pure da WP-Cron.
    new EG_Forgejo_Updater_Health( $GLOBALS['eg_forgejo_updater'] );
    if ( is_admin() ) {
        new EG_Forgejo_Updater_Admin();
    }
} );
