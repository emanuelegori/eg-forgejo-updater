<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

$plugins = get_option( 'eg_forgejo_updater_plugins', [] );

foreach ( $plugins as $plugin_file => $config ) {
    delete_transient( 'eg_fu_release_' . md5( $plugin_file ) );
}

delete_option( 'eg_forgejo_updater_plugins' );
