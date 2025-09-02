<?php
/*
Plugin Name: ACF REST API Manager
Plugin URI:  https://yourwebsite.com
Description: Custom REST API endpoint to return ACF, Post Meta (selected keys), or Mixed data. Fully configurable from admin settings.
Version:     1.0.0
Author:      Md. Bayzid Mostafiz
Author URI:  https://www.linkedin.com/in/md-bayzid-mostafiz-152b80139/
License:     GPL2
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: aram
*/

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Admin settings page
 */
add_action('admin_menu', function() {
    add_options_page(
        'ACF REST API Manager',
        'ACF REST API Manager',
        'manage_options',
        'aram-acf-api-manager',
        'aram_settings_page'
    );
});

/**
 * Get all unique post meta keys
 */
function aram_get_meta_keys() {
    global $wpdb;
    $keys = $wpdb->get_col("SELECT DISTINCT(meta_key) FROM $wpdb->postmeta WHERE meta_key NOT LIKE '\_%'");
    return $keys;
}

/**
 * Settings page HTML
 */
function aram_settings_page() {
    ?>
    <div class="wrap">
        <h1>ACF REST API Manager Settings</h1>
        <form method="post" action="options.php">
            <?php
            settings_fields('aram_options_group');
            do_settings_sections('aram_options_group');

            $base_url = esc_attr(get_option('aram_api_base', 'aram/v1'));
            $data_type = esc_attr(get_option('aram_api_data_type', 'acf'));
            $selected_keys = (array) get_option('aram_api_meta_keys', []);
            $all_keys = aram_get_meta_keys();
            ?>
            <table class="form-table">
                <tr valign="top">
                    <th scope="row">API Base URL</th>
                    <td>
                        <input type="text" name="aram_api_base" value="<?php echo $base_url; ?>" />
                        <p class="description">Enter the base URL for the endpoint (e.g., aram/v1)</p>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row">Data Type</th>
                    <td>
                        <select name="aram_api_data_type" id="aram_api_data_type">
                            <option value="acf" <?php selected($data_type, 'acf'); ?>>ACF Fields Only</option>
                            <option value="meta" <?php selected($data_type, 'meta'); ?>>Post Meta Only</option>
                            <option value="mixed" <?php selected($data_type, 'mixed'); ?>>Mixed (ACF + Meta + Post Info)</option>
                        </select>
                        <p class="description">Choose which type of data should be returned by the API.</p>
                    </td>
                </tr>
                <tr valign="top" id="aram_meta_keys_row" style="<?php echo in_array($data_type, ['meta','mixed']) ? '' : 'display:none;'; ?>">
                    <th scope="row">Select Meta Keys</th>
                    <td>
                        <select name="aram_api_meta_keys[]" multiple size="8" style="width:300px;">
                            <?php foreach($all_keys as $key): ?>
                                <option value="<?php echo esc_attr($key); ?>" <?php echo in_array($key,$selected_keys) ? 'selected':''; ?>>
                                    <?php echo esc_html($key); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description">Choose which post meta keys to return. Leave empty to return all.</p>
                    </td>
                </tr>
            </table>
            <?php submit_button(); ?>
        </form>
    </div>
    <script>
        document.getElementById('aram_api_data_type').addEventListener('change', function() {
            var row = document.getElementById('aram_meta_keys_row');
            if(this.value == 'meta' || this.value == 'mixed') {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });
    </script>
    <?php
}

/**
 * Register settings
 */
add_action('admin_init', function() {
    register_setting('aram_options_group', 'aram_api_base');
    register_setting('aram_options_group', 'aram_api_data_type');
    register_setting('aram_options_group', 'aram_api_meta_keys', ['type'=>'array']);
});

/**
 * Register REST API endpoint
 */
add_action('rest_api_init', function () {
    $base = get_option('aram_api_base', 'aram/v1');
    $data_type = get_option('aram_api_data_type', 'acf');
    $selected_keys = (array) get_option('aram_api_meta_keys', []);

    register_rest_route($base, '/page/(?P<id>\d+)', array(
        'methods' => 'GET',
        'callback' => function($data) use ($data_type, $selected_keys) {
            $post_id = $data['id'];
            $post = get_post($post_id);
            if (!$post) return ['error'=>'Post not found'];

            $acf_data = function_exists('get_fields') ? get_fields($post_id) : [];
            $meta_data_raw = get_post_meta($post_id);
            $meta_data = [];

            if (!empty($selected_keys)) {
                foreach ($selected_keys as $key) {
                    if(isset($meta_data_raw[$key])) $meta_data[$key] = $meta_data_raw[$key];
                }
            } else {
                $meta_data = $meta_data_raw;
            }

            switch($data_type) {
                case 'acf': return $acf_data;
                case 'meta': return $meta_data;
                case 'mixed': 
                    return [
                        'acf'=>$acf_data,
                        'meta'=>$meta_data,
                        'post'=>[
                            'ID'=>$post->ID,
                            'title'=>get_the_title($post),
                            'content'=>apply_filters('the_content',$post->post_content),
                            'excerpt'=>get_the_excerpt($post),
                            'author'=>get_the_author_meta('display_name',$post->post_author),
                            'featured_image'=>get_the_post_thumbnail_url($post,'full'),
                            'date'=>$post->post_date,
                        ]
                    ];
                default: return ['error'=>'Invalid data type'];
            }
        },
        'permission_callback'=>'__return_true'
    ));
});
