<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Gutenberg block for Mortgage Calculator.
 * 
 * Provides a public interface for mortgage calculations using HMAC tokens
 * that work with cached pages.
 */
class MCA_Block {

    /**
     * Initialize block registration.
     */
    public static function init() {
        add_action('init', [__CLASS__, 'register_block']);
    }

    /**
     * Register the Gutenberg block with scripts and styles.
     * 
     * Creates block 'mca/simulador-hipoteca' with embedded HMAC token
     * for secure API access on cached pages.
     */
    public static function register_block() {
        wp_register_script(
            'mca-block',
            MCA_PLUGIN_URL . 'assets/mortgage-block.js',
            ['wp-blocks', 'wp-element', 'wp-components', 'wp-i18n', 'wp-block-editor'],
            MCA_Utils::asset_version('assets/mortgage-block.js'),
            true
        );

        wp_localize_script('mca-block', 'mcaBlock', [
            'endpoints' => [
                'calculate' => esc_url_raw(rest_url('mortgage/v1/block-calculate')),
                'schedule'  => esc_url_raw(rest_url('mortgage/v1/block-schedule')),
            ],
        ]);

        wp_register_style(
            'mca-block-style',
            MCA_PLUGIN_URL . 'assets/mortgage-block.css',
            [],
            MCA_Utils::asset_version('assets/mortgage-block.css')
        );

        register_block_type('mca/simulador-hipoteca', [
            'editor_script'   => 'mca-block',
            'script'          => 'mca-block',
            'style'           => 'mca-block-style',
            'render_callback' => [__CLASS__, 'render_block'],
        ]);
    }

    /**
     * Render the mortgage calculator block on frontend.
     * 
     * Creates a signed HMAC token for secure API access and renders
     * the calculator HTML with embedded endpoints and token.
     * 
     * @param array  $attributes Block attributes from Gutenberg editor.
     * @param string $content    Block inner content.
     * @return string Rendered HTML for the mortgage calculator block.
     */
    public static function render_block(array $attributes = [], string $content = ''): string {
        wp_enqueue_script('mca-block');
        wp_enqueue_style('mca-block-style');

        $calc  = esc_url_raw(rest_url('mortgage/v1/block-calculate'));
        $sched = esc_url_raw(rest_url('mortgage/v1/block-schedule'));

        // Create a signed token for this instance (payload can include post_id)
        $payload = [
            'endpoints' => ['/mortgage/v1/block-calculate','/mortgage/v1/block-schedule'],
            'post_id' => get_the_ID() ?: 0,
        ];
        $token = MCA_Utils::create_signed_token($payload);

        return sprintf(
            '<div class="mca-mortgage-block" data-endpoint-calc="%s" data-endpoint-schedule="%s" data-mca-token="%s"></div>',
            esc_attr($calc),
            esc_attr($sched),
            esc_attr($token)
        );
    }
}