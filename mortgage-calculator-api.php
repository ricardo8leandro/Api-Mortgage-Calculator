<?php
/**
 * Plugin Name: Mortgage Calculator API
 * Description: API REST para cálculo de prestação (Amortização Francesa) com Bearer token, tabela de amortização, bloco Gutenberg (token HMAC público) e documentação Swagger/OpenAPI.
 * Version: 2.1.0
 * Author: ricardo8leandro
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Text Domain: mortgage-calculator-api
 * 
 * @package MortgageCalculatorAPI
 * @version 2.1.0
 * @author ricardo8leandro
 * @license GPL-2.0-or-later
 */

if (!defined('ABSPATH')) {
    exit;
}

// Plugin constants
define('MCA_VERSION', '2.1.0');
define('MCA_OPTION_TOKEN_HASH', 'mca_api_token_hash');
define('MCA_PLUGIN_FILE', __FILE__);
define('MCA_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('MCA_PLUGIN_URL', plugin_dir_url(__FILE__));

// Load required classes
require_once MCA_PLUGIN_DIR . 'includes/class-mca-utils.php';
require_once MCA_PLUGIN_DIR . 'includes/class-mca-rewrites.php';
require_once MCA_PLUGIN_DIR . 'includes/class-mca-rest.php';
require_once MCA_PLUGIN_DIR . 'includes/class-mca-admin.php';
require_once MCA_PLUGIN_DIR . 'includes/class-mca-block.php';

/**
 * Initialize plugin after WordPress loads.
 */
add_action('plugins_loaded', function (): void {
    load_plugin_textdomain('mortgage-calculator-api', false, dirname(plugin_basename(__FILE__)) . '/languages');
    MCA_Rewrites::init();
    MCA_REST::init();
    MCA_Admin::init();
    MCA_Block::init();
});

/**
 * Plugin activation hook.
 * 
 * Ensures HMAC secret exists and flushes rewrite rules.
 */
function mca_activate(): void {
    // Ensure secret exists and rewrite rules are registered
    MCA_Utils::get_hmac_secret();
    MCA_Rewrites::add_rules();
    flush_rewrite_rules();
}
register_activation_hook(__FILE__, 'mca_activate');

/**
 * Plugin deactivation hook.
 * 
 * Flushes rewrite rules to clean up URL rewrites.
 */
function mca_deactivate(): void {
    flush_rewrite_rules();
}
register_deactivation_hook(__FILE__, 'mca_deactivate');