<?php
if (!defined('ABSPATH')) { exit; }
/** Administrative rules interface. Existing storage keys are retained. */
function wplocation_create_menu() {
    $icon = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="#a7e8ff" d="M12 1.5a8.5 8.5 0 0 0-8.5 8.5c0 6.2 8.5 12.5 8.5 12.5S20.5 16.2 20.5 10A8.5 8.5 0 0 0 12 1.5Zm0 3.5a5 5 0 1 1 0 10 5 5 0 0 1 0-10Z"/><circle fill="#fff" cx="12" cy="10" r="2.5"/></svg>';
    add_menu_page('WPLocation', 'WPLocation', 'manage_options', 'wplocation', 'wplocation_settings_page', 'data:image/svg+xml;base64,' . base64_encode($icon), 59);
    foreach (wplocation_admin_sections() as $key => $label) {
        if ($key === 'overview') { continue; }
        add_submenu_page('wplocation', $label . ' — WPLocation', $label, 'manage_options', 'wplocation-' . $key, 'wplocation_settings_page');
    }
    // An already-open legacy form can still submit safely during the upgrade.
    add_submenu_page(null, 'WPLocation', 'WPLocation', 'manage_options', 'wplocation/lib/settings.php', 'wplocation_settings_page');
}
function wplocation_admin_sections() {
    return array('overview' => __('Overview', 'wplocation'), 'setup' => __('Setup guide', 'wplocation'), 'categories' => __('Categories', 'wplocation'), 'pages' => __('Pages', 'wplocation'), 'posts' => __('Posts', 'wplocation'), 'shortcode' => __('Shortcodes', 'wplocation'), 'settings' => __('Settings', 'wplocation'), 'diagnostics' => __('Diagnostics', 'wplocation'), 'logs' => __('Activity log', 'wplocation'), 'addons' => __('Add-ons & Upgrade', 'wplocation'));
}
/** Toggle only known, separately installed add-ons; their saved settings stay intact. */
add_action('admin_post_wplocation_toggle_addon', function () {
    if (!current_user_can('activate_plugins')) { wp_die(esc_html__('You cannot manage plugins.', 'wplocation'), '', array('response' => 403)); }
    $key = isset($_POST['addon']) && is_string($_POST['addon']) ? sanitize_key(wp_unslash($_POST['addon'])) : '';
    $addons = wplocation_installed_addons();
    if (!isset($addons[$key])) { wp_die(esc_html__('Unknown add-on.', 'wplocation'), '', array('response' => 400)); }
    check_admin_referer('wplocation_toggle_addon_' . $key);
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
    $file = $addons[$key]['file'];
    if (!file_exists(WP_PLUGIN_DIR . '/' . $file)) { wp_die(esc_html__('Install the add-on before switching it on.', 'wplocation'), '', array('response' => 400)); }
    if (is_multisite() && is_plugin_active_for_network($file) && !current_user_can('manage_network_plugins')) {
        wp_die(esc_html__('Only a network administrator can change a network-active add-on.', 'wplocation'), '', array('response' => 403));
    }
    $turn_on = isset($_POST['enable']) && $_POST['enable'] === '1';
    if ($turn_on) {
        if ($addons[$key]['requires_pro'] && !is_plugin_active('wplocation-pro/wplocation-pro.php')) {
            wp_die(esc_html__('Activate WPLocation Pro first.', 'wplocation'), '', array('response' => 400));
        }
        $result = activate_plugin($file, '', is_multisite() && is_plugin_active_for_network($file), false);
        if (is_wp_error($result)) { wp_die(esc_html($result->get_error_message()), '', array('response' => 400)); }
    } else {
        deactivate_plugins($file, false, is_multisite() && is_plugin_active_for_network($file));
    }
    if (function_exists('wplocation_purge_supported_cache')) { wplocation_purge_supported_cache(); }
    wp_safe_redirect(wplocation_admin_url(array('tab' => 'addons', 'addon_changed' => $key)));
    exit;
});
function wplocation_installed_addons() {
    return array(
        'cloudfront' => array('name' => __('CloudFront Country Source', 'wplocation'), 'file' => 'wplocation-cloudfront-country/wplocation-cloudfront-country.php', 'description' => __('Use verified CloudFront viewer headers from your own distribution. After activation, configure and enable the source separately.', 'wplocation'), 'url' => 'https://wplocation.com/add-ons/cloudfront-country-source/', 'requires_pro' => true),
        'affiliate' => array('name' => __('Affiliate Link Localization', 'wplocation'), 'file' => 'wplocation-affiliate-links/wplocation-affiliate-links.php', 'description' => __('Choose approved Amazon Associates or Impact links by visitor country.', 'wplocation'), 'url' => 'https://wplocation.com/add-ons/affiliate-link-localization/', 'requires_pro' => true),
        'agency' => array('name' => __('Agency Toolkit', 'wplocation'), 'file' => 'wplocation-agency-toolkit/wplocation-agency-toolkit.php', 'description' => __('Review and transfer country rules under an eligible Agency plan.', 'wplocation'), 'url' => 'https://wplocation.com/add-ons/agency-toolkit/', 'requires_pro' => true),
    );
}
/** Preserve bookmarked legacy URLs without leaving a second menu entry. */
function wplocation_redirect_legacy_admin_page() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This GET only redirects a bookmarked admin URL; it changes no settings.
    if (!is_admin() || strtoupper(isset($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) : 'GET') !== 'GET' || !current_user_can('manage_options') || !isset($_GET['page']) || sanitize_text_field(wp_unslash($_GET['page'])) !== 'wplocation/lib/settings.php') { return; }
    $args = array();
    foreach (array('tab', 'rule', 's', 'paged', 'test_country') as $key) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- These parameters only select a read-only admin view.
        if (isset($_GET[$key]) && is_scalar($_GET[$key])) { $args[$key] = sanitize_text_field(wp_unslash($_GET[$key])); }
    }
    wp_safe_redirect(wplocation_admin_url($args));
    exit;
}
add_action('init', 'wplocation_redirect_legacy_admin_page', 0);
function wplocation_admin_assets($hook) {
    if (strpos($hook, 'wplocation') === false) { return; }
    wp_enqueue_style('wplocation-admin', plugins_url('assets/css/dashboard.css', dirname(__FILE__)), array(), WPLOCATION_VERSION);
    wp_enqueue_script('wplocation-admin', plugins_url('assets/js/admin.js', dirname(__FILE__)), array(), WPLOCATION_VERSION, true);
}
add_action('admin_enqueue_scripts', 'wplocation_admin_assets');

function wplocation_admin_url($args = array()) {
    $tab = isset($args['tab']) ? sanitize_key($args['tab']) : 'overview';
    unset($args['tab']);
    if (!array_key_exists($tab, wplocation_admin_sections())) { $tab = 'overview'; }
    return add_query_arg(array_merge(array('page' => $tab === 'overview' ? 'wplocation' : 'wplocation-' . $tab), $args), admin_url('admin.php'));
}
function wplocation_render_next_database_check($hook) {
    $next = wp_next_scheduled($hook);
    if ($next) {
        echo '<p>' . esc_html__('Next scheduled check:', 'wplocation') . ' <strong>' . esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), $next)) . '</strong></p>';
    } else {
        echo '<p>' . esc_html__('No database check is currently scheduled. Check that updates are enabled and WordPress cron is working.', 'wplocation') . '</p>';
    }
}

function wplocation_settings_page() {
    if (!current_user_can('manage_options')) { wp_die(esc_html__('You cannot manage WPLocation settings.', 'wplocation')); }
    $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : (strpos($page, 'wplocation-') === 0 ? substr($page, strlen('wplocation-')) : 'overview');
    if (!array_key_exists($tab, wplocation_admin_sections())) { $tab = 'overview'; }
    $id = isset($_GET['rule']) ? absint($_GET['rule']) : 0;
    $ip_test_result = null;
    $database_form_error = '';
    $database_form_path = null;
    if ($tab === 'diagnostics' && isset($_POST['wplocation_test_ip'])) {
        check_admin_referer('wplocation_test_ip');
        $address = isset($_POST['test_ip']) && is_string($_POST['test_ip']) ? trim(sanitize_text_field(wp_unslash($_POST['test_ip']))) : '';
        if (!filter_var($address, FILTER_VALIDATE_IP)) {
            $ip_test_result = __('Enter a valid IPv4 or IPv6 address.', 'wplocation');
        } else {
            $test_iso = wplocation_get_country_iso($address);
            $name = $test_iso ? wplocation_iso_to_country($test_iso) : false;
            $ip_test_result = $test_iso ? $test_iso . ($name ? ' — ' . $name : '') : __('No country was found. Check the database and its consent settings.', 'wplocation');
        }
    }
    if (in_array($tab, array('settings', 'diagnostics'), true) && isset($_POST['wplocation_clear_database_lock'])) {
        check_admin_referer('wplocation_clear_database_lock');
        $lock = wplocation_database_lock_value();
        if (!isset($_POST['confirm_no_update']) || !wplocation_database_lock_is_old($lock) || !wplocation_release_database_lock($lock)) { wp_die(esc_html__('The lock could not be cleared. Confirm that no update is running and that the lock is at least one hour old.', 'wplocation')); }
        wplocation_record_event('lock_reset', 'success');
        echo '<div class="wrap"><h1>WPLocation</h1><p>' . esc_html__('Database lock cleared.', 'wplocation') . '</p><p><a href="' . esc_url(wplocation_admin_url(array('tab' => 'diagnostics'))) . '">' . esc_html__('Return to diagnostics', 'wplocation') . '</a></p></div>'; return;
    }
    if (in_array($tab, array('settings', 'diagnostics'), true) && isset($_POST['wplocation_use_configured_db'])) {
        check_admin_referer('wplocation_use_configured_db');
        $source = wplocation_configured_database_path();
        if (!is_string($source) || !is_file($source) || !is_readable($source)) { wp_die(esc_html__('The configured database is not readable.', 'wplocation')); }
        try { $reader = new \MaxMind\Db\Reader($source); $reader->metadata(); $reader->close(); }
        catch (Throwable $error) { wp_die(esc_html__('The configured database could not be read.', 'wplocation')); }
        $lock = wplocation_acquire_database_lock();
        if (!$lock) { wp_die(esc_html__('A database operation is already running. Try again later.', 'wplocation')); }
        try {
            $source_changed = !wplocation_source_matches($source);
            if (!$source_changed) { wplocation_retire_selected_managed_database(); delete_option('wplocation_managed_database'); wplocation_purge_supported_cache(); }
        } finally { wplocation_release_database_lock($lock); }
        if ($source_changed) { wp_die(esc_html__('The database source changed. Reload settings and try again.', 'wplocation')); }
        wplocation_record_event('database_selection', 'success');
        echo '<div class="wrap"><h1>WPLocation</h1><p>' . esc_html__('Configured database selected. Disable automatic updates if you maintain it externally, and purge other page and CDN caches.', 'wplocation') . '</p><p><a href="' . esc_url(wplocation_admin_url(array('tab' => 'diagnostics'))) . '">' . esc_html__('Return to diagnostics', 'wplocation') . '</a></p></div>'; return;
    }
    if ($tab === 'settings' && isset($_POST['wplocation_save_maxmind_credentials'])) {
        check_admin_referer('wplocation_save_maxmind_credentials');
        if (defined('WPLOCATION_MAXMIND_ACCOUNT_ID') || defined('WPLOCATION_MAXMIND_LICENSE_KEY')) { wp_die(esc_html__('MaxMind credentials are controlled by wp-config.php on this site.', 'wplocation')); }
        $account = isset($_POST['maxmind_account_id']) && is_string($_POST['maxmind_account_id']) ? trim(sanitize_text_field(wp_unslash($_POST['maxmind_account_id']))) : '';
        $key = isset($_POST['maxmind_license_key']) && is_string($_POST['maxmind_license_key']) ? trim(sanitize_text_field(wp_unslash($_POST['maxmind_license_key']))) : '';
        $clear = isset($_POST['clear_maxmind_credentials']);
        if (!$clear && (!ctype_digit($account) || strlen($account) > 20 || ($key !== '' && (strlen($key) > 256 || !preg_match('/^[A-Za-z0-9_-]+$/', $key))))) { wp_die(esc_html__('Enter a numeric MaxMind account ID and a valid license key.', 'wplocation')); }
        if (!$clear && $key === '' && !get_option('wplocation_maxmind_license_key')) { wp_die(esc_html__('Enter a MaxMind license key.', 'wplocation')); }
        $lock = wplocation_acquire_database_lock();
        if (!$lock) { wp_die(esc_html__('A database operation is already running. Try again later.', 'wplocation')); }
        try {
            if ($clear) {
                delete_option('wplocation_maxmind_account_id');
                delete_option('wplocation_maxmind_license_key');
                update_option('wplocation_updates_enabled', 0, false);
                wplocation_update_schedule();
            } else {
                update_option('wplocation_maxmind_account_id', $account, false);
                if ($key !== '') { update_option('wplocation_maxmind_license_key', $key, false); }
            }
        } finally { wplocation_release_database_lock($lock); }
        wplocation_record_event('maxmind_settings', 'success');
        echo '<div class="notice notice-success"><p>' . esc_html($clear ? __('Saved MaxMind credentials removed and updates disabled.', 'wplocation') : __('MaxMind account settings saved. The license key is never shown again.', 'wplocation')) . '</p></div>';
    }
    if ($tab === 'settings' && isset($_POST['wplocation_maxmind_initial'])) {
        check_admin_referer('wplocation_maxmind_initial');
        $directory = isset($_POST['maxmind_directory']) && is_string($_POST['maxmind_directory']) ? sanitize_text_field(wp_unslash($_POST['maxmind_directory'])) : '';
        $result = isset($_POST['maxmind_download_consent']) ? wplocation_maxmind_install_initial($directory) : 'not_configured';
        wplocation_record_event('maxmind_setup', $result);
        $message = $result === 'success' ? __('GeoLite2 Country is now active. The previous file was retained and automatic updates remain off; enable them below after testing a lookup.', 'wplocation') : wplocation_maxmind_setup_result_message($result);
        echo '<div class="wrap"><h1>WPLocation</h1><p>' . esc_html($message) . ' <code>' . esc_html($result) . '</code></p><p><a href="' . esc_url(wplocation_admin_url(array('tab' => 'settings'))) . '">' . esc_html__('Return to settings', 'wplocation') . '</a></p></div>'; return;
    }
    if (in_array($tab, array('settings', 'diagnostics'), true) && isset($_POST['wplocation_update_settings'])) {
        check_admin_referer('wplocation_update_settings');
        $enabled = isset($_POST['enable_updates']) ? 1 : 0;
        list($account, $key) = wplocation_maxmind_credentials();
        if ($enabled && (!ctype_digit($account) || $key === '' || !is_file(wplocation_database_path()))) { wp_die(esc_html__('Configure MaxMind credentials and a valid database path first.', 'wplocation')); }
        if ($enabled) {
            try { $reader = new \MaxMind\Db\Reader(wplocation_database_path()); $type = $reader->metadata()->databaseType; $reader->close(); }
            catch (Throwable $error) { wp_die(esc_html__('The selected database could not be read.', 'wplocation')); }
            if ($type !== 'GeoLite2-Country') { wp_die(esc_html__('Select a GeoLite2 Country database before enabling MaxMind updates.', 'wplocation')); }
        }
        $lock = wplocation_acquire_database_lock();
        if (!$lock) { wp_die(esc_html__('A database operation is already running. Try again later.', 'wplocation')); }
        try {
            update_option('wplocation_updates_enabled', $enabled, false);
            wplocation_update_schedule();
        } finally { wplocation_release_database_lock($lock); }
        wplocation_record_event('maxmind_settings', 'success');
        echo '<div class="wrap"><h1>WPLocation</h1><p>' . esc_html__('Update settings saved.', 'wplocation') . '</p><p><a href="' . esc_url(wplocation_admin_url(array('tab' => 'diagnostics'))) . '">' . esc_html__('Return to diagnostics', 'wplocation') . '</a></p></div>';
        return;
    }
    if (in_array($tab, array('settings', 'diagnostics'), true) && isset($_POST['wplocation_run_update'])) {
        check_admin_referer('wplocation_run_update');
        wplocation_scheduled_database_update();
        echo '<div class="wrap"><h1>WPLocation</h1><p>' . esc_html__('Update attempted. Check the status in diagnostics and purge caches if it succeeded.', 'wplocation') . '</p><p><a href="' . esc_url(wplocation_admin_url(array('tab' => 'diagnostics'))) . '">' . esc_html__('Return to diagnostics', 'wplocation') . '</a></p></div>';
        return;
    }
    if (in_array($tab, array('settings', 'setup', 'diagnostics'), true) && isset($_POST['wplocation_save_db'])) {
        check_admin_referer('wplocation_save_database');
        if (defined('WPLOCATION_GEOIP_DB_PATH')) { wp_die(esc_html__('The database path is set in wp-config.php.', 'wplocation')); }
        $database_form_path = isset($_POST['database_path']) && is_string($_POST['database_path']) ? sanitize_text_field(wp_unslash($_POST['database_path'])) : '';
        $validated = wplocation_validate_existing_database_path($database_form_path);
        if (is_wp_error($validated)) {
            $database_form_error = $validated->get_error_message();
        } else {
            $previous_source = wplocation_configured_database_path();
            $lock = wplocation_acquire_database_lock();
            if (!$lock) { $database_form_error = __('A database operation is already running. Try again later.', 'wplocation'); }
            else {
                try {
                    if (wplocation_configured_database_path() !== $previous_source) {
                        $database_form_error = __('The database source changed. Reload settings and try again.', 'wplocation');
                    } else {
                        update_option('wplocation_db_path', $validated, false);
                        if (get_option('wplocation_db_path', '') !== $validated) {
                            $database_form_error = __('The selection could not be saved. The previous source remains active.', 'wplocation');
                        } else {
                            if ($validated !== $previous_source) {
                                wplocation_retire_selected_managed_database();
                                delete_option('wplocation_managed_database');
                                update_option('wplocation_updates_enabled', 0, false);
                                wplocation_update_schedule();
                                wplocation_purge_supported_cache();
                            }
                            wplocation_record_event('database_source', 'success');
                        }
                    }
                } finally { wplocation_release_database_lock($lock); }
            }
            if ($database_form_error === '') {
                $destination = $tab === 'setup' ? wplocation_admin_url(array('tab' => 'setup', 'step' => 'verify')) : wplocation_admin_url(array('tab' => 'diagnostics', 'database_selected' => '1'));
                wp_safe_redirect($destination);
                exit;
            }
        }
    }
    $rule_form_error = '';
    $rule_form_values = null;
    if (isset($_POST['wplocation_save_rule']) && in_array($tab, array('categories', 'pages', 'posts'), true)) {
        check_admin_referer('wplocation_save_' . $tab . '_' . $id);
        $valid = $tab === 'categories' ? get_term($id, 'category') : get_post($id);
        if (!$id || !$valid || is_wp_error($valid) || ($tab !== 'categories' && $valid->post_type !== ($tab === 'pages' ? 'page' : 'post'))) {
            wp_die(esc_html__('The selected content was not found.', 'wplocation'));
        }
        if ($tab !== 'categories' && !current_user_can('edit_post', $id)) { wp_die(esc_html__('You cannot edit this content.', 'wplocation')); }
        if ($tab === 'categories' && !current_user_can('manage_categories')) { wp_die(esc_html__('You cannot edit categories.', 'wplocation')); }
        $action = isset($_POST['rule_action']) ? sanitize_key(wp_unslash($_POST['rule_action'])) : '';
        if (!in_array($action, array('all', 'include', 'exclude'), true)) { wp_die(esc_html__('Choose a valid audience.', 'wplocation')); }
        $countries = isset($_POST['countries']) && is_array($_POST['countries'])
            ? array_values(array_unique(array_intersect(array_map('sanitize_text_field', wp_unslash($_POST['countries'])), wplocation_countries_array())))
            : array();
        if ($action === 'all') { $countries = array(); $action = 'include'; }
        if (!$countries && isset($_POST['rule_action']) && sanitize_key(wp_unslash($_POST['rule_action'])) !== 'all') {
            $rule_form_error = __('Choose at least one country, or select Everyone to remove the restriction.', 'wplocation');
            $rule_form_values = array($countries, sanitize_key(wp_unslash($_POST['rule_action'])));
        } elseif ($tab === 'categories') {
            update_term_meta($id, 'wplocation_cat_location_' . $id, $countries);
            update_term_meta($id, 'wplocation_action_option_' . $id, $action);
        } elseif ($tab === 'pages') {
            update_option('wplocation_page_location_' . $id, $countries);
            update_option('wplocation_page_action_option_' . $id, $action);
        } else {
            update_post_meta($id, 'wplocation_post_location_' . $id, $countries);
            update_post_meta($id, 'wplocation_post_action_option_' . $id, $action);
        }
        if (!$rule_form_error) {
            wplocation_purge_supported_cache();
            wplocation_record_event('rule_saved', 'success');
            echo '<div class="notice notice-success"><p>' . esc_html__('Audience saved. Purge page and CDN caches before testing changes.', 'wplocation') . '</p></div>';
        }
    }
    wplocation_render_admin_header($tab);
    if (!is_file(wplocation_database_path()) && !wplocation_country_source_admin_status()) { echo '<div class="notice notice-warning"><p>' . esc_html__('No country source is configured. Targeted content is hidden until location can be detected; see Diagnostics and check your cache.', 'wplocation') . ' <a href="' . esc_url(wplocation_admin_url(array('tab' => 'setup'))) . '">' . esc_html__('Start guided setup', 'wplocation') . '</a></p></div>'; }
    echo '<nav class="wplocation-tabs" aria-label="' . esc_attr__('WPLocation sections', 'wplocation') . '">';
    foreach (wplocation_admin_sections() as $key => $label) {
        echo '<a class="wplocation-tab ' . ($key === $tab ? 'is-active' : '') . '" ' . ($key === $tab ? 'aria-current="page" ' : '') . 'href="' . esc_url(wplocation_admin_url(array('tab' => $key))) . '">' . esc_html($label) . '</a>';
    }
    echo '</nav>';
    if ($tab === 'setup') {
        wplocation_render_setup_wizard($database_form_error, $database_form_path);
    } elseif ($tab === 'overview') {
        wplocation_render_overview();
    } elseif ($tab === 'shortcode') {
        echo '<div class="wplocation-section-heading"><p class="wplocation-label">' . esc_html__('CONTENT TOOLS', 'wplocation') . '</p><h2>' . esc_html__('Shortcodes', 'wplocation') . '</h2><p>' . esc_html__('Copy these examples into post or page content. A visitor whose country is unknown does not see targeted content.', 'wplocation') . '</p></div>';
        echo '<section class="wplocation-panel"><h3>' . esc_html__('Show content by country', 'wplocation') . '</h3><p>' . esc_html__('Use country names or two-letter codes. Older [locationtarget] markup is translated during standard post and text-widget rendering. Use the prefixed shortcode for new content; custom integrations need their own review.', 'wplocation') . '</p><pre>[wplocation_target country="US, PK"]Content for visitors in the US or Pakistan[/wplocation_target]</pre><pre>[wplocation_target exclude_country="US"]Content outside the US[/wplocation_target]</pre></section>';
        echo '<section class="wplocation-panel"><h3>' . esc_html__('Display the detected country', 'wplocation') . '</h3><p>' . esc_html__('Show the country name, code or flag emoji. Provide a fallback when no country can be detected. Flag appearance depends on the visitor’s device.', 'wplocation') . '</p><pre>[wplocation_country fallback="your region"]</pre><pre>[wplocation_country format="code" fallback="Unknown"]</pre><pre>[wplocation_country format="flag" fallback="Unknown"]</pre></section>';
    } elseif ($tab === 'settings') {
        echo '<div class="wplocation-section-heading"><p class="wplocation-label">' . esc_html__('DATA SOURCES', 'wplocation') . '</p><h2>' . esc_html__('Settings', 'wplocation') . '</h2><p>' . esc_html__('Configure a local country database and its update method. A separately enabled trusted source can also supply a country. Your rules stay in place when the source changes.', 'wplocation') . '</p></div>';
        $current_type = '';
        $current_path = wplocation_database_path();
        if (is_file($current_path)) { try { $source_reader = new \MaxMind\Db\Reader($current_path); $current_type = (string) $source_reader->metadata()->databaseType; $source_reader->close(); } catch (Throwable $error) { $current_type = ''; } }
        $suggested_private_dir = '';
        if (is_file($current_path)) {
            require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
            require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
            $suggested_private_dir = wplocation_private_database_directory(dirname($current_path), new WP_Filesystem_Direct(null)) ?: '';
        }
        if ($suggested_private_dir === '') {
            require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
            require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
            $suggested_private_dir = wplocation_suggest_private_database_directory(new WP_Filesystem_Direct(null));
        }
        $optional_source = wplocation_country_source_admin_status();
        $current_label = $optional_source ? ($optional_source['label'] ?? __('Optional country source', 'wplocation')) : ($current_type === 'GeoLite2-Country' ? 'MaxMind GeoLite2 Country' : __('No valid country database selected', 'wplocation'));
        $source_help = $optional_source ? __('This optional source is enabled. Open its page through your distribution to verify the current request. A local database can remain as fallback.', 'wplocation') : __('Choose a setup path below. A successful local database switch disables the old automatic updater; enable updates for the new local file after verifying a test lookup.', 'wplocation');
        echo '<section class="wplocation-panel wplocation-source-summary"><p class="wplocation-label">' . esc_html__('ACTIVE COUNTRY SOURCE', 'wplocation') . '</p><h2>' . esc_html($current_label) . '</h2><p>' . esc_html($source_help) . '</p><div class="wplocation-source-actions">';
        if ($optional_source) { echo '<a class="button button-primary" href="' . esc_url($optional_source['url'] ?? wplocation_admin_url(array('tab' => 'diagnostics'))) . '">' . esc_html__('Check CloudFront source', 'wplocation') . '</a>'; }
        echo '<a class="button button-primary" href="' . esc_url(wplocation_admin_url(array('tab' => 'setup'))) . '">' . esc_html__('Start setup guide', 'wplocation') . '</a><a class="button" href="#wplocation-source-maxmind">' . esc_html__('Use MaxMind', 'wplocation') . '</a><a class="button" href="#wplocation-source-file">' . esc_html__('Use an existing MMDB', 'wplocation') . '</a><a class="button" href="' . esc_url(wplocation_admin_url(array('tab' => 'diagnostics'))) . '">' . esc_html__('Test the current source', 'wplocation') . '</a></div></section>';
        echo '<section class="wplocation-panel" id="wplocation-source-file"><p class="wplocation-label">' . esc_html__('EXISTING FILE', 'wplocation') . '</p><h2>' . esc_html__('Local database', 'wplocation') . '</h2><p>' . esc_html__('Choose a licensed country MMDB on this server. Keep it outside the public web directory. Visitor IP addresses stay on your server during lookups.', 'wplocation') . '</p>';
        wplocation_render_existing_database_form($database_form_error, $database_form_path);
        if (wplocation_active_database_path() !== wplocation_configured_database_path()) {
            echo '<p>' . esc_html__('The plugin is using a managed database copy. Older recorded copies are eligible for scheduled cleanup after two days; review provider deletion requirements and any other copies. Active file:', 'wplocation') . ' <code>' . esc_html(wplocation_active_database_path()) . '</code></p><form method="post">';
            wp_nonce_field('wplocation_use_configured_db');
            echo '<button class="button" name="wplocation_use_configured_db" value="1">' . esc_html__('Use configured database instead', 'wplocation') . '</button></form>';
        }
        echo '</section><section class="wplocation-panel" id="wplocation-source-maxmind"><p class="wplocation-label">' . esc_html__('YOUR MAXMIND ACCOUNT', 'wplocation') . '</p><h2>' . esc_html__('MaxMind GeoLite2 Country', 'wplocation') . '</h2><p>' . esc_html__('Connect your own MaxMind account to download and update its licensed country database. Your account credentials go to MaxMind, then the signed file is downloaded from Cloudflare R2. Visitor IP addresses are not sent. WordPress cron requires site traffic or a server cron.', 'wplocation') . '</p><p><a href="https://www.maxmind.com/en/geolite/eula">' . esc_html__('GeoLite terms', 'wplocation') . '</a> · <a href="https://www.maxmind.com/en/privacy-policy">' . esc_html__('MaxMind privacy', 'wplocation') . '</a></p>';
        if (defined('WPLOCATION_MAXMIND_ACCOUNT_ID') || defined('WPLOCATION_MAXMIND_LICENSE_KEY')) {
            echo '<p class="wplocation-callout">' . esc_html__('This site supplies MaxMind credentials through wp-config.php. Those values take priority and cannot be changed here.', 'wplocation') . '</p>';
        } else {
            echo '<form method="post" class="wplocation-form">'; wp_nonce_field('wplocation_save_maxmind_credentials');
            echo '<label for="wplocation-maxmind-account">' . esc_html__('MaxMind account ID', 'wplocation') . '</label><input id="wplocation-maxmind-account" name="maxmind_account_id" type="text" inputmode="numeric" pattern="[0-9]+" maxlength="20" value="' . esc_attr(get_option('wplocation_maxmind_account_id', '')) . '">';
            echo '<label for="wplocation-maxmind-key">' . esc_html__('License key', 'wplocation') . '</label><input id="wplocation-maxmind-key" name="maxmind_license_key" type="password" autocomplete="new-password" maxlength="256" value="" placeholder="' . esc_attr(get_option('wplocation_maxmind_license_key') ? __('Saved — leave blank to keep', 'wplocation') : __('Enter your key', 'wplocation')) . '">';
            echo '<p class="description">' . esc_html__('Saved keys are stored as a non-autoloaded WordPress option, are never displayed here, and can appear in database backups. For stronger secret handling, define the account ID and key in wp-config.php instead.', 'wplocation') . '</p>';
            echo '<p><button class="button button-primary" name="wplocation_save_maxmind_credentials" value="1">' . esc_html__('Save account', 'wplocation') . '</button></p><p><label><input type="checkbox" name="clear_maxmind_credentials" value="1"> ' . esc_html__('Remove saved credentials and disable MaxMind updates', 'wplocation') . '</label></p></form>';
        }
        if (!defined('WPLOCATION_GEOIP_DB_PATH')) {
            echo '<h4>' . esc_html__('Download and select GeoLite2 Country', 'wplocation') . '</h4><p>' . esc_html__('Save your MaxMind account above first. Choose a private directory outside the public web root. The plugin can create one new subdirectory when its parent is writable by PHP; it uses mode 0700. An existing directory must be writable by PHP. Do not use 777. The previous country source is kept if setup fails.', 'wplocation') . '</p><form method="post">';
            wp_nonce_field('wplocation_maxmind_initial');
            echo '<p><label for="wplocation-maxmind-directory">' . esc_html__('Private directory', 'wplocation') . '</label><br><input class="regular-text" id="wplocation-maxmind-directory" name="maxmind_directory" value="' . esc_attr($suggested_private_dir) . '" required></p><p class="description">' . esc_html($suggested_private_dir !== '' ? __('Suggested path is outside the website files. Review it before downloading; your host may require a different private path.', 'wplocation') : __('Ask your host for a writable directory outside the public web root if no private path is suggested.', 'wplocation')) . '</p><p><label><input type="checkbox" name="maxmind_download_consent" value="1" required> ' . esc_html__('I agree to contact MaxMind with this server’s IP address and my saved account credentials for the download.', 'wplocation') . '</label></p><button class="button button-primary" name="wplocation_maxmind_initial" value="1">' . esc_html__('Download and select MaxMind', 'wplocation') . '</button></form>';
        }
        echo '<form method="post">';
        wp_nonce_field('wplocation_update_settings');
        echo '<label><input type="checkbox" name="enable_updates" value="1" ' . checked((bool) get_option('wplocation_updates_enabled'), true, false) . '> ' . esc_html__('Enable daily database update checks', 'wplocation') . '</label> <button class="button" name="wplocation_update_settings" value="1">' . esc_html__('Save update settings', 'wplocation') . '</button></form>';
        if (get_option('wplocation_updates_enabled')) {
            $status = get_option('wplocation_update_status', array());
            if (is_array($status) && isset($status['result'])) { echo '<p>' . esc_html__('Last update result:', 'wplocation') . ' <strong>' . esc_html($status['result']) . '</strong></p>'; }
            wplocation_render_next_database_check('wplocation_update_database_event');
            echo '<form method="post">'; wp_nonce_field('wplocation_run_update'); echo '<button class="button" name="wplocation_run_update" value="1">' . esc_html__('Check for update now', 'wplocation') . '</button></form>';
        }
        if (is_file(wplocation_database_path())) {
            try {
                $reader = new \MaxMind\Db\Reader(wplocation_database_path());
                $metadata = $reader->metadata();
                $reader->close();
                $epoch = (int) $metadata->buildEpoch;
                $built = $epoch > 0 ? gmdate('Y-m-d', $epoch) : '';
                echo '<p>' . esc_html__('Database build date:', 'wplocation') . ' <strong>' . esc_html($built ?: __('Unknown', 'wplocation')) . '</strong></p>';
                if ($epoch > 0 && $epoch < time() - 30 * DAY_IN_SECONDS) { echo '<div class="notice notice-warning"><p>' . esc_html__('The database is over 30 days old. Check the provider’s update and licensing requirements.', 'wplocation') . '</p></div>'; }
            } catch (Throwable $error) { echo '<div class="notice notice-error"><p>' . esc_html__('The configured database could not be read. Check the file and permissions.', 'wplocation') . '</p></div>'; }
        }
        echo '</section>';
    } elseif ($tab === 'diagnostics') {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only success notice after a nonce-protected save.
        if (isset($_GET['database_selected']) && $_GET['database_selected'] === '1') { echo '<div class="notice notice-success inline" role="status"><p>' . esc_html__('GeoLite2 Country database selected and verified. Test an IP address below before publishing country rules.', 'wplocation') . '</p></div>'; }
        wplocation_render_diagnostics($ip_test_result);
    } elseif ($tab === 'addons') {
        wplocation_render_addons();
    } elseif ($tab === 'logs') {
        wplocation_render_activity_log();
    } elseif ($id) {
        wplocation_render_rule_editor($tab, $id, $rule_form_values, $rule_form_error);
    } else {
        wplocation_render_rule_list($tab);
    }
    echo '</div>';
}

/** Manage separately installed add-ons and compare the current WPLocation plans. */
function wplocation_render_addons() {
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
    echo '<div class="wplocation-section-heading"><p class="wplocation-label">' . esc_html__('YOUR WORKSPACE', 'wplocation') . '</p><h2>' . esc_html__('Add-ons & Upgrade', 'wplocation') . '</h2><p>' . esc_html__('Switch installed add-ons on only when you need them. Turning one off keeps its saved settings and rules.', 'wplocation') . '</p></div>';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status after a nonce-protected action.
    if (isset($_GET['addon_changed'])) { echo '<div class="notice notice-success inline" role="status"><p>' . esc_html__('Add-on status updated. Check its setup page and purge any external page or CDN cache.', 'wplocation') . '</p></div>'; }
    echo '<div class="wplocation-addon-grid">';
    foreach (wplocation_installed_addons() as $key => $addon) {
        $installed = file_exists(WP_PLUGIN_DIR . '/' . $addon['file']);
        $active = $installed && is_plugin_active($addon['file']);
        $pro_ready = !$addon['requires_pro'] || is_plugin_active('wplocation-pro/wplocation-pro.php');
        $network = $installed && is_multisite() && is_plugin_active_for_network($addon['file']);
        echo '<section class="wplocation-panel wplocation-addon-card"><div class="wplocation-addon-head"><div><p class="wplocation-label">' . esc_html($addon['requires_pro'] ? __('PRO ADD-ON', 'wplocation') : __('FREE ADD-ON', 'wplocation')) . '</p><h3>' . esc_html($addon['name']) . '</h3></div><span class="wplocation-addon-state ' . ($active ? 'is-on' : '') . '">' . esc_html($active ? __('On', 'wplocation') : ($installed ? __('Off', 'wplocation') : __('Not installed', 'wplocation'))) . '</span></div><p>' . esc_html($addon['description']) . '</p>';
        if ($installed && !$network && current_user_can('activate_plugins')) {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="wplocation-addon-toggle-form"><input type="hidden" name="action" value="wplocation_toggle_addon"><input type="hidden" name="addon" value="' . esc_attr($key) . '"><input type="hidden" name="enable" value="' . ($active ? '0' : '1') . '">';
            wp_nonce_field('wplocation_toggle_addon_' . $key);
            if ($active) {
                /* translators: %s is the installed add-on name. */
                $toggle_label = sprintf(__('Turn off %s', 'wplocation'), $addon['name']);
            } else {
                /* translators: %s is the installed add-on name. */
                $toggle_label = sprintf(__('Turn on %s', 'wplocation'), $addon['name']);
            }
            echo '<button type="submit" class="wplocation-switch" role="switch" aria-checked="' . ($active ? 'true' : 'false') . '" ' . (!$active && !$pro_ready ? 'disabled ' : '') . 'aria-label="' . esc_attr($toggle_label) . '"><span aria-hidden="true"></span></button><span>' . esc_html($active ? __('Enabled', 'wplocation') : __('Disabled', 'wplocation')) . '</span></form>';
            if (!$active && !$pro_ready) { echo '<p class="wplocation-note">' . esc_html__('Activate WPLocation Pro to use this add-on.', 'wplocation') . '</p>'; }
        } elseif ($network) { echo '<p class="wplocation-note">' . esc_html__('Network active. A network administrator controls this add-on.', 'wplocation') . '</p>'; }
        if (!$installed) { echo '<p class="wplocation-note">' . esc_html__('Install the separate plugin first. It will then appear here with a switch.', 'wplocation') . '</p>'; }
        echo '<p><a href="' . esc_url($addon['url']) . '">' . esc_html__('Setup and download →', 'wplocation') . '</a></p></section>';
    }
    echo '</div><section class="wplocation-panel"><h3>' . esc_html__('Included with Pro', 'wplocation') . '</h3><p>' . esc_html__('WooCommerce product rules, Geo Redirects, WooCommerce Markets, Forms & Campaigns and Geo Analytics are built into Pro. Manage each feature in its own WPLocation screen. Analytics stays off until you opt in.', 'wplocation') . '</p></section>';
    wplocation_render_plan_comparison();
}
/** Read an optional adapter's admin state without requiring its plugin. */
function wplocation_country_source_admin_status() {
    $status = apply_filters('wplocation_country_source_admin_status', array());
    return is_array($status) && !empty($status['enabled']) ? $status : array();
}

/** A short health view; configuration forms live on Settings. */
function wplocation_render_diagnostics($ip_test_result) {
    $source = wplocation_country_source_admin_status();
    $path = wplocation_database_path();
    $readable = is_string($path) && $path !== '' && is_file($path) && is_readable($path);
    $type = ''; $built = 0; $error = '';
    if ($readable) {
        try {
            $reader = new \MaxMind\Db\Reader($path); $metadata = $reader->metadata(); $reader->close();
            $type = (string) $metadata->databaseType; $built = (int) $metadata->buildEpoch;
        } catch (Throwable $exception) { $error = __('The database file cannot be read.', 'wplocation'); }
    } else { $error = __('No readable country database is selected.', 'wplocation'); }
    $stale = $built <= 0 || $built < time() - 30 * DAY_IN_SECONDS || $built > time() + DAY_IN_SECONDS;
    $ready = !$error && $type === 'GeoLite2-Country' && !$stale;
    echo '<div class="wplocation-section-heading"><p class="wplocation-label">' . esc_html__('SITE HEALTH', 'wplocation') . '</p><h2>' . esc_html__('Diagnostics', 'wplocation') . '</h2><p>' . esc_html__('Check whether country lookups can work, then test an address. Change providers and update settings on the Settings page.', 'wplocation') . '</p></div>';
    $db_heading = $ready ? __('Ready', 'wplocation') : ($source && !$readable ? __('Optional fallback', 'wplocation') : __('Needs attention', 'wplocation'));
    $db_message = $source && !$readable ? __('CloudFront source is enabled. A local database is optional fallback; the private IP test below needs a local database.', 'wplocation') : ($error ?: ($type !== 'GeoLite2-Country' ? __('Choose a GeoLite2 Country database.', 'wplocation') : ($stale ? __('The database date needs review.', 'wplocation') : __('The selected database can be read.', 'wplocation'))));
    echo '<div class="wplocation-health-grid"><section class="wplocation-panel"><p class="wplocation-label">' . esc_html($source ? __('LOCAL DATABASE', 'wplocation') : __('DATABASE', 'wplocation')) . '</p><h3>' . esc_html($db_heading) . '</h3><p>' . esc_html($db_message) . '</p><dl class="wplocation-facts"><dt>' . esc_html__('Source', 'wplocation') . '</dt><dd>' . esc_html($type ?: __('Unknown', 'wplocation')) . '</dd><dt>' . esc_html__('Build date', 'wplocation') . '</dt><dd>' . esc_html($built ? wp_date(get_option('date_format'), $built) : __('Unknown', 'wplocation')) . '</dd></dl><a href="' . esc_url(wplocation_admin_url(array('tab' => 'settings'))) . '">' . esc_html__('Manage database →', 'wplocation') . '</a></section>';
    $provider = get_option('wplocation_updates_enabled') ? __('MaxMind', 'wplocation') : __('Off', 'wplocation');
    $hook = 'wplocation_update_database_event';
    $status = get_option('wplocation_update_status', array());
    echo '<section class="wplocation-panel"><p class="wplocation-label">' . esc_html__('AUTOMATIC UPDATES', 'wplocation') . '</p><h3>' . esc_html($provider) . '</h3><p>' . esc_html__('Checks run through WordPress cron when traffic or server cron triggers it.', 'wplocation') . '</p><dl class="wplocation-facts"><dt>' . esc_html__('Last result', 'wplocation') . '</dt><dd>' . esc_html(is_array($status) && isset($status['result']) ? str_replace('_', ' ', sanitize_key($status['result'])) : __('No check recorded', 'wplocation')) . '</dd><dt>' . esc_html__('Next check', 'wplocation') . '</dt><dd>' . esc_html(wp_next_scheduled($hook) ? wp_date(get_option('date_format') . ' ' . get_option('time_format'), wp_next_scheduled($hook)) : __('Not scheduled', 'wplocation')) . '</dd></dl><a href="' . esc_url(wplocation_admin_url(array('tab' => 'logs'))) . '">' . esc_html__('View activity log →', 'wplocation') . '</a></section></div>';
    if ($source) {
        $request_ok = !empty($source['origin_verified']) && !empty($source['viewer_valid']);
        echo '<section class="wplocation-panel"><p class="wplocation-label">' . esc_html__('ACTIVE COUNTRY SOURCE', 'wplocation') . '</p><h3>' . esc_html($source['label'] ?? __('Optional adapter', 'wplocation')) . '</h3><p>' . esc_html($request_ok ? __('Origin token and viewer address are verified on this request. Check the country header on the source page.', 'wplocation') : __('The source is enabled, but this admin request is not verified. Open the source page through your CloudFront distribution and check its token, viewer address and country header.', 'wplocation')) . '</p><a href="' . esc_url($source['url'] ?? wplocation_admin_url(array('tab' => 'settings'))) . '">' . esc_html__('Check source status →', 'wplocation') . '</a></section>';
    }
    echo '<section class="wplocation-panel"><p class="wplocation-label">' . esc_html__('PRIVATE TEST', 'wplocation') . '</p><h3>' . esc_html__('Test an IP address', 'wplocation') . '</h3><p>' . esc_html__('Look up an IPv4 or IPv6 address using the local database. The test address is not saved or sent to a lookup provider.', 'wplocation') . '</p><form method="post" class="wplocation-inline-form">'; wp_nonce_field('wplocation_test_ip');
    echo '<label for="wplocation-test-ip">' . esc_html__('IP address', 'wplocation') . '</label><input type="text" id="wplocation-test-ip" name="test_ip" maxlength="45" required placeholder="' . esc_attr__('IPv4 or IPv6 address', 'wplocation') . '"><button class="button button-primary" name="wplocation_test_ip" value="1">' . esc_html__('Test address', 'wplocation') . '</button></form>';
    if ($ip_test_result !== null) { echo '<p class="wplocation-callout" role="status"><strong>' . esc_html__('Test result:', 'wplocation') . '</strong> ' . esc_html($ip_test_result) . '</p>'; }
    echo '</section>';
    $events = get_option('wplocation_activity_log', array());
    if (is_array($events)) {
        foreach ($events as $event) {
            if (!is_array($event) || ($event['event'] ?? '') !== 'maxmind_setup') { continue; }
            $setup_result = sanitize_key($event['result'] ?? '');
            echo '<section class="wplocation-panel"><p class="wplocation-label">' . esc_html__('MAXMIND SETUP', 'wplocation') . '</p><h3>' . esc_html__('Last download attempt', 'wplocation') . '</h3><p><strong>' . esc_html(str_replace('_', ' ', $setup_result)) . '</strong></p><p>' . esc_html($setup_result === 'success' ? __('The GeoLite2 Country download completed. Test a lookup above before enabling updates.', 'wplocation') : wplocation_maxmind_setup_result_message($setup_result)) . '</p><a href="' . esc_url(wplocation_admin_url(array('tab' => 'settings'))) . '">' . esc_html__('Review MaxMind settings →', 'wplocation') . '</a></section>';
            break;
        }
    }
    $lock = wplocation_database_lock_value();
    if (is_string($lock) && $lock !== '') {
        echo '<section class="wplocation-panel"><h3>' . esc_html__('Database operation lock', 'wplocation') . '</h3><p>' . esc_html__('A database operation is running or was interrupted. Settings changes must wait.', 'wplocation') . '</p>';
        if (wplocation_database_lock_is_old($lock)) {
            echo '<p>' . esc_html__('This lock is over one hour old. Clear it only after checking that no update is still running.', 'wplocation') . '</p><form method="post">'; wp_nonce_field('wplocation_clear_database_lock');
            echo '<p><label><input type="checkbox" name="confirm_no_update" value="1" required> ' . esc_html__('I verified that no database operation is running.', 'wplocation') . '</label></p><button class="button" name="wplocation_clear_database_lock" value="1">' . esc_html__('Clear interrupted lock', 'wplocation') . '</button></form>';
        }
        echo '</section>';
    }
    echo '<section class="wplocation-panel"><p class="wplocation-label">' . esc_html__('DELIVERY CHECKS', 'wplocation') . '</p><h3>' . esc_html__('Cache safety', 'wplocation') . '</h3><ul class="wplocation-checklist"><li>' . esc_html__('Purge page and CDN caches after database, rule or plugin changes. A cache can serve a response before WordPress runs.', 'wplocation') . '</li><li>' . esc_html__('Test a targeted URL from different visitor locations. IP location is approximate and cannot protect private content.', 'wplocation') . '</li></ul></section>';
}

function wplocation_render_rule_list($tab) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Search only filters a read-only admin list.
    $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Pagination only reads an admin list.
    $paged = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
    $limit = 20;
    if ($tab === 'categories') {
        $query = array('taxonomy' => 'category', 'hide_empty' => false, 'search' => $search);
        $count = (int) get_terms(array_merge($query, array('fields' => 'count')));
        $items = get_terms(array_merge($query, array('number' => $limit, 'offset' => ($paged - 1) * $limit)));
    } else {
        $query = new WP_Query(array('post_type' => $tab === 'pages' ? 'page' : 'post', 'post_status' => array('publish', 'draft', 'private', 'future'), 'posts_per_page' => $limit, 'paged' => $paged, 's' => $search, 'orderby' => 'title', 'order' => 'ASC'));
        $items = $query->posts; $count = (int) $query->found_posts;
    }
    $list_help = $tab === 'posts' ? __('Choose a post to set its audience. Assigned category rules may restrict it further.', 'wplocation') : __('Choose an item to decide which visitors can see it. Everyone means no country restriction on this item.', 'wplocation');
    echo '<div class="wplocation-section-heading"><p class="wplocation-label">' . esc_html__('VISIBILITY RULES', 'wplocation') . '</p><h2>' . esc_html(ucfirst($tab)) . '</h2><p>' . esc_html($list_help) . '</p></div><section class="wplocation-panel"><form method="get" class="wplocation-inline-form"><input type="hidden" name="page" value="' . esc_attr('wplocation-' . $tab) . '"><label for="wplocation-search">' . esc_html__('Search', 'wplocation') . '</label><input type="search" id="wplocation-search" name="s" value="' . esc_attr($search) . '"><button class="button">' . esc_html__('Search', 'wplocation') . '</button></form>';
    echo '<div class="wplocation-table-scroll" tabindex="0" role="region" aria-label="' . esc_attr__('Country rules table', 'wplocation') . '"><table class="widefat striped"><thead><tr><th scope="col">' . esc_html__('Content', 'wplocation') . '</th><th scope="col">' . esc_html__('Rule', 'wplocation') . '</th><th scope="col">' . esc_html__('Countries', 'wplocation') . '</th></tr></thead><tbody>';
    if (is_wp_error($items) || !$items) { echo '<tr><td colspan="3">' . esc_html__('No matching content found.', 'wplocation') . '</td></tr>'; }
    else foreach ($items as $item) {
        $id = $tab === 'categories' ? $item->term_id : $item->ID;
        $name = $tab === 'categories' ? $item->name : $item->post_title;
        list($countries, $action) = wplocation_read_rule($tab, $id);
        echo '<tr><td><a class="wplocation-item-link" href="' . esc_url(wplocation_admin_url(array('tab' => $tab, 'rule' => $id))) . '">' . esc_html($name ?: __('(Untitled)', 'wplocation')) . '</a></td><td>' . esc_html($countries ? ($action === 'exclude' ? __('Everywhere except', 'wplocation') : __('Only selected', 'wplocation')) : __('Everyone', 'wplocation')) . '</td><td>' . esc_html($countries ? implode(', ', array_slice($countries, 0, 4)) . (count($countries) > 4 ? ' +' . (count($countries) - 4) : '') : '—') . '</td></tr>';
    }
    echo '</tbody></table></div>';
    $pages = (int) ceil($count / $limit);
    if ($pages > 1) { echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(paginate_links(array('base' => add_query_arg(array('paged' => '%#%'), wplocation_admin_url(array('tab' => $tab, 's' => $search))), 'format' => '', 'current' => $paged, 'total' => $pages))) . '</div></div>'; }
    echo '</section>';
}

function wplocation_read_rule($tab, $id) {
    if ($tab === 'categories') { $countries = get_term_meta($id, 'wplocation_cat_location_' . $id, true); $action = get_term_meta($id, 'wplocation_action_option_' . $id, true); }
    elseif ($tab === 'pages') { $countries = get_option('wplocation_page_location_' . $id, array()); $action = get_option('wplocation_page_action_option_' . $id, ''); }
    else { $countries = get_post_meta($id, 'wplocation_post_location_' . $id, true); $action = get_post_meta($id, 'wplocation_post_action_option_' . $id, true); }
    // Present legacy ISO codes and names as the same country-picker choices.
    $names = array();
    foreach (wplocation_country_code_map() as $iso => $name) { $names[strtolower($iso)] = $name; $names[strtolower($name)] = $name; }
    $names['bonaire'] = wplocation_country_code_map()['BQ'];
    $names['saint eustatius and saba'] = wplocation_country_code_map()['BQ'];
    if ($countries === '' || $countries === false || $countries === null) { $countries = array(); }
    if (!is_array($countries)) { $countries = array(__('Invalid country value', 'wplocation')); }
    $choices = array();
    foreach ($countries as $country) {
        $token = is_string($country) ? strtolower(trim($country)) : '';
        $choices[] = $names[$token] ?? (is_string($country) && trim($country) !== '' ? sanitize_text_field($country) : __('Invalid country value', 'wplocation'));
    }
    return array(array_values(array_unique($choices)), is_string($action) && $action !== '' ? $action : 'include');
}

function wplocation_render_rule_editor($tab, $id, $draft = null, $form_error = '') {
    $item = $tab === 'categories' ? get_term($id, 'category') : get_post($id);
    if (!$item || is_wp_error($item) || ($tab !== 'categories' && $item->post_type !== ($tab === 'pages' ? 'page' : 'post'))) { echo '<p>' . esc_html__('Content not found.', 'wplocation') . '</p>'; return; }
    list($saved_countries, $saved_action) = wplocation_read_rule($tab, $id);
    list($countries, $action) = $draft ?: array($saved_countries, $saved_countries ? $saved_action : 'all');
    $title = $tab === 'categories' ? $item->name : ($item->post_title ?: __('(Untitled)', 'wplocation'));
    $type = $tab === 'categories' ? __('Category', 'wplocation') : ($tab === 'pages' ? __('Page', 'wplocation') : __('Post', 'wplocation'));
    $back_label = array('categories' => __('All categories', 'wplocation'), 'pages' => __('All pages', 'wplocation'), 'posts' => __('All posts', 'wplocation'));
    echo '<div class="wplocation-rule-heading"><a href="' . esc_url(wplocation_admin_url(array('tab' => $tab))) . '">&larr; ' . esc_html($back_label[$tab]) . '</a><div class="wplocation-rule-title"><div><p class="wplocation-label">' . esc_html($type) . ' · ' . esc_html__('VISIBILITY', 'wplocation') . '</p><h2>' . esc_html($title) . '</h2><p>' . esc_html__('Choose who can see this content based on their detected country.', 'wplocation') . '</p></div>';
    $edit_link = $tab === 'categories' ? get_edit_term_link($id, 'category') : get_edit_post_link($id);
    if ($edit_link) { echo '<a class="button" href="' . esc_url($edit_link) . '">' . esc_html__('Edit content', 'wplocation') . '</a>'; }
    echo '</div></div>';
    echo '<div class="notice notice-info inline"><p><strong>' . esc_html__('Search visibility and caching', 'wplocation') . '</strong> ' . esc_html__('Whole-page country rules can return a 404 to visitors and search crawlers outside the audience. Sitemaps list published URLs independently of location; they do not grant access or guarantee indexing. Keep important general information public and use targeted sections for regional messages. Bypass shared page caches for personalized output and test allowed, denied and unknown locations.', 'wplocation') . '</p></div>';
    if ($form_error) { echo '<div class="notice notice-error inline" role="alert"><p>' . esc_html($form_error) . '</p></div>'; }
    if (!wplocation_country_tokens_valid($saved_countries) || !in_array($saved_action, array('include', 'exclude'), true)) { echo '<div class="notice notice-warning inline"><p>' . esc_html__('This saved audience contains an invalid value. Choose a valid audience and countries, then save to repair it. Restricted output stays hidden until the rule is valid.', 'wplocation') . '</p></div>'; }
    /* translators: %s: list of selected countries. */
    $include_format = __('Only visitors in %s can see this content.', 'wplocation');
    /* translators: %s: list of selected countries. */
    $exclude_format = __('Visitors in %s cannot see this content.', 'wplocation');
    /* translators: %s: country name. */
    $remove_format = __('Remove %s', 'wplocation');
    /* translators: %s: number of countries currently displayed. */
    $match_format = __('%s country shown', 'wplocation');
    /* translators: %s: number of countries currently displayed. */
    $matches_format = __('%s countries shown', 'wplocation');
    echo '<div class="wplocation-rule-layout"><div><section class="wplocation-panel wplocation-rule-main"><form method="post" id="wplocation-rule-form" data-all="' . esc_attr__('Everyone can see this content, including visitors whose country is unknown.', 'wplocation') . '" data-include="' . esc_attr($include_format) . '" data-exclude="' . esc_attr($exclude_format) . '" data-empty="' . esc_attr__('Choose at least one country to finish this audience.', 'wplocation') . '" data-none="' . esc_attr__('None selected yet', 'wplocation') . '" data-remove="' . esc_attr($remove_format) . '" data-browse="' . esc_attr__('Browse all', 'wplocation') . '" data-collapse="' . esc_attr__('Show selected', 'wplocation') . '" data-match="' . esc_attr($match_format) . '" data-matches="' . esc_attr($matches_format) . '">';
    wp_nonce_field('wplocation_save_' . $tab . '_' . $id);
    echo '<div class="wplocation-rule-step"><span>1</span><div><h3>' . esc_html__('Who should see it?', 'wplocation') . '</h3><p>' . esc_html__('Choose one audience. You can change it anytime.', 'wplocation') . '</p></div></div>';
    echo '<fieldset class="wplocation-choice-field"><legend class="screen-reader-text">' . esc_html__('Choose an audience', 'wplocation') . '</legend><div class="wplocation-choice-grid">';
    $choices = array(
        'all' => array(__('Everyone', 'wplocation'), __('No country restriction. This content stays visible even if a visitor’s location is unknown.', 'wplocation')),
        'include' => array(__('Only selected countries', 'wplocation'), __('Show this content in the countries you choose. Hide it everywhere else.', 'wplocation')),
        // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- This is a rule-mode label, not a query exclusion parameter.
        'exclude' => array(__('Everywhere except selected countries', 'wplocation'), __('Hide this content in the countries you choose. Show it elsewhere.', 'wplocation')),
    );
    foreach ($choices as $value => $copy) { echo '<label class="wplocation-choice"><input type="radio" name="rule_action" value="' . esc_attr($value) . '" ' . checked($action, $value, false) . '><span><strong>' . esc_html($copy[0]) . '</strong><small>' . esc_html($copy[1]) . '</small></span></label>'; }
    echo '</div></fieldset>';
    echo '<div class="wplocation-country-picker" id="wplocation-country-picker"><div class="wplocation-rule-step"><span>2</span><div><h3>' . esc_html__('Which countries?', 'wplocation') . '</h3><p>' . esc_html__('Search and select one or more countries. You can remove a selection below.', 'wplocation') . '</p></div></div><div class="wplocation-selection"><strong>' . esc_html__('Selected countries', 'wplocation') . '</strong><div id="wplocation-selected-countries" class="wplocation-selected-countries" aria-live="polite"></div></div><label for="wplocation-country-filter" class="screen-reader-text">' . esc_html__('Find a country', 'wplocation') . '</label><div class="wplocation-country-search"><input type="search" id="wplocation-country-filter" placeholder="' . esc_attr__('Search countries, e.g. Pakistan', 'wplocation') . '" aria-controls="wplocation-country-options"><button type="button" class="button" id="wplocation-browse-countries" aria-controls="wplocation-country-options" aria-expanded="false">' . esc_html__('Browse all', 'wplocation') . '</button></div><p id="wplocation-country-count" class="wplocation-country-count" role="status"></p><div class="wplocation-country-options" id="wplocation-country-options">';
    foreach (wplocation_countries_array() as $country) { echo '<label class="wplocation-country-option"><input type="checkbox" name="countries[]" value="' . esc_attr($country) . '" ' . checked(in_array($country, $countries, true), true, false) . '> <span>' . esc_html($country) . '</span></label>'; }
    echo '</div><p id="wplocation-rule-validation" class="wplocation-rule-validation" role="alert" hidden>' . esc_html__('Choose at least one country, or select Everyone.', 'wplocation') . '</p></div><div class="wplocation-rule-save"><button class="button button-primary button-large" name="wplocation_save_rule" value="1">' . esc_html__('Save visibility', 'wplocation') . '</button><span>' . esc_html__('Changes appear after saving. Purge page and CDN caches if used.', 'wplocation') . '</span></div></form></section>';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This selects a read-only rule preview.
    $selected_test_country = isset($_GET['test_country']) && is_string($_GET['test_country']) ? strtoupper(sanitize_text_field(wp_unslash($_GET['test_country']))) : '';
    $country_options = wplocation_country_code_map();
    asort($country_options);
    echo '<section class="wplocation-panel"><h3>' . esc_html__('Check the saved result', 'wplocation') . '</h3><p>' . esc_html__('Choose a visitor country to see whether the saved rules show or hide this content. Save edits above first.', 'wplocation') . '</p><form method="get" class="wplocation-inline-form"><input type="hidden" name="page" value="' . esc_attr('wplocation-' . $tab) . '"><input type="hidden" name="rule" value="' . esc_attr($id) . '"><label for="wplocation-test-country">' . esc_html__('Visitor country', 'wplocation') . '</label><select id="wplocation-test-country" name="test_country" required><option value="">' . esc_html__('Choose a country', 'wplocation') . '</option>';
    foreach ($country_options as $code => $name) { echo '<option value="' . esc_attr($code) . '" ' . selected($selected_test_country, $code, false) . '>' . esc_html($name . ' (' . $code . ')') . '</option>'; }
    echo '</select><button class="button">' . esc_html__('Check visibility', 'wplocation') . '</button></form>';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This renders a read-only rule preview.
    if (isset($_GET['test_country'])) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The country value is sanitized and only used to calculate preview output.
        $test = is_string($_GET['test_country']) ? strtoupper(sanitize_text_field(wp_unslash($_GET['test_country']))) : '';
        if (preg_match('/^[A-Z]{2}$/', $test) && wplocation_iso_to_country($test)) {
            $allowed = $tab === 'posts' ? wplocation_content_allowed($item, $test) : wplocation_rule_allows($saved_countries, $saved_action, $test);
            $result = $allowed ? __('Visible', 'wplocation') : __('Hidden', 'wplocation');
            /* translators: 1: country name; 2: two-letter country code. */
            $test_description = sprintf(__('for a visitor in %1$s (%2$s).', 'wplocation'), wplocation_iso_to_country($test), $test);
            echo '<p class="wplocation-test-result ' . ($allowed ? 'is-visible' : 'is-hidden') . '" role="status"><strong>' . esc_html($result) . '</strong> ' . esc_html($test_description) . '</p>';
        } else { echo '<p role="status">' . esc_html__('Choose a recognized country.', 'wplocation') . '</p>'; }
    }
    $preview_names = implode(', ', array_slice($countries, 0, 3));
    if (count($countries) > 3) { $preview_names .= ' +' . (count($countries) - 3); }
    $initial_summary = $action === 'all' ? __('Everyone can see this content, including visitors whose country is unknown.', 'wplocation') : (!$countries ? __('Choose at least one country to finish this audience.', 'wplocation') : sprintf($action === 'exclude' ? $exclude_format : $include_format, $preview_names));
    echo '</section></div><aside class="wplocation-rule-aside"><section class="wplocation-panel wplocation-rule-summary"><p class="wplocation-label">' . esc_html__('YOUR AUDIENCE', 'wplocation') . '</p><h3>' . esc_html__('What visitors will see', 'wplocation') . '</h3><p id="wplocation-audience-summary" aria-live="polite">' . esc_html($initial_summary) . '</p><p class="wplocation-rule-unknown">' . esc_html__('When a country cannot be detected, an active country restriction hides this content. Everyone stays visible.', 'wplocation') . '</p></section>';
    if ($tab === 'posts') {
        echo '<section class="wplocation-panel"><h3>' . esc_html__('Category rules also apply', 'wplocation') . '</h3><p>' . esc_html__('A post is visible only when its own rule and every assigned category rule allow the visitor.', 'wplocation') . '</p>';
        $categories = get_the_category($id);
        if ($categories) { echo '<ul class="wplocation-category-rules">'; foreach ($categories as $category) { list($cat_countries, $cat_action) = wplocation_read_rule('categories', $category->term_id); echo '<li><a href="' . esc_url(wplocation_admin_url(array('tab' => 'categories', 'rule' => $category->term_id))) . '">' . esc_html($category->name) . '</a><span>' . esc_html($cat_countries ? ($cat_action === 'exclude' ? __('Hides selected countries', 'wplocation') : __('Only selected countries', 'wplocation')) : __('Everyone', 'wplocation')) . '</span></li>'; } echo '</ul>'; }
        else { echo '<p>' . esc_html__('This post has no assigned categories.', 'wplocation') . '</p>'; }
        echo '</section>';
    } elseif ($tab === 'categories') { echo '<section class="wplocation-panel"><h3>' . esc_html__('Where this applies', 'wplocation') . '</h3><p>' . esc_html__('This category rule applies to posts assigned to this category. A post’s own rule can restrict it further.', 'wplocation') . '</p></section>'; }
    echo '<section class="wplocation-panel"><h3>' . esc_html__('Before you publish', 'wplocation') . '</h3><p>' . esc_html__('Country detection is approximate. This controls display, not access to confidential content. Test your cache and CDN with visitors in different countries.', 'wplocation') . '</p><a href="' . esc_url(wplocation_admin_url(array('tab' => 'diagnostics'))) . '">' . esc_html__('Check location setup', 'wplocation') . ' &rarr;</a></section></aside></div>';
}

/** Alert administrators when a previously working source disappears. */
function wplocation_missing_database_notice() {
    // The plugin screen already has setup guidance; avoid duplicate notices.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects where a status notice is displayed.
    $own_screen = isset($_GET['page']) && is_string($_GET['page']) && strpos(sanitize_key(wp_unslash($_GET['page'])), 'wplocation') === 0;
    if ($own_screen || !current_user_can('manage_options') || wplocation_country_source_admin_status() || (is_string(wplocation_database_path()) && is_file(wplocation_database_path()) && is_readable(wplocation_database_path()))) { return; }
    echo '<div class="notice notice-warning"><p>' . esc_html__('WPLocation cannot read a country database. Content with country rules may be hidden until the database is configured. Purge page and CDN caches after setup.', 'wplocation') . ' <a href="' . esc_url(wplocation_admin_url(array('tab' => 'diagnostics'))) . '">' . esc_html__('Open diagnostics', 'wplocation') . '</a></p></div>';
}
add_action('admin_notices', 'wplocation_missing_database_notice');
