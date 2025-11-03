<?php
/**
 * Uninstall script for Mortgage Calculator API plugin.
 * 
 * This file is executed when the plugin is deleted from WordPress admin.
 * It removes all plugin-related data from the database to ensure clean
 * uninstallation without leaving any traces.
 * 
 * @package MortgageCalculatorAPI
 * @version 2.1.0
 * @since 1.0.0
 * @author ricardo8leandro
 * @license GPL-2.0-or-later
 */

// If uninstall not called from WordPress, exit immediately
if (!defined('WP_UNINSTALL_PLUGIN')) { 
    exit; 
}

/**
 * Clean up plugin options from database.
 * 
 * Removes all options created by the plugin:
 * - mca_api_token_hash: Bearer token hash for API authentication
 * - mca_hmac_secret: Secret key for HMAC token signing
 */
function mca_cleanup_database(): void {
    // Remove options created by plugin
    delete_option('mca_api_token_hash');
    delete_option('mca_hmac_secret');
    
    // Clean up any remaining transients (belt and suspenders approach)
    global $wpdb;
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_mca_api_token_plain_%'");
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_mca_api_token_plain_%'");
}

// Execute cleanup
mca_cleanup_database();