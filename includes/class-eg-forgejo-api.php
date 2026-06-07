<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EG_Forgejo_API {

    private ?string $token;

    /**
     * HTTP status code of the most recent api_get_raw() call.
     *
     * 0 when the request failed before reaching the server (network error,
     * timeout). Read by the updater to surface 404 vs 5xx in the admin UI.
     */
    private int $last_status_code = 0;

    public function __construct() {
        $this->token = defined( 'FORGEJO_ACCESS_TOKEN' ) ? FORGEJO_ACCESS_TOKEN : null;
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
     * Recupera la versione remota di un plugin leggendo il file PHP principale
     * dal branch primario del repo (come fa Git Updater).
     *
     * Flusso:
     * 1. Scarica il contenuto del file PHP principale dal repo
     * 2. Parsa l'header Version: dal sorgente remoto
     * 3. Restituisce versione e URL di download del branch
     */
    public function get_latest_version( string $base_url, string $owner, string $repo, string $branch, string $remote_file ): ?array {
        if ( empty( $base_url ) ) {
            return null;
        }

        // Legge la versione dal file sorgente sul branch (metodo Git Updater).
        // Una sola chiamata API per plugin.
        return $this->get_version_from_branch( $base_url, $owner, $repo, $branch, $remote_file );
    }

    /**
     * Legge il file PHP principale dal branch e ne estrae la versione.
     * Questo e il metodo usato da Git Updater per determinare la versione remota.
     */
    private function get_version_from_branch( string $base_url, string $owner, string $repo, string $branch, string $remote_file ): ?array {
        $url      = "{$base_url}/api/v1/repos/{$owner}/{$repo}/raw/{$remote_file}?ref={$branch}";
        $response = $this->api_get_raw( $url );

        if ( ! $response ) {
            return null;
        }

        // Parsa l'header "Version:" dal contenuto PHP remoto.
        $version = $this->parse_version_header( $response );

        if ( ! $version ) {
            $this->log_debug( "[EG Forgejo Updater] Header Version: non trovato in {$owner}/{$repo}/{$remote_file}" );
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
            $version = trim( $m[1] );
            return $version !== '' ? $version : null;
        }

        return null;
    }

    /**
     * Legge readme.txt dal repo e ne estrae sezioni e metadata.
     * Formato standard WordPress: https://developer.wordpress.org/plugins/wordpress-org/how-your-readme-txt-works/
     */
    private function get_readme( string $base_url, string $owner, string $repo, string $branch ): array {
        $url     = "{$base_url}/api/v1/repos/{$owner}/{$repo}/raw/readme.txt?ref={$branch}";
        $content = $this->api_get_raw( $url );

        if ( ! $content ) {
            return [];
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
     * `$this->last_status_code` viene aggiornato con il codice dell'ultimo
     * tentativo, così il chiamante può distinguere 404 da 5xx via
     * `get_last_status_code()` anche quando questa funzione ritorna null.
     */
    private function api_get_raw( string $url ): ?string {
        $args            = $this->build_request_args( 'text/plain' );
        $max_attempts    = 3;
        $backoff_base_us = 250000; // 250 ms × $attempt → 250 / 500 ms tra tentativi

        $this->last_status_code = 0;

        for ( $attempt = 1; $attempt <= $max_attempts; $attempt++ ) {
            $response = wp_remote_get( $url, $args );

            if ( is_wp_error( $response ) ) {
                $this->last_status_code = 0;
                $this->log_debug( "[EG Forgejo Updater] Errore rete (tentativo {$attempt}/{$max_attempts}): " . $response->get_error_message() . " ({$url})" );
                if ( $attempt < $max_attempts ) {
                    usleep( $backoff_base_us * $attempt );
                    continue;
                }
                return null;
            }

            $status_code            = (int) wp_remote_retrieve_response_code( $response );
            $this->last_status_code = $status_code;

            if ( 200 === $status_code ) {
                return wp_remote_retrieve_body( $response );
            }

            // 5xx: transitorio, ritenta con backoff.
            if ( $status_code >= 500 && $attempt < $max_attempts ) {
                $this->log_debug( "[EG Forgejo Updater] HTTP {$status_code} (tentativo {$attempt}/{$max_attempts}, retry) ({$url})" );
                usleep( $backoff_base_us * $attempt );
                continue;
            }

            // 4xx o ultimo tentativo: non ritentare.
            $this->log_debug( "[EG Forgejo Updater] API ha risposto con HTTP {$status_code} ({$url})" );
            return null;
        }

        return null;
    }

    /**
     * Costruisce gli argomenti per wp_remote_get con autenticazione.
     */
    private function build_request_args( string $accept ): array {
        $args = [
            'timeout'     => 10,
            'redirection' => 0,
            'headers'     => [
                'Accept' => $accept,
            ],
        ];

        if ( $this->token ) {
            $args['headers']['Authorization'] = 'token ' . $this->token;
        }

        return $args;
    }

    public function has_token(): bool {
        return ! empty( $this->token );
    }

    public function get_token(): ?string {
        return $this->token;
    }
}
