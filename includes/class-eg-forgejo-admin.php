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
        add_action( 'admin_post_eg_fu_channel',   [ $this, 'handle_channel' ] );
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

            <h2 style="margin-top:24px"><?php esc_html_e( 'Managed plugins', 'eg-forgejo-updater' ); ?></h2>

            <?php if ( ! empty( $plugins ) ): ?>
            <table class="wp-list-table widefat fixed striped" style="margin-top:8px">
                <thead>
                    <tr>
                        <th style="width:22%"><?php esc_html_e( 'Plugin', 'eg-forgejo-updater' ); ?></th>
                        <th style="width:9%"><?php esc_html_e( 'Installed', 'eg-forgejo-updater' ); ?></th>
                        <th style="width:9%"><?php esc_html_e( 'Remote', 'eg-forgejo-updater' ); ?></th>
                        <th style="width:22%"><?php esc_html_e( 'Repository', 'eg-forgejo-updater' ); ?></th>
                        <th style="width:16%"><?php esc_html_e( 'Source', 'eg-forgejo-updater' ); ?></th>
                        <th style="width:22%"><?php esc_html_e( 'Status', 'eg-forgejo-updater' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ( $plugins as $plugin_file => $config ):
                    $wp_data       = $all_wp[ $plugin_file ] ?? [];
                    $installed_ver = $wp_data['Version'] ?? 'N/A';
                    $wporg         = $updater ? $updater->get_wporg_state( $plugin_file ) : [ 'state' => 'none', 'slug' => '', 'version' => '' ];
                    $is_delegated  = 'delegated' === $wporg['state'];
                    $channel       = $updater ? $updater->get_channel( $plugin_file ) : 'auto';
                    $cached        = $is_delegated ? false : get_transient( EG_Forgejo_Updater::TRANSIENT_PREFIX . md5( $plugin_file ) );
                    $fetch_failed  = ( is_array( $cached ) && isset( $cached['_failed'] ) );
                    $valid_cached  = ( is_array( $cached ) && ! isset( $cached['_failed'] ) && isset( $cached['version'] ) ) ? $cached : false;
                    if ( $is_delegated ) {
                        $remote_ver = '' !== $wporg['version'] ? $wporg['version'] : '—';
                    } else {
                        $remote_ver = $valid_cached ? $valid_cached['version'] : '—';
                    }
                    $has_update    = '—' !== $remote_ver && version_compare( $remote_ver, $installed_ver, '>' );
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
                        <?php if ( $is_delegated ): ?>
                        <a href="<?php echo esc_url( 'https://wordpress.org/plugins/' . $wporg['slug'] . '/' ); ?>" target="_blank" rel="noopener noreferrer">
                            <?php echo esc_html( 'wordpress.org/plugins/' . $wporg['slug'] ); ?>
                        </a>
                        <?php else: ?>
                        <a href="<?php echo esc_url( $repo_url ); ?>" target="_blank" rel="noopener noreferrer">
                            <?php echo esc_html( $config['owner'] . '/' . $config['repo'] ); ?>
                        </a>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ( $is_delegated ): ?>
                            <span title="<?php esc_attr_e( 'Listed in the WordPress.org directory: details and updates come from there', 'eg-forgejo-updater' ); ?>">WordPress.org</span>
                        <?php elseif ( $is_auto ): ?>
                            <span title="<?php esc_attr_e( 'Automatically detected from the plugin header', 'eg-forgejo-updater' ); ?>">Forgejo</span>
                        <?php else: ?>
                            <span title="<?php esc_attr_e( 'Installed through Forgejo Updater', 'eg-forgejo-updater' ); ?>">Forgejo</span>
                        <?php endif; ?>
                        <?php if ( 'none' !== $wporg['state'] || 'forgejo' === $channel ):
                            $force_forgejo = 'forgejo' !== $channel;
                            ?>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:4px">
                            <?php wp_nonce_field( 'eg_fu_channel_' . $plugin_file ); ?>
                            <input type="hidden" name="action" value="eg_fu_channel">
                            <input type="hidden" name="plugin_file" value="<?php echo esc_attr( $plugin_file ); ?>">
                            <input type="hidden" name="channel" value="<?php echo $force_forgejo ? 'forgejo' : 'auto'; ?>">
                            <?php if ( $force_forgejo ): ?>
                            <button type="submit" class="button button-small" title="<?php esc_attr_e( 'Update this plugin from Forgejo even though it is listed on WordPress.org', 'eg-forgejo-updater' ); ?>"><?php esc_html_e( 'Use Forgejo', 'eg-forgejo-updater' ); ?></button>
                            <?php else: ?>
                            <button type="submit" class="button button-small" title="<?php esc_attr_e( 'Forced to Forgejo. Go back to automatic detection', 'eg-forgejo-updater' ); ?>"><?php esc_html_e( 'Automatic', 'eg-forgejo-updater' ); ?></button>
                            <?php endif; ?>
                        </form>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ( 'mismatch' === $wporg['state'] ): ?>
                            <span style="color:#d63638" title="<?php esc_attr_e( 'A plugin with the same slug is on WordPress.org, but its contributors do not match the Contributors in this plugin\'s readme.txt. Updates stay on Forgejo.', 'eg-forgejo-updater' ); ?>">&#9888; <?php esc_html_e( 'Slug taken on WordPress.org', 'eg-forgejo-updater' ); ?></span><br>
                        <?php elseif ( 'unverified' === $wporg['state'] ): ?>
                            <span style="color:#b45309" title="<?php esc_attr_e( 'Could not reach WordPress.org to verify the contributors. Updates stay on Forgejo until the next attempt.', 'eg-forgejo-updater' ); ?>">&#9888; <?php esc_html_e( 'WordPress.org check failed', 'eg-forgejo-updater' ); ?></span><br>
                        <?php endif; ?>
                        <?php if ( $fetch_failed ):
                            $http_code = isset( $cached['http'] ) ? (int) $cached['http'] : 0;
                            if ( 404 === $http_code ): ?>
                                <span style="color:#d63638" title="<?php esc_attr_e( 'Plugin main file or branch not found. Check that remote_file, branch and repository name are correct.', 'eg-forgejo-updater' ); ?>">&#9888; <?php esc_html_e( 'HTTP 404 — wrong file/branch', 'eg-forgejo-updater' ); ?></span>
                            <?php elseif ( 401 === $http_code || 403 === $http_code ): ?>
                                <span style="color:#d63638" title="<?php esc_attr_e( 'Forgejo token rejected. Check the token scope and that the repository is included in it.', 'eg-forgejo-updater' ); ?>">&#9888; <?php
                                    /* translators: %d: HTTP status code. */
                                    printf( esc_html__( 'HTTP %d — token rejected', 'eg-forgejo-updater' ), (int) $http_code );
                                ?></span>
                            <?php elseif ( $http_code >= 500 ): ?>
                                <span style="color:#b45309" title="<?php esc_attr_e( 'Forgejo server temporarily unavailable after 3 attempts. It will be retried on the next cycle.', 'eg-forgejo-updater' ); ?>">&#9888; <?php
                                    /* translators: %d: HTTP status code. */
                                    printf( esc_html__( 'HTTP %d — server busy', 'eg-forgejo-updater' ), (int) $http_code );
                                ?></span>
                            <?php elseif ( 0 === $http_code ): ?>
                                <span style="color:#b45309" title="<?php esc_attr_e( 'Network error (timeout or DNS). Check connectivity to the Forgejo server.', 'eg-forgejo-updater' ); ?>">&#9888; <?php esc_html_e( 'Network error', 'eg-forgejo-updater' ); ?></span>
                            <?php else: ?>
                                <span style="color:#b45309" title="<?php esc_attr_e( 'Unexpected response from the Forgejo server.', 'eg-forgejo-updater' ); ?>">&#9888; <?php
                                    /* translators: %d: HTTP status code. */
                                    printf( esc_html__( 'HTTP %d', 'eg-forgejo-updater' ), (int) $http_code );
                                ?></span>
                            <?php endif;
                        elseif ( $has_update ): ?>
                            <a href="<?php echo esc_url( $update_url ); ?>" class="button button-primary button-small"><?php esc_html_e( 'Update', 'eg-forgejo-updater' ); ?></a>
                        <?php elseif ( '—' !== $remote_ver ): ?>
                            <span style="color:#008a20">&#10003; <?php esc_html_e( 'Up to date', 'eg-forgejo-updater' ); ?></span>
                        <?php endif; ?>
                        <?php if ( $valid_cached && 'branch' === ( $valid_cached['source'] ?? '' ) ): ?>
                            <br><span style="color:#6b7280" title="<?php esc_attr_e( 'No release published on Forgejo: the version and the package come from the branch.', 'eg-forgejo-updater' ); ?>"><?php esc_html_e( 'No release: updates from branch', 'eg-forgejo-updater' ); ?></span>
                        <?php endif; ?>
                        <?php if ( 'forced' === $wporg['state'] && '' !== $wporg['version'] ): ?>
                            <br><span style="color:#6b7280" title="<?php esc_attr_e( 'Version currently published in the WordPress.org directory', 'eg-forgejo-updater' ); ?>"><?php
                                /* translators: %s: plugin version published on WordPress.org. */
                                printf( esc_html__( 'On WordPress.org: %s', 'eg-forgejo-updater' ), esc_html( $wporg['version'] ) );
                            ?></span>
                        <?php endif; ?>
                        <?php if ( ! $is_auto ):
                            /* translators: %s: plugin name. */
                            $confirm_message = sprintf( __( 'Remove %s from the list?', 'eg-forgejo-updater' ), $config['name'] ?? $plugin_file );
                            ?>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
                            <?php wp_nonce_field( 'eg_fu_delete_' . $plugin_file ); ?>
                            <input type="hidden" name="action" value="eg_fu_delete">
                            <input type="hidden" name="plugin_file" value="<?php echo esc_attr( $plugin_file ); ?>">
                            <button type="submit" class="button button-small"
                                onclick="return confirm('<?php echo esc_js( $confirm_message ); ?>')">
                                <?php esc_html_e( 'Remove', 'eg-forgejo-updater' ); ?>
                            </button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
                <p style="color:#888"><?php
                    echo wp_kses(
                        sprintf(
                            /* translators: %s: name of the "Forgejo Plugin URI" plugin header, wrapped in a code tag. */
                            __( 'No plugin detected. Add the %s header to your plugins, or install one from Forgejo below.', 'eg-forgejo-updater' ),
                            '<code>Forgejo Plugin URI</code>'
                        ),
                        [ 'code' => [] ]
                    );
                ?></p>
            <?php endif; ?>

            <!-- Pulsante controlla aggiornamenti -->
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:16px">
                <?php wp_nonce_field( 'eg_fu_check' ); ?>
                <input type="hidden" name="action" value="eg_fu_check">
                <button type="submit" class="button button-secondary">
                    &#8635; <?php esc_html_e( 'Check for updates now', 'eg-forgejo-updater' ); ?>
                </button>
            </form>

            <!-- Form installazione da Forgejo -->
            <h2 style="margin-top:32px"><?php esc_html_e( 'Install a plugin from Forgejo', 'eg-forgejo-updater' ); ?></h2>
            <p class="description">
                <?php
                echo wp_kses(
                    sprintf(
                        /* translators: %s: name of the "Forgejo Plugin URI" plugin header, wrapped in a code tag. */
                        __( 'Paste the URL of a public Forgejo repository. The plugin must carry the %s header to support automatic updates.', 'eg-forgejo-updater' ),
                        '<code>Forgejo Plugin URI</code>'
                    ),
                    [ 'code' => [] ]
                );
                ?>
            </p>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'eg_fu_preview' ); ?>
                <input type="hidden" name="action" value="eg_fu_preview">
                <table class="form-table" style="max-width:600px">
                    <tr>
                        <th scope="row"><label for="eg_fu_repo_url"><?php esc_html_e( 'Repository URL', 'eg-forgejo-updater' ); ?></label></th>
                        <td>
                            <input type="url" name="repo_url" id="eg_fu_repo_url" class="regular-text"
                                placeholder="https://git.example.com/owner/plugin-name"
                                value="<?php echo esc_attr( $check_data['repo_url'] ?? '' ); ?>"
                                style="width:100%">
                            <p class="description"><?php
                                echo wp_kses(
                                    sprintf(
                                        /* translators: %s: example repository URL, wrapped in a code tag. */
                                        __( 'Example: %s', 'eg-forgejo-updater' ),
                                        '<code style="word-break:break-all">https://git.emanuelegori.uno/emanuelegori/eg-fediverso-box</code>'
                                    ),
                                    [ 'code' => [ 'style' => [] ] ]
                                );
                            ?></p>
                        </td>
                    </tr>
                </table>
                <p class="submit">
                    <button type="submit" class="button button-primary"><?php esc_html_e( 'Check and continue', 'eg-forgejo-updater' ); ?></button>
                </p>
            </form>

            <!-- Checklist verifica -->
            <?php if ( $check_data ): ?>
            <div style="margin-top:16px;background:#fff;border:1px solid #ccd0d4;border-left:4px solid <?php echo $check_data['all_ok'] ? '#008a20' : '#d63638'; ?>;padding:16px 20px;border-radius:2px;max-width:600px">
                <h3 style="margin-top:0"><?php esc_html_e( 'Check results', 'eg-forgejo-updater' ); ?></h3>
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
                <h3 style="margin-top:0"><?php esc_html_e( 'Confirm installation', 'eg-forgejo-updater' ); ?></h3>
                <p><?php esc_html_e( 'You are about to install the following plugin from Forgejo:', 'eg-forgejo-updater' ); ?></p>
                <table style="width:100%;border-collapse:collapse;font-size:0.9em">
                    <tr style="border-bottom:1px solid #f0f0f0"><th style="text-align:left;padding:6px 12px 6px 0;color:#6b7280;width:30%"><?php esc_html_e( 'Name', 'eg-forgejo-updater' ); ?></th><td style="padding:6px 0"><strong><?php echo esc_html( $preview_data['plugin_name'] ); ?></strong></td></tr>
                    <tr style="border-bottom:1px solid #f0f0f0"><th style="text-align:left;padding:6px 12px 6px 0;color:#6b7280"><?php esc_html_e( 'Version', 'eg-forgejo-updater' ); ?></th><td style="padding:6px 0"><?php echo esc_html( $preview_data['version'] ); ?></td></tr>
                    <tr style="border-bottom:1px solid #f0f0f0"><th style="text-align:left;padding:6px 12px 6px 0;color:#6b7280"><?php esc_html_e( 'Author', 'eg-forgejo-updater' ); ?></th><td style="padding:6px 0"><?php echo esc_html( $preview_data['author'] ); ?></td></tr>
                    <tr><th style="text-align:left;padding:6px 12px 6px 0;color:#6b7280"><?php esc_html_e( 'Repository', 'eg-forgejo-updater' ); ?></th><td style="padding:6px 0"><a href="<?php echo esc_url( $preview_data['repo_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $preview_data['repo_url'] ); ?></a></td></tr>
                </table>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:12px">
                    <?php wp_nonce_field( 'eg_fu_install_' . $preview_key ); ?>
                    <input type="hidden" name="action" value="eg_fu_install">
                    <input type="hidden" name="preview_key" value="<?php echo esc_attr( $preview_key ); ?>">
                    <button type="submit" class="button button-primary"><?php esc_html_e( 'Install plugin', 'eg-forgejo-updater' ); ?></button>
                    <a href="<?php echo esc_url( admin_url( 'plugins.php?page=eg-forgejo-updater' ) ); ?>" class="button button-secondary" style="margin-left:8px"><?php esc_html_e( 'Cancel', 'eg-forgejo-updater' ); ?></a>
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
            wp_die( esc_html__( 'Unauthorized access.', 'eg-forgejo-updater' ) );
        }

        check_admin_referer( 'eg_fu_preview' );

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- esc_url_raw() è la funzione canonica WP per sanitizzare URL; nonce verificato alla riga precedente
        $repo_url = esc_url_raw( trim( wp_unslash( $_POST['repo_url'] ?? '' ) ) );
        $redirect = admin_url( 'plugins.php?page=eg-forgejo-updater' );
        $steps    = [];
        $all_ok   = true;

        $label_url      = __( 'URL format', 'eg-forgejo-updater' );
        $label_instance = __( 'Forgejo/Gitea instance', 'eg-forgejo-updater' );
        $label_repo     = __( 'Repository reachable', 'eg-forgejo-updater' );
        $label_download = __( 'PHP file download', 'eg-forgejo-updater' );

        // Step 1 — Formato URL + validazione host (anti-SSRF)
        $parsed = $this->parse_repo_url( $repo_url );
        if ( $parsed ) {
            [ 'base_url' => $base_url, 'owner' => $owner, 'repo' => $repo ] = $parsed;
            if ( ! $this->is_safe_host( $base_url ) ) {
                $steps[] = [ 'ok' => false, 'label' => $label_url, 'detail' => __( 'The host is unreachable or points to a private/reserved address.', 'eg-forgejo-updater' ) ];
                $all_ok  = false;
                $parsed  = null;
            } else {
                $steps[] = [ 'ok' => true, 'label' => $label_url, 'detail' => esc_html( "{$base_url}/{$owner}/{$repo}" ) ];
            }
        } else {
            $steps[] = [
                'ok'     => false,
                'label'  => $label_url,
                'detail' => sprintf(
                    /* translators: %s: expected URL format, wrapped in a code tag. */
                    __( 'Invalid URL. Expected format: %s', 'eg-forgejo-updater' ),
                    '<code>https://git.example.com/owner/repo</code>'
                ),
            ];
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
                $steps[]    = [
                    'ok'     => true,
                    'label'  => $label_instance,
                    'detail' => sprintf(
                        /* translators: %s: detected Forgejo/Gitea version number. */
                        __( 'Version %s detected', 'eg-forgejo-updater' ),
                        esc_html( $version_body['version'] )
                    ),
                ];
            } elseif ( $version_code === 401 ) {
                // 401 = istanza Forgejo valida ma token errato o mancante
                $is_forgejo = true;
                $steps[]    = [
                    'ok'     => true,
                    'label'  => $label_instance,
                    'detail' => sprintf(
                        /* translators: %s: wp-config.php file name, wrapped in a code tag. */
                        __( 'Instance detected (HTTP 401 — the token configured in %s is not valid, only public repositories will work)', 'eg-forgejo-updater' ),
                        '<code>wp-config.php</code>'
                    ),
                ];
            } elseif ( is_wp_error( $version_response ) ) {
                $steps[] = [
                    'ok'     => false,
                    'label'  => $label_instance,
                    'detail' => sprintf(
                        /* translators: %s: network error message. */
                        __( 'Network error: %s', 'eg-forgejo-updater' ),
                        esc_html( $version_response->get_error_message() )
                    ),
                ];
                $all_ok  = false;
            } else {
                $steps[] = [ 'ok' => false, 'label' => $label_instance, 'detail' => __( 'The address does not look like a Forgejo or Gitea instance. Check the URL.', 'eg-forgejo-updater' ) ];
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
                $steps[] = [
                    'ok'     => false,
                    'label'  => $label_repo,
                    'detail' => sprintf(
                        /* translators: %s: network error message. */
                        __( 'Network error: %s', 'eg-forgejo-updater' ),
                        esc_html( $repo_response->get_error_message() )
                    ),
                ];
                $all_ok  = false;
            } elseif ( $repo_code === 200 ) {
                $repo_exists = true;
                $steps[] = [
                    'ok'     => true,
                    'label'  => $label_repo,
                    'detail' => sprintf(
                        /* translators: %s: repository path, in owner/repo form. */
                        __( '%s found', 'eg-forgejo-updater' ),
                        esc_html( "{$owner}/{$repo}" )
                    ),
                ];
            } elseif ( $repo_code === 404 ) {
                $steps[] = [
                    'ok'     => false,
                    'label'  => $label_repo,
                    'detail' => sprintf(
                        /* translators: %s: wp-config.php file name, wrapped in a code tag. */
                        __( 'Repository not found. Check that the URL is correct. If the repository is private, a token must be configured in %s.', 'eg-forgejo-updater' ),
                        '<code>wp-config.php</code>'
                    ),
                ];
                $all_ok  = false;
            } else {
                $steps[] = [
                    'ok'     => false,
                    'label'  => $label_repo,
                    'detail' => sprintf(
                        /* translators: %d: HTTP status code. */
                        __( 'The server returned an error (HTTP %d). Please try again later.', 'eg-forgejo-updater' ),
                        (int) $repo_code
                    ),
                ];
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
                $steps[] = [
                    'ok'     => true,
                    'label'  => $label_download,
                    'detail' => sprintf(
                        /* translators: %s: plugin main file path, wrapped in a code tag. */
                        __( '%s downloaded successfully', 'eg-forgejo-updater' ),
                        '<code>' . esc_html( "{$repo}/{$repo}.php" ) . '</code>'
                    ),
                ];
            } elseif ( $http_code === 404 ) {
                $steps[] = [
                    'ok'     => false,
                    'label'  => $label_download,
                    'detail' => sprintf(
                        /* translators: %s: expected plugin main file name, wrapped in a code tag. */
                        __( 'File %s not found in the repository root. The plugin main file must be named after the repository.', 'eg-forgejo-updater' ),
                        '<code>' . esc_html( "{$repo}.php" ) . '</code>'
                    ),
                ];
                $all_ok  = false;
            } else {
                $detail = is_wp_error( $response )
                    ? sprintf(
                        /* translators: %s: network error message. */
                        __( 'Network error: %s', 'eg-forgejo-updater' ),
                        esc_html( $response->get_error_message() )
                    )
                    : sprintf(
                        /* translators: %d: HTTP status code. */
                        __( 'Unexpected error (HTTP %d). Please try again later.', 'eg-forgejo-updater' ),
                        (int) $http_code
                    );
                $steps[] = [ 'ok' => false, 'label' => $label_download, 'detail' => $detail ];
                $all_ok  = false;
            }
        }

        // Step 5 — Header Plugin Name
        $headers = $content ? $this->parse_plugin_headers( $content ) : [];
        if ( $content ) {
            /* translators: %s: plugin header name, e.g. "Plugin Name" or "Version". */
            $label_header_name = sprintf( __( '%s header', 'eg-forgejo-updater' ), 'Plugin Name' );
            if ( ! empty( $headers['plugin_name'] ) ) {
                $steps[] = [ 'ok' => true,  'label' => $label_header_name, 'detail' => esc_html( $headers['plugin_name'] ) ];
            } else {
                $steps[] = [
                    'ok'     => false,
                    'label'  => $label_header_name,
                    'detail' => sprintf(
                        /* translators: %s: plugin header name, wrapped in a code tag. */
                        __( 'Header %s not found', 'eg-forgejo-updater' ),
                        '<code>Plugin Name:</code>'
                    ),
                ];
                $all_ok  = false;
            }
        }

        // Step 6 — Header Version
        if ( $content ) {
            /* translators: %s: plugin header name, e.g. "Plugin Name" or "Version". */
            $label_header_version = sprintf( __( '%s header', 'eg-forgejo-updater' ), 'Version' );
            if ( ! empty( $headers['version'] ) ) {
                $steps[] = [ 'ok' => true,  'label' => $label_header_version, 'detail' => esc_html( $headers['version'] ) ];
            } else {
                $steps[] = [
                    'ok'     => false,
                    'label'  => $label_header_version,
                    'detail' => sprintf(
                        /* translators: %s: plugin header name, wrapped in a code tag. */
                        __( 'Header %s not found', 'eg-forgejo-updater' ),
                        '<code>Version:</code>'
                    ),
                ];
                $all_ok  = false;
            }
        }

        // Step 7 — Compatibilità EG Forgejo Updater
        if ( $content ) {
            $label_compat = __( 'Forgejo Updater compatibility', 'eg-forgejo-updater' );
            if ( ! empty( $headers['forgejo_uri'] ) ) {
                $steps[] = [
                    'ok'     => true,
                    'label'  => $label_compat,
                    'detail' => sprintf(
                        /* translators: %s: plugin header name, wrapped in a code tag. */
                        __( 'Header %s present', 'eg-forgejo-updater' ),
                        '<code>Forgejo Plugin URI</code>'
                    ),
                ];
            } else {
                $steps[] = [
                    'ok'     => false,
                    'label'  => $label_compat,
                    'detail' => sprintf(
                        /* translators: %s: plugin header name, wrapped in a code tag. */
                        __( 'Header %s missing — automatic updates will not work', 'eg-forgejo-updater' ),
                        '<code>Forgejo Plugin URI</code>'
                    ),
                ];
                $all_ok  = false;
            }
        }

        // Step 8 — Pacchetto: ultima release se esiste, altrimenti il branch
        $package = null;
        if ( $all_ok && $content ) {
            $branch      = $this->sanitize_branch( $headers['primary_branch'] ?? '' );
            $api         = new EG_Forgejo_API();
            $release     = $api->get_latest_release( $base_url, $owner, $repo );
            $label_pkg   = __( 'Package', 'eg-forgejo-updater' );

            if ( is_array( $release ) ) {
                $package = [ 'version' => $release['version'], 'download_url' => $release['download_url'] ];
                $steps[] = [
                    'ok'     => true,
                    'label'  => $label_pkg,
                    'detail' => sprintf(
                        /* translators: %s: release tag, wrapped in a code tag. */
                        __( 'Release %s', 'eg-forgejo-updater' ),
                        '<code>' . esc_html( $release['tag'] ) . '</code>'
                    ),
                ];
            } elseif ( null === $release ) {
                $package = [ 'version' => $headers['version'], 'download_url' => "{$base_url}/{$owner}/{$repo}/archive/{$branch}.zip" ];
                $steps[] = [
                    'ok'     => true,
                    'label'  => $label_pkg,
                    'detail' => sprintf(
                        /* translators: %s: branch name, wrapped in a code tag. */
                        __( 'Branch %s (no release published)', 'eg-forgejo-updater' ),
                        '<code>' . esc_html( $branch ) . '</code>'
                    ),
                ];
            } else {
                $steps[] = [
                    'ok'     => false,
                    'label'  => $label_pkg,
                    'detail' => sprintf(
                        /* translators: %d: HTTP status code. */
                        __( 'Unexpected error (HTTP %d). Please try again later.', 'eg-forgejo-updater' ),
                        $api->get_last_status_code()
                    ),
                ];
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
        if ( $all_ok && $content && $package ) {
            $preview_key = strtolower( wp_generate_password( 12, false ) );
            set_transient( 'eg_fu_preview_' . $preview_key, [
                'plugin_name'  => $headers['plugin_name'],
                'version'      => $package['version'],
                'author'       => $headers['author'] ?? '',
                'repo_url'     => "{$base_url}/{$owner}/{$repo}",
                'download_url' => $package['download_url'],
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
            wp_die( esc_html__( 'Unauthorized access.', 'eg-forgejo-updater' ) );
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

        // La cartella prende il nome del repo, qualunque sia quello dentro lo zip:
        // lo zip di una release può portare il nome che il repo aveva quando è stata creata.
        $folder = preg_match( '/^[A-Za-z0-9._-]+$/', (string) ( $data['repo'] ?? '' ) ) ? $data['repo'] : '';
        $rename = static function ( $source, $remote_source ) use ( $folder ) {
            global $wp_filesystem;
            if ( '' === $folder || is_wp_error( $source ) || ! $wp_filesystem ) {
                return $source;
            }
            $target = trailingslashit( $remote_source ) . $folder . '/';
            if ( untrailingslashit( $source ) !== untrailingslashit( $target ) && $wp_filesystem->move( $source, $target ) ) {
                return $target;
            }
            return $source;
        };
        add_filter( 'upgrader_source_selection', $rename, 20, 2 );

        $skin     = new WP_Ajax_Upgrader_Skin();
        $upgrader = new Plugin_Upgrader( $skin );
        $result   = $upgrader->install( $data['download_url'] );

        remove_filter( 'upgrader_source_selection', $rename, 20 );

        if ( is_wp_error( $result ) || $result === false ) {
            wp_safe_redirect( add_query_arg( 'eg_fu_error', 'install', $redirect ) );
            exit;
        }

        wp_safe_redirect( add_query_arg( 'eg_fu_installed', urlencode( $data['plugin_name'] ), $redirect ) );
        exit;
    }

    public function handle_delete(): void {
        if ( ! current_user_can( 'install_plugins' ) ) {
            wp_die( esc_html__( 'Unauthorized access.', 'eg-forgejo-updater' ) );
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
            wp_die( esc_html__( 'Unauthorized access.', 'eg-forgejo-updater' ) );
        }

        check_admin_referer( 'eg_fu_check' );
        EG_Forgejo_Updater::force_check();

        wp_safe_redirect( add_query_arg(
            'eg_fu_checked', '1',
            admin_url( 'plugins.php?page=eg-forgejo-updater' )
        ) );
        exit;
    }

    public function handle_channel(): void {
        if ( ! current_user_can( 'install_plugins' ) ) {
            wp_die( esc_html__( 'Unauthorized access.', 'eg-forgejo-updater' ) );
        }

        $plugin_file = sanitize_text_field( wp_unslash( $_POST['plugin_file'] ?? '' ) );
        check_admin_referer( 'eg_fu_channel_' . $plugin_file );

        $updater = $GLOBALS['eg_forgejo_updater'] ?? null;
        $managed = $updater ? $updater->get_managed_plugins() : [];

        if ( isset( $managed[ $plugin_file ] ) ) {
            $channels = get_option( EG_Forgejo_Updater::CHANNELS_OPTION, [] );
            $channels = is_array( $channels ) ? $channels : [];

            if ( 'forgejo' === sanitize_key( $_POST['channel'] ?? '' ) ) {
                $channels[ $plugin_file ] = 'forgejo';
            } else {
                unset( $channels[ $plugin_file ] );
            }

            update_option( EG_Forgejo_Updater::CHANNELS_OPTION, $channels );
            // Nuovo controllo completo: le voci di WordPress.org e la release Forgejo ripartono da zero.
            EG_Forgejo_Updater::force_check();
        }

        wp_safe_redirect( add_query_arg(
            'eg_fu_channel', '1',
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
            'eg_fu_deleted'   => [ 'success', __( 'Plugin removed from the list.', 'eg-forgejo-updater' ) ],
            'eg_fu_checked'   => [ 'success', __( 'Cache cleared. Updates checked again.', 'eg-forgejo-updater' ) ],
            'eg_fu_channel'   => [ 'success', __( 'Update channel changed.', 'eg-forgejo-updater' ) ],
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
                '<div class="notice notice-success is-dismissible"><p>%s</p></div>',
                wp_kses(
                    sprintf(
                        /* translators: 1: installed plugin name, 2: URL of the WordPress plugins list. */
                        __( 'Plugin <strong>%1$s</strong> installed successfully. Activate it from the <a href="%2$s">plugins list</a>.', 'eg-forgejo-updater' ),
                        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Recommended -- GET param PRG notice, già sanitizzato
                        esc_html( sanitize_text_field( wp_unslash( $_GET['eg_fu_installed'] ) ) ),
                        esc_url( admin_url( 'plugins.php' ) )
                    ),
                    [
                        'strong' => [],
                        'a'      => [ 'href' => [] ],
                    ]
                )
            );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET param PRG notice, solo display
        if ( isset( $_GET['eg_fu_error'] ) ) {
            $errors = [
                'url'        => __( 'Invalid URL. Paste the full URL of the Forgejo repository.', 'eg-forgejo-updater' ),
                'download'   => sprintf(
                    /* translators: %s: example plugin main file path, wrapped in a code tag. */
                    __( 'Could not download the plugin main file. Check that the repository is public and that the file is named after the repository (e.g. %s).', 'eg-forgejo-updater' ),
                    '<code>plugin-name/plugin-name.php</code>'
                ),
                'noheader'   => sprintf(
                    /* translators: %s: name of the "Forgejo Plugin URI" plugin header, wrapped in a code tag. */
                    __( 'Incompatible plugin: the %s header is missing. The plugin does not support automatic updates through EG Forgejo Updater.', 'eg-forgejo-updater' ),
                    '<code>Forgejo Plugin URI</code>'
                ),
                'incomplete' => sprintf(
                    /* translators: 1: "Plugin Name" header, 2: "Version" header, both wrapped in code tags. */
                    __( 'Incomplete plugin header: %1$s or %2$s is missing.', 'eg-forgejo-updater' ),
                    '<code>Plugin Name</code>',
                    '<code>Version</code>'
                ),
                'expired'    => __( 'Session expired. Start the installation again.', 'eg-forgejo-updater' ),
                'install'    => sprintf(
                    /* translators: %s: wp-content/plugins/ directory path, wrapped in a code tag. */
                    __( 'Installation failed. Check the permissions of the %s directory.', 'eg-forgejo-updater' ),
                    '<code>wp-content/plugins/</code>'
                ),
            ];
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET param PRG notice, solo display
            $code    = sanitize_key( $_GET['eg_fu_error'] );
            $message = $errors[ $code ] ?? __( 'Unknown error.', 'eg-forgejo-updater' );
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
            <strong><?php esc_html_e( 'Token:', 'eg-forgejo-updater' ); ?></strong>&nbsp;
            <?php if ( $has_token ): ?>
                <?php echo $ok; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML hardcoded interno ?> <?php esc_html_e( 'Configured — private repositories supported', 'eg-forgejo-updater' ); ?>
            <?php else: ?>
                <?php echo $warn; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML hardcoded interno ?> <?php
                    echo wp_kses(
                        sprintf(
                            /* translators: 1: FORGEJO_ACCESS_TOKEN constant name, 2: wp-config.php file name, both wrapped in code tags. */
                            __( '%1$s not defined in %2$s — public repositories only', 'eg-forgejo-updater' ),
                            '<code>FORGEJO_ACCESS_TOKEN</code>',
                            '<code>wp-config.php</code>'
                        ),
                        [ 'code' => [] ]
                    );
                ?>
            <?php endif; ?>
        </div>
        <?php
    }
}
