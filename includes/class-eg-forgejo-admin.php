<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EG_Forgejo_Admin {

    public function __construct() {
        add_action( 'admin_menu',                [ $this, 'add_menu' ] );
        add_action( 'admin_post_eg_fu_add',      [ $this, 'handle_add' ] );
        add_action( 'admin_post_eg_fu_delete',   [ $this, 'handle_delete' ] );
        add_action( 'admin_post_eg_fu_check',    [ $this, 'handle_check' ] );
        add_action( 'admin_notices',             [ $this, 'admin_notices' ] );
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

        $api        = new EG_Forgejo_API();
        $plugins    = get_option( 'eg_forgejo_updater_plugins', [] );
        $all_wp     = get_plugins();
        $base_url   = $api->get_base_url();
        $has_token  = $api->has_token();
        ?>
        <div class="wrap">
            <h1>EG Forgejo Updater</h1>

            <?php $this->render_config_status( $base_url, $has_token ); ?>

            <h2 style="margin-top:24px">Plugin gestiti</h2>

            <?php if ( ! empty( $plugins ) ): ?>
            <table class="wp-list-table widefat fixed striped" style="margin-top:8px">
                <thead>
                    <tr>
                        <th style="width:28%">Plugin</th>
                        <th style="width:14%">Installata</th>
                        <th style="width:14%">Remota</th>
                        <th style="width:28%">Repository</th>
                        <th style="width:16%">Azioni</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ( $plugins as $plugin_file => $config ):
                    $wp_data          = $all_wp[ $plugin_file ] ?? [];
                    $installed_ver    = $wp_data['Version'] ?? 'N/A';
                    $cached           = get_transient( EG_Forgejo_Updater::TRANSIENT_PREFIX . md5( $plugin_file ) );
                    $remote_ver       = $cached ? $cached['version'] : '—';
                    $has_update       = $cached && version_compare( $cached['version'], $installed_ver, '>' );
                    $repo_url         = $base_url . '/' . $config['owner'] . '/' . $config['repo'];
                    $update_url       = wp_nonce_url(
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
                        <?php if ( $has_update ): ?>
                            <a href="<?php echo esc_url( $update_url ); ?>" class="button button-primary button-small">Aggiorna</a>
                        <?php endif; ?>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
                            <?php wp_nonce_field( 'eg_fu_delete_' . $plugin_file ); ?>
                            <input type="hidden" name="action" value="eg_fu_delete">
                            <input type="hidden" name="plugin_file" value="<?php echo esc_attr( $plugin_file ); ?>">
                            <button type="submit" class="button button-small"
                                onclick="return confirm('Rimuovere <?php echo esc_js( $config['name'] ?? $plugin_file ); ?> dalla lista?')">
                                Rimuovi
                            </button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
                <p style="color:#888">Nessun plugin configurato. Aggiungine uno qui sotto.</p>
            <?php endif; ?>

            <!-- Pulsante controlla aggiornamenti -->
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:16px">
                <?php wp_nonce_field( 'eg_fu_check' ); ?>
                <input type="hidden" name="action" value="eg_fu_check">
                <button type="submit" class="button button-secondary">
                    &#8635; Controlla aggiornamenti ora
                </button>
            </form>

            <!-- Form aggiunta nuovo plugin -->
            <h2 style="margin-top:32px">Aggiungi plugin</h2>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'eg_fu_add' ); ?>
                <input type="hidden" name="action" value="eg_fu_add">
                <table class="form-table" style="max-width:600px">
                    <tr>
                        <th scope="row"><label for="eg_fu_plugin_file">Plugin installato</label></th>
                        <td>
                            <select name="plugin_file" id="eg_fu_plugin_file" style="min-width:300px">
                                <option value="">— Seleziona plugin —</option>
                                <?php foreach ( $all_wp as $file => $data ):
                                    if ( isset( $plugins[ $file ] ) ) continue; ?>
                                <option value="<?php echo esc_attr( $file ); ?>">
                                    <?php echo esc_html( $data['Name'] . ' (' . $data['Version'] . ')' ); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="eg_fu_owner">Owner Forgejo</label></th>
                        <td>
                            <input type="text" name="owner" id="eg_fu_owner" class="regular-text"
                                placeholder="es. emanuele" value="">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="eg_fu_repo">Nome repository</label></th>
                        <td>
                            <input type="text" name="repo" id="eg_fu_repo" class="regular-text"
                                placeholder="es. eg-fediverso-box" value="">
                            <p class="description">
                                Il nome del repo deve corrispondere allo slug del plugin.
                                Le release devono avere un tag numerico (es. 1.2.3 o v1.2.3).
                            </p>
                        </td>
                    </tr>
                </table>
                <p class="submit">
                    <button type="submit" class="button button-primary">Aggiungi plugin</button>
                </p>
            </form>
        </div>
        <?php
    }

    private function render_config_status( string $base_url, bool $has_token ): void {
        $ok    = '<span style="color:#008a20">&#10003;</span>';
        $warn  = '<span style="color:#d63638">&#10007;</span>';
        ?>
        <div style="background:#fff;border:1px solid #ccd0d4;border-left:4px solid <?php echo $base_url ? '#008a20' : '#d63638'; ?>;padding:10px 14px;margin-top:16px;border-radius:2px">
            <strong>Istanza Forgejo:</strong>&nbsp;
            <?php if ( $base_url ): ?>
                <?php echo $ok; ?> <code><?php echo esc_html( $base_url ); ?></code>
            <?php else: ?>
                <?php echo $warn; ?> <code>FORGEJO_BASE_URL</code> non definita in <code>wp-config.php</code>
            <?php endif; ?>
            &nbsp;&nbsp;|&nbsp;&nbsp;
            <strong>Token:</strong>&nbsp;
            <?php if ( $has_token ): ?>
                <?php echo $ok; ?> Configurato — repo privati supportati
            <?php else: ?>
                <span style="color:#888">&#8212;</span> Non configurato — solo repo pubblici
            <?php endif; ?>
        </div>
        <?php
    }

    public function admin_notices(): void {
        $screen = get_current_screen();
        if ( ! $screen || $screen->id !== 'plugins_page_eg-forgejo-updater' ) {
            return;
        }

        $notices = [
            'eg_fu_added'   => [ 'success', 'Plugin aggiunto correttamente.' ],
            'eg_fu_deleted' => [ 'success', 'Plugin rimosso dalla lista.' ],
            'eg_fu_checked' => [ 'success', 'Cache svuotata. Aggiornamenti ricontrollati.' ],
            'eg_fu_error'   => [ 'error',   'Errore: compilare tutti i campi richiesti.' ],
        ];

        foreach ( $notices as $param => [ $type, $message ] ) {
            if ( isset( $_GET[ $param ] ) ) {
                printf(
                    '<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
                    esc_attr( $type ),
                    esc_html( $message )
                );
            }
        }
    }

    public function handle_add(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Accesso non autorizzato.' );
        }

        check_admin_referer( 'eg_fu_add' );

        $plugin_file = sanitize_text_field( wp_unslash( $_POST['plugin_file'] ?? '' ) );
        $owner       = preg_replace( '/[^a-zA-Z0-9._-]/', '', wp_unslash( $_POST['owner'] ?? '' ) );
        $repo        = preg_replace( '/[^a-zA-Z0-9._-]/', '', wp_unslash( $_POST['repo'] ?? '' ) );

        $redirect = admin_url( 'plugins.php?page=eg-forgejo-updater' );

        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $all_wp = get_plugins();

        if ( ! $plugin_file || ! $owner || ! $repo || ! isset( $all_wp[ $plugin_file ] ) ) {
            wp_safe_redirect( add_query_arg( 'eg_fu_error', '1', $redirect ) );
            exit;
        }

        $plugins = get_option( 'eg_forgejo_updater_plugins', [] );

        $plugins[ $plugin_file ] = [
            'owner' => $owner,
            'repo'  => $repo,
            'name'  => $all_wp[ $plugin_file ]['Name'] ?? $plugin_file,
        ];

        update_option( 'eg_forgejo_updater_plugins', $plugins, false );

        wp_safe_redirect( add_query_arg( 'eg_fu_added', '1', $redirect ) );
        exit;
    }

    public function handle_delete(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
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
        if ( ! current_user_can( 'manage_options' ) ) {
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
}
