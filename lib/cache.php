<?php
if (!defined('ABSPATH')) { exit; }
/** Best-effort purge for WP Super Cache; other caches require separate handling. */
function wplocation_purge_supported_cache() {
    delete_transient('wplocation_rule_summary');
    if (defined('WPCACHEHOME') && function_exists('wp_cache_clear_cache')) {
        wp_cache_clear_cache(is_multisite() ? get_current_blog_id() : 0);
        return true;
    }
    return false;
}
function wplocation_activate() {
    // A migrated standalone site may retain this scheduled event after its
    // old plugin directory is removed. This edition does not handle DB-IP.
    wp_clear_scheduled_hook('wplocation_dbip_update_event');
    wplocation_purge_supported_cache();
}
register_activation_hook(WPLOCATION_PLUGIN_FILE, 'wplocation_activate');
register_deactivation_hook(WPLOCATION_PLUGIN_FILE, 'wplocation_purge_supported_cache');

/** The old plugin code handles the update request, so also check on the first
 * request that loads the new version. A previously cached page can still be
 * served before WordPress receives that request. */
function wplocation_purge_on_version_change() {
    if (get_option('wplocation_cache_version') !== WPLOCATION_VERSION) {
        wplocation_purge_supported_cache();
        update_option('wplocation_cache_version', WPLOCATION_VERSION, false);
    }
}
add_action('init', 'wplocation_purge_on_version_change', 5);

/** A plugin update need not run the activation hook. Purge our supported cache
 * when WordPress finishes an upgrade that includes this plugin. */
function wplocation_purge_after_upgrade($upgrader, $details) {
    if (!is_array($details) || ($details['action'] ?? '') !== 'update' || ($details['type'] ?? '') !== 'plugin') { return; }
    $plugins = isset($details['plugins']) && is_array($details['plugins']) ? $details['plugins'] : array();
    if (isset($details['plugin']) && is_string($details['plugin'])) { $plugins[] = $details['plugin']; }
    if (in_array(plugin_basename(WPLOCATION_PLUGIN_FILE), $plugins, true)) { wplocation_purge_supported_cache(); }
}
add_action('upgrader_process_complete', 'wplocation_purge_after_upgrade', 10, 2);
