<?php
if (!defined('ABSPATH')) { exit; }

/** Translate old stored markup without claiming an unprefixed shortcode name.
 * Leave escaped examples and another plugin's registered tag untouched. No
 * stored content, revisions, widget settings or third-party metadata is edited.
 * Core continues its content pipeline; the prefixed shortcode sanitizes its
 * conditional output after deciding the country audience.
 */
function wplocation_prepare_legacy_content($content) {
    if (!is_string($content) || stripos($content, 'locationtarget') === false || shortcode_exists('locationtarget')) { return $content; }
    $converted = preg_replace('/(?<!\[)\[(\/?)locationtarget(?=[\s\]\/])/i', '[$1wplocation_target', $content);
    return is_string($converted) ? $converted : '';
}
add_filter('the_content', 'wplocation_prepare_legacy_content', 8);
add_filter('widget_text_content', 'wplocation_prepare_legacy_content', 8);
add_filter('widget_block_content', 'wplocation_prepare_legacy_content', 8);

/** A bounded, cached admin check; never scan content on visitor requests. */
function wplocation_has_legacy_content() {
    $cached = get_transient('wplocation_legacy_content');
    if ($cached !== false) { return $cached === 'yes'; }
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A bounded legacy-marker probe is cached for one hour per site.
    $found = $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ('revision','attachment') AND post_status NOT IN ('trash','auto-draft','inherit') AND post_content LIKE %s LIMIT 1", '%' . $wpdb->esc_like('[locationtarget') . '%'));
    set_transient('wplocation_legacy_content', $found ? 'yes' : 'no', HOUR_IN_SECONDS);
    return (bool) $found;
}
function wplocation_clear_content_summary() {
    delete_transient('wplocation_legacy_content');
    delete_transient('wplocation_rule_summary');
}
add_action('save_post', 'wplocation_clear_content_summary');
add_action('deleted_post', 'wplocation_clear_content_summary');
add_action('deleted_term', 'wplocation_clear_content_summary');

/** Show recovery steps within the plugin, without silently copying obsolete data. */
function wplocation_render_upgrade_guidance() {
    $missing = !is_file(wplocation_database_path()) && !wplocation_country_source_admin_status();
    $legacy = wplocation_has_legacy_content();
    if (!$legacy && !$missing) { return; }
    echo '<section class="wplocation-panel wplocation-upgrade-guidance"><p class="wplocation-label">' . esc_html__('SETUP & EXISTING CONTENT', 'wplocation') . '</p><h2>' . esc_html($missing ? __('Connect your country source', 'wplocation') : __('Your older content stays editable', 'wplocation')) . '</h2>';
    if ($missing) { echo '<p>' . esc_html__('Select a current, licensed GeoLite2 Country database outside the plugin folder, or use your own MaxMind account. No database is bundled. If an old build stored its database inside the replaced plugin folder, configure a new private source. Your saved audience rules are retained; country-targeted content stays hidden while a country cannot be determined.', 'wplocation') . '</p>'; }
    if ($legacy) { echo '<p>' . esc_html__('Older [locationtarget] markup is translated to [wplocation_target] during standard post and text-widget rendering. Saved content and revisions are unchanged. Use the prefixed tag for new content; review page-builder fields, custom integrations and direct do_shortcode() calls separately. Another plugin that registers the old tag keeps ownership of it.', 'wplocation') . '</p>'; }
    echo '<div class="wplocation-source-actions"><a class="button button-primary" href="' . esc_url(wplocation_admin_url(array('tab' => 'settings'))) . '">' . esc_html__('Set up country data', 'wplocation') . '</a><a class="button" href="https://wplocation.com/documentation/installation/">' . esc_html__('Safe upgrade guide', 'wplocation') . '</a></div></section>';
}
