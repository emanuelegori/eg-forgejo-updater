<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

if ( ! function_exists( 'get_plugins' ) ) {
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
}

// Transient per plugin: nomi attuali e quelli della 2.x (prefisso eg_fu_).
foreach ( array_keys( get_plugins() ) as $eg_forgejo_updater_file ) {
    $eg_forgejo_updater_hash = md5( $eg_forgejo_updater_file );
    delete_transient( 'eg_forgejo_updater_release_' . $eg_forgejo_updater_hash );
    delete_transient( 'eg_forgejo_updater_wporg_' . $eg_forgejo_updater_hash );
    delete_transient( 'eg_fu_release_' . $eg_forgejo_updater_hash );
    delete_transient( 'eg_fu_wporg_' . $eg_forgejo_updater_hash );
}

delete_option( 'eg_forgejo_updater_plugins' );
delete_option( 'eg_forgejo_updater_channels' );
delete_option( 'eg_forgejo_updater_version' );

// Istanze che non rispondevano (durano 5 minuti, il nome dipende dall'host).
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- disinstallazione, nessuna API per cancellare i transient per prefisso
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_eg_forgejo_updater_down_' ) . '%', $wpdb->esc_like( '_transient_timeout_eg_forgejo_updater_down_' ) . '%' ) );
