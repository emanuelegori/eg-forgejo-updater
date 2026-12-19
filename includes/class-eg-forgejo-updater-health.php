<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Strumenti → Salute del sito: un test sui plugin aggiornati da Forgejo e una
 * sezione in "Informazioni".
 *
 * Sola lettura e nessuna richiesta: usa le ultime risposte in cache. Gli errori che
 * possono passare da soli (rete, 429, 5xx) compaiono in "Informazioni" ma non fanno
 * scattare il test: un avviso deve voler dire che c'è qualcosa da fare.
 */
class EG_Forgejo_Updater_Health {

    private EG_Forgejo_Updater $updater;

    public function __construct( EG_Forgejo_Updater $updater ) {
        $this->updater = $updater;

        add_filter( 'site_status_tests', [ $this, 'add_test' ] );
        add_filter( 'debug_information', [ $this, 'add_info' ] );
    }

    public function add_test( array $tests ): array {
        $tests['direct']['eg_forgejo_updater'] = [
            'label' => __( 'Plugins updated from Forgejo', 'eg-forgejo-updater' ),
            'test'  => [ $this, 'run_test' ],
        ];
        return $tests;
    }

    public function run_test(): array {
        $problems = $this->get_problems();

        $result = [
            'label'       => __( 'Plugins updated from Forgejo have no problems', 'eg-forgejo-updater' ),
            'status'      => 'good',
            'badge'       => [
                'label' => __( 'Plugins', 'eg-forgejo-updater' ),
                'color' => 'blue',
            ],
            'description' => '<p>' . esc_html__( 'Repository addresses, access tokens, releases and folders are fine.', 'eg-forgejo-updater' ) . '</p>',
            'actions'     => sprintf(
                '<p><a href="%s">%s</a></p>',
                esc_url( admin_url( 'plugins.php?page=eg-forgejo-updater' ) ),
                esc_html__( 'Open EG Forgejo Updater', 'eg-forgejo-updater' )
            ),
            'test'        => 'eg_forgejo_updater',
        ];

        if ( $problems ) {
            $items = '';
            foreach ( $problems as [ $name, $message ] ) {
                $items .= '<li>' . ( '' !== $name ? '<strong>' . esc_html( $name ) . '</strong>: ' : '' ) . esc_html( $message ) . '</li>';
            }
            $result['label']       = __( 'Some plugins updated from Forgejo need attention', 'eg-forgejo-updater' );
            $result['status']      = 'recommended';
            $result['description'] = '<p>' . esc_html__( 'These problems prevent updates or may make the next one fail.', 'eg-forgejo-updater' ) . '</p><ul>' . $items . '</ul>';
        }

        return $result;
    }

    /**
     * @return array<int, array{0: string, 1: string}> [ nome del plugin o '', cosa non va e cosa fare ].
     */
    private function get_problems(): array {
        $problems = [];
        $repos    = [];
        $direct   = $this->uses_direct_filesystem();

        foreach ( $this->updater->get_unreadable_headers() as $name ) {
            $problems[] = [ $name, __( 'The repository address in the plugin header cannot be read. Write it in full: https://git.example.com/owner/repo', 'eg-forgejo-updater' ) ];
        }

        foreach ( $this->get_installed() as $plugin_file => $config ) {
            $name = (string) ( $config['name'] ?? $plugin_file );
            $dir  = dirname( $plugin_file );

            // Cartella temporanea di WordPress: <pacchetto>-<6 caratteri>-<16 caratteri>.
            if ( preg_match( '/-[A-Za-z0-9]{6}-[A-Za-z0-9]{16}$/', $dir ) ) {
                /* translators: %s: plugin folder name. */
                $problems[] = [ $name, sprintf( __( 'An update installed this copy in the wrong folder (%s). Delete it and install the plugin again.', 'eg-forgejo-updater' ), $dir ) ];
            }

            if ( $direct && '.' !== $dir ) {
                $locked = $this->find_locked_folder( WP_PLUGIN_DIR . '/' . $dir );
                if ( null !== $locked ) {
                    /* translators: %s: folder path inside wp-content/plugins. */
                    $problems[] = [ $name, sprintf( __( 'WordPress cannot write to the folder %s, so an update would fail. Check the owner and the permissions.', 'eg-forgejo-updater' ), $dir . $locked ) ];
                }
                if ( is_dir( WP_CONTENT_DIR . '/upgrade-temp-backup/plugins/' . $dir ) ) {
                    /* translators: %s: folder path. */
                    $problems[] = [ $name, sprintf( __( 'An interrupted update left a backup copy in %s. Check that the plugin works, then delete the copy.', 'eg-forgejo-updater' ), 'wp-content/upgrade-temp-backup/plugins/' . $dir ) ];
                }
            }

            if ( 'delegated' === $this->updater->get_wporg_state( $plugin_file )['state'] ) {
                continue;
            }

            $repos[ strtolower( "{$config['base_url']}/{$config['owner']}/{$config['repo']}" ) ][] = $plugin_file;

            $message = $this->get_source_problem( $plugin_file, $config );
            if ( '' !== $message ) {
                $problems[] = [ $name, $message ];
            }
        }

        foreach ( $repos as $files ) {
            if ( count( $files ) > 1 ) {
                /* translators: %s: comma-separated list of plugin files. */
                $problems[] = [ '', sprintf( __( 'More than one copy is updated from the same repository: %s. Keep only one.', 'eg-forgejo-updater' ), implode( ', ', $files ) ) ];
            }
        }

        // Entro 10 minuti può essere un aggiornamento in corso; dopo WordPress ignora il file.
        $maintenance = ABSPATH . '.maintenance';
        if ( file_exists( $maintenance ) && time() - (int) filemtime( $maintenance ) > 10 * MINUTE_IN_SECONDS ) {
            $problems[] = [ '', __( 'An interrupted update left the .maintenance file in the WordPress folder. Delete it.', 'eg-forgejo-updater' ) ];
        }

        if ( EG_Forgejo_Updater_API::count_invalid_tokens() > 0 ) {
            /* translators: %s: PHP constant name. */
            $problems[] = [ '', sprintf( __( 'Some entries of %s in wp-config.php are not valid and are ignored.', 'eg-forgejo-updater' ), 'EG_FORGEJO_UPDATER_TOKENS' ) ];
        }

        return $problems;
    }

    /**
     * Problema dell'indirizzo, del token o della release, o '' se non ce ne sono.
     */
    private function get_source_problem( string $plugin_file, array $config ): string {
        $base_url = (string) ( $config['base_url'] ?? '' );
        if ( EG_Forgejo_Updater::is_insecure_url( $base_url ) ) {
            return __( 'The repository address in the plugin header starts with http://. Change it to https:// to receive updates.', 'eg-forgejo-updater' );
        }

        $cached = $this->get_cached( $plugin_file );

        if ( isset( $cached['_failed'] ) ) {
            $http  = (int) ( $cached['http'] ?? 0 );
            $token = null !== EG_Forgejo_Updater_API::token_for( $base_url );

            if ( 401 === $http || 403 === $http ) {
                return $token
                    /* translators: 1: HTTP status code, 2: PHP constant name. */
                    ? sprintf( __( 'Access token rejected (HTTP %1$d). Create a new one and update %2$s in wp-config.php.', 'eg-forgejo-updater' ), $http, 'EG_FORGEJO_UPDATER_TOKENS' )
                    /* translators: 1: HTTP status code, 2: PHP constant name. */
                    : sprintf( __( 'The instance asks for an access token (HTTP %1$d). Add one to %2$s in wp-config.php.', 'eg-forgejo-updater' ), $http, 'EG_FORGEJO_UPDATER_TOKENS' );
            }
            if ( 404 === $http ) {
                return __( 'Repository or main file not found (HTTP 404). Check the address in the plugin header. A private repository needs an access token that can read it.', 'eg-forgejo-updater' );
            }
        }

        if ( ! empty( $cached['file_version'] ) ) {
            /* translators: 1: version in the release tag, 2: version in the plugin file. */
            return sprintf( __( 'The release tag says %1$s, the plugin file says %2$s. Publish a release whose tag matches the Version header.', 'eg-forgejo-updater' ), $cached['version'], $cached['file_version'] );
        }

        return '';
    }

    /**
     * Sezione in Salute del sito → Informazioni. 'debug' è il testo, sempre in inglese,
     * del pulsante "Copia": finisce nei forum, quindi niente indirizzi dei repository.
     */
    public function add_info( array $info ): array {
        $tokens = array_keys( EG_Forgejo_Updater_API::get_tokens() );
        $fields = [
            'version' => [
                'label' => __( 'Version', 'eg-forgejo-updater' ),
                'value' => EG_FORGEJO_UPDATER_VERSION,
            ],
            'tokens'  => [
                'label'   => __( 'Instances with an access token', 'eg-forgejo-updater' ),
                'value'   => $tokens ? implode( ', ', $tokens ) : __( 'None', 'eg-forgejo-updater' ),
                'private' => true,
            ],
        ];

        foreach ( $this->get_installed() as $plugin_file => $config ) {
            [ $value, $debug ]      = $this->describe( $plugin_file, $config );
            $fields[ $plugin_file ] = [
                'label' => (string) ( $config['name'] ?? $plugin_file ),
                'value' => $value,
                'debug' => $debug,
            ];
        }

        foreach ( $this->updater->get_unreadable_headers() as $plugin_file => $name ) {
            $fields[ $plugin_file ] = [
                'label' => $name,
                'value' => __( 'Repository address not readable', 'eg-forgejo-updater' ),
                'debug' => 'Repository address not readable',
            ];
        }

        $info['eg-forgejo-updater'] = [
            'label'       => 'EG Forgejo Updater',
            'description' => __( 'Plugins updated from Forgejo, from the last check.', 'eg-forgejo-updater' ),
            'fields'      => $fields,
        ];

        return $info;
    }

    /**
     * Versione installata e stato di un plugin: [ testo tradotto, testo inglese ].
     */
    private function describe( string $plugin_file, array $config ): array {
        $installed = $this->updater->get_installed_version( $plugin_file );
        $cached    = $this->get_cached( $plugin_file );
        $remote    = (string) ( $cached['version'] ?? '' );

        if ( 'delegated' === $this->updater->get_wporg_state( $plugin_file )['state'] ) {
            $state = [ 'WordPress.org', 'WordPress.org' ];
        } elseif ( EG_Forgejo_Updater::is_insecure_url( (string) ( $config['base_url'] ?? '' ) ) ) {
            $state = [ __( 'No updates over http://', 'eg-forgejo-updater' ), 'No updates over http://' ];
        } elseif ( ! $cached ) {
            $state = [ __( 'Not checked yet', 'eg-forgejo-updater' ), 'Not checked yet' ];
        } elseif ( isset( $cached['_failed'] ) ) {
            $http  = (int) ( $cached['http'] ?? 0 );
            $state = $http
                /* translators: %d: HTTP status code. */
                ? [ sprintf( __( 'HTTP %d', 'eg-forgejo-updater' ), $http ), "HTTP {$http}" ]
                : [ __( 'Network error', 'eg-forgejo-updater' ), 'Network error' ];
        } elseif ( ! empty( $cached['file_version'] ) ) {
            $state = [ __( 'Tag and version differ', 'eg-forgejo-updater' ), "Tag and version differ ({$remote} / {$cached['file_version']})" ];
        } elseif ( version_compare( $remote, $installed, '>' ) ) {
            /* translators: %s: plugin version. */
            $state = [ sprintf( __( 'Update available: %s', 'eg-forgejo-updater' ), $remote ), "Update available: {$remote}" ];
        } elseif ( version_compare( $remote, $installed, '<' ) ) {
            /* translators: %s: plugin version. */
            $state = [ sprintf( __( 'Newer than the latest release (%s)', 'eg-forgejo-updater' ), $remote ), "Newer than the latest release ({$remote})" ];
        } else {
            $state = [ __( 'Up to date', 'eg-forgejo-updater' ), 'Up to date' ];
        }

        return [ "{$installed}: {$state[0]}", "{$installed}: {$state[1]}" ];
    }

    /**
     * Plugin gestiti che sono davvero installati.
     */
    private function get_installed(): array {
        return array_filter(
            $this->updater->get_managed_plugins(),
            static fn( string $plugin_file ): bool => file_exists( WP_PLUGIN_DIR . '/' . $plugin_file ),
            ARRAY_FILTER_USE_KEY
        );
    }

    private function get_cached( string $plugin_file ): array {
        $cached = get_transient( EG_Forgejo_Updater::TRANSIENT_PREFIX . md5( $plugin_file ) );
        return is_array( $cached ) ? $cached : [];
    }

    /**
     * Con FTP o SSH WordPress scrive con un altro utente: i permessi di PHP non dicono nulla.
     */
    private function uses_direct_filesystem(): bool {
        if ( ! function_exists( 'get_filesystem_method' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        return 'direct' === get_filesystem_method();
    }

    /**
     * Prima cartella del plugin in cui WordPress non può scrivere. Per sostituire i file
     * conta il permesso sulle cartelle, sottocartelle comprese (es. un .git rimasto).
     *
     * @return string|null Percorso relativo ('' per la cartella del plugin), null se vanno tutte bene.
     */
    private function find_locked_folder( string $dir ): ?string {
        $queue = [ '' ];

        while ( $queue ) {
            $path = array_shift( $queue );
            if ( ! wp_is_writable( $dir . $path ) ) {
                return $path;
            }
            foreach ( scandir( $dir . $path ) ?: [] as $name ) {
                $child = $path . '/' . $name;
                if ( '.' !== $name && '..' !== $name && is_dir( $dir . $child ) && ! is_link( $dir . $child ) ) {
                    $queue[] = $child;
                }
            }
        }

        return null;
    }
}
