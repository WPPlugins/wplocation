<?php
if (!defined('ABSPATH')) { exit; }

function wplocation_location_meta_box() {
    add_meta_box('wplocation-metabox-id', __('Country audience', 'wplocation'), 'wplocation_location_callback', 'post', 'side', 'default', array('__block_editor_compatible_meta_box' => true));
}
add_action('add_meta_boxes', 'wplocation_location_meta_box');

function wplocation_post_editor_assets($hook) {
    $screen = get_current_screen();
    if (!in_array($hook, array('post.php', 'post-new.php'), true) || !$screen || $screen->post_type !== 'post') { return; }
    wp_enqueue_style('wplocation-post-editor', plugins_url('assets/css/post-editor.css', dirname(__FILE__)), array(), WPLOCATION_VERSION);
    wp_enqueue_script('wplocation-post-editor', plugins_url('assets/js/post-editor.js', dirname(__FILE__)), array(), WPLOCATION_VERSION, true);
}
add_action('admin_enqueue_scripts', 'wplocation_post_editor_assets');

/** Keep authors' existing ability to manage the audience of an editable post. */
function wplocation_location_callback($post) {
    if (!$post instanceof WP_Post || !current_user_can('edit_post', $post->ID)) { return; }
    list($selected, $saved_mode) = wplocation_read_rule('posts', $post->ID);
    $mode = $selected ? ($saved_mode === 'exclude' ? 'exclude' : 'include') : 'all';
    $error = get_transient('wplocation_post_rule_error_' . get_current_user_id() . '_' . $post->ID);
    wp_nonce_field('wplocation_save_post', 'wplocation_post_nonce');
    echo '<div class="wplocation-post-audience">';
    if ($error) { echo '<p class="wplocation-post-error" role="alert">' . esc_html__('The audience was not changed. Choose at least one country, or select Everyone to remove this post’s restriction.', 'wplocation') . '</p>'; }
    if (!wplocation_country_tokens_valid($selected) || !in_array($saved_mode, array('include', 'exclude'), true)) { echo '<p class="wplocation-post-error">' . esc_html__('Review the invalid values in this saved audience and select valid countries before saving.', 'wplocation') . '</p>'; }
    echo '<p>' . esc_html__('Choose who sees this post. Assigned category rules may restrict it further.', 'wplocation') . '</p><label for="wplocation-post-mode"><strong>' . esc_html__('Show this post', 'wplocation') . '</strong></label><select id="wplocation-post-mode" name="' . esc_attr('wplocation_post_action_option_' . $post->ID) . '">';
    foreach (array('all' => __('Everyone', 'wplocation'), 'include' => __('Only in selected countries', 'wplocation'), 'exclude' => __('Except in selected countries', 'wplocation')) as $value => $label) { echo '<option value="' . esc_attr($value) . '" ' . selected($mode, $value, false) . '>' . esc_html($label) . '</option>'; }
    echo '</select><div class="wplocation-post-picker"><label for="wplocation-post-search">' . esc_html__('Find a country', 'wplocation') . '</label><input id="wplocation-post-search" type="search" placeholder="' . esc_attr__('Country name or code', 'wplocation') . '" autocomplete="off"><fieldset><legend class="screen-reader-text">' . esc_html__('Country audience choices', 'wplocation') . '</legend><div class="wplocation-post-countries">';
    foreach (wplocation_country_code_map() as $iso => $country) {
        echo '<label data-iso="' . esc_attr(strtolower($iso)) . '" data-search="' . esc_attr(strtolower($country . ' ' . $iso)) . '"><input type="checkbox" name="' . esc_attr('wplocation_post_location_' . $post->ID) . '[]" value="' . esc_attr($country) . '" ' . checked(in_array($country, $selected, true), true, false) . '> <span>' . esc_html($country) . '</span><small>' . esc_html($iso) . '</small></label>';
    }
    echo '</div></fieldset><p class="description">' . esc_html__('Unknown country stays hidden for a restricted audience.', 'wplocation') . '</p></div><p class="description">' . esc_html__('Save the post to apply the audience. Then test the published page and your cache.', 'wplocation') . '</p>';
    if (current_user_can('manage_options')) { echo '<a href="' . esc_url(wplocation_admin_url(array('tab' => 'posts', 'rule' => $post->ID))) . '">' . esc_html__('Open audience workspace →', 'wplocation') . '</a>'; }
    echo '</div>';
}

function wplocation_save_metabox_values($post_id) {
    if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id) || get_post_type($post_id) !== 'post' || !current_user_can('edit_post', $post_id)
        || !isset($_POST['wplocation_post_nonce']) || !is_string($_POST['wplocation_post_nonce'])
        || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['wplocation_post_nonce'])), 'wplocation_save_post')) { return; }
    $key = 'wplocation_post_location_' . $post_id;
    $action_key = 'wplocation_post_action_option_' . $post_id;
    $countries = isset($_POST[$key]) && is_array($_POST[$key]) ? array_values(array_unique(array_intersect(array_map('sanitize_text_field', wp_unslash($_POST[$key])), wplocation_countries_array()))) : array();
    $action = isset($_POST[$action_key]) && is_string($_POST[$action_key]) ? sanitize_key(wp_unslash($_POST[$action_key])) : '';
    $notice_key = 'wplocation_post_rule_error_' . get_current_user_id() . '_' . $post_id;
    if (!in_array($action, array('all', 'include', 'exclude'), true) || ($action !== 'all' && !$countries)) { set_transient($notice_key, 1, MINUTE_IN_SECONDS); return; }
    if ($action === 'all') { $countries = array(); $action = 'include'; }
    update_post_meta($post_id, $key, $countries);
    update_post_meta($post_id, $action_key, $action);
    delete_transient($notice_key);
    wplocation_purge_supported_cache();
    wplocation_record_event('rule_saved', 'success');
}
add_action('save_post', 'wplocation_save_metabox_values');
