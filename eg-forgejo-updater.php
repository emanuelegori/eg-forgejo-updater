<?php
/**
 * Plugin Name: EG Forgejo Updater
 * Plugin URI:  https://git.emanuelegori.uno
 * Description: Aggiornamenti automatici per plugin WordPress ospitati su Forgejo. Richiede FORGEJO_BASE_URL in wp-config.php. Per repo privati aggiungere anche FORGEJO_ACCESS_TOKEN.
 * Version:     1.1.1
 * Author:      Emanuele Gori
 * License:     GPL-2.0-or-later
 * Requires at least: 6.0
 * Requires PHP:      8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'EG_FU_VERSION', '1.1.1' );
define( 'EG_FU_PATH', plugin_dir_path( __FILE__ ) );

require_once EG_FU_PATH . 'includes/class-eg-forgejo-api.php';
require_once EG_FU_PATH . 'includes/class-eg-forgejo-updater.php';
require_once EG_FU_PATH . 'includes/class-eg-forgejo-admin.php';

add_action( 'plugins_loaded', function () {
    if ( defined( 'FORGEJO_BASE_URL' ) && ! empty( FORGEJO_BASE_URL ) ) {
        new EG_Forgejo_Updater();
    }
    if ( is_admin() ) {
        new EG_Forgejo_Admin();
    }
} );
