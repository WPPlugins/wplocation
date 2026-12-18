<?php
if (!defined('ABSPATH')) { exit; }
/** Country rules read existing 1.0 storage without migrating it. */
/** Only known country names/codes can define an audience, including old BQ labels. */
function wplocation_country_tokens_valid($countries) {
    static $known = null;
    if ($known === null) {
        $known = array();
        foreach (wplocation_country_code_map() as $iso => $name) { $known[strtolower($iso)] = true; $known[strtolower($name)] = true; }
        $known['bonaire'] = true;
        $known['saint eustatius and saba'] = true;
    }
    foreach ($countries as $country) {
        if (!is_string($country) || !isset($known[strtolower(trim($country))])) { return false; }
    }
    return true;
}

function wplocation_rule_allows($countries, $action, $iso) {
    if ($countries === '' || $countries === null || $countries === false || $countries === array()) { return true; }
    if (!is_array($countries) || !wplocation_country_tokens_valid($countries) || !in_array($action, array('include', 'exclude'), true)) { return false; }
    // Unknown must not reveal content with an active targeting rule.
    if (!$iso) { return false; }
    $name = wplocation_iso_to_country($iso);
    $needle = array_map('strtolower', array_filter(array($iso, $name)));
    $values = array_map('strtolower', array_map('trim', array_filter($countries, 'is_string')));
    $matches = (bool) array_intersect($values, $needle);
    if (!$matches && $iso === 'BQ') {
        $matches = (bool) array_intersect($values, array('bonaire', 'saint eustatius and saba'));
    }
    return $action === 'exclude' ? !$matches : $matches;
}

function wplocation_content_allowed($post, $iso) {
    if (!$post instanceof WP_Post || !in_array($post->post_type, array('post', 'page'), true)) {
        return true;
    }
    $id = $post->ID;
    if ($post->post_type === 'page') {
        $countries = get_option('wplocation_page_location_' . $id, array());
        $action = get_option('wplocation_page_action_option_' . $id, 'include');
    } else {
        $countries = get_post_meta($id, 'wplocation_post_location_' . $id, true);
        $action = get_post_meta($id, 'wplocation_post_action_option_' . $id, true);
    }
    if (!wplocation_rule_allows($countries, $action, $iso)) { return false; }
    if ($post->post_type === 'post') {
        foreach (get_the_category($id) as $category) {
            $term_id = $category->term_id;
            if (!wplocation_rule_allows(get_term_meta($term_id, 'wplocation_cat_location_' . $term_id, true), get_term_meta($term_id, 'wplocation_action_option_' . $term_id, true), $iso)) { return false; }
        }
    }
    return true;
}

/** Collect only objects with saved location rules, not the entire site. */
function wplocation_denied_objects($iso) {
    global $wpdb;
    static $cache = array();
    $cache_key = get_current_blog_id() . '|' . wplocation_rule_cache_generation() . '|' . ($iso ?: 'unknown');
    if (isset($cache[$cache_key])) { return $cache[$cache_key]; }
    $posts = array();
    $categories = array();
    // Discover only rules attached to real objects. Bulk-prime the core caches
    // so metadata and option reads do not add a query per saved rule.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Rule discovery is request-memoized; WordPress object caches serve the values below.
    $post_ids = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT p.ID FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON m.post_id = p.ID AND m.meta_key = CONCAT('wplocation_post_location_', p.ID) WHERE m.meta_key LIKE %s AND p.post_type = 'post'", $wpdb->esc_like('wplocation_post_location_') . '%'));
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Rule discovery is request-memoized; option values are bulk-primed below.
    $page_ids = $wpdb->get_col($wpdb->prepare("SELECT p.ID FROM {$wpdb->options} o INNER JOIN {$wpdb->posts} p ON o.option_name = CONCAT('wplocation_page_location_', p.ID) WHERE o.option_name LIKE %s AND p.post_type = 'page'", $wpdb->esc_like('wplocation_page_location_') . '%'));
    if ($post_ids) { update_meta_cache('post', $post_ids); }
    $option_keys = array();
    foreach ($page_ids as $id) {
        $option_keys[] = 'wplocation_page_location_' . $id;
        $option_keys[] = 'wplocation_page_action_option_' . $id;
    }
    if ($option_keys && function_exists('wp_prime_option_caches')) { wp_prime_option_caches($option_keys); }
    foreach ($post_ids as $id) {
        $id = (int) $id;
        if (!wplocation_rule_allows(get_post_meta($id, 'wplocation_post_location_' . $id, true), get_post_meta($id, 'wplocation_post_action_option_' . $id, true), $iso)) { $posts[] = $id; }
    }
    foreach ($page_ids as $id) {
        $id = (int) $id;
        if (!wplocation_rule_allows(get_option('wplocation_page_location_' . $id, array()), get_option('wplocation_page_action_option_' . $id, 'include'), $iso)) { $posts[] = $id; }
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Rule discovery is request-memoized; metadata values are bulk-primed below.
    $term_ids = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT t.term_id FROM {$wpdb->termmeta} m INNER JOIN {$wpdb->term_taxonomy} t ON m.term_id = t.term_id AND m.meta_key = CONCAT('wplocation_cat_location_', t.term_id) WHERE m.meta_key LIKE %s AND t.taxonomy = 'category'", $wpdb->esc_like('wplocation_cat_location_') . '%'));
    if ($term_ids) { update_meta_cache('term', $term_ids); }
    foreach ($term_ids as $id) {
        $id = (int) $id;
        if (!wplocation_rule_allows(get_term_meta($id, 'wplocation_cat_location_' . $id, true), get_term_meta($id, 'wplocation_action_option_' . $id, true), $iso)) { $categories[] = $id; }
    }
    // A taxonomy filter applied to a mixed or custom-type query can hide
    // unrelated products and documentation. Exclude only actual posts instead.
    if ($categories) {
        $categories = array_values(array_unique($categories));
        $placeholders = implode(',', array_fill(0, count($categories), '%d'));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- %d placeholders are generated for validated term IDs; the complete result is memoized for this request.
        $category_posts = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE p.post_type = 'post' AND tt.taxonomy = 'category' AND tt.term_id IN ($placeholders)", $categories));
        $posts = array_merge($posts, array_map('intval', $category_posts));
    }
    $cache[$cache_key] = array(array_values(array_unique($posts)), array_values(array_unique($categories)));
    return $cache[$cache_key];
}

/** Filter before pagination for frontend queries and WordPress post/page REST queries. */
function wplocation_filter_query($query) {
    static $collecting = false;
    if ($collecting) { return; }
    $is_rest = defined('REST_REQUEST') && REST_REQUEST;
    if ((!$is_rest && is_admin()) || (defined('WP_CLI') && WP_CLI)) { return; }
    // Sitemap URL inventories must not depend on the visitor requesting XML.
    if ($query->get('wplocation_core_sitemap_query')) { return; }
    if ($is_rest) {
        $types = (array) $query->get('post_type');
        if (!array_intersect($types, array('post', 'page', 'any'))) { return; }
    }
    // Editors need the editing collection to contain material they can manage.
    // Public REST views continue to use visitor targeting, even when logged in.
    if ($is_rest && $query->get('wplocation_editor_query')) {
        $capability = $query->get('post_type') === 'page' ? 'edit_others_pages' : 'edit_others_posts';
        if (current_user_can($capability)) { return; }
    }
    // Let the singular guard issue the 404; excluding the object here can
    // cause WordPress's canonical redirect to expose its permalink first.
    if (!$is_rest && $query->is_main_query() && $query->is_singular()) { return; }
    $iso = wplocation_get_country_iso(wplocation_get_ipaddress());
    $collecting = true;
    try { list($denied, $categories) = wplocation_denied_objects($iso); }
    finally { $collecting = false; }
    if ($denied) {
        $include = $query->get('post__in');
        if (is_array($include) && $include) {
            $remaining = array_values(array_diff(array_map('intval', $include), $denied));
            $query->set('post__in', $remaining ? $remaining : array(0));
        } else {
            $current = $query->get('post__not_in');
            $query->set('post__not_in', array_values(array_unique(array_merge(is_array($current) ? $current : array(), $denied))));
        }
    }
}
add_action('pre_get_posts', 'wplocation_filter_query', 20);

function wplocation_mark_editor_rest_query($args, $request) {
    if ($request->get_param('context') === 'edit') { $args['wplocation_editor_query'] = true; }
    return $args;
}
add_filter('rest_post_query', 'wplocation_mark_editor_rest_query', 10, 2);
add_filter('rest_page_query', 'wplocation_mark_editor_rest_query', 10, 2);

/** True when saved post, page or category audiences exist on this site. */
function wplocation_site_has_object_rules() {
    $summary = wplocation_rule_summary();
    return ((int) ($summary['posts'] ?? 0) + (int) ($summary['pages'] ?? 0) + (int) ($summary['categories'] ?? 0)) > 0;
}

/** Detect shortcodes or the Country visibility block in stored content. */
function wplocation_content_has_targeting($content) {
    if (!is_string($content) || $content === '') { return false; }
    return strpos($content, '[wplocation_target') !== false
        || strpos($content, '[wplocation_country') !== false
        || strpos($content, '[locationtarget') !== false
        || strpos($content, 'wp:wplocation/country-content') !== false;
}

/** Whether the current frontend response can vary by visitor country. */
function wplocation_current_request_needs_cache_bypass() {
    if (defined('WPLOCATION_FORCE_NO_STORE') && WPLOCATION_FORCE_NO_STORE) { return true; }
    if (!is_singular(array('post', 'page'))) {
        return wplocation_site_has_object_rules();
    }
    $post = get_queried_object();
    if (!$post instanceof WP_Post) { return wplocation_site_has_object_rules(); }
    if ($post->post_type === 'page') {
        $countries = get_option('wplocation_page_location_' . $post->ID, array());
    } else {
        $countries = get_post_meta($post->ID, 'wplocation_post_location_' . $post->ID, true);
    }
    if (is_array($countries) && $countries) { return true; }
    if ($post->post_type === 'post') {
        foreach (get_the_category($post->ID) as $category) {
            $term_id = (int) $category->term_id;
            $cat_countries = get_term_meta($term_id, 'wplocation_cat_location_' . $term_id, true);
            if (is_array($cat_countries) && $cat_countries) { return true; }
        }
    }
    return wplocation_content_has_targeting($post->post_content);
}

/**
 * Ask compatible caches not to store personalized frontend HTML.
 * Generic pages without country audiences, blocks or shortcodes may be cached.
 */
function wplocation_prevent_unsafe_cache() {
    if (is_admin() || (defined('REST_REQUEST') && REST_REQUEST)) { return; }
    $prevent = wplocation_current_request_needs_cache_bypass();
    /**
     * Filter whether WPLocation should disable shared page caching for this response.
     *
     * @param bool $prevent Whether to send no-store / DONOTCACHEPAGE.
     */
    $prevent = (bool) apply_filters('wplocation_should_prevent_unsafe_cache', $prevent);
    if (!$prevent) { return; }
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- DONOTCACHEPAGE is the established page-cache interoperability flag.
    if (!defined('DONOTCACHEPAGE')) { define('DONOTCACHEPAGE', true); }
    if (!headers_sent()) { nocache_headers(); }
}
add_action('send_headers', 'wplocation_prevent_unsafe_cache', 0);

/** Direct singular requests can bypass post__not_in in WordPress. */
function wplocation_check_singular() {
    if (!is_singular(array('post', 'page'))) { return; }
    $post = get_queried_object();
    $iso = wplocation_get_country_iso(wplocation_get_ipaddress());
    if (!wplocation_content_allowed($post, $iso)) {
        global $wp_query;
        $wp_query->set_404();
        add_filter('redirect_canonical', '__return_false');
        status_header(404);
        nocache_headers();
    }
}
add_action('template_redirect', 'wplocation_check_singular', 0);

/** Intercept core REST item reads before response preparation. */
function wplocation_rest_pre_dispatch($result, $server, $request) {
    if (null !== $result || !in_array($request->get_method(), array('GET', 'HEAD'), true)) { return $result; }
    if (!preg_match('#^/wp/v2/(posts|pages)/(\d+)$#', $request->get_route(), $match)) { return $result; }
    $post = get_post((int) $match[2]);
    if (!$post || $post->post_type !== ($match[1] === 'posts' ? 'post' : 'page') || current_user_can('edit_post', $post->ID)) { return $result; }
    $iso = wplocation_get_country_iso(wplocation_get_ipaddress());
    if (!wplocation_content_allowed($post, $iso)) {
        return new WP_Error('rest_post_invalid_id', __('Invalid post ID.', 'wplocation'), array('status' => 404));
    }
    return $result;
}
add_filter('rest_pre_dispatch', 'wplocation_rest_pre_dispatch', 10, 3);

/** Prevent shared caching only for REST reads that can expose country-aware content. */
function wplocation_rest_cache_headers($served, $result, $request) {
    if (!in_array($request->get_method(), array('GET', 'HEAD'), true)) { return $served; }
    $route = rtrim($request->get_route(), '/');
    if (!preg_match('#^/wp/v2/(posts|pages)(/[0-9]+)?$#', $route) && $route !== '/wp/v2/search') {
        return $served;
    }
    $prevent = wplocation_site_has_object_rules();
    /** This filter mirrors the HTML cache decision for country-aware REST collections. */
    $prevent = (bool) apply_filters('wplocation_should_prevent_unsafe_cache', $prevent);
    if ($prevent && !headers_sent()) { nocache_headers(); }
    return $served;
}
add_filter('rest_pre_serve_request', 'wplocation_rest_cache_headers', 10, 3);

/** Mark core sitemap queries only; real content requests retain country rules. */
function wplocation_mark_core_sitemap_query($args) {
    $args['wplocation_core_sitemap_query'] = true;
    return $args;
}
add_filter('wp_sitemaps_posts_query_args', 'wplocation_mark_core_sitemap_query');

/** Request-local generations prevent stale decisions after edits and imports. */
function wplocation_rule_cache_generation($invalidate = false) {
    static $generations = array();
    $site = get_current_blog_id();
    if (!isset($generations[$site])) { $generations[$site] = 0; }
    if ($invalidate) { ++$generations[$site]; }
    return $generations[$site];
}
function wplocation_invalidate_rule_metadata($meta_id, $object_id, $key) {
    if (preg_match('/^wplocation_(post_location_|post_action_option_|cat_location_|action_option_)/', $key)) {
        wplocation_rule_cache_generation(true);
    }
}
foreach (array('added_post_meta', 'updated_post_meta', 'deleted_post_meta', 'added_term_meta', 'updated_term_meta', 'deleted_term_meta') as $wplocation_meta_hook) {
    add_action($wplocation_meta_hook, 'wplocation_invalidate_rule_metadata', 10, 3);
}
unset($wplocation_meta_hook);
function wplocation_invalidate_rule_option($option) {
    if (preg_match('/^wplocation_page_(location_|action_option_)/', $option)) {
        wplocation_rule_cache_generation(true);
    }
}
foreach (array('added_option', 'updated_option', 'deleted_option') as $wplocation_option_hook) {
    add_action($wplocation_option_hook, 'wplocation_invalidate_rule_option');
}
unset($wplocation_option_hook);
function wplocation_invalidate_rule_objects() { wplocation_rule_cache_generation(true); }
add_action('clean_post_cache', 'wplocation_invalidate_rule_objects');
add_action('clean_term_cache', 'wplocation_invalidate_rule_objects');
add_action('set_object_terms', 'wplocation_invalidate_rule_objects');
add_action('deleted_term_relationships', 'wplocation_invalidate_rule_objects');
