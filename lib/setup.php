<?php
if (!defined('ABSPATH')) { exit; }

/** Only suggest known filenames in this site's private directories. Never browse the server. */
function wplocation_existing_database_suggestions() {
    $site_parent = dirname(realpath(ABSPATH) ?: ABSPATH);
    $directories = array($site_parent . '/.wplocation', $site_parent . '/private', $site_parent . '/private/wplocation');
    $names = array('GeoLite2-Country.mmdb', 'geoLite2-Country.mmdb', 'wplocation.mmdb');
    $suggestions = array();
    foreach ($directories as $directory) {
        if (!wplocation_private_database_directory($directory)) { continue; }
        foreach ($names as $name) {
            $path = $directory . DIRECTORY_SEPARATOR . $name;
            if (!is_file($path) || !is_readable($path) || is_link($path)) { continue; }
            try {
                $reader = new \MaxMind\Db\Reader($path);
                $type = $reader->metadata()->databaseType;
                $reader->close();
                if ($type === 'GeoLite2-Country') { $suggestions[] = realpath($path); }
            } catch (Throwable $error) { continue; }
        }
    }
    return array_values(array_unique($suggestions));
}

/** A private server path is required; an empty submission must never clear the current source. */
function wplocation_validate_existing_database_path($path) {
    if (!is_string($path) || trim($path) === '') {
        return new WP_Error('path_required', __('Enter the absolute path to a GeoLite2 Country .mmdb file on this server. No database was selected or changed.', 'wplocation'));
    }
    $path = trim($path);
    if (strpos($path, "\0") !== false || (strpos(wp_normalize_path($path), '/') !== 0 && !preg_match('/^[A-Za-z]:\//', wp_normalize_path($path)))) {
        return new WP_Error('absolute_path_required', __('Enter an absolute server path, not a URL or a path relative to WordPress.', 'wplocation'));
    }
    $resolved = realpath($path);
    if (!$resolved || !is_file($resolved) || !is_readable($resolved) || is_link($path)) {
        return new WP_Error('file_unreadable', __('No readable file was found at that path. Check its location and PHP read permissions; the previous source was not changed.', 'wplocation'));
    }
    if (strtolower(pathinfo($resolved, PATHINFO_EXTENSION)) !== 'mmdb' || !wplocation_private_database_directory(dirname($resolved))) {
        return new WP_Error('file_not_private', __('Choose a .mmdb file outside the public web directory and the plugin directory.', 'wplocation'));
    }
    try {
        $reader = new \MaxMind\Db\Reader($resolved);
        $type = $reader->metadata()->databaseType;
        $reader->close();
    } catch (Throwable $error) {
        return new WP_Error('file_invalid', __('That file is not a readable MaxMind-format database. Check the file and PHP permissions.', 'wplocation'));
    }
    if ($type !== 'GeoLite2-Country') {
        return new WP_Error('wrong_edition', __('This file is not GeoLite2 Country. Choose the Country edition, not City or ASN.', 'wplocation'));
    }
    return $resolved;
}

function wplocation_render_existing_database_form($error = '', $attempted_path = null) {
    if (defined('WPLOCATION_GEOIP_DB_PATH')) {
        echo '<p class="wplocation-callout">' . esc_html__('This path is controlled by WPLOCATION_GEOIP_DB_PATH in wp-config.php. Change it there to switch files.', 'wplocation') . '</p>';
        return;
    }
    $suggestions = wplocation_existing_database_suggestions();
    $value = $attempted_path === null ? get_option('wplocation_db_path', '') : $attempted_path;
    if (!is_string($value)) { $value = ''; }
    if ($error !== '') { echo '<div class="notice notice-error inline" role="alert"><p>' . esc_html($error) . '</p></div>'; }
    if ($suggestions) {
        echo '<p class="wplocation-callout">' . esc_html__('A readable GeoLite2 Country file was found in a common private folder. Choose its path below, or enter another private server path.', 'wplocation') . '</p>';
    } else {
        echo '<p class="wplocation-callout">' . esc_html__('No GeoLite2 Country file was found in this site’s common private folders. This field is a server path, not a file picker. Upload a licensed .mmdb outside the public web directory first, or use the MaxMind download setup below.', 'wplocation') . '</p>';
    }
    echo '<form method="post" class="wplocation-existing-db-form">';
    wp_nonce_field('wplocation_save_database');
    echo '<label for="wplocation-db-path">' . esc_html__('Absolute path to an existing private GeoLite2 Country .mmdb file', 'wplocation') . '</label>';
    echo '<input class="regular-text" type="text" id="wplocation-db-path" name="database_path" value="' . esc_attr($value) . '" list="wplocation-db-suggestions" placeholder="/path/outside/public_html/GeoLite2-Country.mmdb" aria-describedby="wplocation-db-help" required>';
    echo '<datalist id="wplocation-db-suggestions">';
    foreach ($suggestions as $path) { echo '<option value="' . esc_attr($path) . '"></option>'; }
    echo '</datalist><p id="wplocation-db-help" class="description">' . esc_html__('Paste the full path from your host’s file manager. WordPress cannot open a browser file picker for a private server file. Selecting a different file turns off automatic updates; the old file remains on disk.', 'wplocation') . '</p>';
    echo '<button class="button button-primary" name="wplocation_save_db" value="1">' . esc_html__('Select and verify database', 'wplocation') . '</button></form>';
}

/** Shared MaxMind credential and first-download forms for Settings and Setup. */
function wplocation_suggested_private_directory_for_forms() {
    require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
    require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
    $filesystem = new WP_Filesystem_Direct(null);
    $current_path = wplocation_database_path();
    if (is_file($current_path)) {
        $current_dir = wplocation_private_database_directory(dirname($current_path), $filesystem);
        if ($current_dir) { return $current_dir; }
    }
    return wplocation_suggest_private_database_directory($filesystem);
}

function wplocation_render_maxmind_setup_forms() {
    echo '<p>' . esc_html__('Connect your own MaxMind GeoLite2 account to download a licensed Country database. Your credentials go to MaxMind; the signed file is downloaded from Cloudflare R2. Visitor IP addresses are not sent. No download starts until you consent below.', 'wplocation') . '</p>';
    echo '<p><a href="https://dev.maxmind.com/geoip/geolite2-free-geolocation-data/" target="_blank" rel="noopener noreferrer">' . esc_html__('Create a free MaxMind GeoLite2 account', 'wplocation') . '</a> · <a href="https://www.maxmind.com/en/geolite/eula" target="_blank" rel="noopener noreferrer">' . esc_html__('GeoLite terms', 'wplocation') . '</a> · <a href="https://www.maxmind.com/en/privacy-policy" target="_blank" rel="noopener noreferrer">' . esc_html__('MaxMind privacy', 'wplocation') . '</a></p>';
    if (defined('WPLOCATION_MAXMIND_ACCOUNT_ID') || defined('WPLOCATION_MAXMIND_LICENSE_KEY')) {
        echo '<p class="wplocation-callout">' . esc_html__('This site supplies MaxMind credentials through wp-config.php. Those values take priority and cannot be changed here.', 'wplocation') . '</p>';
    } else {
        echo '<form method="post" class="wplocation-form">';
        wp_nonce_field('wplocation_save_maxmind_credentials');
        echo '<label for="wplocation-maxmind-account">' . esc_html__('MaxMind account ID', 'wplocation') . '</label><input id="wplocation-maxmind-account" name="maxmind_account_id" type="text" inputmode="numeric" pattern="[0-9]+" maxlength="20" value="' . esc_attr(get_option('wplocation_maxmind_account_id', '')) . '">';
        echo '<label for="wplocation-maxmind-key">' . esc_html__('License key', 'wplocation') . '</label><input id="wplocation-maxmind-key" name="maxmind_license_key" type="password" autocomplete="new-password" maxlength="256" value="" placeholder="' . esc_attr(get_option('wplocation_maxmind_license_key') ? __('Saved — leave blank to keep', 'wplocation') : __('Enter your key', 'wplocation')) . '">';
        echo '<p class="description">' . esc_html__('Saved keys are stored as a non-autoloaded WordPress option, are never displayed here, and can appear in database backups. For stronger secret handling, define the account ID and key in wp-config.php instead.', 'wplocation') . '</p>';
        echo '<p><button class="button button-primary" name="wplocation_save_maxmind_credentials" value="1">' . esc_html__('Save account', 'wplocation') . '</button></p>';
        echo '<p><label><input type="checkbox" name="clear_maxmind_credentials" value="1"> ' . esc_html__('Remove saved credentials and disable MaxMind updates', 'wplocation') . '</label></p></form>';
    }
    if (!defined('WPLOCATION_GEOIP_DB_PATH')) {
        $suggested_private_dir = wplocation_suggested_private_directory_for_forms();
        echo '<h4>' . esc_html__('Download and select GeoLite2 Country', 'wplocation') . '</h4>';
        echo '<p>' . esc_html__('Save your MaxMind account above first. Choose a private directory outside the public web root. The plugin can create one new subdirectory when its parent is writable by PHP; it uses mode 0700. Do not use 777. The previous country source is kept if setup fails.', 'wplocation') . '</p>';
        echo '<form method="post">';
        wp_nonce_field('wplocation_maxmind_initial');
        echo '<p><label for="wplocation-maxmind-directory">' . esc_html__('Private directory', 'wplocation') . '</label><br><input class="regular-text" id="wplocation-maxmind-directory" name="maxmind_directory" value="' . esc_attr($suggested_private_dir) . '" required></p>';
        echo '<p class="description">' . esc_html($suggested_private_dir !== '' ? __('Suggested path is outside the website files. Review it before downloading; your host may require a different private path.', 'wplocation') : __('Ask your host for a writable directory outside the public web root if no private path is suggested.', 'wplocation')) . '</p>';
        echo '<p><label><input type="checkbox" name="maxmind_download_consent" value="1" required> ' . esc_html__('I agree to contact MaxMind with this server’s IP address and my saved account credentials for the download.', 'wplocation') . '</label></p>';
        echo '<button class="button button-primary" name="wplocation_maxmind_initial" value="1">' . esc_html__('Download and select MaxMind', 'wplocation') . '</button></form>';
    }
}

/** Optional, repeatable setup screen. It does not redirect on activation. */
function wplocation_render_setup_wizard($database_error = '', $database_path = null) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a setup view.
    $source = isset($_GET['source']) ? sanitize_key(wp_unslash($_GET['source'])) : '';
    if (!in_array($source, array('existing', 'maxmind', 'cloudflare'), true)) { $source = ''; }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a read-only verification view.
    $verify = isset($_GET['step']) && sanitize_key(wp_unslash($_GET['step'])) === 'verify';
    $base = wplocation_admin_url(array('tab' => 'setup'));
    echo '<div class="wplocation-section-heading"><p class="wplocation-label">' . esc_html__('GUIDED SETUP', 'wplocation') . '</p><h2>' . esc_html__('Connect and check your country source', 'wplocation') . '</h2><p>' . esc_html__('Choose Cloudflare (if the site is proxied), a private local file, or a MaxMind download. MaxMind is contacted only when you request a download and consent to it.', 'wplocation') . '</p></div>';
    echo '<ol class="wplocation-wizard-progress"><li>' . esc_html__('Choose a source', 'wplocation') . '</li><li>' . esc_html__('Connect', 'wplocation') . '</li><li>' . esc_html__('Verify', 'wplocation') . '</li></ol>';
    if ($verify) {
        $health = wplocation_source_health();
        echo '<section class="wplocation-panel"><p class="wplocation-label">' . esc_html__('STEP 3 OF 3', 'wplocation') . '</p><h2>' . esc_html($health['label']) . '</h2><p>' . esc_html($health['detail']) . '</p><div class="wplocation-source-actions"><a class="button button-primary" href="' . esc_url(wplocation_admin_url(array('tab' => 'diagnostics'))) . '">' . esc_html__('Open Diagnostics', 'wplocation') . '</a><a class="button" href="' . esc_url($base) . '">' . esc_html__('Change setup path', 'wplocation') . '</a></div><p>' . esc_html__('After testing an allowed and denied country, check the real page through every page or CDN cache before publishing a rule.', 'wplocation') . '</p></section>';
        return;
    }
    echo '<div class="wplocation-setup-choices">';
    echo '<a class="wplocation-panel" href="' . esc_url(add_query_arg('source', 'cloudflare', $base)) . '"><strong>' . esc_html__('This site uses Cloudflare', 'wplocation') . '</strong><span>' . esc_html__('Use CF-IPCountry when traffic is proxied through Cloudflare. No MaxMind account required.', 'wplocation') . '</span></a>';
    echo '<a class="wplocation-panel" href="' . esc_url(add_query_arg('source', 'existing', $base)) . '"><strong>' . esc_html__('I already have a GeoLite2 Country .mmdb', 'wplocation') . '</strong><span>' . esc_html__('Select a licensed file stored outside public_html.', 'wplocation') . '</span></a>';
    echo '<a class="wplocation-panel" href="' . esc_url(add_query_arg('source', 'maxmind', $base)) . '"><strong>' . esc_html__('Download with my MaxMind account', 'wplocation') . '</strong><span>' . esc_html__('Save credentials, choose a private folder and start the download here.', 'wplocation') . '</span></a>';
    echo '</div>';
    if ($source === 'cloudflare') {
        echo '<section class="wplocation-panel"><p class="wplocation-label">' . esc_html__('STEP 2 OF 3 · CLOUDFLARE', 'wplocation') . '</p><h2>' . esc_html__('Enable the Cloudflare country header', 'wplocation') . '</h2>';
        wplocation_cloudflare_render_settings_panel(false);
        echo '<p><a href="' . esc_url(add_query_arg('step', 'verify', $base)) . '">' . esc_html__('Enabled? Verify the source →', 'wplocation') . '</a></p></section>';
    } elseif ($source === 'existing') {
        echo '<section class="wplocation-panel"><p class="wplocation-label">' . esc_html__('STEP 2 OF 3 · EXISTING FILE', 'wplocation') . '</p><h2>' . esc_html__('Select your private Country file', 'wplocation') . '</h2>';
        wplocation_render_existing_database_form($database_error, $database_path);
        echo '<p><a href="' . esc_url(add_query_arg('step', 'verify', $base)) . '">' . esc_html__('Already connected? Verify the source →', 'wplocation') . '</a></p></section>';
    } elseif ($source === 'maxmind') {
        echo '<section class="wplocation-panel" id="wplocation-source-maxmind"><p class="wplocation-label">' . esc_html__('STEP 2 OF 3 · MAXMIND', 'wplocation') . '</p><h2>' . esc_html__('Download a current Country file', 'wplocation') . '</h2>';
        wplocation_render_maxmind_setup_forms();
        echo '<p><a href="' . esc_url(add_query_arg('step', 'verify', $base)) . '">' . esc_html__('Already connected? Verify the source →', 'wplocation') . '</a></p></section>';
    }
}
