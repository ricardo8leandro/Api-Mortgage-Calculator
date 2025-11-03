<?php
if (!defined('ABSPATH')) { exit; }

/**
 * URL rewrite rules for friendly API endpoints.
 * 
 * Transforms /wp-json/mortgage/v1/* into /api/mortgage/* for cleaner URLs
 * and provides Swagger UI documentation interface.
 */
class MCA_Rewrites {

    /**
     * Initialize rewrite hooks.
     */
    public static function init() {
        add_action('init', [__CLASS__, 'add_rules']);
        add_filter('query_vars', [__CLASS__, 'register_query_vars']);
        add_action('template_redirect', [__CLASS__, 'render_swagger_docs']);
    }

    /**
     * Add URL rewrite rules for API endpoints.
     * 
     * Maps friendly URLs to REST routes:
     * - /api/mortgage/calculate -> /wp-json/mortgage/v1/calculate  
     * - /api/mortgage/docs -> Swagger UI interface
     */
    public static function add_rules() {
        add_rewrite_rule('^api/mortgage/calculate/?$', 'index.php?rest_route=/mortgage/v1/calculate', 'top');
        add_rewrite_rule('^api/mortgage/schedule/?$',  'index.php?rest_route=/mortgage/v1/schedule',  'top');
        add_rewrite_rule('^api/mortgage/openapi\.json/?$', 'index.php?rest_route=/mortgage/v1/openapi', 'top');
        add_rewrite_rule('^api/mortgage/docs/?$', 'index.php?mca_swagger_docs=1', 'top');
    }

    /**
     * Register custom query variables.
     * 
     * @param array $vars Existing query variables.
     * @return array Modified query variables.
     */
    public static function register_query_vars(array $vars): array {
        $vars[] = 'mca_swagger_docs';
        return $vars;
    }

    /**
     * Render Swagger UI documentation page.
     * 
     * Serves the interactive API documentation interface using Swagger UI.
     * Triggered when accessing /api/mortgage/docs.
     */
    public static function render_swagger_docs(): void {
        if (!get_query_var('mca_swagger_docs')) {
            return;
        }

        if (function_exists('ob_get_level')) {
            while (ob_get_level() > 0) {
                @ob_end_clean();
            }
        }
        nocache_headers();
        header('Content-Type: text/html; charset=UTF-8');

        $openapi_url = esc_url_raw(rest_url('mortgage/v1/openapi'));
        echo '<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Mortgage Calculator API — Docs</title>
<link rel="stylesheet" href="https://unpkg.com/swagger-ui-dist@5/swagger-ui.css" />
<style>html,body{margin:0;padding:0;height:100%}.swagger-ui{min-height:100vh}</style>
</head>
<body>
<div id="swagger-ui"></div>
<script src="https://unpkg.com/swagger-ui-dist@5/swagger-ui-bundle.js"></script>
<script src="https://unpkg.com/swagger-ui-dist@5/swagger-ui-standalone-preset.js"></script>
<script>
window.ui = SwaggerUIBundle({
  url: "'.$openapi_url.'",
  dom_id: "#swagger-ui",
  presets: [SwaggerUIBundle.presets.apis, SwaggerUIStandalonePreset],
  layout: "BaseLayout",
  deepLinking: true
});
</script>
</body>
</html>';
        exit;
    }
}