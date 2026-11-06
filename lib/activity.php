<?php
if (!defined('ABSPATH')) { exit; }

/** Keep a small, private operational history. Never pass IPs, paths or keys here. */
function wplocation_record_event($event, $result) {
    $allowed = array('maxmind_update', 'maxmind_setup', 'database_source', 'database_selection', 'maxmind_settings', 'rule_saved', 'lock_reset');
    if (!in_array($event, $allowed, true)) { return; }
    $rows = get_option('wplocation_activity_log', array());
    if (!is_array($rows)) { $rows = array(); }
    array_unshift($rows, array('time' => time(), 'event' => $event, 'result' => sanitize_key($result)));
    update_option('wplocation_activity_log', array_slice($rows, 0, 50), false);
}

/** wp-config.php wins over saved options. Saved keys are not encrypted at rest. */
function wplocation_maxmind_credentials() {
    $account = defined('WPLOCATION_MAXMIND_ACCOUNT_ID') ? (string) WPLOCATION_MAXMIND_ACCOUNT_ID : (string) get_option('wplocation_maxmind_account_id', '');
    $key = defined('WPLOCATION_MAXMIND_LICENSE_KEY') ? (string) WPLOCATION_MAXMIND_LICENSE_KEY : (string) get_option('wplocation_maxmind_license_key', '');
    return array($account, $key);
}

/** Admin-facing setup guidance. Codes are safe for the activity log; paths and keys are not. */
function wplocation_maxmind_setup_result_message($result) {
    $messages = array(
        'directory_required' => __('Enter a private directory path. It must be outside the public web root.', 'wplocation'),
        'directory_absolute_required' => __('Enter the full server path to the private directory, beginning at the filesystem root.', 'wplocation'),
        'directory_parent_missing' => __('The directory and its immediate parent could not be found. Create the parent directory on your server or choose another path.', 'wplocation'),
        'directory_not_directory' => __('The path points to a file or link rather than a directory. Choose a directory.', 'wplocation'),
        'directory_public' => __('This path is inside the public web root. Choose a directory outside the website files so the database cannot be downloaded by visitors.', 'wplocation'),
        'directory_parent_not_writable' => __('The private directory does not exist and PHP cannot write to its parent. Create it with your host or choose a writable private parent.', 'wplocation'),
        'directory_not_writable' => __('PHP cannot write to the selected private directory. Give the PHP process write access through ownership or permissions; do not use 777.', 'wplocation'),
        'directory_create_failed' => __('PHP could not create the private directory. Create it outside the web root with your host, then give the PHP process write access.', 'wplocation'),
        'not_configured' => __('Save a numeric MaxMind account ID and license key before downloading. A wp-config.php database path also prevents switching here.', 'wplocation'),
        'configuration_error' => __('The MaxMind account settings or selected database source changed during setup. Review Settings and try again.', 'wplocation'),
        'download_error' => __('The MaxMind download failed. Check the account entitlement and server outbound HTTPS access to MaxMind and its signed download host.', 'wplocation'),
        'file_error' => __('The downloaded file could not be saved. Check free disk space and PHP write access to the private directory.', 'wplocation'),
        'invalid_database' => __('The downloaded file was not a current GeoLite2 Country database. Verify your MaxMind entitlement and try again.', 'wplocation'),
        'update_error' => __('Setup stopped while validating the download. The previous country source was retained. Contact support with this result code.', 'wplocation'),
        'busy' => __('Another database operation is in progress. Wait for it to finish, then try again.', 'wplocation'),
    );
    return isset($messages[$result]) ? $messages[$result] : __('Review the result code and contact support if setup still fails.', 'wplocation');
}

function wplocation_render_activity_log() {
    $rows = get_option('wplocation_activity_log', array());
    if (!is_array($rows)) { $rows = array(); }
    echo '<section class="wplocation-panel"><p class="wplocation-label">' . esc_html__('SITE OPERATIONS', 'wplocation') . '</p><h2>' . esc_html__('Activity log', 'wplocation') . '</h2><p>' . esc_html__('Recent database, rule and setting changes on this site. Only the latest 50 events are kept. Visitor IP addresses, test addresses, account keys and file paths are never written to this log. An event shows an attempted update; check its result before assuming it succeeded.', 'wplocation') . '</p>';
    if (!$rows) { echo '<p class="wplocation-empty">' . esc_html__('No activity recorded yet. New events will appear here.', 'wplocation') . '</p></section>'; return; }
    $names = array('maxmind_update' => __('MaxMind database check', 'wplocation'), 'maxmind_setup' => __('MaxMind download or switch', 'wplocation'), 'database_source' => __('Database source changed', 'wplocation'), 'database_selection' => __('Database selection changed', 'wplocation'), 'maxmind_settings' => __('MaxMind settings changed', 'wplocation'), 'rule_saved' => __('Country rule saved', 'wplocation'), 'lock_reset' => __('Interrupted operation lock cleared', 'wplocation'));
    echo '<div class="wplocation-table-scroll" tabindex="0" role="region" aria-label="' . esc_attr__('Activity history', 'wplocation') . '"><table class="widefat striped"><thead><tr><th scope="col">' . esc_html__('Time', 'wplocation') . '</th><th scope="col">' . esc_html__('Event', 'wplocation') . '</th><th scope="col">' . esc_html__('Result', 'wplocation') . '</th></tr></thead><tbody>';
    foreach ($rows as $row) {
        if (!is_array($row)) { continue; }
        $time = isset($row['time']) ? absint($row['time']) : 0;
        $event = isset($row['event']) ? sanitize_key($row['event']) : '';
        $result = isset($row['result']) ? sanitize_key($row['result']) : '';
        echo '<tr><td>' . esc_html($time ? wp_date(get_option('date_format') . ' ' . get_option('time_format'), $time) : '—') . '</td><td>' . esc_html(isset($names[$event]) ? $names[$event] : $event) . '</td><td><span class="wplocation-result ' . ($result === 'success' ? 'is-ready' : 'needs-attention') . '">' . esc_html(str_replace('_', ' ', $result)) . '</span></td></tr>';
    }
    echo '</tbody></table></div></section>';
}
