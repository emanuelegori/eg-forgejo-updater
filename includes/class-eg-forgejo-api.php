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
     * Recupera l'ultima versione di un repo da Forgejo.
     * Prova prima l'endpoint /releases/latest.
     * Se restituisce 404 (nessuna release formale) usa i tag come fallback.
     */
    public function get_latest_version( string $base_url, string $owner, string $repo ): ?array {
        if ( empty( $base_url ) ) {
            return null;
        }

        $result = $this->get_latest_release( $base_url, $owner, $repo );

        if ( $result ) {
            return $result;
        }

        return $this->get_latest_tag( $base_url, $owner, $repo );
    }

    /**
     * Recupera l'ultima release formale di un repo da Forgejo.
     * Preferisce il primo asset della release (zip caricato manualmente)
     * rispetto allo zipball automatico del sorgente.
     */
    private function get_latest_release( string $base_url, string $owner, string $repo ): ?array {
        $url      = "{$base_url}/api/v1/repos/{$owner}/{$repo}/releases/latest";
        $response = $this->api_get( $url );

        if ( ! $response ) {
            return null;
        }

        if ( empty( $response['tag_name'] ) ) {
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
     * Fallback: recupera il tag piu recente per versione semantica.
     * Usato quando il repo non ha release formali ma solo tag (compatibilita Git Updater).
     */
    private function get_latest_tag( string $base_url, string $owner, string $repo ): ?array {
        $url      = "{$base_url}/api/v1/repos/{$owner}/{$repo}/tags?limit=50";
        $response = $this->api_get( $url );

        if ( ! $response || ! is_array( $response ) ) {
            return null;
        }

        $best     = null;
        $best_ver = '0.0.0';

        foreach ( $response as $tag ) {
            if ( empty( $tag['name'] ) ) {
                continue;
            }
            $ver = ltrim( $tag['name'], 'v' );
            if ( version_compare( $ver, $best_ver, '>' ) ) {
                $best_ver = $ver;
                $best     = $tag;
            }
        }

        if ( ! $best ) {
            return null;
        }

        return [
            'version'      => $best_ver,
            'download_url' => "{$base_url}/{$owner}/{$repo}/archive/{$best['name']}.zip",
            'details_url'  => "{$base_url}/{$owner}/{$repo}/releases/tag/{$best['name']}",
            'changelog'    => '',
        ];
    }

    /**
     * Esegue una richiesta GET autenticata all'API Forgejo.
     */
    private function api_get( string $url ): ?array {
        $args = [
            'timeout' => 10,
            'headers' => [
                'Accept' => 'application/json',
            ],
        ];

        if ( $this->token ) {
            $args['headers']['Authorization'] = 'token ' . $this->token;
        }

        $response = wp_remote_get( $url, $args );

        if ( is_wp_error( $response ) ) {
            error_log( "[EG Forgejo Updater] Errore API: " . $response->get_error_message() . " ({$url})" );
            return null;
        }

        $status_code = wp_remote_retrieve_response_code( $response );
        if ( $status_code !== 200 ) {
            return null;
        }

        return json_decode( wp_remote_retrieve_body( $response ), true );
    }

    public function has_token(): bool {
        return ! empty( $this->token );
    }

    public function get_token(): ?string {
        return $this->token;
    }
}
