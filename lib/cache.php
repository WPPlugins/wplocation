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
    // One dismissible admin notice points to guided setup; no activation redirect.
    update_option('wplocation_show_setup_notice', '1', false);
}
register_activation_hook(WPLOCATION_PLUGIN_FILE, 'wplocation_activate');
register_deactivation_hook(WPLOCATION_PLUGIN_FILE, 'wplocation_purge_supported_cache');

/** Dismissible first-run notice so installs reach a working country source. */
function wplocation_setup_welcome_notice() {
    if (!current_user_can('manage_options') || get_option('wplocation_show_setup_notice') !== '1') { return; }
    if (wplocation_country_source_admin_status() || (is_string(wplocation_database_path()) && is_file(wplocation_database_path()) && is_readable(wplocation_database_path()))) {
        delete_option('wplocation_show_setup_notice');
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects where a status notice is displayed.
    $own_screen = isset($_GET['page']) && is_string($_GET['page']) && strpos(sanitize_key(wp_unslash($_GET['page'])), 'wplocation') === 0;
    if ($own_screen) { return; }
    echo '<div class="notice notice-info is-dismissible"><p><strong>' . esc_html__('WPLocation needs a country source before rules can work.', 'wplocation') . '</strong> ';
    echo esc_html__('If the site is on Cloudflare, enable the Cloudflare country header. Otherwise connect a private GeoLite2 Country file or download one with your own MaxMind account. WPLocation does not sell lookup credits for Free.', 'wplocation');
    echo ' <a href="' . esc_url(wplocation_admin_url(array('tab' => 'setup'))) . '">' . esc_html__('Start guided setup', 'wplocation') . '</a>';
    echo ' · <a href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=wplocation_dismiss_setup_notice'), 'wplocation_dismiss_setup_notice')) . '">' . esc_html__('Dismiss', 'wplocation') . '</a></p></div>';
}
add_action('admin_notices', 'wplocation_setup_welcome_notice');

function wplocation_dismiss_setup_notice() {
    if (!current_user_can('manage_options')) { wp_die(esc_html__('You cannot manage WPLocation settings.', 'wplocation')); }
    check_admin_referer('wplocation_dismiss_setup_notice');
    delete_option('wplocation_show_setup_notice');
    wp_safe_redirect(wp_get_referer() ? wp_get_referer() : admin_url());
    exit;
}
add_action('admin_post_wplocation_dismiss_setup_notice', 'wplocation_dismiss_setup_notice');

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
