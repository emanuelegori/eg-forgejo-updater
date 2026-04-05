<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EG_Forgejo_API {

    private ?string $token;

    public function __construct() {
        $this->token = defined( 'FORGEJO_ACCESS_TOKEN' ) ? FORGEJO_ACCESS_TOKEN : null;
    }

    /**
     * Recupera la versione remota di un plugin leggendo il file PHP principale
     * dal branch primario del repo (come fa Git Updater).
     *
     * Flusso:
     * 1. Scarica il contenuto del file PHP principale dal repo
     * 2. Parsa l'header Version: dal sorgente remoto
     * 3. Restituisce versione e URL di download del branch
     *
     * Fallback: se presente una release formale con asset, la preferisce.
     */
    public function get_latest_version( string $base_url, string $owner, string $repo, string $branch, string $remote_file ): ?array {
        if ( empty( $base_url ) ) {
            return null;
        }

        // Prima prova se c'e una release formale (ha changelog e asset ZIP puliti).
        $release = $this->get_latest_release( $base_url, $owner, $repo );
        if ( $release ) {
            return $release;
        }

        // Fallback: legge la versione dal file sorgente sul branch (metodo Git Updater).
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
            error_log( "[EG Forgejo Updater] Header Version: non trovato in {$owner}/{$repo}/{$remote_file}" );
            return null;
        }

        return [
            'version'      => $version,
            'download_url' => "{$base_url}/{$owner}/{$repo}/archive/{$branch}.zip",
            'details_url'  => "{$base_url}/{$owner}/{$repo}",
            'changelog'    => '',
        ];
    }

    /**
     * Recupera l'ultima release formale di un repo da Forgejo (se esiste).
     */
    private function get_latest_release( string $base_url, string $owner, string $repo ): ?array {
        $url      = "{$base_url}/api/v1/repos/{$owner}/{$repo}/releases/latest";
        $response = $this->api_get_json( $url );

        if ( ! $response || empty( $response['tag_name'] ) ) {
            return null;
        }

        $download_url = $response['zipball_url'] ?? '';
        if ( ! empty( $response['assets'] ) && ! empty( $response['assets'][0]['browser_download_url'] ) ) {
            $download_url = $response['assets'][0]['browser_download_url'];
        }

        return [
            'version'      => ltrim( $response['tag_name'], 'v' ),
            'download_url' => $download_url,
            'details_url'  => $response['html_url'] ?? '',
            'changelog'    => $response['body'] ?? '',
        ];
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
     * Esegue una richiesta GET e restituisce il JSON decodificato.
     */
    private function api_get_json( string $url ): ?array {
        $args     = $this->build_request_args( 'application/json' );
        $response = wp_remote_get( $url, $args );

        if ( is_wp_error( $response ) ) {
            error_log( "[EG Forgejo Updater] Errore API: " . $response->get_error_message() . " ({$url})" );
            return null;
        }

        if ( wp_remote_retrieve_response_code( $response ) !== 200 ) {
            return null;
        }

        return json_decode( wp_remote_retrieve_body( $response ), true );
    }

    /**
     * Esegue una richiesta GET e restituisce il contenuto raw (testo).
     */
    private function api_get_raw( string $url ): ?string {
        $args     = $this->build_request_args( 'text/plain' );
        $response = wp_remote_get( $url, $args );

        if ( is_wp_error( $response ) ) {
            error_log( "[EG Forgejo Updater] Errore API: " . $response->get_error_message() . " ({$url})" );
            return null;
        }

        $status_code = wp_remote_retrieve_response_code( $response );
        if ( $status_code !== 200 ) {
            error_log( "[EG Forgejo Updater] API ha risposto con HTTP {$status_code} ({$url})" );
            return null;
        }

        return wp_remote_retrieve_body( $response );
    }

    /**
     * Costruisce gli argomenti per wp_remote_get con autenticazione.
     */
    private function build_request_args( string $accept ): array {
        $args = [
            'timeout' => 10,
            'headers' => [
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
