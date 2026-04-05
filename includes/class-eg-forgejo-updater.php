<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EG_Forgejo_Updater {

    private EG_Forgejo_API $api;
    private array $plugins;

    const TRANSIENT_PREFIX = 'eg_fu_release_';
    const CACHE_TTL        = 43200; // 12 ore

    public function __construct() {
        $this->api     = new EG_Forgejo_API();
        $this->plugins = get_option( 'eg_forgejo_updater_plugins', [] );

        add_filter( 'site_transient_update_plugins',  [ $this, 'inject_updates' ] );
        add_filter( 'plugins_api',                    [ $this, 'plugin_info' ], 20, 3 );
        add_filter( 'plugin_row_meta',                [ $this, 'plugin_row_meta' ], 10, 2 );
        add_filter( 'http_request_args',              [ $this, 'add_auth_header' ], 10, 2 );
        add_filter( 'upgrader_source_selection',      [ $this, 'fix_source_folder' ], 10, 4 );
        add_action( 'upgrader_process_complete',      [ $this, 'clear_cache' ], 10, 2 );
    }

    /**
     * Inietta le info di aggiornamento nel transient nativo di WordPress.
     */
    public function inject_updates( $transient ) {
        if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
            return $transient;
        }

        foreach ( $this->plugins as $plugin_file => $config ) {
            $release = $this->get_cached_release( $plugin_file, $config );

            if ( ! $release ) {
                continue;
            }

            $installed = $transient->checked[ $plugin_file ] ?? '0.0.0';

            if ( version_compare( $release['version'], $installed, '>' ) ) {
                $transient->response[ $plugin_file ] = (object) [
                    'slug'        => dirname( $plugin_file ),
                    'plugin'      => $plugin_file,
                    'new_version' => $release['version'],
                    'url'         => $release['details_url'],
                    'package'     => $release['download_url'],
                ];
            } else {
                // Rimuove eventuali update residui se gia aggiornato.
                unset( $transient->response[ $plugin_file ] );
            }
        }

        return $transient;
    }

    /**
     * Fornisce le info del plugin quando WordPress apre il popup "Dettagli versione".
     */
    public function plugin_info( $result, string $action, $args ) {
        if ( $action !== 'plugin_information' ) {
            return $result;
        }

        foreach ( $this->plugins as $plugin_file => $config ) {
            if ( dirname( $plugin_file ) !== $args->slug ) {
                continue;
            }

            $release = $this->get_cached_release( $plugin_file, $config );
            if ( ! $release ) {
                return $result;
            }

            $all_plugins = $this->get_all_plugins();

            return (object) [
                'name'          => $config['name'] ?? dirname( $plugin_file ),
                'slug'          => dirname( $plugin_file ),
                'version'       => $release['version'],
                'download_link' => $release['download_url'],
                'homepage'      => $release['details_url'],
                'sections'      => [
                    'changelog' => ! empty( $release['changelog'] )
                        ? '<pre>' . esc_html( $release['changelog'] ) . '</pre>'
                        : 'Nessun changelog disponibile.',
                ],
                'author'        => $all_plugins[ $plugin_file ]['Author'] ?? '',
            ];
        }

        return $result;
    }

    /**
     * Aggiunge l'icona Forgejo e il link al repo nella riga del plugin.
     */
    public function plugin_row_meta( array $meta, string $plugin_file ): array {
        if ( ! isset( $this->plugins[ $plugin_file ] ) ) {
            return $meta;
        }

        $config   = $this->plugins[ $plugin_file ];
        $base_url = $this->api->get_base_url();
        $repo_url = "{$base_url}/{$config['owner']}/{$config['repo']}";

        $meta[] = '<a href="' . esc_url( $repo_url ) . '" target="_blank" rel="noopener noreferrer">'
            . $this->get_forgejo_svg()
            . ' Forgejo</a>';

        return $meta;
    }

    /**
     * Aggiunge il token di autenticazione alle richieste verso l'istanza Forgejo.
     * Necessario sia per le chiamate API che per il download dei repo privati.
     */
    public function add_auth_header( array $args, string $url ): array {
        if ( ! $this->api->has_token() ) {
            return $args;
        }

        $base_url = $this->api->get_base_url();

        if ( ! empty( $base_url ) && strpos( $url, $base_url ) === 0 ) {
            if ( ! isset( $args['headers'] ) ) {
                $args['headers'] = [];
            }
            $args['headers']['Authorization'] = 'token ' . $this->api->get_token();
        }

        return $args;
    }

    /**
     * Rinomina la cartella estratta dallo zipball al nome corretto del plugin.
     * Forgejo genera nomi tipo "owner-repo-abc123" che non corrispondono allo slug.
     * Non viene applicato se si usa un asset caricato manualmente con nome corretto.
     */
    public function fix_source_folder( $source, $remote_source, $upgrader, $hook_extra ) {
        global $wp_filesystem;

        if ( ! $wp_filesystem || empty( $hook_extra['plugin'] ) ) {
            return $source;
        }

        $plugin_file = $hook_extra['plugin'];

        if ( ! isset( $this->plugins[ $plugin_file ] ) ) {
            return $source;
        }

        $plugin_slug    = dirname( $plugin_file );
        $correct_source = trailingslashit( $remote_source ) . $plugin_slug . '/';

        // Se la cartella ha gia il nome corretto non fare nulla.
        if ( $source === $correct_source ) {
            return $source;
        }

        if ( $wp_filesystem->move( $source, $correct_source ) ) {
            return $correct_source;
        }

        return $source;
    }

    /**
     * Svuota la cache dopo un aggiornamento completato.
     */
    public function clear_cache( $upgrader, array $options ): void {
        if ( ( $options['type'] ?? '' ) !== 'plugin' ) {
            return;
        }

        foreach ( $this->plugins as $plugin_file => $config ) {
            delete_transient( self::TRANSIENT_PREFIX . md5( $plugin_file ) );
        }
    }

    /**
     * Svuota tutta la cache forzando un nuovo controllo immediato.
     * Chiamato dal pulsante "Controlla aggiornamenti ora" nella pagina admin.
     */
    public static function force_check(): void {
        $plugins = get_option( 'eg_forgejo_updater_plugins', [] );
        foreach ( $plugins as $plugin_file => $config ) {
            delete_transient( self::TRANSIENT_PREFIX . md5( $plugin_file ) );
        }
        delete_site_transient( 'update_plugins' );
    }

    /**
     * Recupera la release da cache (transient) o dall'API Forgejo.
     */
    private function get_cached_release( string $plugin_file, array $config ): ?array {
        $key    = self::TRANSIENT_PREFIX . md5( $plugin_file );
        $cached = get_transient( $key );

        if ( $cached !== false ) {
            return $cached;
        }

        $release = $this->api->get_latest_release( $config['owner'], $config['repo'] );

        if ( $release ) {
            set_transient( $key, $release, self::CACHE_TTL );
        }

        return $release;
    }

    /**
     * Wrapper per get_plugins() con include del file necessario se non in admin.
     */
    private function get_all_plugins(): array {
        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        return get_plugins();
    }

    /**
     * SVG del logo Forgejo inline - zero richieste HTTP, zero file asset.
     * Colori ufficiali brand Forgejo.
     */
    private function get_forgejo_svg(): string {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 512 512" style="vertical-align:middle;margin-right:3px;position:relative;top:-1px">'
            . '<path fill="#609926" d="'
            . 'M323.2 32c-35.4 0-64.1 28.7-64.1 64.1 0 25.4 14.8 47.4 36.4 58l-4.3 15.7H182.4L161 94.1c21.3-10.7 36-32.6 36-57.8'
            . 'C197 .7 168.3-28 132.9-28S68.8.7 68.8 36.3c0 25.4 14.9 47.5 36.6 58.1L74.5 228.6C51.2 239.1 35.2 262.4 35.2 289.5'
            . 'c0 38.7 31.4 70.1 70.1 70.1s70.1-31.4 70.1-70.1c0-27.3-15.6-51-38.7-62.5l9.5-34.6h109.7l8.7 31.9'
            . 'c-24.2 11.2-41 35.5-41 63.6 0 38.7 31.4 70.1 70.1 70.1s70.1-31.4 70.1-70.1c0-28.3-16.9-52.7-41.3-63.8l4.1-14.9'
            . 'c53.2-5.8 94.5-50.9 94.5-105.7C421 60.7 375.3 32 323.2 32z'
            . '"/></svg>';
    }
}
