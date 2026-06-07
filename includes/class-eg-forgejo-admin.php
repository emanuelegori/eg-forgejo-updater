<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EG_Forgejo_Admin {

    public function __construct() {
        add_action( 'admin_menu',                 [ $this, 'add_menu' ] );
        add_action( 'admin_post_eg_fu_preview',   [ $this, 'handle_preview' ] );
        add_action( 'admin_post_eg_fu_install',   [ $this, 'handle_install' ] );
        add_action( 'admin_post_eg_fu_delete',    [ $this, 'handle_delete' ] );
        add_action( 'admin_post_eg_fu_check',     [ $this, 'handle_check' ] );
        add_action( 'admin_notices',              [ $this, 'admin_notices' ] );
    }

    public function add_menu(): void {
        add_plugins_page(
            'EG Forgejo Updater',
            'Forgejo Updater',
            'manage_options',
            'eg-forgejo-updater',
            [ $this, 'render_page' ]
        );
    }

    public function render_page(): void {
        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $api      = new EG_Forgejo_API();
        $has_token = $api->has_token();
        $has_base  = defined( 'FORGEJO_BASE_URL' ) && ! empty( FORGEJO_BASE_URL );
        $base_url  = $has_base ? rtrim( FORGEJO_BASE_URL, '/' ) : '';

        $updater = $GLOBALS['eg_forgejo_updater'] ?? null;
        $plugins = $updater ? $updater->get_managed_plugins() : get_option( 'eg_forgejo_updater_plugins', [] );
        $all_wp  = get_plugins();

        // Controlla se c'è un'anteprima in attesa di conferma o un checklist da mostrare.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only, valori passati a sanitize_key() e usati solo come chiavi transient
        $preview_key  = sanitize_key( $_GET['eg_fu_preview'] ?? '' );
        $preview_data = $preview_key ? get_transient( 'eg_fu_preview_' . $preview_key ) : null;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only, valori passati a sanitize_key() e usati solo come chiavi transient
        $check_key    = sanitize_key( $_GET['eg_fu_checks'] ?? '' );
        $check_data   = $check_key ? get_transient( 'eg_fu_checks_' . $check_key ) : null;
        ?>
        <div class="wrap">
            <h1>EG Forgejo Updater</h1>

            <?php $this->render_config_status( $base_url, $has_base, $has_token ); ?>

            <h2 style="margin-top:24px">Plugin gestiti</h2>

            <?php if ( ! empty( $plugins ) ): ?>
            <table class="wp-list-table widefat fixed striped" style="margin-top:8px">
                <thead>
                    <tr>
                        <th style="width:24%">Plugin</th>
                        <th style="width:10%">Installata</th>
                        <th style="width:10%">Remota</th>
                        <th style="width:24%">Repository</th>
                        <th style="width:10%">Sorgente</th>
                        <th style="width:22%">Stato</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ( $plugins as $plugin_file => $config ):
                    $wp_data       = $all_wp[ $plugin_file ] ?? [];
                    $installed_ver = $wp_data['Version'] ?? 'N/A';
                    $cached        = get_transient( EG_Forgejo_Updater::TRANSIENT_PREFIX . md5( $plugin_file ) );
                    $fetch_failed  = ( is_array( $cached ) && isset( $cached['_failed'] ) );
                    $valid_cached  = ( is_array( $cached ) && ! isset( $cached['_failed'] ) && isset( $cached['version'] ) ) ? $cached : false;
                    $remote_ver    = $valid_cached ? $valid_cached['version'] : '—';
                    $has_update    = $valid_cached && version_compare( $valid_cached['version'], $installed_ver, '>' );
                    $plugin_base   = ! empty( $config['base_url'] ) ? $config['base_url'] : $base_url;
                    $repo_url      = $plugin_base . '/' . $config['owner'] . '/' . $config['repo'];
                    $is_auto       = ( $config['source'] ?? '' ) === 'auto';
                    $update_url    = wp_nonce_url(
                        admin_url( 'update.php?action=upgrade-plugin&plugin=' . urlencode( $plugin_file ) ),
                        'upgrade-plugin_' . $plugin_file
                    );
                ?>
                <tr>
                    <td><strong><?php echo esc_html( $config['name'] ?? $plugin_file ); ?></strong></td>
                    <td><?php echo esc_html( $installed_ver ); ?></td>
                    <td>
                        <?php if ( $has_update ): ?>
                            <span style="color:#d63638;font-weight:600"><?php echo esc_html( $remote_ver ); ?> &#9650;</span>
                        <?php elseif ( $remote_ver !== '—' ): ?>
                            <span style="color:#008a20"><?php echo esc_html( $remote_ver ); ?> &#10003;</span>
                        <?php else: ?>
                            <span style="color:#888">—</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <a href="<?php echo esc_url( $repo_url ); ?>" target="_blank" rel="noopener noreferrer">
                            <?php echo esc_html( $config['owner'] . '/' . $config['repo'] ); ?>
                        </a>
                    </td>
                    <td>
                        <?php echo $is_auto
                            ? '<span title="Rilevato automaticamente dall\'header del plugin">auto</span>'
                            : '<span title="Installato tramite Forgejo Updater">forgejo</span>'; ?>
                    </td>
                    <td>
                        <?php if ( $fetch_failed ):
                            $http_code = isset( $cached['http'] ) ? (int) $cached['http'] : 0;
                            if ( 404 === $http_code ): ?>
                                <span style="color:#d63638" title="File principale del plugin o branch non trovati. Verifica che remote_file, branch e nome repo siano corretti.">&#9888; HTTP 404 — file/branch errato</span>
                            <?php elseif ( 401 === $http_code || 403 === $http_code ): ?>
                                <span style="color:#d63638" title="Token Forgejo rifiutato. Verifica scope del token e che il repo sia nello scope.">&#9888; HTTP <?php echo (int) $http_code; ?> — token rifiutato</span>
                            <?php elseif ( $http_code >= 500 ): ?>
                                <span style="color:#b45309" title="Server Forgejo temporaneamente non disponibile dopo 3 tentativi. Riprovo al prossimo ciclo.">&#9888; HTTP <?php echo (int) $http_code; ?> — server occupato</span>
                            <?php elseif ( 0 === $http_code ): ?>
                                <span style="color:#b45309" title="Errore di rete (timeout o DNS). Verifica connettività verso il server Forgejo.">&#9888; Errore di rete</span>
                            <?php else: ?>
                                <span style="color:#b45309" title="Risposta inattesa dal server Forgejo.">&#9888; HTTP <?php echo (int) $http_code; ?></span>
                            <?php endif;
                        elseif ( $has_update ): ?>
                            <a href="<?php echo esc_url( $update_url ); ?>" class="button button-primary button-small">Aggiorna</a>
                        <?php endif; ?>
                        <?php if ( ! $is_auto ): ?>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
                            <?php wp_nonce_field( 'eg_fu_delete_' . $plugin_file ); ?>
                            <input type="hidden" name="action" value="eg_fu_delete">
                            <input type="hidden" name="plugin_file" value="<?php echo esc_attr( $plugin_file ); ?>">
                            <button type="submit" class="button button-small"
                                onclick="return confirm('Rimuovere <?php echo esc_js( $config['name'] ?? $plugin_file ); ?> dalla lista?')">
                                Rimuovi
                            </button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
                <p style="color:#888">Nessun plugin rilevato. Aggiungi l'header <code>Forgejo Plugin URI</code> ai tuoi plugin oppure installane uno da Forgejo qui sotto.</p>
            <?php endif; ?>

            <!-- Pulsante controlla aggiornamenti -->
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:16px">
                <?php wp_nonce_field( 'eg_fu_check' ); ?>
                <input type="hidden" name="action" value="eg_fu_check">
                <button type="submit" class="button button-secondary">
                    &#8635; Controlla aggiornamenti ora
                </button>
            </form>

            <!-- Form installazione da Forgejo -->
            <h2 style="margin-top:32px">Installa plugin da Forgejo</h2>
            <p class="description">
                Incolla l'URL del repository Forgejo pubblico. Il plugin deve avere l'header
                <code>Forgejo Plugin URI</code> per essere compatibile con gli aggiornamenti automatici.
            </p>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'eg_fu_preview' ); ?>
                <input type="hidden" name="action" value="eg_fu_preview">
                <table class="form-table" style="max-width:600px">
                    <tr>
                        <th scope="row"><label for="eg_fu_repo_url">URL Repository</label></th>
                        <td>
                            <input type="url" name="repo_url" id="eg_fu_repo_url" class="regular-text"
                                placeholder="https://git.esempio.com/owner/nome-plugin"
                                value="<?php echo esc_attr( $check_data['repo_url'] ?? '' ); ?>"
                                style="width:100%">
                            <p class="description">Esempio: <code style="word-break:break-all">https://git.emanuelegori.uno/emanuelegori/eg-fediverso-box</code></p>
                        </td>
                    </tr>
                </table>
                <p class="submit">
                    <button type="submit" class="button button-primary">Verifica e continua</button>
                </p>
            </form>

            <!-- Checklist verifica -->
            <?php if ( $check_data ): ?>
            <div style="margin-top:16px;background:#fff;border:1px solid #ccd0d4;border-left:4px solid <?php echo $check_data['all_ok'] ? '#008a20' : '#d63638'; ?>;padding:16px 20px;border-radius:2px;max-width:600px">
                <h3 style="margin-top:0">Risultato verifica</h3>
                <table style="width:100%;border-collapse:collapse">
                <?php foreach ( $check_data['steps'] as $step ): ?>
                    <tr style="border-bottom:1px solid #f0f0f0">
                        <td style="padding:7px 0;width:24px;font-size:1.1em">
                            <?php echo $step['ok'] ? '<span style="color:#008a20">&#10003;</span>' : '<span style="color:#d63638">&#10007;</span>'; ?>
                        </td>
                        <td style="padding:7px 8px;font-weight:500"><?php echo esc_html( $step['label'] ); ?></td>
                        <td style="padding:7px 0;color:#6b7280;font-size:0.9em"><?php echo wp_kses( $step['detail'], [ 'code' => [] ] ); ?></td>
                    </tr>
                <?php endforeach; ?>
                </table>
            </div>
            <?php endif; ?>

            <!-- Conferma installazione (sotto la checklist) -->
            <?php if ( $preview_data ): ?>
            <div style="margin-top:16px;background:#fff;border:1px solid #ccd0d4;border-left:4px solid #2271b1;padding:16px 20px;border-radius:2px;max-width:600px">
                <h3 style="margin-top:0">Conferma installazione</h3>
                <p>Stai per installare il seguente plugin da Forgejo:</p>
                <table style="width:100%;border-collapse:collapse;font-size:0.9em">
                    <tr style="border-bottom:1px solid #f0f0f0"><th style="text-align:left;padding:6px 12px 6px 0;color:#6b7280;width:30%">Nome</th><td style="padding:6px 0"><strong><?php echo esc_html( $preview_data['plugin_name'] ); ?></strong></td></tr>
                    <tr style="border-bottom:1px solid #f0f0f0"><th style="text-align:left;padding:6px 12px 6px 0;color:#6b7280">Versione</th><td style="padding:6px 0"><?php echo esc_html( $preview_data['version'] ); ?></td></tr>
                    <tr style="border-bottom:1px solid #f0f0f0"><th style="text-align:left;padding:6px 12px 6px 0;color:#6b7280">Autore</th><td style="padding:6px 0"><?php echo esc_html( $preview_data['author'] ); ?></td></tr>
                    <tr><th style="text-align:left;padding:6px 12px 6px 0;color:#6b7280">Repository</th><td style="padding:6px 0"><a href="<?php echo esc_url( $preview_data['repo_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $preview_data['repo_url'] ); ?></a></td></tr>
                </table>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:12px">
                    <?php wp_nonce_field( 'eg_fu_install_' . $preview_key ); ?>
                    <input type="hidden" name="action" value="eg_fu_install">
                    <input type="hidden" name="preview_key" value="<?php echo esc_attr( $preview_key ); ?>">
                    <button type="submit" class="button button-primary">Installa plugin</button>
                    <a href="<?php echo esc_url( admin_url( 'plugins.php?page=eg-forgejo-updater' ) ); ?>" class="button button-secondary" style="margin-left:8px">Annulla</a>
                </form>
            </div>
            <?php endif; ?>

        </div>
        <?php
    }

    /**
     * Step 1: esegue tutti i controlli, mostra checklist e — se tutto ok — anteprima.
     */
    public function handle_preview(): void {
        if ( ! current_user_can( 'install_plugins' ) ) {
            wp_die( 'Accesso non autorizzato.' );
        }

        check_admin_referer( 'eg_fu_preview' );

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- esc_url_raw() è la funzione canonica WP per sanitizzare URL; nonce verificato alla riga precedente
        $repo_url = esc_url_raw( trim( wp_unslash( $_POST['repo_url'] ?? '' ) ) );
        $redirect = admin_url( 'plugins.php?page=eg-forgejo-updater' );
        $steps    = [];
        $all_ok   = true;

        // Step 1 — Formato URL + validazione host (anti-SSRF)
        $parsed = $this->parse_repo_url( $repo_url );
        if ( $parsed ) {
            [ 'base_url' => $base_url, 'owner' => $owner, 'repo' => $repo ] = $parsed;
            if ( ! $this->is_safe_host( $base_url ) ) {
                $steps[] = [ 'ok' => false, 'label' => 'Formato URL', 'detail' => 'L\'host non è raggiungibile o punta a un indirizzo privato/riservato.' ];
                $all_ok  = false;
                $parsed  = null;
            } else {
                $steps[] = [ 'ok' => true, 'label' => 'Formato URL', 'detail' => esc_html( "{$base_url}/{$owner}/{$repo}" ) ];
            }
        } else {
            $steps[] = [ 'ok' => false, 'label' => 'Formato URL', 'detail' => 'URL non valido. Formato atteso: <code>https://git.esempio.com/owner/repo</code>' ];
            $all_ok  = false;
        }

        // Step 2 — Istanza Forgejo/Gitea valida (solo se URL valido)
        $is_forgejo = false;
        if ( $parsed ) {
            $version_url      = "{$base_url}/api/v1/version";
            $version_response = wp_remote_get( $version_url, [ 'timeout' => 10 ] );
            $version_code     = is_wp_error( $version_response ) ? 0 : wp_remote_retrieve_response_code( $version_response );
            $version_body     = ( $version_code === 200 ) ? json_decode( wp_remote_retrieve_body( $version_response ), true ) : null;

            if ( $version_body && ! empty( $version_body['version'] ) ) {
                $is_forgejo = true;
                $steps[]    = [ 'ok' => true, 'label' => 'Istanza Forgejo/Gitea', 'detail' => 'Rilevata versione ' . esc_html( $version_body['version'] ) ];
            } elseif ( $version_code === 401 ) {
                // 401 = istanza Forgejo valida ma token errato o mancante
                $is_forgejo = true;
                $steps[]    = [ 'ok' => true, 'label' => 'Istanza Forgejo/Gitea', 'detail' => 'Istanza rilevata (HTTP 401 — token configurato in <code>wp-config.php</code> non valido, funziona solo per repo pubblici)' ];
            } elseif ( is_wp_error( $version_response ) ) {
                $steps[] = [ 'ok' => false, 'label' => 'Istanza Forgejo/Gitea', 'detail' => 'Errore di rete: ' . esc_html( $version_response->get_error_message() ) ];
                $all_ok  = false;
            } else {
                $steps[] = [ 'ok' => false, 'label' => 'Istanza Forgejo/Gitea', 'detail' => 'L\'indirizzo inserito non sembra essere un\'istanza Forgejo o Gitea. Verifica l\'URL.' ];
                $all_ok  = false;
            }
        }

        // Step 3 — Repository raggiungibile (solo se istanza valida)
        $repo_exists = false;
        if ( $parsed && $is_forgejo ) {
            $repo_api_url = "{$base_url}/api/v1/repos/{$owner}/{$repo}";
            $repo_response = wp_remote_get( $repo_api_url, [ 'timeout' => 10 ] );
            $repo_code     = is_wp_error( $repo_response ) ? 0 : wp_remote_retrieve_response_code( $repo_response );

            if ( is_wp_error( $repo_response ) ) {
                $steps[] = [ 'ok' => false, 'label' => 'Repository raggiungibile', 'detail' => 'Errore di rete: ' . esc_html( $repo_response->get_error_message() ) ];
                $all_ok  = false;
            } elseif ( $repo_code === 200 ) {
                $repo_exists = true;
                $steps[] = [ 'ok' => true, 'label' => 'Repository raggiungibile', 'detail' => esc_html( "{$owner}/{$repo}" ) . ' trovato' ];
            } elseif ( $repo_code === 404 ) {
                $steps[] = [ 'ok' => false, 'label' => 'Repository raggiungibile', 'detail' => 'Repository non trovato. Controlla che l\'URL sia corretto. Se il repository è privato è necessario configurare il token in <code>wp-config.php</code>.' ];
                $all_ok  = false;
            } else {
                $steps[] = [ 'ok' => false, 'label' => 'Repository raggiungibile', 'detail' => "Il server ha risposto con un errore (HTTP {$repo_code}). Riprova più tardi." ];
                $all_ok  = false;
            }
        }

        // Step 4 — Download file PHP (solo se repo esiste)
        $content = null;
        if ( $repo_exists ) {
            $file_url  = "{$base_url}/api/v1/repos/{$owner}/{$repo}/raw/{$repo}.php?ref=main";
            $response  = wp_remote_get( $file_url, [ 'timeout' => 10 ] );
            $http_code = is_wp_error( $response ) ? 0 : wp_remote_retrieve_response_code( $response );

            if ( ! is_wp_error( $response ) && $http_code === 200 ) {
                $content = wp_remote_retrieve_body( $response );
                $steps[] = [ 'ok' => true,  'label' => 'Download file PHP', 'detail' => "<code>{$repo}/{$repo}.php</code> scaricato correttamente" ];
            } elseif ( $http_code === 404 ) {
                $steps[] = [ 'ok' => false, 'label' => 'Download file PHP', 'detail' => "File <code>{$repo}.php</code> non trovato nella root del repository. Il file principale del plugin deve chiamarsi come il repository." ];
                $all_ok  = false;
            } else {
                $detail  = is_wp_error( $response )
                    ? 'Errore di rete: ' . esc_html( $response->get_error_message() )
                    : "Errore inatteso (HTTP {$http_code}). Riprova più tardi.";
                $steps[] = [ 'ok' => false, 'label' => 'Download file PHP', 'detail' => $detail ];
                $all_ok  = false;
            }
        }

        // Step 5 — Header Plugin Name
        $headers = $content ? $this->parse_plugin_headers( $content ) : [];
        if ( $content ) {
            if ( ! empty( $headers['plugin_name'] ) ) {
                $steps[] = [ 'ok' => true,  'label' => 'Header Plugin Name', 'detail' => esc_html( $headers['plugin_name'] ) ];
            } else {
                $steps[] = [ 'ok' => false, 'label' => 'Header Plugin Name', 'detail' => 'Header <code>Plugin Name:</code> non trovato' ];
                $all_ok  = false;
            }
        }

        // Step 6 — Header Version
        if ( $content ) {
            if ( ! empty( $headers['version'] ) ) {
                $steps[] = [ 'ok' => true,  'label' => 'Header Version',     'detail' => esc_html( $headers['version'] ) ];
            } else {
                $steps[] = [ 'ok' => false, 'label' => 'Header Version',     'detail' => 'Header <code>Version:</code> non trovato' ];
                $all_ok  = false;
            }
        }

        // Step 7 — Compatibilità EG Forgejo Updater
        if ( $content ) {
            if ( ! empty( $headers['forgejo_uri'] ) ) {
                $steps[] = [ 'ok' => true,  'label' => 'Compatibilità Forgejo Updater', 'detail' => 'Header <code>Forgejo Plugin URI</code> presente' ];
            } else {
                $steps[] = [ 'ok' => false, 'label' => 'Compatibilità Forgejo Updater', 'detail' => 'Header <code>Forgejo Plugin URI</code> mancante — gli aggiornamenti automatici non funzioneranno' ];
                $all_ok  = false;
            }
        }

        // Salva checklist nel transient per mostrarla nella pagina
        $check_key = strtolower( wp_generate_password( 12, false ) );
        set_transient( 'eg_fu_checks_' . $check_key, [
            'steps'    => $steps,
            'all_ok'   => $all_ok,
            'repo_url' => $repo_url,
        ], 10 * MINUTE_IN_SECONDS );

        // Se tutto ok → salva anche dati anteprima
        if ( $all_ok && $content ) {
            $branch = $this->sanitize_branch( $headers['primary_branch'] ?? '' );
            $preview_key = strtolower( wp_generate_password( 12, false ) );
            set_transient( 'eg_fu_preview_' . $preview_key, [
                'plugin_name'  => $headers['plugin_name'],
                'version'      => $headers['version'],
                'author'       => $headers['author'] ?? '',
                'repo_url'     => "{$base_url}/{$owner}/{$repo}",
                'download_url' => "{$base_url}/{$owner}/{$repo}/archive/{$branch}.zip",
                'plugin_file'  => "{$repo}/{$repo}.php",
                'owner'        => $owner,
                'repo'         => $repo,
                'base_url'     => $base_url,
                'branch'       => $branch,
            ], 10 * MINUTE_IN_SECONDS );

            wp_safe_redirect( add_query_arg( [
                'eg_fu_preview' => $preview_key,
                'eg_fu_checks'  => $check_key,
            ], $redirect ) );
            exit;
        }

        wp_safe_redirect( add_query_arg( 'eg_fu_checks', $check_key, $redirect ) );
        exit;
    }

    /**
     * Step 2: installa il plugin dallo zip Forgejo.
     */
    public function handle_install(): void {
        if ( ! current_user_can( 'install_plugins' ) ) {
            wp_die( 'Accesso non autorizzato.' );
        }

        $preview_key = sanitize_key( $_POST['preview_key'] ?? '' );
        check_admin_referer( 'eg_fu_install_' . $preview_key );

        $redirect = admin_url( 'plugins.php?page=eg-forgejo-updater' );
        $data     = get_transient( 'eg_fu_preview_' . $preview_key );

        if ( ! $data ) {
            wp_safe_redirect( add_query_arg( 'eg_fu_error', 'expired', $redirect ) );
            exit;
        }

        delete_transient( 'eg_fu_preview_' . $preview_key );

        // Installa tramite Plugin_Upgrader di WordPress
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php';

        $skin     = new WP_Ajax_Upgrader_Skin();
        $upgrader = new Plugin_Upgrader( $skin );
        $result   = $upgrader->install( $data['download_url'] );

        if ( is_wp_error( $result ) || $result === false ) {
            wp_safe_redirect( add_query_arg( 'eg_fu_error', 'install', $redirect ) );
            exit;
        }

        wp_safe_redirect( add_query_arg( 'eg_fu_installed', urlencode( $data['plugin_name'] ), $redirect ) );
        exit;
    }

    public function handle_delete(): void {
        if ( ! current_user_can( 'install_plugins' ) ) {
            wp_die( 'Accesso non autorizzato.' );
        }

        $plugin_file = sanitize_text_field( wp_unslash( $_POST['plugin_file'] ?? '' ) );
        check_admin_referer( 'eg_fu_delete_' . $plugin_file );

        $plugins = get_option( 'eg_forgejo_updater_plugins', [] );

        if ( ! isset( $plugins[ $plugin_file ] ) ) {
            wp_safe_redirect( admin_url( 'plugins.php?page=eg-forgejo-updater' ) );
            exit;
        }

        unset( $plugins[ $plugin_file ] );
        update_option( 'eg_forgejo_updater_plugins', $plugins, false );
        delete_transient( EG_Forgejo_Updater::TRANSIENT_PREFIX . md5( $plugin_file ) );

        wp_safe_redirect( add_query_arg(
            'eg_fu_deleted', '1',
            admin_url( 'plugins.php?page=eg-forgejo-updater' )
        ) );
        exit;
    }

    public function handle_check(): void {
        if ( ! current_user_can( 'install_plugins' ) ) {
            wp_die( 'Accesso non autorizzato.' );
        }

        check_admin_referer( 'eg_fu_check' );
        EG_Forgejo_Updater::force_check();

        wp_safe_redirect( add_query_arg(
            'eg_fu_checked', '1',
            admin_url( 'plugins.php?page=eg-forgejo-updater' )
        ) );
        exit;
    }

    public function admin_notices(): void {
        $screen = get_current_screen();
        if ( ! $screen || $screen->id !== 'plugins_page_eg-forgejo-updater' ) {
            return;
        }

        $notices = [
            'eg_fu_deleted'   => [ 'success', 'Plugin rimosso dalla lista.' ],
            'eg_fu_checked'   => [ 'success', 'Cache svuotata. Aggiornamenti ricontrollati.' ],
        ];

        foreach ( $notices as $param => [ $type, $message ] ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET param PRG notice, solo display
            if ( isset( $_GET[ $param ] ) ) {
                printf(
                    '<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
                    esc_attr( $type ),
                    esc_html( $message )
                );
            }
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET param PRG notice, solo display
        if ( isset( $_GET['eg_fu_installed'] ) ) {
            printf(
                '<div class="notice notice-success is-dismissible"><p>Plugin <strong>%s</strong> installato correttamente. Attivalo dalla <a href="%s">lista plugin</a>.</p></div>',
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Recommended -- GET param PRG notice, già sanitizzato
                esc_html( sanitize_text_field( wp_unslash( $_GET['eg_fu_installed'] ) ) ),
                esc_url( admin_url( 'plugins.php' ) )
            );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET param PRG notice, solo display
        if ( isset( $_GET['eg_fu_error'] ) ) {
            $errors = [
                'url'        => 'URL non valido. Incolla l\'URL completo del repository Forgejo.',
                'download'   => 'Impossibile scaricare il file PHP principale. Verifica che il repository sia pubblico e che il file si chiami come il repo (es. <code>nome-plugin/nome-plugin.php</code>).',
                'noheader'   => 'Plugin non compatibile: manca l\'header <code>Forgejo Plugin URI</code>. Il plugin non supporta gli aggiornamenti automatici tramite EG Forgejo Updater.',
                'incomplete' => 'Header del plugin incompleto: mancano <code>Plugin Name</code> o <code>Version</code>.',
                'expired'    => 'Sessione scaduta. Ripeti la procedura di installazione.',
                'install'    => 'Installazione fallita. Verifica i permessi della cartella <code>wp-content/plugins/</code>.',
            ];
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET param PRG notice, solo display
            $code    = sanitize_key( $_GET['eg_fu_error'] );
            $message = $errors[ $code ] ?? 'Errore sconosciuto.';
            printf(
                '<div class="notice notice-error is-dismissible"><p>%s</p></div>',
                wp_kses( $message, [ 'code' => [] ] )
            );
        }
    }

    // --- Helpers ---

    /**
     * Verifica che l'host dell'URL non punti a indirizzi privati/loopback/link-local.
     * Mitiga SSRF: risolve DNS e rifiuta IP non routable.
     * Nota: TOCTOU residuo (DNS rebinding) — riduce la superficie ma non elimina il rischio.
     */
    private function is_safe_host( string $url ): bool {
        $host = wp_parse_url( $url, PHP_URL_HOST );
        if ( ! $host ) {
            return false;
        }

        // IPv6 literal: [::1] → ::1
        if ( preg_match( '/^\[(.+)\]$/', $host, $m ) ) {
            $ip = $m[1];
        } else {
            $ip = gethostbyname( $host );
            // gethostbyname ritorna l'input invariato se la risoluzione fallisce
            if ( $ip === $host && ! filter_var( $host, FILTER_VALIDATE_IP ) ) {
                return false;
            }
        }

        return (bool) filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        );
    }

    /**
     * Parsa URL repo Forgejo → base_url, owner, repo.
     * Tollera: trailing spaces, .git finale, querystring, fragment, path extra.
     */
    private function parse_repo_url( string $url ): ?array {
        $url = trim( $url );

        // Strip querystring e fragment
        $url = preg_replace( '/[?#].*$/', '', $url );

        // Strip .git finale e slash multipli
        $url = preg_replace( '#\.git/?$#', '', $url );
        $url = rtrim( $url, '/' );

        // Accetta host/owner/repo anche con path extra (es. /src/branch/main)
        if ( ! preg_match( '#^(https://[^/]+)/([a-zA-Z0-9._-]+)/([a-zA-Z0-9._-]+)(?:/|$)#', $url, $m ) ) {
            return null;
        }

        return [
            'base_url' => $m[1],
            'owner'    => $m[2],
            'repo'     => $m[3],
        ];
    }

    /**
     * Estrae gli header WordPress dal contenuto del file PHP principale.
     */
    private function parse_plugin_headers( string $content ): array {
        $header_area = substr( $content, 0, 8192 );

        $fields = [
            'plugin_name'    => 'Plugin Name',
            'version'        => 'Version',
            'author'         => 'Author',
            'forgejo_uri'    => 'Forgejo Plugin URI',
            'gitea_uri'      => 'Gitea Plugin URI',
            'primary_branch' => 'Primary Branch',
        ];

        $result = [];
        foreach ( $fields as $key => $label ) {
            if ( preg_match( '/^[\s*]*' . preg_quote( $label, '/' ) . ':\s*(.+)$/mi', $header_area, $m ) ) {
                $result[ $key ] = trim( $m[1] );
            }
        }

        // Accetta anche Gitea Plugin URI come alternativa
        if ( empty( $result['forgejo_uri'] ) && ! empty( $result['gitea_uri'] ) ) {
            $result['forgejo_uri'] = $result['gitea_uri'];
        }

        return $result;
    }

    private function sanitize_branch( string $branch ): string {
        if (
            $branch !== '' &&
            preg_match( '/^[A-Za-z0-9._\-]+(?:\/[A-Za-z0-9._\-]+)*$/', $branch ) &&
            strpos( $branch, '..' ) === false
        ) {
            return $branch;
        }
        return 'main';
    }

    private function render_config_status( string $base_url, bool $has_base, bool $has_token ): void {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML hardcoded interno, nessun input utente
        $ok   = '<span style="color:#008a20">&#10003;</span>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML hardcoded interno, nessun input utente
        $warn = '<span style="color:#d63638">&#10007;</span>';
        ?>
        <div style="background:#fff;border:1px solid #ccd0d4;border-left:4px solid <?php echo $has_token ? '#008a20' : '#d63638'; ?>;padding:10px 14px;margin-top:16px;border-radius:2px">
            <strong>Token:</strong>&nbsp;
            <?php if ( $has_token ): ?>
                <?php echo $ok; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML hardcoded interno ?> Configurato — repo privati supportati
            <?php else: ?>
                <?php echo $warn; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML hardcoded interno ?> <code>FORGEJO_ACCESS_TOKEN</code> non definita in <code>wp-config.php</code> — solo repo pubblici
            <?php endif; ?>
        </div>
        <?php
    }
}
