<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EG_Forgejo_Updater_API {

    const DOWN_PREFIX  = 'eg_forgejo_updater_down_';
    const DOWN_TTL     = 300; // 5 minuti senza altre richieste a un'istanza che non risponde
    const READ_TIMEOUT = 5;   // secondi, per le richieste fatte durante il caricamento delle pagine

    /**
     * Mappa istanza → token, letta da EG_FORGEJO_UPDATER_TOKENS in wp-config.php.
     * Chiavi normalizzate in "https://host[:porta]". Null finché non letta.
     */
    private static ?array $tokens = null;

    /**
     * HTTP status code of the most recent api_get_raw() call.
     *
     * 0 when the request failed before reaching the server (network error,
     * timeout). Read by the updater to surface 404 vs 5xx in the admin UI.
     */
    private int $last_status_code = 0;

    /**
     * Legge la mappa dei token da wp-config.php:
     *
     *     define( 'EG_FORGEJO_UPDATER_TOKENS', array(
     *         'https://git.example.com' => 'token',
     *     ) );
     *
     * Valgono solo le chiavi https con un host; percorso, maiuscole e slash finale
     * vengono ignorati. Le voci non valide si scartano (il pannello le conta).
     *
     * @return array<string, string> Origine normalizzata => token.
     */
    public static function get_tokens(): array {
        if ( null !== self::$tokens ) {
            return self::$tokens;
        }

        self::$tokens = [];
        $map          = defined( 'EG_FORGEJO_UPDATER_TOKENS' ) ? constant( 'EG_FORGEJO_UPDATER_TOKENS' ) : [];

        foreach ( is_array( $map ) ? $map : [] as $instance => $token ) {
            $origin = self::origin( (string) $instance );
            if ( '' !== $origin && is_string( $token ) && '' !== trim( $token ) ) {
                self::$tokens[ $origin ] = trim( $token );
            }
        }

        return self::$tokens;
    }

    /**
     * Numero di voci della mappa scartate perché non valide.
     */
    public static function count_invalid_tokens(): int {
        $map = defined( 'EG_FORGEJO_UPDATER_TOKENS' ) ? constant( 'EG_FORGEJO_UPDATER_TOKENS' ) : [];

        return is_array( $map ) ? count( $map ) - count( self::get_tokens() ) : 1;
    }

    /**
     * Origine "https://host[:porta]" di un URL, oppure '' se non è https.
     * Il token non viaggia mai in chiaro: un'istanza http non ne riceve.
     */
    public static function origin( string $url ): string {
        $parts = wp_parse_url( trim( $url ) );

        if ( empty( $parts['host'] ) || 'https' !== strtolower( $parts['scheme'] ?? '' ) ) {
            return '';
        }

        $port = isset( $parts['port'] ) && 443 !== (int) $parts['port'] ? ':' . (int) $parts['port'] : '';

        return 'https://' . strtolower( $parts['host'] ) . $port;
    }

    /**
     * Token dell'istanza a cui punta l'URL, o null. Confronto esatto di schema,
     * host e porta: un token non parte mai verso un'istanza diversa dalla sua.
     */
    public static function token_for( string $url ): ?string {
        $origin = self::origin( $url );

        return '' !== $origin ? ( self::get_tokens()[ $origin ] ?? null ) : null;
    }

    public function get_last_status_code(): int {
        return $this->last_status_code;
    }

    private function log_debug( string $message ): void {
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }
    }

    /**
     * Recupera la versione remota di un plugin e il pacchetto da installare.
     *
     * Flusso:
     * 1. Ultima release del repo: versione dal tag, pacchetto = primo .zip allegato
     *    (ripiego: archivio del tag), readme.txt letto dal tag. Tutti i siti
     *    ricevono gli stessi file, anche se nel frattempo il branch è andato avanti.
     * 2. Repo senza release (HTTP 404): versione dall'header del file principale
     *    sul branch e zip del branch, come fino alla 2.12.0.
     *
     * La chiave 'source' ('release' | 'branch') dice quale dei due ha risposto.
     * 'file_version' c'è solo se il file nella release ha una versione diversa dal tag:
     * WordPress riproporrebbe quell'aggiornamento all'infinito.
     * 'incomplete' c'è solo se un errore temporaneo ha impedito di leggere uno dei file.
     *
     * @param string $branch    Branch primario dell'header, '' per quello predefinito del repo.
     * @param string $installed Versione installata: se coincide col tag, il file non serve leggerlo.
     */
    public function get_latest_version( string $base_url, string $owner, string $repo, string $branch, string $remote_file, string $installed = '' ): ?array {
        if ( empty( $base_url ) ) {
            return null;
        }

        $release = $this->get_latest_release( $base_url, $owner, $repo );

        // Errore diverso da 404 (token, 5xx, rete): niente ripiego, lo stato resta in last_status_code.
        if ( false === $release ) {
            return null;
        }

        if ( null === $release ) {
            if ( '' === $branch ) {
                $branch = $this->get_default_branch( $base_url, $owner, $repo );
                if ( null === $branch ) {
                    return null;
                }
            }

            $result = $this->get_version_from_branch( $base_url, $owner, $repo, $branch, $remote_file );

            return $result ? array_merge( $result, [ 'source' => 'branch' ] ) : null;
        }

        $extra = [];
        if ( '' === $installed || 0 !== version_compare( $release['version'], $installed ) ) {
            $content = $this->api_get_raw( $this->raw_url( $base_url, $owner, $repo, $remote_file, $release['tag'] ) );
            $version = $content ? $this->parse_version_header( $content ) : null;

            if ( $version && 0 !== version_compare( $version, $release['version'] ) ) {
                $extra['file_version'] = $version;
            } elseif ( null === $content && $this->is_temporary_error() ) {
                $extra['incomplete'] = true;
            }
        }

        $readme = $this->get_readme( $base_url, $owner, $repo, $release['tag'] );

        return array_merge( $readme, $extra, [
            'version'      => $release['version'],
            'download_url' => $release['download_url'],
            'details_url'  => "{$base_url}/{$owner}/{$repo}",
            'source'       => 'release',
        ] );
    }

    /**
     * Ultima release pubblicata del repo (bozze e prerelease escluse da Forgejo).
     *
     * @return array|null|false Array con tag, version e download_url; null se il repo
     *                          non ha release (HTTP 404); false per ogni altro errore.
     */
    public function get_latest_release( string $base_url, string $owner, string $repo ) {
        $url  = "{$base_url}/api/v1/repos/{$owner}/{$repo}/releases/latest";
        $body = $this->api_get_raw( $url, 'application/json' );

        if ( ! $body ) {
            return 404 === $this->last_status_code ? null : false;
        }

        $data = json_decode( $body, true );
        $tag  = is_array( $data ) && is_string( $data['tag_name'] ?? null ) ? trim( $data['tag_name'] ) : '';

        // Il tag nasce dall'header Version: (CI) e finisce in un URL: solo caratteri da versione.
        if ( ! preg_match( '/^[vV]?([0-9][0-9A-Za-z.+\-]*)$/', $tag, $m ) ) {
            $this->log_debug( "[EG Forgejo Updater] Release tag not usable as a version in {$owner}/{$repo}: '{$tag}'" );
            return false;
        }

        // Primo .zip allegato, purché servito dalla stessa istanza (il token va solo lì).
        $download_url = '';
        foreach ( (array) ( $data['assets'] ?? [] ) as $asset ) {
            $name = (string) ( $asset['name'] ?? '' );
            $link = (string) ( $asset['browser_download_url'] ?? '' );
            if ( '.zip' === strtolower( substr( $name, -4 ) ) && str_starts_with( $link, $base_url . '/' ) ) {
                $download_url = $link;
                break;
            }
        }

        if ( '' === $download_url ) {
            $download_url = "{$base_url}/{$owner}/{$repo}/archive/" . rawurlencode( $tag ) . '.zip';
        }

        return [
            'tag'          => $tag,
            'version'      => $m[1],
            'download_url' => $download_url,
        ];
    }

    /**
     * Branch predefinito del repo, o null se non si riesce a leggerlo
     * (il motivo resta in last_status_code).
     */
    private function get_default_branch( string $base_url, string $owner, string $repo ): ?string {
        $body = $this->api_get_raw( "{$base_url}/api/v1/repos/{$owner}/{$repo}", 'application/json' );
        if ( null === $body ) {
            return null;
        }

        $data   = json_decode( $body, true );
        $branch = is_array( $data ) && is_string( $data['default_branch'] ?? null ) ? $data['default_branch'] : '';

        return self::is_valid_branch( $branch ) ? $branch : 'main';
    }

    /**
     * Nome di branch ammesso: finisce in un URL, quindi niente path traversal (../)
     * né caratteri fuori da quelli consueti.
     */
    public static function is_valid_branch( string $branch ): bool {
        return 1 === preg_match( '/^[A-Za-z0-9._\-]+(?:\/[A-Za-z0-9._\-]+)*$/', $branch ) && ! str_contains( $branch, '..' );
    }

    private function raw_url( string $base_url, string $owner, string $repo, string $file, string $ref ): string {
        return "{$base_url}/api/v1/repos/{$owner}/{$repo}/raw/" . rawurlencode( $file ) . '?ref=' . rawurlencode( $ref );
    }

    /**
     * L'ultima richiesta è fallita per un motivo che può passare da solo (rete, 429, 5xx)?
     */
    private function is_temporary_error(): bool {
        return 0 === $this->last_status_code || 429 === $this->last_status_code || $this->last_status_code >= 500;
    }

    /**
     * Legge il file PHP principale dal branch e ne estrae la versione.
     * Questo e il metodo usato da Git Updater per determinare la versione remota.
     */
    private function get_version_from_branch( string $base_url, string $owner, string $repo, string $branch, string $remote_file ): ?array {
        $response = $this->api_get_raw( $this->raw_url( $base_url, $owner, $repo, $remote_file, $branch ) );

        if ( ! $response ) {
            return null;
        }

        // Parsa l'header "Version:" dal contenuto PHP remoto.
        $version = $this->parse_version_header( $response );

        if ( ! $version ) {
            $this->log_debug( "[EG Forgejo Updater] Version header not found in {$owner}/{$repo}/{$remote_file}" );
            return null;
        }

        // Legge readme.txt dal repo per changelog, descrizione, sezioni e metadata.
        $readme = $this->get_readme( $base_url, $owner, $repo, $branch );

        return array_merge( $readme, [
            'version'      => $version,
            'download_url' => "{$base_url}/{$owner}/{$repo}/archive/{$branch}.zip",
            'details_url'  => "{$base_url}/{$owner}/{$repo}",
        ] );
    }

    /**
     * Estrae il valore dell'header "Version:" dal contenuto di un file PHP.
     */
    private function parse_version_header( string $content ): ?string {
        // Cerca solo nei primi 8KB (come fa WordPress).
        $header_area = substr( $content, 0, 8192 );

        if ( preg_match( '/^[\s*]*Version:\s*(.+)$/mi', $header_area, $m ) ) {
            // Come get_file_data(): toglie anche la chiusura del commento sulla stessa riga.
            $version = trim( (string) preg_replace( '/\s*(?:\*\/|\?>).*/', '', $m[1] ) );
            return $version !== '' ? $version : null;
        }

        return null;
    }

    /**
     * Legge readme.txt dal repo e ne estrae sezioni e metadata.
     * Formato standard WordPress: https://developer.wordpress.org/plugins/wordpress-org/how-your-readme-txt-works/
     */
    private function get_readme( string $base_url, string $owner, string $repo, string $ref ): array {
        $content = $this->api_get_raw( $this->raw_url( $base_url, $owner, $repo, 'readme.txt', $ref ) );

        if ( ! $content ) {
            // Un readme.txt che non c'è (404) è una risposta valida, un errore temporaneo no.
            return null === $content && $this->is_temporary_error() ? [ 'incomplete' => true ] : [];
        }

        return $this->parse_readme( $content );
    }

    /**
     * Parsa il contenuto di un readme.txt in formato WordPress o Markdown.
     * Rileva automaticamente il formato e estrae sezioni e metadata.
     */
    private function parse_readme( string $content ): array {
        $result = [];

        // Estrae metadata dagli header (funziona per entrambi i formati).
        if ( preg_match( '/^Requires at least:\s*(.+)$/mi', $content, $m ) ) {
            $result['requires'] = trim( $m[1] );
        }
        if ( preg_match( '/^Tested up to:\s*(.+)$/mi', $content, $m ) ) {
            $result['tested'] = trim( $m[1] );
        }
        if ( preg_match( '/^Requires PHP:\s*(.+)$/mi', $content, $m ) ) {
            $result['requires_php'] = trim( $m[1] );
        }

        // Rileva formato: WordPress (== Sezione ==) o Markdown (## Sezione).
        $is_markdown = ! preg_match( '/^==\s+\w/m', $content ) && preg_match( '/^##\s+\w/m', $content );

        if ( $is_markdown ) {
            $section_pattern = '/^##\s+(.+)$/m';
        } else {
            $section_pattern = '/^==\s+(.+?)\s+==/m';
        }

        // Estrae short description (prima riga di testo prima della prima sezione).
        if ( preg_match( $section_pattern, $content, $m, PREG_OFFSET_CAPTURE ) ) {
            $header_block = substr( $content, 0, $m[0][1] );
            $lines = explode( "\n", $header_block );
            foreach ( $lines as $line ) {
                $line = trim( $line );
                if ( $line === '' || preg_match( '/^[=#]/', $line ) || preg_match( '/^[A-Za-z ]+:/', $line ) ) {
                    continue;
                }
                $result['short_description'] = $line;
                break;
            }
        }

        // Estrae tutte le sezioni.
        $parts = preg_split( $section_pattern, $content, -1, PREG_SPLIT_DELIM_CAPTURE );

        // Mappa nomi sezione → chiave nell'array (nomi noti usano chiavi brevi).
        $known_sections = [
            'description'                => 'description',
            'changelog'                  => 'changelog',
            'installation'               => 'installation',
            'frequently asked questions'  => 'faq',
            'upgrade notice'             => 'upgrade_notice',
            'screenshots'                => 'screenshots',
            'privacy policy'             => 'privacy_policy',
            'credits'                    => 'credits',
            'support'                    => 'support',
            'links'                      => 'links',
            'translations'               => 'translations',
            'donations'                  => 'donations',
        ];

        $result['sections'] = [];

        for ( $i = 1; $i < count( $parts ) - 1; $i += 2 ) {
            $section_name = strtolower( trim( $parts[ $i ] ) );
            $section_body = trim( $parts[ $i + 1 ] );

            $key = $known_sections[ $section_name ] ?? sanitize_title( $section_name );
            $html = $is_markdown
                ? $this->markdown_to_html( $section_body )
                : $this->readme_to_html( $section_body );

            $result['sections'][ $key ] = $html;
        }

        return $result;
    }

    /**
     * Converte il markup readme.txt di WordPress in HTML basilare.
     */
    private function readme_to_html( string $text ): string {
        // = Titolo = → <h4>
        $text = preg_replace_callback( '/^=\s+(.+?)\s+=/m', function ( $m ) {
            return '<h4>' . esc_html( $m[1] ) . '</h4>';
        }, $text );

        // Righe che iniziano con 1. 2. → lista ordinata.
        $text = preg_replace_callback( '/((?:^\d+\.\s+.+$\n?)+)/m', function ( $match ) {
            $items = preg_replace_callback( '/^\d+\.\s+(.+)$/m', function ( $m ) {
                return '<li>' . esc_html( $m[1] ) . '</li>';
            }, trim( $match[1] ) );
            return '<ol>' . $items . '</ol>';
        }, $text );

        // Righe che iniziano con * → lista.
        $text = preg_replace_callback( '/((?:^\*\s+.+$\n?)+)/m', function ( $match ) {
            $items = preg_replace_callback( '/^\*\s+(.+)$/m', function ( $m ) {
                return '<li>' . esc_html( $m[1] ) . '</li>';
            }, trim( $match[1] ) );
            return '<ul>' . $items . '</ul>';
        }, $text );

        // **grassetto** → <strong>.
        $text = preg_replace_callback( '/\*\*(.+?)\*\*/', function ( $m ) {
            return '<strong>' . esc_html( $m[1] ) . '</strong>';
        }, $text );

        // ![alt](url) → <img> (prima dei link per evitare conflitti col regex).
        $text = preg_replace_callback( '/!\[([^\]]*)\]\(([^)]+)\)/', function ( $m ) {
            return '<img src="' . esc_url( $m[2] ) . '" alt="' . esc_attr( $m[1] ) . '" style="max-width:560px;width:100%;height:auto;display:block;margin:8px 0;">';
        }, $text );

        // Backtick inline → <code>.
        $text = preg_replace_callback( '/`([^`]+)`/', function ( $m ) {
            return '<code>' . esc_html( $m[1] ) . '</code>';
        }, $text );

        // Paragrafi (doppio a capo).
        $text = preg_replace( '/\n{2,}/', '</p><p>', trim( $text ) );
        $text = '<p>' . $text . '</p>';

        // Singolo a capo → <br>.
        $text = preg_replace( '/(?<![>])\n(?![<])/', '<br>', $text );

        return $text;
    }

    /**
     * Converte Markdown basilare in HTML.
     */
    private function markdown_to_html( string $text ): string {
        // ### Titolo → <h4>, #### Titolo → <h5>
        $text = preg_replace_callback( '/^####\s+(.+)$/m', function ( $m ) {
            return '<h5>' . esc_html( $m[1] ) . '</h5>';
        }, $text );
        $text = preg_replace_callback( '/^###\s+(.+)$/m', function ( $m ) {
            return '<h4>' . esc_html( $m[1] ) . '</h4>';
        }, $text );

        // **grassetto**
        $text = preg_replace_callback( '/\*\*(.+?)\*\*/', function ( $m ) {
            return '<strong>' . esc_html( $m[1] ) . '</strong>';
        }, $text );

        // Righe che iniziano con * o - → lista.
        $text = preg_replace_callback( '/((?:^[*-]\s+.+$\n?)+)/m', function ( $match ) {
            $items = preg_replace_callback( '/^[*-]\s+(.+)$/m', function ( $m ) {
                return '<li>' . esc_html( $m[1] ) . '</li>';
            }, trim( $match[1] ) );
            return '<ul>' . $items . '</ul>';
        }, $text );

        // Righe che iniziano con 1. 2. → lista ordinata.
        $text = preg_replace_callback( '/((?:^\d+\.\s+.+$\n?)+)/m', function ( $match ) {
            $items = preg_replace_callback( '/^\d+\.\s+(.+)$/m', function ( $m ) {
                return '<li>' . esc_html( $m[1] ) . '</li>';
            }, trim( $match[1] ) );
            return '<ol>' . $items . '</ol>';
        }, $text );

        // Backtick inline → <code>.
        $text = preg_replace_callback( '/`([^`]+)`/', function ( $m ) {
            return '<code>' . esc_html( $m[1] ) . '</code>';
        }, $text );

        // Blocchi di codice indentati (4 spazi).
        $text = preg_replace_callback( '/((?:^    .+$\n?)+)/m', function ( $match ) {
            $code = preg_replace( '/^    /m', '', trim( $match[1] ) );
            return '<pre><code>' . esc_html( $code ) . '</code></pre>';
        }, $text );

        // ![alt](url) → <img> (prima dei link per evitare conflitti col regex).
        $text = preg_replace_callback( '/!\[([^\]]*)\]\(([^)]+)\)/', function ( $m ) {
            return '<img src="' . esc_url( $m[2] ) . '" alt="' . esc_attr( $m[1] ) . '" style="max-width:560px;width:100%;height:auto;display:block;margin:8px 0;">';
        }, $text );

        // [testo](url) → link.
        $text = preg_replace_callback( '/\[([^\]]+)\]\(([^)]+)\)/', function ( $m ) {
            return '<a href="' . esc_url( $m[2] ) . '">' . esc_html( $m[1] ) . '</a>';
        }, $text );

        // Paragrafi (doppio a capo).
        $text = preg_replace( '/\n{2,}/', '</p><p>', trim( $text ) );
        $text = '<p>' . $text . '</p>';

        // Singolo a capo → <br>.
        $text = preg_replace( '/(?<![>])\n(?![<])/', '<br>', $text );

        return $text;
    }

    /**
     * Esegue una richiesta GET e restituisce il contenuto raw (testo).
     *
     * Retry automatico fino a 3 tentativi sui 5xx (sovraccarichi transitori
     * del reverse proxy / pool saturo). Sui 4xx (es. 404 file non trovato,
     * 401/403 token rifiutato) si ferma al primo tentativo: sono errori di
     * configurazione, non rumore di rete.
     *
     * Se l'istanza non risponde (timeout, DNS) non si ritenta, e per 5 minuti non le si
     * fanno altre richieste: ognuna terrebbe ferma la pagina fino al timeout.
     *
     * `$this->last_status_code` viene aggiornato con il codice dell'ultimo
     * tentativo, così il chiamante può distinguere 404 da 5xx via
     * `get_last_status_code()` anche quando questa funzione ritorna null.
     */
    private function api_get_raw( string $url, string $accept = 'text/plain' ): ?string {
        $args            = [ 'timeout' => self::READ_TIMEOUT ] + self::request_args( $url, $accept );
        $down_key        = self::down_key( $url );
        $max_attempts    = 3;
        $backoff_base_us = 250000; // 250 ms × $attempt → 250 / 500 ms tra tentativi

        $this->last_status_code = 0;

        if ( get_transient( $down_key ) ) {
            return null;
        }

        for ( $attempt = 1; $attempt <= $max_attempts; $attempt++ ) {
            $response = wp_remote_get( $url, $args );

            if ( is_wp_error( $response ) ) {
                $this->last_status_code = 0;
                $this->log_debug( '[EG Forgejo Updater] Network error: ' . $response->get_error_message() . " ({$url})" );
                set_transient( $down_key, 1, self::DOWN_TTL );
                return null;
            }

            $status_code            = (int) wp_remote_retrieve_response_code( $response );
            $this->last_status_code = $status_code;

            if ( 200 === $status_code ) {
                return wp_remote_retrieve_body( $response );
            }

            // 5xx: transitorio, ritenta con backoff.
            if ( $status_code >= 500 && $attempt < $max_attempts ) {
                $this->log_debug( "[EG Forgejo Updater] HTTP {$status_code} (attempt {$attempt}/{$max_attempts}, retrying) ({$url})" );
                usleep( $backoff_base_us * $attempt );
                continue;
            }

            // 4xx o ultimo tentativo: non ritentare.
            $this->log_debug( "[EG Forgejo Updater] API responded with HTTP {$status_code} ({$url})" );
            return null;
        }

        return null;
    }

    private static function down_key( string $url ): string {
        $parts = wp_parse_url( $url );
        return self::DOWN_PREFIX . md5( strtolower( ( $parts['host'] ?? '' ) . ':' . ( $parts['port'] ?? '' ) ) );
    }

    /**
     * Dimentica che un'istanza non rispondeva: per i controlli chiesti dall'utente.
     */
    public static function clear_down( string $base_url ): void {
        delete_transient( self::down_key( $base_url ) );
    }

    /**
     * Argomenti per wp_remote_get verso un'istanza Forgejo: il token è quello
     * dell'istanza dell'URL, se la mappa ne ha uno. Niente redirect, così il
     * token non segue la richiesta verso un altro host.
     */
    public static function request_args( string $url, string $accept = 'application/json' ): array {
        $args = [
            'timeout'     => 10,
            'redirection' => 0,
            'headers'     => [
                'Accept' => $accept,
            ],
        ];

        $token = self::token_for( $url );
        if ( null !== $token ) {
            $args['headers']['Authorization'] = 'token ' . $token;
        }

        return $args;
    }
}
