<?php
if (!defined('ABSPATH')) { exit; }
/**
 * Register meta box for WPlocations in Posts.
 */
function wplocation_location_meta_box() {
    add_meta_box( 'wplocation-metabox-id', __( 'wplocation', 'wplocation' ), 'wplocation_location_callback', 'post', 'advanced', 'high' );
}
add_action( 'add_meta_boxes', 'wplocation_location_meta_box' );
 
/**
 * Meta box display callback.
 *
 * @param WP_Post $post Current post object.
 */
function wplocation_location_callback( $post ) { 
	wp_nonce_field('wplocation_save_post', 'wplocation_post_nonce');
	$all_country_array = wplocation_countries_array(); // Get all countries name
	$country_already_selected = get_post_meta( $post->ID, 'wplocation_post_location_'.$post->ID, true );
	if (!is_array($country_already_selected)) { $country_already_selected = array(); }
	$post_action_value = get_post_meta( $post->ID, 'wplocation_post_action_option_'.$post->ID, true );
	if( empty($post_action_value) ) {
		$post_action_value = 'include';
	}
	?>
    <table class="wp-list-table widefat fixed striped posts">
        <thead>
                <tr>
                    <th scope="col"><strong><?php esc_html_e('Post', 'wplocation'); ?></strong></th>
                    <th scope="col"><strong><?php esc_html_e('Select Country/Countries', 'wplocation'); ?></strong></th>
                    <th scope="col"><strong><?php esc_html_e('Include/Exclude For Selected Countries', 'wplocation'); ?></strong></th>
                </tr>
        </thead>
        <tbody>
                <tr>
                    <td>
                        <?php echo esc_html($post->post_title); ?>
                    </td>
                    <td>
                        <select multiple="multiple" size="8" aria-label="<?php esc_attr_e('Countries', 'wplocation'); ?>" name="wplocation_post_location_<?php echo esc_attr($post->ID); ?>[]">

                            <?php foreach ($all_country_array as $country) {
                            ?>
                            
                            <option <?php if(in_array($country, $country_already_selected)){ echo 'selected'; } ?> value="<?php echo esc_attr($country); ?>"><?php echo esc_html($country); ?></option>

                            <?php } ?>

                        </select>
                    </td>
                    <td>
	                    <fieldset><legend class="screen-reader-text"><?php esc_html_e('Country rule action', 'wplocation'); ?></legend>
	                    <label>
	                        <input <?php checked($post_action_value, 'include'); ?> value="include" type="radio" name="wplocation_post_action_option_<?php echo esc_attr($post->ID); ?>"><?php esc_html_e('Include', 'wplocation'); ?>
	                    </label>
	                    <label>
	                        <input <?php checked($post_action_value, 'exclude'); ?> value="exclude" type="radio" name="wplocation_post_action_option_<?php echo esc_attr($post->ID); ?>"><?php esc_html_e('Exclude', 'wplocation'); ?>
	                    </label>
	                    </fieldset>
                	</td>
                </tr>
        </tbody>
    </table>

<?php }
 
/**
 * Save meta box content.
 *
 * @param int $post_id Post ID
 */
function wplocation_save_metabox_values($post_id) {
    if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id) ||
        get_post_type($post_id) !== 'post' || !current_user_can('edit_post', $post_id) ||
        !isset($_POST['wplocation_post_nonce']) ||
        !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['wplocation_post_nonce'])), 'wplocation_save_post')) {
        return;
    }
    $key = 'wplocation_post_location_' . $post_id;
    $action_key = 'wplocation_post_action_option_' . $post_id;
    $countries = isset($_POST[$key]) && is_array($_POST[$key])
        ? array_values(array_intersect(array_map('sanitize_text_field', wp_unslash($_POST[$key])), wplocation_countries_array()))
        : array();
    $action = isset($_POST[$action_key]) ? sanitize_key(wp_unslash($_POST[$action_key])) : '';
    if (!in_array($action, array('include', 'exclude'), true)) {
        return;
    }
    update_post_meta($post_id, $key, $countries);
    update_post_meta($post_id, $action_key, $action);
    if (function_exists('wplocation_purge_supported_cache')) { wplocation_purge_supported_cache(); }
}
add_action( 'save_post', 'wplocation_save_metabox_values' );

