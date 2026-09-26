<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

$plugins = get_option( 'eg_forgejo_updater_plugins', [] );

$channels = get_option( 'eg_forgejo_updater_channels', [] );

foreach ( array_keys( array_merge( (array) $plugins, (array) $channels ) ) as $plugin_file ) {
    delete_transient( 'eg_fu_release_' . md5( $plugin_file ) );
    delete_transient( 'eg_fu_wporg_' . md5( $plugin_file ) );
}

delete_option( 'eg_forgejo_updater_plugins' );
delete_option( 'eg_forgejo_updater_channels' );
