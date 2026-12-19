<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EG_Forgejo_Updater {

    private EG_Forgejo_Updater_API $api;
    private array $plugins;
    private array $request_cache = [];

    /** Plugin con un header Forgejo/Gitea che non si riesce a leggere: [ plugin_file => nome ]. */
    private array $unreadable = [];

    /**
     * Plugin gestiti che WordPress.org riconosce nel proprio controllo aggiornamenti:
     * [ plugin_file => [ 'slug' => ..., 'version' => ... ] ]. Null finché non letto.
     */
    private ?array $wporg_listed = null;

    const TRANSIENT_PREFIX   = 'eg_forgejo_updater_release_';
    const WPORG_PREFIX       = 'eg_forgejo_updater_wporg_';
    const CHANNELS_OPTION    = 'eg_forgejo_updater_channels';
    const CACHE_TTL          = 43200; // 12 ore
    const CACHE_ERROR_TTL    = 300;   // 5 minuti — negative caching su errore API
    const WPORG_TTL          = WEEK_IN_SECONDS;

    public function __construct() {
        $this->api     = new EG_Forgejo_Updater_API();
        $this->maybe_upgrade();
        $this->plugins = $this->load_plugins();

        add_filter( 'site_transient_update_plugins',  [ $this, 'inject_updates' ] );
        add_filter( 'plugins_api',                    [ $this, 'plugin_info' ], 20, 3 );
        add_filter( 'all_plugins',                    [ $this, 'inject_slugs' ] );
        add_filter( 'plugin_row_meta',                [ $this, 'plugin_row_meta' ], 10, 2 );
        add_filter( 'http_request_args',              [ $this, 'add_auth_header' ], 10, 2 );
        add_filter( 'http_request_host_is_external',  [ $this, 'allow_package_host' ], 10, 3 );
        add_filter( 'http_allowed_safe_ports',        [ $this, 'allow_package_port' ], 10, 3 );
        add_filter( 'upgrader_source_selection',      [ $this, 'fix_source_folder' ], 10, 4 );
        add_action( 'upgrader_process_complete',      [ $this, 'clear_cache' ], 10, 2 );
    }

    /**
     * Carica plugin da due fonti:
     * 1. Auto-discovery: header "Forgejo Plugin URI" o "Gitea Plugin URI" nei plugin installati
     * 2. Registrazione manuale: opzione eg_forgejo_updater_plugins
     *
     * I plugin manuali sovrascrivono quelli auto-discovered (in caso di conflitto).
     */
    private function load_plugins(): array {
        $discovered = $this->discover_plugins();
        $manual     = get_option( 'eg_forgejo_updater_plugins', [] );

        return array_merge( $discovered, $manual );
    }

    /**
     * Scansiona tutti i plugin installati cercando header Forgejo/Gitea Plugin URI.
     * Compatibile con Git Updater: supporta gli stessi header.
     */
    private function discover_plugins(): array {
        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $all_plugins = get_plugins();
        $discovered  = [];

        foreach ( $all_plugins as $plugin_file => $plugin_data ) {
            $file_path = WP_PLUGIN_DIR . '/' . $plugin_file;

            if ( ! is_readable( $file_path ) ) {
                continue;
            }

            $extra = get_file_data( $file_path, [
                'forgejo_uri'    => 'Forgejo Plugin URI',
                'gitea_uri'      => 'Gitea Plugin URI',
                'primary_branch' => 'Primary Branch',
            ] );

            $uri = ! empty( $extra['forgejo_uri'] ) ? $extra['forgejo_uri'] : $extra['gitea_uri'];

            if ( empty( $uri ) ) {
                continue;
            }

            $parsed = self::parse_repo_uri( $uri );

            if ( ! $parsed ) {
                $this->unreadable[ $plugin_file ] = $plugin_data['Name'];
                continue;
            }

            $discovered[ $plugin_file ] = [
                'owner'       => $parsed['owner'],
                'repo'        => $parsed['repo'],
                'base_url'    => $parsed['base_url'],
                'branch'      => EG_Forgejo_Updater_API::is_valid_branch( $extra['primary_branch'] ) ? $extra['primary_branch'] : '',
                'remote_file' => basename( $plugin_file ),
                'name'        => $plugin_data['Name'],
                'source'      => 'auto',
            ];
        }

        return $discovered;
    }

    /**
     * Parsa un URI di repo Forgejo/Gitea nella forma https://git.esempio.com/owner/repo.
     * Il formato breve owner/repo non è più accettato dalla 3.0.0: l'istanza
     * va sempre scritta nell'header. Il .git finale degli indirizzi di clonazione
     * non fa parte del nome del repo.
     */
    public static function parse_repo_uri( string $uri ): ?array {
        $uri = preg_replace( '/\.git$/i', '', trim( $uri, " \t/" ) );

        // URI completo: https://git.esempio.com/owner/repo
        if ( preg_match( '#^(https?://[^/]+)/([a-zA-Z0-9._-]+)/([a-zA-Z0-9._-]+)$#', $uri, $m ) ) {
            return [
                'base_url' => $m[1],
                'owner'    => $m[2],
                'repo'     => $m[3],
            ];
        }

        return null;
    }

    /**
     * Indirizzo http: chi intercetta la connessione può sostituire il codice del
     * pacchetto, quindi da lì non si leggono versioni né si scaricano file.
     */
    public static function is_insecure_url( string $url ): bool {
        return 0 === stripos( trim( $url ), 'http://' );
    }

    /**
     * Restituisce il base_url per un plugin configurato.
     */
    private function get_plugin_base_url( array $config ): string {
        return (string) ( $config['base_url'] ?? '' );
    }

    /**
     * Inietta le info di aggiornamento nel transient nativo di WordPress.
     */
    public function inject_updates( $transient ) {
        if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
            return $transient;
        }

        $this->wporg_listed = $this->extract_wporg_listed( $transient );

        $transient->response  = (array) ( $transient->response ?? [] );
        $transient->no_update = (array) ( $transient->no_update ?? [] );

        // Voci nostre salvate da WordPress nel transient, di plugin che nel frattempo non ci sono più.
        foreach ( $transient->response as $plugin_file => $item ) {
            if ( $this->is_own_entry( $item ) && ! file_exists( WP_PLUGIN_DIR . '/' . $plugin_file ) ) {
                unset( $transient->response[ $plugin_file ] );
            }
        }

        foreach ( $this->plugins as $plugin_file => $config ) {
            // Eliminato in questa stessa richiesta, o registrato a mano e non installato.
            if ( ! file_exists( WP_PLUGIN_DIR . '/' . $plugin_file ) ) {
                continue;
            }

            // Plugin della directory: aggiornamenti e pacchetto restano quelli di WordPress.org.
            if ( 'delegated' === $this->get_wporg_state( $plugin_file )['state'] ) {
                continue;
            }

            // Gestito da Forgejo: un'offerta di WordPress.org per questo slug non va proposta
            // (canale forzato, oppure slug omonimo di un plugin altrui).
            if ( $this->is_wporg_entry( $transient->response[ $plugin_file ] ?? null ) ) {
                unset( $transient->response[ $plugin_file ] );
            }

            $release   = $this->get_cached_release( $plugin_file, $config );
            $installed = $transient->checked[ $plugin_file ] ?? $this->get_installed_version( $plugin_file );

            if ( ! $release ) {
                // Un'offerta http può essere rimasta nel transient salvato da una versione precedente.
                if ( self::is_insecure_url( (string) ( $transient->response[ $plugin_file ]->package ?? '' ) ) ) {
                    unset( $transient->response[ $plugin_file ] );
                }
                // Forgejo non risponde: il plugin resta aggiornabile, l'interruttore degli auto-update non sparisce.
                if ( ! self::is_insecure_url( $this->get_plugin_base_url( $config ) ) && ! isset( $transient->response[ $plugin_file ] ) ) {
                    $this->add_no_update( $transient, $plugin_file, $this->build_entry( $plugin_file, $installed, '', '' ) );
                }
                continue;
            }

            // Tag e Version: diversi: dopo l'aggiornamento WordPress lo riproporrebbe, all'infinito.
            if ( empty( $release['file_version'] ) && version_compare( $release['version'], $installed, '>' ) ) {
                $transient->response[ $plugin_file ] = $this->build_entry( $plugin_file, $release['version'], $release['details_url'], $release['download_url'] );
                if ( $this->is_own_entry( $transient->no_update[ $plugin_file ] ?? null ) ) {
                    unset( $transient->no_update[ $plugin_file ] );
                }

                // Compatibilità dal readme.txt della release: WordPress avvisa e salta gli auto-update incompatibili.
                foreach ( [ 'requires', 'requires_php' ] as $field ) {
                    if ( ! empty( $release[ $field ] ) ) {
                        $transient->response[ $plugin_file ]->$field = $release[ $field ];
                    }
                }
                if ( ! empty( $release['tested'] ) ) {
                    $transient->response[ $plugin_file ]->tested = self::normalize_tested( $release['tested'] );
                }
            } else {
                unset( $transient->response[ $plugin_file ] );
                $this->add_no_update( $transient, $plugin_file, $this->build_entry( $plugin_file, $installed, $release['details_url'], '' ) );
            }
        }

        return $transient;
    }

    /**
     * Voce per il transient update_plugins, senza id: è l'id a distinguere quelle di WordPress.org.
     */
    private function build_entry( string $plugin_file, string $version, string $url, string $package ): object {
        return (object) [
            'slug'        => dirname( $plugin_file ),
            'plugin'      => $plugin_file,
            'new_version' => $version,
            'url'         => $url,
            'package'     => $package,
            'icons'       => [ 'svg' => self::icon_url() ],
        ];
    }

    private static function icon_url(): string {
        return plugins_url( 'images/icon.svg', EG_FORGEJO_UPDATER_PATH . 'eg-forgejo-updater.php' );
    }

    private function is_own_entry( $item ): bool {
        return is_object( $item ) && ! isset( $item->id ) && ( ( (array) ( $item->icons ?? [] ) )['svg'] ?? '' ) === self::icon_url();
    }

    /**
     * WordPress mostra il link per gli aggiornamenti automatici solo ai plugin presenti in
     * response o in no_update. Le voci di WordPress.org restano: servono a riconoscere
     * i plugin della directory.
     */
    private function add_no_update( object $transient, string $plugin_file, object $entry ): void {
        if ( ! $this->is_wporg_entry( $transient->no_update[ $plugin_file ] ?? null ) ) {
            $transient->no_update[ $plugin_file ] = $entry;
        }
    }

    public function get_installed_version( string $plugin_file ): string {
        return (string) ( $this->get_all_plugins()[ $plugin_file ]['Version'] ?? '' );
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

            // Plugin della directory: la scheda la costruisce WordPress con i dati ufficiali.
            if ( 'delegated' === $this->get_wporg_state( $plugin_file )['state'] ) {
                return $result;
            }

            $release = $this->get_cached_release( $plugin_file, $config );
            if ( ! $release ) {
                return $result;
            }

            $all_plugins = $this->get_all_plugins();
            $plugin_data = $all_plugins[ $plugin_file ] ?? [];

            // Usa le sezioni dal readme.txt (tutte quelle trovate dal parser).
            $sections = $release['sections'] ?? [];
            if ( empty( $sections['changelog'] ) ) {
                $sections['changelog'] = '<p>' . esc_html__( 'No changelog available.', 'eg-forgejo-updater' ) . '</p>';
            }

            // Con tag e Version: diversi l'aggiornamento non si propone, quindi nemmeno da qui.
            $blocked = ! empty( $release['file_version'] );

            $info = [
                'name'              => $config['name'] ?? dirname( $plugin_file ),
                'slug'              => dirname( $plugin_file ),
                'version'           => $blocked ? $this->get_installed_version( $plugin_file ) : $release['version'],
                'download_link'     => $blocked ? '' : $release['download_url'],
                'homepage'          => $release['details_url'],
                'sections'          => $sections,
                'author'            => $plugin_data['Author'] ?? '',
                'author_profile'    => $plugin_data['AuthorURI'] ?? '',
            ];

            if ( ! empty( $release['short_description'] ) ) {
                $info['short_description'] = $release['short_description'];
            }
            if ( ! empty( $release['requires'] ) ) {
                $info['requires'] = $release['requires'];
            }
            if ( ! empty( $release['tested'] ) ) {
                $info['tested'] = self::normalize_tested( $release['tested'] );
            }
            if ( ! empty( $release['requires_php'] ) ) {
                $info['requires_php'] = $release['requires_php'];
            }

            return (object) $info;
        }

        return $result;
    }

    /**
     * "Tested up to" con la sola major (7.1) vale per tutte le sue minor, come su WordPress.org:
     * se il sito è sulla stessa major, restituisce la versione del sito (7.1.3), altrimenti
     * WordPress confronta 7.1.3 con 7.1 e segnala il plugin come non testato.
     */
    public static function normalize_tested( string $tested ): string {
        $wp_version = (string) get_bloginfo( 'version' );
        if ( preg_match( '/^\d+\.\d+$/', $tested ) && preg_match( '/^(\d+\.\d+)(\.\d+)?/', $wp_version, $m ) && $m[1] === $tested ) {
            return $m[0];
        }
        return $tested;
    }

    /**
     * Inietta lo slug nei dati dei plugin gestiti.
     * Questo fa sì che WordPress mostri "Visualizza dettagli" (popup thickbox)
     * invece di "Visita il sito del plugin" nella lista plugin.
     */
    public function inject_slugs( array $all_plugins ): array {
        foreach ( $this->plugins as $plugin_file => $config ) {
            if ( isset( $all_plugins[ $plugin_file ] ) ) {
                $all_plugins[ $plugin_file ]['slug'] = dirname( $plugin_file );
            }
        }
        return $all_plugins;
    }

    /**
     * Aggiunge l'icona Forgejo e il link al repo nella riga del plugin.
     */
    public function plugin_row_meta( array $meta, string $plugin_file ): array {
        if ( ! isset( $this->plugins[ $plugin_file ] ) ) {
            return $meta;
        }

        $config   = $this->plugins[ $plugin_file ];
        $base_url = $this->get_plugin_base_url( $config );
        $repo_url = "{$base_url}/{$config['owner']}/{$config['repo']}";

        $meta[] = '<a href="' . esc_url( $repo_url ) . '" target="_blank" rel="noopener noreferrer">'
            . $this->get_forgejo_svg()
            . ' Forgejo</a>';

        return $meta;
    }

    /**
     * Pacchetti autorizzati per la richiesta corrente oltre a quelli in cache:
     * lo zip scelto dal form "Installa plugin da Forgejo".
     */
    private static array $extra_packages = [];

    public static function allow_package( string $url ): void {
        self::$extra_packages[] = $url;
    }

    /**
     * Allega il token ai download dei pacchetti scelti dall'updater.
     *
     * Il filtro http_request_args vale per tutte le richieste di WordPress: il
     * token parte solo se l'URL è il pacchetto di un plugin gestito (o quello in
     * installazione) e solo se la mappa ha un token per la sua istanza. Le
     * richieste degli altri plugin verso la stessa istanza restano anonime; le
     * chiamate API dell'updater il token se lo mettono da sole.
     *
     * Con il token i redirect si spengono: WordPress rimanderebbe l'header
     * Authorization anche a un host diverso.
     */
    public function add_auth_header( array $args, string $url ): array {
        if ( ! empty( $args['headers']['Authorization'] ) ) {
            return $args;
        }

        $token = EG_Forgejo_Updater_API::token_for( $url );
        if ( null === $token || ! $this->is_package_url( $url ) ) {
            return $args;
        }

        if ( ! isset( $args['headers'] ) || ! is_array( $args['headers'] ) ) {
            $args['headers'] = [];
        }
        $args['headers']['Authorization'] = 'token ' . $token;
        $args['redirection']              = 0;

        return $args;
    }

    /**
     * L'URL è il pacchetto di un plugin gestito? Legge solo la cache: dentro un
     * filtro HTTP non si fanno altre richieste.
     */
    private function is_package_url( string $url ): bool {
        return in_array( $url, self::$extra_packages, true ) || $this->is_managed_package( $url );
    }

    /**
     * WordPress scarica i pacchetti solo da indirizzi pubblici. Un'istanza in rete privata
     * è ammessa per l'indirizzo esatto del pacchetto di un plugin installato, che sta
     * sull'istanza scritta nel suo header. Non per il form, che gli indirizzi privati
     * li rifiuta, né per un eventuale redirect: WordPress lo controlla a parte.
     */
    public function allow_package_host( $external, $host, $url ) {
        return $external || $this->is_managed_package( (string) $url );
    }

    /**
     * Lo stesso per le porte diverse da 80, 443 e 8080 (es. https://git.example.com:8443).
     */
    public function allow_package_port( $ports, $host, $url ) {
        $port = wp_parse_url( (string) $url, PHP_URL_PORT );
        if ( $port && is_array( $ports ) && $this->is_package_url( (string) $url ) ) {
            $ports[] = $port;
        }
        return $ports;
    }

    private function is_managed_package( string $url ): bool {
        foreach ( array_keys( $this->plugins ) as $plugin_file ) {
            $release = $this->request_cache[ $plugin_file ] ?? get_transient( self::TRANSIENT_PREFIX . md5( $plugin_file ) );
            if ( is_array( $release ) && ( $release['download_url'] ?? '' ) === $url ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Prepara il pacchetto estratto: nome della cartella e .distignore.
     *
     * Riguarda solo i plugin che si aggiornano da Forgejo e l'installazione dal form
     * "Installa plugin da Forgejo": ogni altro pacchetto (plugin, temi, traduzioni)
     * passa intatto. Un errore già restituito da un altro plugin va lasciato com'è.
     */
    public function fix_source_folder( $source, $remote_source, $upgrader, $hook_extra ) {
        global $wp_filesystem;

        if ( ! $wp_filesystem || ! is_string( $source ) ) {
            return $source;
        }

        $plugin_file = $hook_extra['plugin'] ?? '';

        if ( '' !== $plugin_file ) {
            if ( ! isset( $this->plugins[ $plugin_file ] ) || 'delegated' === $this->get_wporg_state( $plugin_file )['state'] ) {
                return $source;
            }

            $source = self::set_source_folder( $source, $remote_source, dirname( $plugin_file ) );

            return is_wp_error( $source ) ? $source : $this->apply_distignore( $source );
        }

        // Installazione dal form: il pacchetto è stato autorizzato in questa stessa richiesta.
        // La cartella la rinomina handle_install(), che conosce il nome del repo.
        $is_install = 'plugin' === ( $hook_extra['type'] ?? '' ) && 'install' === ( $hook_extra['action'] ?? '' );

        return $is_install && self::$extra_packages ? $this->apply_distignore( $source ) : $source;
    }

    /**
     * Dà alla cartella estratta il nome richiesto. Se lo zip non ha una cartella
     * principale ($source coincide con $remote_source) la crea e ci sposta i file.
     *
     * Se non riesce restituisce un errore: proseguire installerebbe il plugin in una
     * cartella dal nome casuale, e WordPress lo disattiverebbe. Con l'errore
     * l'aggiornamento si ferma e resta la versione installata.
     *
     * @return string|WP_Error Percorso della cartella con slash finale, oppure errore.
     */
    public static function set_source_folder( string $source, string $remote_source, string $folder ) {
        global $wp_filesystem;

        // '.' è il plugin a file singolo nella radice di wp-content/plugins.
        if ( in_array( $folder, [ '', '.', '..' ], true ) ) {
            return $source;
        }

        $root   = trailingslashit( $remote_source );
        $target = $root . $folder . '/';

        if ( untrailingslashit( $source ) === untrailingslashit( $target ) ) {
            return $source;
        }

        $error = new WP_Error( 'eg_forgejo_updater_folder', __( 'The plugin folder could not be prepared. Nothing was installed.', 'eg-forgejo-updater' ) );

        if ( untrailingslashit( $source ) === untrailingslashit( $remote_source ) ) {
            // Nome provvisorio: nella radice dello zip può già esserci una voce chiamata come il plugin.
            $temp  = $root . 'eg-forgejo-updater-' . strtolower( wp_generate_password( 12, false ) ) . '/';
            $files = $wp_filesystem->dirlist( $remote_source );

            if ( ! $files || ! $wp_filesystem->mkdir( $temp, FS_CHMOD_DIR ) ) {
                return $error;
            }
            foreach ( array_keys( $files ) as $name ) {
                if ( ! $wp_filesystem->move( $root . $name, $temp . $name ) ) {
                    return $error;
                }
            }
            $source = $temp;
        }

        return $wp_filesystem->move( $source, $target ) ? $target : $error;
    }

    /**
     * Legge .distignore dalla root del pacchetto estratto ed elimina i file/cartelle
     * elencati prima che WordPress completi l'installazione o l'aggiornamento.
     * Un pattern glob per riga, commenti con #. Agisce solo dentro il pacchetto:
     * le righe con ".." e le voci "." e ".." trovate dai glob vengono ignorate.
     */
    private function apply_distignore( string $source ): string {
        global $wp_filesystem;

        $base            = trailingslashit( $source );
        $distignore_path = $base . '.distignore';

        if ( ! $wp_filesystem->exists( $distignore_path ) ) {
            return $source;
        }

        $content = $wp_filesystem->get_contents( $distignore_path );

        foreach ( explode( "\n", (string) $content ) as $line ) {
            $line = trim( $line );

            if ( '' === $line || str_starts_with( $line, '#' ) ) {
                continue;
            }

            // "/file", "./file" e "cartella/" indicano la stessa voce senza slash e punti.
            $segments = array_diff( explode( '/', $line ), [ '', '.' ] );
            if ( ! $segments || in_array( '..', $segments, true ) ) {
                continue;
            }

            foreach ( glob( $base . implode( '/', $segments ) ) ?: [] as $path ) {
                // ".*" trova anche "." e "..": cancellarli svuoterebbe il pacchetto o la cartella sopra.
                if ( array_intersect( [ '.', '..' ], explode( '/', substr( $path, strlen( $base ) ) ) ) ) {
                    continue;
                }
                $wp_filesystem->delete( $path, is_dir( $path ) );
            }
        }

        $wp_filesystem->delete( $distignore_path );

        return $source;
    }

    /**
     * Al cambio di versione cancella i transient con i nomi usati fino alla 2.x
     * (prefisso eg_fu_). Scadrebbero da soli, ma quelli di WordPress.org durano
     * una settimana.
     */
    private function maybe_upgrade(): void {
        if ( get_option( 'eg_forgejo_updater_version' ) === EG_FORGEJO_UPDATER_VERSION ) {
            return;
        }

        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        foreach ( array_keys( get_plugins() ) as $plugin_file ) {
            delete_transient( 'eg_fu_release_' . md5( $plugin_file ) );
            delete_transient( 'eg_fu_wporg_' . md5( $plugin_file ) );
        }

        update_option( 'eg_forgejo_updater_version', EG_FORGEJO_UPDATER_VERSION, false );
    }

    /**
     * Svuota la cache dopo un aggiornamento completato.
     */
    public function clear_cache( $upgrader, array $options ): void {
        if ( ( $options['type'] ?? '' ) !== 'plugin' ) {
            return;
        }

        // Solo i plugin appena aggiornati: svuotare tutto farebbe ripartire insieme
        // le richieste di ogni plugin al controllo successivo.
        $updated = $options['plugins'] ?? ( isset( $options['plugin'] ) ? [ $options['plugin'] ] : [] );
        foreach ( (array) $updated as $plugin_file ) {
            if ( isset( $this->plugins[ $plugin_file ] ) ) {
                delete_transient( self::TRANSIENT_PREFIX . md5( $plugin_file ) );
            }
        }
    }

    /**
     * Svuota tutta la cache forzando un nuovo controllo immediato.
     */
    public static function force_check(): void {
        // Svuota cache di tutti i plugin: auto-discovered + manuali.
        $updater = $GLOBALS['eg_forgejo_updater'] ?? null;
        $plugins = $updater ? $updater->get_managed_plugins() : get_option( 'eg_forgejo_updater_plugins', [] );

        foreach ( $plugins as $plugin_file => $config ) {
            delete_transient( self::TRANSIENT_PREFIX . md5( $plugin_file ) );
            delete_transient( self::WPORG_PREFIX . md5( $plugin_file ) );
            EG_Forgejo_Updater_API::clear_down( (string) ( $config['base_url'] ?? '' ) );
        }
        delete_site_transient( 'update_plugins' );
    }

    /**
     * Canale scelto per un plugin: 'auto' (predefinito) o 'forgejo' (forzato).
     */
    public function get_channel( string $plugin_file ): string {
        $channels = get_option( self::CHANNELS_OPTION, [] );
        return ( is_array( $channels ) && ( $channels[ $plugin_file ] ?? '' ) === 'forgejo' ) ? 'forgejo' : 'auto';
    }

    /**
     * Rapporto di un plugin gestito con la directory di WordPress.org.
     *
     * Stati:
     * - none:       WordPress.org non lo riconosce, lo gestisce Forgejo
     * - delegated:  è nella directory ed è verificato come nostro, l'updater si fa da parte
     * - forced:     è nella directory, ma il canale è forzato su Forgejo
     * - mismatch:   slug presente nella directory con Contributors diversi o assenti
     * - unverified: verifica dei Contributors non riuscita (errore di rete/API), riprova tra 5 minuti
     *
     * Nel dubbio (mismatch, unverified) il plugin resta a Forgejo, come prima della 2.12.0.
     *
     * @return array{state: string, slug: string, version: string}
     */
    public function get_wporg_state( string $plugin_file ): array {
        $listed = $this->get_wporg_listed()[ $plugin_file ] ?? null;

        if ( ! $listed ) {
            return [ 'state' => 'none', 'slug' => '', 'version' => '' ];
        }

        if ( 'forgejo' === $this->get_channel( $plugin_file ) ) {
            $state = 'forced';
        } else {
            $match = $this->verify_wporg_owner( $plugin_file, $listed['slug'] );
            $state = null === $match ? 'unverified' : ( $match ? 'delegated' : 'mismatch' );
        }

        return [ 'state' => $state, 'slug' => $listed['slug'], 'version' => $listed['version'] ];
    }

    /**
     * Plugin gestiti presenti nel transient update_plugins così come l'ha salvato il core,
     * cioè senza le modifiche di inject_updates().
     */
    private function get_wporg_listed(): array {
        if ( null === $this->wporg_listed ) {
            remove_filter( 'site_transient_update_plugins', [ $this, 'inject_updates' ] );
            $raw = get_site_transient( 'update_plugins' );
            add_filter( 'site_transient_update_plugins', [ $this, 'inject_updates' ] );

            $this->wporg_listed = $this->extract_wporg_listed( $raw );
        }

        return $this->wporg_listed;
    }

    /**
     * Estrae dal transient i plugin gestiti che il controllo di WordPress.org ha riconosciuto.
     * Le voci di WordPress.org portano id = "w.org/plugins/<slug>"; quelle iniettate da
     * questo plugin non hanno id.
     */
    private function extract_wporg_listed( $transient ): array {
        $listed = [];

        if ( ! is_object( $transient ) ) {
            return $listed;
        }

        foreach ( [ 'no_update', 'response' ] as $group ) {
            foreach ( (array) ( $transient->$group ?? [] ) as $plugin_file => $item ) {
                if ( ! isset( $this->plugins[ $plugin_file ] ) || ! $this->is_wporg_entry( $item ) ) {
                    continue;
                }
                $listed[ $plugin_file ] = [
                    'slug'    => substr( $item->id, strlen( 'w.org/plugins/' ) ),
                    'version' => (string) ( $item->new_version ?? '' ),
                ];
            }
        }

        return $listed;
    }

    private function is_wporg_entry( $item ): bool {
        return is_object( $item ) && isset( $item->id ) && is_string( $item->id ) && str_starts_with( $item->id, 'w.org/plugins/' );
    }

    /**
     * Verifica che lo slug su WordPress.org appartenga davvero a questo plugin:
     * almeno un nome in comune fra i Contributors del readme.txt installato e quelli
     * della directory. WordPress.org abbina i plugin solo per slug, quindi senza questo
     * controllo un omonimo altrui potrebbe sostituire il plugin.
     *
     * @return bool|null true/false = esito, null = verifica non riuscita.
     */
    private function verify_wporg_owner( string $plugin_file, string $slug ): ?bool {
        $key    = self::WPORG_PREFIX . md5( $plugin_file );
        $cached = get_transient( $key );

        if ( is_array( $cached ) ) {
            return isset( $cached['_failed'] ) ? null : (bool) ( $cached['match'] ?? false );
        }

        $local = $this->get_local_contributors( $plugin_file );
        if ( ! $local ) {
            set_transient( $key, [ 'match' => false ], self::WPORG_TTL );
            return false;
        }

        $url = 'https://api.wordpress.org/plugins/info/1.2/?' . http_build_query( [
            'action'  => 'plugin_information',
            'request' => [
                'slug'   => $slug,
                'fields' => [ 'sections' => 0, 'versions' => 0, 'reviews' => 0 ],
            ],
        ] );

        $response = wp_remote_get( $url, [ 'timeout' => 10 ] );
        $body     = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );

        if ( 200 !== wp_remote_retrieve_response_code( $response ) || ! is_array( $body ) ) {
            set_transient( $key, [ '_failed' => true ], self::CACHE_ERROR_TTL );
            return null;
        }

        $remote = array_map( 'strtolower', array_keys( (array) ( $body['contributors'] ?? [] ) ) );
        $match  = (bool) array_intersect( $local, $remote );

        set_transient( $key, [ 'match' => $match ], self::WPORG_TTL );

        return $match;
    }

    /**
     * Contributors (username WordPress.org) dichiarati nel readme.txt installato.
     */
    private function get_local_contributors( string $plugin_file ): array {
        $dir = dirname( $plugin_file );
        if ( '.' === $dir ) {
            return [];
        }

        $readme = WP_PLUGIN_DIR . '/' . $dir . '/readme.txt';
        if ( ! is_readable( $readme ) ) {
            return [];
        }

        $data = get_file_data( $readme, [ 'contributors' => 'Contributors' ] );

        return array_values( array_filter( array_map(
            fn( string $name ) => strtolower( trim( $name ) ),
            explode( ',', $data['contributors'] ?? '' )
        ) ) );
    }

    /**
     * Recupera la release da cache (transient) o dall'API Forgejo.
     */
    private function get_cached_release( string $plugin_file, array $config ): ?array {
        if ( self::is_insecure_url( $this->get_plugin_base_url( $config ) ) ) {
            return null;
        }

        // Memoization per la singola request — WP chiama inject_updates molte volte per pagina.
        if ( array_key_exists( $plugin_file, $this->request_cache ) ) {
            return $this->request_cache[ $plugin_file ];
        }

        $key    = self::TRANSIENT_PREFIX . md5( $plugin_file );
        $cached = get_transient( $key );

        if ( $cached !== false ) {
            // Sentinel di errore: API ha fallito di recente, non ri-tentare.
            $result = ( is_array( $cached ) && isset( $cached['_failed'] ) ) ? null : $cached;
            return $this->request_cache[ $plugin_file ] = $result;
        }

        $base_url    = $this->get_plugin_base_url( $config );
        $branch      = (string) ( $config['branch'] ?? '' );
        $remote_file = $config['remote_file'] ?? basename( $plugin_file );
        $release     = $this->api->get_latest_version( $base_url, $config['owner'], $config['repo'], $branch, $remote_file, $this->get_installed_version( $plugin_file ) );

        if ( $release ) {
            // Dati incompleti per un errore temporaneo: si rileggono tra 5 minuti, non tra 12 ore.
            set_transient( $key, $release, empty( $release['incomplete'] ) ? self::CACHE_TTL : self::CACHE_ERROR_TTL );
        } else {
            // Negative caching: 5 minuti, evita hammering durante un outage Forgejo.
            // Memorizza l'HTTP status per distinguere 404 (config errata) da 5xx
            // (transitorio) o 0 (errore rete) nella colonna Stato dell'admin.
            set_transient( $key, [
                '_failed' => true,
                'http'    => $this->api->get_last_status_code(),
            ], self::CACHE_ERROR_TTL );
        }

        return $this->request_cache[ $plugin_file ] = $release;
    }

    /**
     * Restituisce l'elenco completo dei plugin gestiti (auto + manuali).
     */
    public function get_managed_plugins(): array {
        return $this->plugins;
    }

    public function get_unreadable_headers(): array {
        return $this->unreadable;
    }

    private function get_all_plugins(): array {
        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        return get_plugins();
    }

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
