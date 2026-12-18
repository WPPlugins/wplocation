<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Optional Cloudflare country source for Free.
 * Trusts CF-IPCountry / CF-Connecting-IP only when REMOTE_ADDR is in
 * Cloudflare's published IP ranges. Disabled by default to prevent spoofing.
 */

function wplocation_cloudflare_enabled() {
    return (bool) get_option('wplocation_cloudflare_enabled', 0);
}

/** Official Cloudflare IP list endpoints. */
function wplocation_cloudflare_ip_list_urls() {
    return array(
        'https://www.cloudflare.com/ips-v4/',
        'https://www.cloudflare.com/ips-v6/',
    );
}

/**
 * Cached CIDR list. Refreshed from Cloudflare; empty until a successful fetch.
 *
 * @return string[]
 */
function wplocation_cloudflare_ip_ranges($force_refresh = false) {
    $cached = get_transient('wplocation_cloudflare_ip_ranges');
    if (!$force_refresh && is_array($cached) && $cached) { return $cached; }
    $ranges = array();
    foreach (wplocation_cloudflare_ip_list_urls() as $url) {
        $reply = wp_safe_remote_get($url, array('timeout' => 15, 'redirection' => 2));
        if (is_wp_error($reply) || wp_remote_retrieve_response_code($reply) !== 200) { continue; }
        $body = wp_remote_retrieve_body($reply);
        if (!is_string($body) || $body === '') { continue; }
        foreach (preg_split('/\R/', $body) as $line) {
            $line = trim($line);
            if ($line === '' || strpos($line, '#') === 0) { continue; }
            if (preg_match('#^([0-9.]+|[0-9a-fA-F:]+)/([0-9]{1,3})$#', $line)) {
                $ranges[] = $line;
            }
        }
    }
    $ranges = array_values(array_unique($ranges));
    if ($ranges) {
        set_transient('wplocation_cloudflare_ip_ranges', $ranges, WEEK_IN_SECONDS);
        update_option('wplocation_cloudflare_ip_ranges_fetched', time(), false);
        return $ranges;
    }
    return is_array($cached) ? $cached : array();
}

function wplocation_cloudflare_ip_in_cidr($ip, $cidr) {
    if (!is_string($ip) || !is_string($cidr) || strpos($cidr, '/') === false) { return false; }
    list($subnet, $mask_bits) = explode('/', $cidr, 2);
    $mask_bits = (int) $mask_bits;
    $ip_bin = @inet_pton($ip);
    $subnet_bin = @inet_pton($subnet);
    if ($ip_bin === false || $subnet_bin === false || strlen($ip_bin) !== strlen($subnet_bin)) { return false; }
    $bytes = strlen($ip_bin);
    $max_bits = $bytes * 8;
    if ($mask_bits < 0 || $mask_bits > $max_bits) { return false; }
    $full = intdiv($mask_bits, 8);
    $rest = $mask_bits % 8;
    if ($full && substr($ip_bin, 0, $full) !== substr($subnet_bin, 0, $full)) { return false; }
    if ($rest === 0) { return true; }
    $mask = (~((1 << (8 - $rest)) - 1)) & 0xFF;
    return (ord($ip_bin[$full]) & $mask) === (ord($subnet_bin[$full]) & $mask);
}

function wplocation_cloudflare_remote_is_cloudflare() {
    $remote = isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR'])
        ? trim(sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])))
        : '';
    if ($remote === '' || !filter_var($remote, FILTER_VALIDATE_IP)) { return false; }
    foreach (wplocation_cloudflare_ip_ranges() as $cidr) {
        if (wplocation_cloudflare_ip_in_cidr($remote, $cidr)) { return true; }
    }
    return false;
}

function wplocation_cloudflare_connecting_ip() {
    $header = isset($_SERVER['HTTP_CF_CONNECTING_IP']) && is_string($_SERVER['HTTP_CF_CONNECTING_IP'])
        ? trim(sanitize_text_field(wp_unslash($_SERVER['HTTP_CF_CONNECTING_IP'])))
        : '';
    if ($header === '' || !filter_var($header, FILTER_VALIDATE_IP)) { return ''; }
    // Reject obvious multi-value spoof attempts.
    if (strpos($header, ',') !== false) { return ''; }
    return $header;
}

function wplocation_cloudflare_header_country() {
    $country = isset($_SERVER['HTTP_CF_IPCOUNTRY']) && is_string($_SERVER['HTTP_CF_IPCOUNTRY'])
        ? strtoupper(trim(sanitize_text_field(wp_unslash($_SERVER['HTTP_CF_IPCOUNTRY']))))
        : '';
    if ($country === '' || !preg_match('/^[A-Z]{2}$/', $country)) { return ''; }
    // Cloudflare uses XX for unknown and other non-ISO values for special networks.
    if (!isset(wplocation_country_code_map()[$country])) { return ''; }
    return $country;
}

function wplocation_cloudflare_request_verified() {
    return wplocation_cloudflare_enabled() && wplocation_cloudflare_remote_is_cloudflare();
}

function wplocation_cloudflare_verified_client_ip($previous) {
    if (!wplocation_cloudflare_request_verified()) { return $previous; }
    $connecting = wplocation_cloudflare_connecting_ip();
    return $connecting !== '' ? $connecting : $previous;
}

function wplocation_cloudflare_pre_country_iso($previous, $requested_ip) {
    if ($previous !== null) { return $previous; }
    if (!wplocation_cloudflare_request_verified()) { return $previous; }
    if (!is_string($requested_ip) || !filter_var($requested_ip, FILTER_VALIDATE_IP)) { return $previous; }
    // Only override the live visitor lookup, not Diagnostics manual IP tests.
    if ($requested_ip !== wplocation_get_ipaddress()) { return $previous; }
    $country = wplocation_cloudflare_header_country();
    return $country !== '' ? $country : $previous;
}

function wplocation_cloudflare_admin_status($previous) {
    if (is_array($previous) && !empty($previous['enabled'])) { return $previous; }
    if (!wplocation_cloudflare_enabled()) { return $previous; }
    $ranges = wplocation_cloudflare_ip_ranges();
    return array(
        'enabled' => true,
        'origin_verified' => wplocation_cloudflare_remote_is_cloudflare(),
        'viewer_valid' => wplocation_cloudflare_connecting_ip() !== '' || wplocation_cloudflare_header_country() !== '',
        'label' => __('Cloudflare Country Header', 'wplocation'),
        'url' => wplocation_admin_url(array('tab' => 'settings')) . '#wplocation-source-cloudflare',
        'detail' => empty($ranges)
            ? __('Cloudflare is enabled, but the published IP ranges have not been downloaded yet. Refresh them below.', 'wplocation')
            : __('Uses CF-IPCountry when the request arrives from a Cloudflare IP. Local GeoLite2 remains optional fallback.', 'wplocation'),
    );
}

function wplocation_cloudflare_render_settings_panel($wrap_section = true) {
    $enabled = wplocation_cloudflare_enabled();
    $ranges = wplocation_cloudflare_ip_ranges();
    $fetched = (int) get_option('wplocation_cloudflare_ip_ranges_fetched', 0);
    $from_cf = wplocation_cloudflare_remote_is_cloudflare();
    $country = wplocation_cloudflare_header_country();
    $connecting = wplocation_cloudflare_connecting_ip();
    if ($wrap_section) {
        echo '<section class="wplocation-panel" id="wplocation-source-cloudflare"><p class="wplocation-label">' . esc_html__('CLOUDFLARE', 'wplocation') . '</p><h2>' . esc_html__('Cloudflare country header', 'wplocation') . '</h2>';
    }
    echo '<p>' . esc_html__('If this site is proxied through Cloudflare, you can use the CF-IPCountry header instead of a local MaxMind database. Headers are trusted only when the connecting address is in Cloudflare’s published IP ranges. Leave this off if traffic can reach WordPress without Cloudflare.', 'wplocation') . '</p>';
    echo '<p><a href="https://developers.cloudflare.com/fundamentals/reference/http-request-headers/#cf-ipcountry" target="_blank" rel="noopener noreferrer">' . esc_html__('Cloudflare CF-IPCountry docs', 'wplocation') . '</a></p>';
    echo '<form method="post" class="wplocation-form">';
    wp_nonce_field('wplocation_cloudflare_settings');
    echo '<p><label><input type="checkbox" name="wplocation_cloudflare_enabled" value="1" ' . checked($enabled, true, false) . '> ' . esc_html__('Use Cloudflare CF-IPCountry when the request is from Cloudflare', 'wplocation') . '</label></p>';
    echo '<p><button class="button button-primary" name="wplocation_save_cloudflare" value="1">' . esc_html__('Save Cloudflare settings', 'wplocation') . '</button> ';
    echo '<button class="button" name="wplocation_refresh_cloudflare_ips" value="1">' . esc_html__('Refresh Cloudflare IP ranges', 'wplocation') . '</button></p></form>';
    echo '<dl class="wplocation-facts">';
    echo '<dt>' . esc_html__('Cached IP ranges', 'wplocation') . '</dt><dd>' . esc_html($ranges ? sprintf(/* translators: %d is the number of CIDR ranges. */ _n('%d range', '%d ranges', count($ranges), 'wplocation'), count($ranges)) : __('Not downloaded yet', 'wplocation')) . '</dd>';
    echo '<dt>' . esc_html__('Last range refresh', 'wplocation') . '</dt><dd>' . esc_html($fetched ? wp_date(get_option('date_format') . ' ' . get_option('time_format'), $fetched) : __('Never', 'wplocation')) . '</dd>';
    echo '<dt>' . esc_html__('This admin request', 'wplocation') . '</dt><dd>' . esc_html($from_cf ? __('Arrived from a Cloudflare IP', 'wplocation') : __('Not from a known Cloudflare IP (open Settings through Cloudflare to verify)', 'wplocation')) . '</dd>';
    echo '<dt>' . esc_html__('CF-Connecting-IP', 'wplocation') . '</dt><dd>' . esc_html($connecting !== '' ? __('Present', 'wplocation') : __('Missing', 'wplocation')) . '</dd>';
    echo '<dt>' . esc_html__('CF-IPCountry', 'wplocation') . '</dt><dd>' . esc_html($country !== '' ? $country : __('Missing or not a usable country code', 'wplocation')) . '</dd>';
    echo '</dl>';
    echo '<p class="wplocation-note">' . esc_html__('Purge page and CDN caches after enabling. Test allowed and denied countries on real proxied pages. Amazon CloudFront remains a separate Pro add-on with its own origin token.', 'wplocation') . '</p>';
    if ($wrap_section) { echo '</section>'; }
}

add_filter('wplocation_verified_client_ip', 'wplocation_cloudflare_verified_client_ip', 15);
add_filter('wplocation_pre_country_iso', 'wplocation_cloudflare_pre_country_iso', 15, 2);
add_filter('wplocation_country_source_admin_status', 'wplocation_cloudflare_admin_status', 15);
