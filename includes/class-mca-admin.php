<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Admin interface for Mortgage Calculator API plugin.
 * 
 * Handles token generation, management, and admin page rendering.
 */
class MCA_Admin {

    /**
     * Initialize admin hooks.
     */
    public static function init() {
        add_action('admin_menu', [__CLASS__, 'register_menu']);
        add_action('admin_post_ms_generate_token', [__CLASS__, 'handle_generate_token']);
        add_action('admin_post_ms_revoke_token',   [__CLASS__, 'handle_revoke_token']);
    }

    /**
     * Register admin menu page under Settings.
     */
    public static function register_menu() {
        add_options_page(
            __('Simulador - API Bearer Token', 'mortgage-calculator-api'),
            __('Simulador API Token', 'mortgage-calculator-api'),
            'manage_options',
            'mca-api-token',
            [__CLASS__, 'render_admin_page']
        );
    }

    /**
     * Handle token generation request.
     * 
     * Creates a new 64-character token, stores its hash, and shows plain token
     * to admin via transient (expires in 10 minutes for security).
     */
    public static function handle_generate_token() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Permissão negada', 'mortgage-calculator-api'), 403);
        }
        check_admin_referer('ms_generate_token_action', 'ms_generate_token_nonce');

        try {
            $token = bin2hex(random_bytes(32));
        } catch (Exception $e) {
            $token = wp_generate_password(64, false, false);
        }

        $hash = password_hash($token, PASSWORD_DEFAULT);
        update_option(MCA_OPTION_TOKEN_HASH, $hash, false);

        set_transient('mca_api_token_plain_' . get_current_user_id(), $token, 10 * MINUTE_IN_SECONDS);

        wp_safe_redirect(add_query_arg('generated', '1', admin_url('options-general.php?page=mca-api-token')));
        exit;
    }

    /**
     * Handle token revocation request.
     * 
     * Deletes both the stored token hash and any existing plain token
     * transient, effectively invalidating all API access.
     */
    public static function handle_revoke_token(): void {
        if (!current_user_can('manage_options')) {
            wp_die(__('Permissão negada', 'mortgage-calculator-api'), 403);
        }
        check_admin_referer('ms_revoke_token_action', 'ms_revoke_token_nonce');

        delete_option(MCA_OPTION_TOKEN_HASH);
        delete_transient('mca_api_token_plain_' . get_current_user_id());

        wp_safe_redirect(add_query_arg('revoked', '1', admin_url('options-general.php?page=mca-api-token')));
        exit;
    }

    /**
     * Render the admin settings page.
     * 
     * Displays token management interface with generation/revocation
     * buttons and API endpoint documentation.
     */
    public static function render_admin_page(): void {
        if (!current_user_can('manage_options')) {
            return;
        }

        $friendly_calc  = home_url('/api/mortgage/calculate');
        $friendly_sched = home_url('/api/mortgage/schedule');

        $has_hash   = (bool) get_option(MCA_OPTION_TOKEN_HASH, '');
        $show_token = isset($_GET['generated']);
        $token      = $show_token ? get_transient('mca_api_token_plain_' . get_current_user_id()) : '';

        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Simulador - API Bearer Token', 'mortgage-calculator-api'); ?></h1>

            <?php if ( isset( $_GET['generated'] ) ) : ?>
                <div class="notice notice-success"><p><?php esc_html_e('Token gerado com sucesso. Copie-o agora: ele não será mostrado novamente após você sair desta página.', 'mortgage-calculator-api'); ?></p></div>
            <?php elseif ( isset( $_GET['revoked'] ) ) : ?>
                <div class="notice notice-success"><p><?php esc_html_e('Token revogado.', 'mortgage-calculator-api'); ?></p></div>
            <?php endif; ?>

            <table class="form-table" role="presentation">
                <tbody>
                    <tr>
                        <th scope="row"><?php esc_html_e('Token atual', 'mortgage-calculator-api'); ?></th>
                        <td>
                            <?php if ( $token ) : ?>
                                <input type="password" readonly class="regular-text" id="ms_api_token_field" value="<?php echo esc_attr( $token ); ?>" />
                                <button class="button" id="ms_copy_token_button" type="button"><?php esc_html_e('Copiar', 'mortgage-calculator-api'); ?></button>
                                <p class="description"><?php esc_html_e('O token só é mostrado aqui (logo após gerar). Se perder, gere um novo.', 'mortgage-calculator-api'); ?></p>
                            <?php else : ?>
                                <?php if ( $has_hash ) : ?>
                                    <span><?php esc_html_e('Um token está configurado, mas é oculto por segurança. Gere um novo para visualizar novamente.', 'mortgage-calculator-api'); ?></span>
                                <?php else : ?>
                                    <span><?php esc_html_e('Nenhum token configurado.', 'mortgage-calculator-api'); ?></span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Gerar novo token', 'mortgage-calculator-api'); ?></th>
                        <td>
                            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                                <?php wp_nonce_field( 'ms_generate_token_action', 'ms_generate_token_nonce' ); ?>
                                <input type="hidden" name="action" value="ms_generate_token" />
                                <button class="button button-primary" type="submit"><?php esc_html_e('Gerar novo token', 'mortgage-calculator-api'); ?></button>
                                <p class="description"><?php esc_html_e('Gerar um novo token substitui o atual.', 'mortgage-calculator-api'); ?></p>
                            </form>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Revogar token', 'mortgage-calculator-api'); ?></th>
                        <td>
                            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                                <?php wp_nonce_field( 'ms_revoke_token_action', 'ms_revoke_token_nonce' ); ?>
                                <input type="hidden" name="action" value="ms_revoke_token" />
                                <button class="button" style="color:#a00;border-color:#a00;" type="submit"><?php esc_html_e('Revogar token', 'mortgage-calculator-api'); ?></button>
                                <p class="description"><?php esc_html_e('Revogar remove o token do banco de dados. Chamadas externas protegidas falharão até gerar um novo.', 'mortgage-calculator-api'); ?></p>
                            </form>
                        </td>
                    </tr>
                </tbody>
            </table>

            <h2><?php esc_html_e('Endpoints protegidos (amigáveis)', 'mortgage-calculator-api'); ?></h2>
            <ul>
                <li><code><?php echo esc_html( 'POST ' . $friendly_calc ); ?></code> — <?php esc_html_e('cálculo (Authorization: Bearer <TOKEN>)', 'mortgage-calculator-api'); ?></li>
                <li><code><?php echo esc_html( 'POST ' . $friendly_sched ); ?></code> — <?php esc_html_e('tabela (Authorization: Bearer <TOKEN>)', 'mortgage-calculator-api'); ?></li>
            </ul>

            <p><?php esc_html_e('Documentação:', 'mortgage-calculator-api'); ?></p>
            <ul>
                <li><a href="<?php echo esc_url( home_url('/api/mortgage/docs') ); ?>" target="_blank" rel="noopener"><?php esc_html_e('Swagger UI', 'mortgage-calculator-api'); ?></a></li>
                <li><a href="<?php echo esc_url( home_url('/api/mortgage/openapi.json') ); ?>" target="_blank" rel="noopener"><?php esc_html_e('OpenAPI JSON', 'mortgage-calculator-api'); ?></a></li>
            </ul>

            <script>
            (function() {
                const btn = document.getElementById('ms_copy_token_button');
                const field = document.getElementById('ms_api_token_field');
                if (btn && field) {
                    btn.addEventListener('click', function(e) {
                        e.preventDefault();
                        field.type = 'text';
                        field.select();
                        field.setSelectionRange(0, 99999);
                        try {
                            const ok = document.execCommand('copy');
                            if (ok) {
                                btn.textContent = 'Copiado!';
                                setTimeout(() => {
                                    btn.textContent = 'Copiar';
                                    field.type = 'password';
                                }, 1500);
                            }
                        } catch (err) {
                            alert('Não foi possível copiar. Selecione e copie manualmente.');
                            field.type = 'password';
                        }
                    });
                }
            })();
            </script>
        </div>
        <?php
    }
}