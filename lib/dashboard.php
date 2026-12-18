<?php
if (!defined('ABSPATH')) { exit; }

function wplocation_render_admin_header($tab) {
    $sections = wplocation_admin_sections();
    $pro = defined('WPLOCATION_PRO_VERSION');
    echo '<div class="wrap wplocation-admin"><header class="wplocation-heading"><div><p class="wplocation-eyebrow">' . esc_html__('GEOLOCATION RULES FOR WORDPRESS', 'wplocation') . '</p><div class="wplocation-brand-row"><h1>WPLocation</h1><span class="wplocation-edition">' . esc_html($pro ? __('Free + Pro', 'wplocation') : __('Free', 'wplocation')) . '</span><span class="wplocation-version">' . esc_html(WPLOCATION_VERSION) . '</span></div><p>' . esc_html($sections[$tab] ?? $sections['overview']) . ' · ' . esc_html__('Clear audiences. Local lookups. Deliberate delivery.', 'wplocation') . '</p></div><div class="wplocation-source-actions"><a class="button" href="https://wplocation.com/documentation/" target="_blank" rel="noopener noreferrer">' . esc_html__('Documentation', 'wplocation') . '</a><a class="button button-primary" href="' . esc_url(wplocation_admin_url(array('tab' => 'settings'))) . '">' . esc_html__('Country source', 'wplocation') . '</a></div></header>';
}

/** Small aggregate counts are read only in admin and cached per site. */
function wplocation_rule_summary() {
    $cached = get_transient('wplocation_rule_summary');
    if (is_array($cached)) { return $cached; }
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Per-site aggregates use legacy dynamic keys and are cached; no content or individual rules are loaded.
    $totals = $wpdb->get_row("SELECT
        (SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->options} o ON o.option_name=CONCAT('wplocation_page_location_',p.ID) WHERE p.post_type='page' AND p.post_status NOT IN ('trash','auto-draft','inherit') AND o.option_value NOT IN ('','a:0:{}')) AS pages,
        (SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key=CONCAT('wplocation_post_location_',p.ID) WHERE p.post_type='post' AND p.post_status NOT IN ('trash','auto-draft','inherit') AND m.meta_value NOT IN ('','a:0:{}')) AS posts,
        (SELECT COUNT(DISTINCT t.term_id) FROM {$wpdb->term_taxonomy} t INNER JOIN {$wpdb->termmeta} m ON m.term_id=t.term_id AND m.meta_key=CONCAT('wplocation_cat_location_',t.term_id) WHERE t.taxonomy='category' AND m.meta_value NOT IN ('','a:0:{}')) AS categories", ARRAY_A);
    $totals = array_map('absint', is_array($totals) ? $totals : array());
    $totals = array_merge(array('posts' => 0, 'pages' => 0, 'categories' => 0), $totals);
    set_transient('wplocation_rule_summary', $totals, MINUTE_IN_SECONDS);
    return $totals;
}

function wplocation_source_health() {
    $health = array('healthy' => false, 'label' => __('Setup needed', 'wplocation'), 'detail' => __('Connect a current country database before testing a country audience.', 'wplocation'), 'built' => '', 'url' => wplocation_admin_url(array('tab' => 'settings')));
    $source = wplocation_country_source_admin_status();
    if ($source) {
        $health['healthy'] = !empty($source['origin_verified']) && !empty($source['viewer_valid']);
        $health['label'] = $health['healthy'] ? __('Trusted source verified', 'wplocation') : __('Check trusted source', 'wplocation');
        $health['detail'] = !empty($source['detail'])
            ? $source['detail']
            : __('A source adapter is enabled. Verify its country header through your CDN; a local database may remain as fallback.', 'wplocation');
        $health['url'] = $source['url'] ?? $health['url'];
        return $health;
    }
    $path = wplocation_database_path();
    if (!is_file($path) || !is_readable($path)) { return $health; }
    try {
        $reader = new \MaxMind\Db\Reader($path); $meta = $reader->metadata(); $reader->close();
        $epoch = (int) $meta->buildEpoch;
        $health['built'] = $epoch > 0 ? wp_date(get_option('date_format'), $epoch) : '';
        if ($meta->databaseType !== 'GeoLite2-Country') {
            $health['label'] = __('Check database type', 'wplocation');
            $health['detail'] = __('Select a GeoLite2 Country MMDB. Other database editions are not accepted by local lookup.', 'wplocation');
        } elseif ($epoch <= 0 || $epoch < time() - 30 * DAY_IN_SECONDS || $epoch > time() + DAY_IN_SECONDS) {
            $health['label'] = __('Review database date', 'wplocation');
            $health['detail'] = __('The file is readable. Review its build date and your provider’s current update and deletion requirements.', 'wplocation');
        } else {
            $health['healthy'] = true;
            $health['label'] = __('Local lookup ready', 'wplocation');
            $health['detail'] = __('Country lookups run on this server. No visitor-by-visitor geolocation API request or WPLocation lookup credits are needed.', 'wplocation');
        }
    } catch (Throwable $error) {
        $health['label'] = __('Cannot read database', 'wplocation');
        $health['detail'] = __('Check the selected file, its format and server permissions. Your rules stay saved while you repair the source.', 'wplocation');
    }
    return $health;
}

function wplocation_render_overview() {
    $health = wplocation_source_health();
    $totals = wplocation_rule_summary();
    $needs_source = !is_file(wplocation_database_path()) && !wplocation_country_source_admin_status();
    echo '<div class="wplocation-overview"><section class="wplocation-workspace-intro"><div><p class="wplocation-label">' . esc_html__('YOUR COUNTRY WORKSPACE', 'wplocation') . '</p><h2>' . esc_html__('The right audience starts with one clear rule.', 'wplocation') . '</h2><p>' . esc_html__('Choose a content type, set its audience and test the saved decision. Keep your country source current and check how your cache delivers the result.', 'wplocation') . '</p></div><a class="button button-primary" href="' . esc_url(wplocation_admin_url(array('tab' => $needs_source ? 'setup' : 'pages'))) . '">' . esc_html($needs_source ? __('Start setup wizard', 'wplocation') : __('Create a page rule', 'wplocation')) . '</a></section>';
    echo '<div class="wplocation-metric-grid">';
    foreach (array('posts' => __('Post audiences', 'wplocation'), 'pages' => __('Page audiences', 'wplocation'), 'categories' => __('Category audiences', 'wplocation')) as $key => $label) {
        echo '<a class="wplocation-metric" href="' . esc_url(wplocation_admin_url(array('tab' => $key))) . '"><span>' . esc_html($label) . '</span><strong>' . esc_html(number_format_i18n($totals[$key])) . '</strong><small>' . esc_html__('Saved country restrictions', 'wplocation') . ' <span aria-hidden="true">→</span></small></a>';
    }
    echo '</div><div class="wplocation-overview-grid"><section class="wplocation-panel wplocation-source-card"><div class="wplocation-section-top"><p class="wplocation-label">' . esc_html__('COUNTRY SOURCE', 'wplocation') . '</p><span class="wplocation-status ' . ($health['healthy'] ? 'is-ready' : 'needs-attention') . '">' . esc_html($health['healthy'] ? __('Ready to test', 'wplocation') : __('Review setup', 'wplocation')) . '</span></div><h2>' . esc_html($health['label']) . '</h2><p>' . esc_html($health['detail']) . '</p>';
    if ($health['built']) { echo '<p class="wplocation-note">' . esc_html__('Database build date:', 'wplocation') . ' <strong>' . esc_html($health['built']) . '</strong></p>'; }
    echo '<div class="wplocation-source-actions"><a class="button" href="' . esc_url($health['url']) . '">' . esc_html__('Manage source', 'wplocation') . '</a><a href="' . esc_url(wplocation_admin_url(array('tab' => 'diagnostics'))) . '">' . esc_html__('Test an IP address →', 'wplocation') . '</a></div></section><section class="wplocation-panel"><p class="wplocation-label">' . esc_html__('BEFORE YOU PUBLISH', 'wplocation') . '</p><h2>' . esc_html__('Three checks for every audience.', 'wplocation') . '</h2><ol class="wplocation-steps"><li><strong>' . esc_html__('Connect a source', 'wplocation') . '</strong><span>' . esc_html__('Confirm a readable local database or a verified source adapter.', 'wplocation') . '</span></li><li><strong>' . esc_html__('Save and preview a rule', 'wplocation') . '</strong><span>' . esc_html__('Check an allowed country, a denied country and unknown location.', 'wplocation') . '</span></li><li><strong>' . esc_html__('Check real delivery', 'wplocation') . '</strong><span>' . esc_html__('Test the actual page after clearing page and CDN caches.', 'wplocation') . '</span></li></ol></section></div>';
    echo '<div class="wplocation-principles">';
    $principles = array(
        array(__('01 / GEOLOCATION RULES', 'wplocation'), __('Keep the decision clear.', 'wplocation'), __('Use include or exclude audiences for content. The visibility block and prefixed shortcodes handle selected sections.', 'wplocation'), wplocation_admin_url(array('tab' => 'shortcode')), __('Explore content tools →', 'wplocation')),
        array(__('02 / SPEED', 'wplocation'), __('Local lookup. Correct caching.', 'wplocation'), __('Local lookups avoid a network round trip. Shared caches are blocked only on country-aware responses; still test targeted pages after publishing a rule.', 'wplocation'), 'https://wplocation.com/documentation/caching-and-cdn/', __('Cache setup guide →', 'wplocation')),
        array(__('03 / SEO', 'wplocation'), __('Give regional pages a clear path.', 'wplocation'), __('Use discoverable regional URLs and visitor choice where appropriate. Your SEO or translation tool owns canonical and hreflang output.', 'wplocation'), 'https://wplocation.com/documentation/geolocation-speed-seo/', __('Geolocation and SEO guide →', 'wplocation')),
    );
    foreach ($principles as $item) { echo '<section class="wplocation-panel"><p class="wplocation-label">' . esc_html($item[0]) . '</p><h3>' . esc_html($item[1]) . '</h3><p>' . esc_html($item[2]) . '</p><a href="' . esc_url($item[3]) . '">' . esc_html($item[4]) . '</a></section>'; }
    echo '</div>';
    wplocation_render_upgrade_guidance();
    do_action('wplocation_overview_after_cards');
    echo '<p class="wplocation-note">' . esc_html__('IP location is approximate. Country visibility personalizes content; use access controls for confidential information. Free works without a paid WPLocation license.', 'wplocation') . '</p></div>';
}

/** Compare capabilities here; the website quotes current prices and terms. */
function wplocation_render_plan_comparison() {
    echo '<section class="wplocation-panel wplocation-compare"><div class="wplocation-section-top"><div><p class="wplocation-label">' . esc_html__('CHOOSE BY THE WORKFLOW YOU NEED', 'wplocation') . '</p><h2>' . esc_html__('One Free foundation. Extend it with Pro.', 'wplocation') . '</h2></div><span class="wplocation-edition">' . esc_html__('Free stays active', 'wplocation') . '</span></div><p>' . esc_html__('Free handles WordPress content and country detection. Pro adds store and regional workflows. Specialist add-ons are separate ZIPs for eligible Pro plans; their feature code is not included in Free.', 'wplocation') . '</p><div class="wplocation-table-scroll" tabindex="0" role="region" aria-label="' . esc_attr__('Free and Pro feature comparison', 'wplocation') . '"><table class="widefat wplocation-comparison"><thead><tr><th scope="col">' . esc_html__('Workflow', 'wplocation') . '</th><th scope="col">' . esc_html__('Free', 'wplocation') . '</th><th scope="col">' . esc_html__('Pro and add-ons', 'wplocation') . '</th></tr></thead><tbody>';
    $rows = array(
        array(__('Post, page and category audiences', 'wplocation'), __('Included', 'wplocation'), __('Uses Free', 'wplocation')),
        array(__('Visibility block, shortcodes and Diagnostics', 'wplocation'), __('Included', 'wplocation'), __('Uses Free', 'wplocation')),
        array(__('Local country lookup without WPLocation credits', 'wplocation'), __('Included', 'wplocation'), __('Uses Free', 'wplocation')),
        array(__('WooCommerce catalog, cart and checkout rules', 'wplocation'), '—', __('Included in Pro', 'wplocation')),
        array(__('Geo Redirects and WooCommerce Markets', 'wplocation'), '—', __('Included in Pro', 'wplocation')),
        array(__('Forms & Campaigns and opt-in Geo Analytics', 'wplocation'), '—', __('Included in Pro', 'wplocation')),
        array(__('Affiliate Link Localization', 'wplocation'), '—', __('Separate ZIP with all Pro plans', 'wplocation')),
        array(__('CloudFront Country Source', 'wplocation'), '—', __('Separate ZIP with all Pro plans, when released', 'wplocation')),
        array(__('Agency Toolkit', 'wplocation'), '—', __('Separate ZIP with Agency and eligible lifetime plans', 'wplocation')),
    );
    foreach ($rows as $row) { echo '<tr><th scope="row">' . esc_html($row[0]) . '</th><td>' . esc_html($row[1]) . '</td><td>' . esc_html($row[2]) . '</td></tr>'; }
    echo '</tbody></table></div><div class="wplocation-plan-grid">';
    $plans = array(
        array(__('Free', 'wplocation'), __('Your content foundation', 'wplocation'), __('No paid WPLocation license. Download and update this plugin through WordPress.org.', 'wplocation'), 'https://wordpress.org/plugins/wplocation/', __('View Free on WordPress.org', 'wplocation')),
        array(__('Pro subscription', 'wplocation'), __('Monthly or yearly', 'wplocation'), __('Choose a site limit and billing period. Paid updates and support use your Pro license; keep Free active.', 'wplocation'), 'https://wplocation.com/buy-now/', __('Compare Pro plans', 'wplocation')),
        array(__('Pro lifetime', 'wplocation'), __('One-time purchase', 'wplocation'), __('Choose a covered-site limit and review lifetime support, updates and add-on terms on the pricing page.', 'wplocation'), 'https://wplocation.com/buy-now/#plans-lifetime', __('View lifetime options', 'wplocation')),
    );
    foreach ($plans as $plan) { echo '<article class="wplocation-plan"><p class="wplocation-label">' . esc_html($plan[0]) . '</p><h3>' . esc_html($plan[1]) . '</h3><p>' . esc_html($plan[2]) . '</p><a class="button" href="' . esc_url($plan[3]) . '">' . esc_html($plan[4]) . '</a></article>'; }
    echo '</div><p class="wplocation-note">' . esc_html__('Pro requires PHP 8.3 or newer; Free supports PHP 7.4 or newer. Current prices, site limits, renewals and availability are confirmed on the website. Database-provider accounts and third-party infrastructure charges are separate.', 'wplocation') . '</p></section>';
}
