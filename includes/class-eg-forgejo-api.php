<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EG_Forgejo_API {

    private string $base_url;
    private ?string $token;

    public function __construct() {
        $this->base_url = defined( 'FORGEJO_BASE_URL' ) ? rtrim( FORGEJO_BASE_URL, '/' ) : '';
        $this->token    = defined( 'FORGEJO_ACCESS_TOKEN' ) ? FORGEJO_ACCESS_TOKEN : null;
    }

    /**
     * Recupera l'ultima release di un repo da Forgejo.
     * Restituisce array con version, download_url, details_url, body.
     * Preferisce il primo asset della release (zip caricato manualmente)
     * rispetto allo zipball automatico del sorgente.
     */
    public function get_latest_release( string $owner, string $repo ): ?array {
        if ( empty( $this->base_url ) ) {
            return null;
        }

        $url  = "{$this->base_url}/api/v1/repos/{$owner}/{$repo}/releases/latest";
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
            error_log( "[EG Forgejo Updater] Errore API per {$owner}/{$repo}: " . $response->get_error_message() );
            return null;
        }

        $status_code = wp_remote_retrieve_response_code( $response );
        if ( $status_code !== 200 ) {
            error_log( "[EG Forgejo Updater] API {$owner}/{$repo} ha risposto con HTTP {$status_code}" );
            return null;
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( empty( $body['tag_name'] ) ) {
            return null;
        }

        // Preferisce il primo asset caricato (zip del plugin con nome corretto).
        // Fallback allo zipball automatico del tag.
        $download_url = $body['zipball_url'] ?? '';
        if ( ! empty( $body['assets'] ) && ! empty( $body['assets'][0]['browser_download_url'] ) ) {
            $download_url = $body['assets'][0]['browser_download_url'];
        }

        return [
            'version'      => ltrim( $body['tag_name'], 'v' ),
            'download_url' => $download_url,
            'details_url'  => $body['html_url'] ?? '',
            'changelog'    => $body['body'] ?? '',
        ];
    }

    public function get_base_url(): string {
        return $this->base_url;
    }

    public function has_token(): bool {
        return ! empty( $this->token );
    }

    public function get_token(): ?string {
        return $this->token;
    }
}
