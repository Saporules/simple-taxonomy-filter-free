<?php
/**
 * Plugin Name: Simple Taxonomy Filter Free
 * Description: Dynamic filter for any taxonomy with hierarchy, grouped chips, and advanced admin panel.
 * Version: 1.0.0
 * Author: Asaf Lopez
 * Author URI: http://asaflopez.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) exit;

define('STFF_VERSION', '1.0.0');
define('STFF_PATH', plugin_dir_path(__FILE__));
define('STFF_URL', plugin_dir_url(__FILE__));

class STFF_Free_Plugin {
    private $i18n;

    public function __construct() {
        $this->i18n = include STFF_PATH . 'includes/i18n-strings.php';

        add_action('admin_menu', array($this, 'add_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_assets'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
        
        add_shortcode('stff', array($this, 'render_shortcode'));
        
        // Admin Actions & Migration
        add_action('admin_init', array($this, 'migrate_settings'));
        add_action('admin_init', array($this, 'handle_admin_actions'));
        
        // AJAX Actions
        add_action('wp_ajax_stff_filter_action', array($this, 'handle_ajax'));
        add_action('wp_ajax_nopriv_stff_filter_action', array($this, 'handle_ajax'));
    }

    public function add_menu() {
        $icon_url = STFF_URL . 'assets/images/icon.svg';
        add_menu_page('STFF Free', 'STFF Filter', 'manage_options', 'stff-settings', array($this, 'render_admin_page'), $icon_url, 30);
    }

    public function register_settings() {
        register_setting('stff_options_group', 'stff_instances', array(
            'sanitize_callback' => array($this, 'sanitize_settings')
        ));
    }

    public function sanitize_settings($input) {
        if (!is_array($input)) return array();
        $sanitized = array();
        foreach ($input as $slug => $data) {
            $slug = sanitize_title($slug);
            $sanitized[$slug] = array(
                'name' => sanitize_text_field($data['name'] ?? ''),
                'post_type' => sanitize_text_field($data['post_type'] ?? 'project'),
                'taxonomy' => sanitize_text_field($data['taxonomy'] ?? ''),
                'tag_taxonomy' => sanitize_text_field($data['tag_taxonomy'] ?? ''),
                'limit' => intval($data['limit'] ?? 4),
                'featured_category' => sanitize_text_field($data['featured_category'] ?? ''),
                'enable_search' => !empty($data['enable_search']) ? 1 : 0,
                'main_terms' => isset($data['main_terms']) ? array_map('sanitize_text_field', (array)$data['main_terms']) : array(),
                'chip_terms' => isset($data['chip_terms']) ? array_map('sanitize_text_field', (array)$data['chip_terms']) : array(),
                'chip_group_labels' => isset($data['chip_group_labels']) ? array_map('sanitize_text_field', (array)$data['chip_group_labels']) : array(),
                'tag_row_label' => sanitize_text_field($data['tag_row_label'] ?? 'Tags'),
                'tag_terms' => isset($data['tag_terms']) ? array_map('sanitize_text_field', (array)$data['tag_terms']) : array(),
                'primary_color' => sanitize_hex_color($data['primary_color'] ?? '#2c3e50'),
                'custom_css' => wp_strip_all_tags($data['custom_css'] ?? '')
            );
        }
        return $sanitized;
    }

    public function migrate_settings() {
        // No migration needed for fresh release.
    }

    public function enqueue_assets() {
        $instances = get_option('stff_instances', array());
        $first_instance = reset($instances);
        $primary_color = $first_instance['primary_color'] ?? '#2c3e50';

        wp_enqueue_style('stff-style', STFF_URL . 'assets/css/stff-style.css', array(), STFF_VERSION);
        wp_enqueue_script('stff-script', STFF_URL . 'assets/js/stff-scripts.js', array('jquery'), STFF_VERSION, true);

        wp_localize_script('stff-script', 'stff_data', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('stff_filter_nonce'),
            'primary_color' => $primary_color,
            'strings' => array(
                'loading' => $this->i18n['loading'] ?? 'Searching...',
                'no_results' => $this->i18n['no_results'] ?? 'No results found.'
            )
        ));
    }

    public function enqueue_admin_assets($hook) {
        if (strpos($hook, 'stff-settings') === false) return;
        wp_enqueue_style('stff-admin-style', STFF_URL . 'assets/css/stff-style.css', array(), STFF_VERSION);
        wp_enqueue_script('stff-admin-script', STFF_URL . 'assets/js/stff-admin-scripts.js', array('jquery'), STFF_VERSION, true);
        
        // Enqueue PayPal SDK for support tab
        wp_enqueue_script('paypal-sdk', 'https://www.paypal.com/sdk/js?client-id=BAAEiNzFCoi5sU_pwJmqOxn42uHKE7UmvDZwlLS6wmCdoxPfOdp6ARo_w3F-Py0LD2lBvlXehOdRESS0S4&components=hosted-buttons&disable-funding=venmo&currency=USD', array(), STFF_VERSION, true);
    }

    public function handle_admin_actions() {
        if (!isset($_GET['page']) || $_GET['page'] !== 'stff-settings') return;
        if (!current_user_can('manage_options')) return;
        
        $instances = get_option('stff_instances', array());

        // Add Instance
        if (isset($_POST['add_instance'])) {
            check_admin_referer('stff_add_instance_action', 'stff_add_instance_nonce');
            if (isset($_POST['instance_name'])) {
                $name = sanitize_text_field(wp_unslash($_POST['instance_name']));
                $slug = sanitize_title($name);
                if (!empty($slug) && !isset($instances[$slug])) {
                    $instances[$slug] = array('name' => $name);
                    update_option('stff_instances', $instances);
                    wp_safe_redirect(admin_url('admin.php?page=stff-settings&instance=' . urlencode($slug)));
                    exit;
                }
            }
        }

        // Delete Instance
        if (isset($_GET['delete_instance'])) {
            $slug_to_delete = sanitize_text_field(wp_unslash($_GET['delete_instance']));
            check_admin_referer('stff_delete_instance_' . $slug_to_delete);
            
            if (isset($instances[$slug_to_delete])) {
                unset($instances[$slug_to_delete]);
                update_option('stff_instances', $instances);
                wp_safe_redirect(admin_url('admin.php?page=stff-settings'));
                exit;
            }
        }
    }

    public function render_admin_page() {
        $instances = get_option('stff_instances', array());
        $current_instance_slug = isset($_GET['instance']) ? sanitize_text_field(wp_unslash($_GET['instance'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        
        if (empty($current_instance_slug)) {
            $this->render_instance_list($instances);
            return;
        }

        $options = $instances[$current_instance_slug] ?? array();
        $post_types = get_post_types(array('public' => true), 'objects');
        $selected_pt = $options['post_type'] ?? 'project';

        // Detect taxonomies for the current post type
        $taxonomies = get_object_taxonomies($selected_pt, 'objects');
        $detected_cat_tax = '';
        $detected_tag_tax = '';
        foreach($taxonomies as $tax_obj) {
            if($tax_obj->hierarchical && empty($detected_cat_tax)) $detected_cat_tax = $tax_obj->name;
            elseif(!$tax_obj->hierarchical && empty($detected_tag_tax)) $detected_tag_tax = $tax_obj->name;
        }

        $selected_tax = $options['taxonomy'] ?? $detected_cat_tax;
        $selected_tag_tax = $options['tag_taxonomy'] ?? $detected_tag_tax;

        $parent_terms = get_terms(array(
            'taxonomy' => $selected_tax,
            'parent'   => 0,
            'hide_empty' => false
        ));
        ?>
        <div class="wrap">
            <h1><?php echo esc_html($this->i18n['admin_title']); ?> - <?php echo esc_html($options['name'] ?? $current_instance_slug); ?></h1>
            
            <div class="stff-shortcode-copy-wrap">
                <span class="label">Shortcode:</span>
                <code id="stff-shortcode-text">[stff section="<?php echo esc_attr($current_instance_slug); ?>"]</code>
                <button type="button" class="button button-secondary" id="stff-copy-shortcode">
                    <span class="dashicons dashicons-clipboard"></span> Copy
                </button>
                <span id="stff-copy-status" style="display:none;">
                    <span class="dashicons dashicons-yes"></span> Copied!
                </span>
            </div>

            <p><a href="<?php echo esc_url(admin_url('admin.php?page=stff-settings')); ?>" class="button">&larr; Back to Instance List</a></p>
            
            <form method="post" action="options.php">
                <?php 
                settings_fields('stff_options_group'); 
                $base_name = "stff_instances[" . esc_attr($current_instance_slug) . "]";
                ?>
                
                <h2 class="nav-tab-wrapper">
                    <a href="#tab-general" class="nav-tab nav-tab-active"><?php echo esc_html($this->i18n['tab_general']); ?></a>
                    <a href="#tab-categories" class="nav-tab"><?php echo esc_html($this->i18n['tab_categories']); ?></a>
                    <a href="#tab-css" class="nav-tab"><?php echo esc_html($this->i18n['tab_design']); ?></a>
                    <a href="#tab-support" class="nav-tab"><?php echo esc_html($this->i18n['tab_support']); ?></a>
                </h2>

                <div id="tab-general" class="tab-content">
                    <table class="form-table">
                        <tr>
                            <th>Instance Name</th>
                            <td>
                                <input type="text" name="<?php echo esc_attr($base_name); ?>[name]" value="<?php echo esc_attr($options['name'] ?? ''); ?>" class="regular-text" />
                                <p class="description">Used for identifying this shortcode configuration.</p>
                            </td>
                        </tr>
                        <tr>
                            <th>Post Type</th>
                            <td>
                                <select name="<?php echo esc_attr($base_name); ?>[post_type]" id="stff_admin_post_type">
                                    <?php foreach ($post_types as $pt) : ?>
                                        <option value="<?php echo esc_attr($pt->name); ?>" <?php selected($selected_pt, $pt->name); ?>><?php echo esc_html($pt->label); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                        <input type="hidden" name="<?php echo esc_attr($base_name); ?>[taxonomy]" value="<?php echo esc_attr($selected_tax); ?>" />
                        <input type="hidden" name="<?php echo esc_attr($base_name); ?>[tag_taxonomy]" value="<?php echo esc_attr($selected_tag_tax); ?>" />
                        
                        <tr>
                            <th><?php echo esc_html($this->i18n['limit']); ?></th>
                            <td>
                                <input type="number" name="<?php echo esc_attr($base_name); ?>[limit]" value="<?php echo esc_attr($options['limit'] ?? 4); ?>" />
                                <p class="description"><?php echo esc_html($this->i18n['limit_legend']); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><?php echo esc_html($this->i18n['featured_cat']); ?></th>
                            <td>
                                <?php $all_terms = get_terms(array('taxonomy' => $selected_tax, 'hide_empty' => false)); ?>
                                <select name="<?php echo esc_attr($base_name); ?>[featured_category]">
                                    <option value="">-- <?php echo esc_html($this->i18n['select_option']); ?> --</option>
                                    <?php if(!empty($all_terms) && !is_wp_error($all_terms)): ?>
                                        <?php foreach($all_terms as $term): ?>
                                            <option value="<?php echo esc_attr($term->slug); ?>" <?php selected($options['featured_category'] ?? '', $term->slug); ?>><?php echo esc_html($term->name); ?></option>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </select>
                                <p class="description"><?php echo esc_html($this->i18n['featured_cat_desc']); ?> (Taxonomy: <?php echo esc_html($selected_tax); ?>).</p>
                            </td>
                        </tr>
                        <tr>
                            <th><?php echo esc_html($this->i18n['enable_search']); ?></th>
                            <td>
                                <input type="checkbox" name="<?php echo esc_attr($base_name); ?>[enable_search]" value="1" <?php checked($options['enable_search'] ?? 0, 1); ?> />
                            </td>
                        </tr>
                    </table>
                </div>

                <div id="tab-categories" class="tab-content" style="display:none;">
                    <h3><?php echo esc_html($this->i18n['main_cats']); ?></h3>
                    <div class="stff-admin-grid">
                        <?php if(!empty($parent_terms) && !is_wp_error($parent_terms)): 
                            foreach ($parent_terms as $term) : 
                                $checked = in_array($term->slug, $options['main_terms'] ?? []) ? 'checked' : ''; ?>
                                <label><input type="checkbox" name="<?php echo esc_attr($base_name); ?>[main_terms][]" value="<?php echo esc_attr($term->slug); ?>" <?php echo esc_attr($checked); ?>> <?php echo esc_html($term->name); ?></label>
                            <?php endforeach; 
                        endif; ?>
                    </div>
                    <hr>
                    <h3><?php echo esc_html($this->i18n['sub_cats']); ?></h3>
                    <p style="color: #666; font-style: italic;"><?php echo esc_html($this->i18n['sub_cats_desc']); ?></p>
                    <?php 
                    $all_parents = get_terms(array('taxonomy' => $selected_tax, 'parent' => 0, 'hide_empty' => false));
                    $chip_group_labels = $options['chip_group_labels'] ?? array();
                    
                    if(!empty($all_parents) && !is_wp_error($all_parents)):
                        foreach($all_parents as $parent_obj):
                            $sub_parents = get_terms(array('taxonomy' => $selected_tax, 'parent' => $parent_obj->term_id, 'hide_empty' => false));
                            if(empty($sub_parents)) continue;
                            ?>
                            <div class="stff-admin-child-group">
                                <div class="stff-group-header">
                                    <label style="display: block; margin-bottom: 10px;">
                                        <strong><?php echo esc_html($this->i18n['group_label']); ?></strong>
                                        <input type="text" 
                                                name="<?php echo esc_attr($base_name); ?>[chip_group_labels][<?php echo esc_attr($parent_obj->slug); ?>]" 
                                                placeholder="<?php echo esc_attr($parent_obj->name); ?>"
                                               value="<?php echo esc_attr($chip_group_labels[$parent_obj->slug] ?? ''); ?>"
                                               class="regular-text stff-ml-10">
                                    </label>
                                    <label>
                                        <input type="checkbox" class="stff-select-all-chips">
                                        <strong><?php echo esc_html($this->i18n['select_all']); ?></strong>
                                    </label>
                                </div>
                                <?php foreach($sub_parents as $sp): 
                                    $chips = get_terms(array('taxonomy' => $selected_tax, 'parent' => $sp->term_id, 'hide_empty' => false));
                                ?>
                                    <div class="stff-mt-10 stff-ml-10">
                                        <div class="stff-admin-grid-small">
                                            <?php if(!empty($chips)): foreach($chips as $c): 
                                                $c_checked = in_array($c->slug, $options['chip_terms'] ?? []) ? 'checked' : '';
                                            ?>
                                                <label><input type="checkbox" name="<?php echo esc_attr($base_name); ?>[chip_terms][]" value="<?php echo esc_attr($c->slug); ?>" <?php echo esc_attr($c_checked); ?>> <?php echo esc_html($c->name); ?></label>                                            <?php endforeach; else: ?>
                                                <label><input type="checkbox" name="<?php echo esc_attr($base_name); ?>[chip_terms][]" value="<?php echo esc_attr($sp->slug); ?>" <?php echo in_array($sp->slug, $options['chip_terms'] ?? []) ? 'checked' : ''; ?>> <?php echo esc_html($sp->name); ?></label>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach;
                    endif; ?>
                    <hr>
                    <h3><?php echo esc_html($this->i18n['tags_title']); ?></h3>
                    <div class="stff-admin-tag-row-config">
                        <label>
                            <strong><?php echo esc_html($this->i18n['tag_row_label']); ?>:</strong>
                            <input type="text" name="<?php echo esc_attr($base_name); ?>[tag_row_label]" value="<?php echo esc_attr($options['tag_row_label'] ?? 'Tags'); ?>" class="regular-text stff-ml-10" />
                        </label>
                    </div>
                    <div class="stff-admin-grid">
                        <?php 
                        $tag_tax_name = $selected_tag_tax;
                        $all_tags = get_terms(array('taxonomy' => $tag_tax_name, 'hide_empty' => false));
                        if(!empty($all_tags) && !is_wp_error($all_tags)):
                            foreach($all_tags as $tag):
                                $tag_checked = in_array($tag->slug, $options['tag_terms'] ?? []) ? 'checked' : '';
                        ?>
                                <label><input type="checkbox" name="<?php echo esc_attr($base_name); ?>[tag_terms][]" value="<?php echo esc_attr($tag->slug); ?>" <?php echo esc_attr($tag_checked); ?>> <?php echo esc_html($tag->name); ?></label>
                        <?php endforeach; endif; ?>
                    </div>
                </div>

                <div id="tab-css" class="tab-content" style="display:none;">
                    <table class="form-table">
                        <tr>
                            <th><?php echo esc_html($this->i18n['chip_active_color']); ?></th>
                            <td><input type="color" name="<?php echo esc_attr($base_name); ?>[primary_color]" value="<?php echo esc_attr($options['primary_color'] ?? '#2c3e50'); ?>"></td>
                        </tr>
                        <tr>
                            <th><?php echo esc_html($this->i18n['custom_css']); ?></th>
                            <td><textarea name="<?php echo esc_attr($base_name); ?>[custom_css]" rows="10" class="large-text code"><?php echo esc_textarea($options['custom_css'] ?? ''); ?></textarea></td>
                        </tr>
                    </table>
                </div>

                <div id="tab-support" class="tab-content" style="display:none;">
                    <div class="stff-admin-support-container" style="padding: 20px; background: #fff; border: 1px solid #ddd; border-radius: 5px; margin-top: 20px;">
                        <h3><?php echo esc_html($this->i18n['tab_support']); ?></h3>
                        
                        <div style="margin: 30px 0;">
                            <div id="paypal-container-57L2SMQR6NXE8"></div>
                            <script type="text/javascript">
                                (function() {
                                    const renderPaypal = function() {
                                        if (typeof paypal !== 'undefined' && paypal.HostedButtons) {
                                            paypal.HostedButtons({
                                                hostedButtonId: "57L2SMQR6NXE8",
                                            }).render("#paypal-container-57L2SMQR6NXE8");
                                        } else {
                                            setTimeout(renderPaypal, 500);
                                        }
                                    };
                                    renderPaypal();
                                })();
                            </script>
                        </div>
                        <hr>
                        
                        <p style="margin-top: 20px;">
                            <strong><?php echo esc_html($this->i18n['contact_dev']); ?></strong><br>
                            <a href="mailto:developer@asaflopez.com" style="font-size: 16px; color: #2271b1; text-decoration: none;">developer@asaflopez.com</a>
                        </p>
                    </div>
                </div>

                <?php 
                foreach ($instances as $slug => $data) {
                    if ($slug !== $current_instance_slug) {
                        $this->render_hidden_fields("stff_instances[$slug]", $data);
                    }
                }
                ?>
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }

    private function render_hidden_fields($prefix, $data) {
        foreach ($data as $key => $value) {
            $new_prefix = $prefix . "[" . $key . "]";
            if (is_array($value)) {
                $this->render_hidden_fields($new_prefix, $value);
            } else {
                echo '<input type="hidden" name="' . esc_attr($new_prefix) . '" value="' . esc_attr($value) . '" />';
            }
        }
    }

    private function render_instance_list($instances) {
        ?>
        <div class="wrap">
            <h1>Simple Taxonomy Filter Instances</h1>
            <p>Create separate filter configurations for different pages. Shortcode: <code>[stff section="slug"]</code></p>
            
            <div class="card" style="max-width: 500px; padding: 20px; margin-bottom: 20px;">
                <h3>Add New Instance</h3>
                <form method="post" action="">
                    <?php wp_nonce_field('stff_add_instance_action', 'stff_add_instance_nonce'); ?>
                    <input type="text" name="instance_name" placeholder="e.g. Catalog" required class="regular-text">
                    <input type="submit" name="add_instance" value="Create" class="button button-primary">
                </form>
            </div>

            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr><th>Name</th><th>Slug</th><th>Shortcode</th><th>Actions</th></tr>
                </thead>
                <tbody>
                    <?php if (empty($instances)): ?>
                        <tr><td colspan="4">No instances.</td></tr>
                    <?php else: foreach ($instances as $slug => $data): ?>
                        <tr>
                            <td><strong><a href="?page=stff-settings&instance=<?php echo urlencode($slug); ?>"><?php echo esc_html($data['name'] ?? $slug); ?></a></strong></td>
                            <td><code><?php echo esc_html($slug); ?></code></td>
                            <td><code>[stff section="<?php echo esc_attr($slug); ?>"]</code></td>
                            <td>
                                <a href="?page=stff-settings&instance=<?php echo urlencode($slug); ?>" class="button">Edit</a>
                                <?php 
                                $delete_url = wp_nonce_url("?page=stff-settings&delete_instance=" . urlencode($slug), 'stff_delete_instance_' . $slug);
                                ?>
                                <a href="<?php echo esc_url($delete_url); ?>" class="button button-link-delete" onclick="return confirm('Delete?')">Delete</a>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public function render_shortcode($atts) {
        $atts = shortcode_atts(array('section' => 'default'), $atts, 'stff');
        $section = $atts['section'];
        $instances = get_option('stff_instances', array());
        $options = $instances[$section] ?? array();
        
        if (empty($options)) return "<!-- STFF: Instance '$section' not found -->";

        $main_terms = $options['main_terms'] ?? array();
        $chip_terms = $options['chip_terms'] ?? array();
        $taxonomy = $options['taxonomy'] ?? 'project_category';
        
        ob_start(); ?>
        <div id="stff-container-<?php echo esc_attr($section); ?>" 
             class="stff-wrapper stff-pro-container" 
             data-section="<?php echo esc_attr($section); ?>"
             data-limit="<?php echo esc_attr($options['limit'] ?? 4); ?>">
            
            <div class="stff-header">
                <h3><?php echo esc_html($this->i18n['what_searching']); ?></h3>
                <div class="stff-filters-row">
                    <?php if(!empty($options['enable_search'])): ?>
                        <div class="stff-search-box">
                            <input type="text" class="stff-input stff-text-search" placeholder="<?php echo esc_attr($this->i18n['search_placeholder']); ?>">
                        </div>
                    <?php endif; ?>
                    <select class="stff-select stff-main-select">
                        <option value=""><?php echo esc_html($this->i18n['select_option']); ?></option>
                        <?php foreach ($main_terms as $slug) : 
                            $term = get_term_by('slug', $slug, $taxonomy);
                            if ($term) echo '<option value="'.esc_attr($slug).'">'.esc_html($term->name).'</option>';
                        endforeach; ?>
                    </select>
                </div>
            </div>
            
            <div id="stff-chips-wrapper" class="stff-chips-area" style="display:none;">
                <?php 
                $chip_group_labels = $options['chip_group_labels'] ?? array();
                $all_parents = get_terms(array('taxonomy' => $taxonomy, 'parent' => 0, 'hide_empty' => false));
                foreach($all_parents as $parent_obj):
                    $is_main_category = in_array($parent_obj->slug, $main_terms);
                    $sub_parents = get_terms(array('taxonomy' => $taxonomy, 'parent' => $parent_obj->term_id, 'hide_empty' => false));

                    foreach($sub_parents as $sp):
                        $chips = get_terms(array('taxonomy' => $taxonomy, 'parent' => $sp->term_id, 'hide_empty' => false));
                        $has_visible_chips = false;
                        if(in_array($sp->slug, $chip_terms)) $has_visible_chips = true;
                        foreach($chips as $c) { if(in_array($c->slug, $chip_terms)) { $has_visible_chips = true; break; } }

                        if($has_visible_chips):
                            $custom_label = $chip_group_labels[$parent_obj->slug] ?? $sp->name;
                            $related_class = $is_main_category ? 'stff-related-chips' : 'stff-unrelated-chips';
                            ?>
                            <div class="stff-subgroup <?php echo esc_attr($related_class); ?>" 
                                 data-parent="<?php echo esc_attr($parent_obj->slug); ?>" 
                                 data-subparent="<?php echo esc_attr($sp->slug); ?>" style="display:none;">
                                <p class="stff-subgroup-title"><?php echo esc_html($custom_label); ?>:</p>
                                <div class="stff-subgroup-chips">
                                    <?php 
                                    if(!empty($chips)):
                                        foreach($chips as $c):
                                            if(in_array($c->slug, $chip_terms)) echo '<span class="stff-chip" data-slug="'.esc_attr($c->slug).'">'.esc_html($c->name).'</span>';
                                        endforeach;
                                    else:
                                        echo '<span class="stff-chip" data-slug="'.esc_attr($sp->slug).'">'.esc_html($sp->name).'</span>';
                                    endif;
                                    ?>
                                </div>
                            </div>
                        <?php endif;
                    endforeach;
                endforeach; ?>
            </div>

            <div id="stff-tags-wrapper" class="stff-chips-area">
                <?php 
                $tag_tax = $options['tag_taxonomy'] ?? 'post_tag';
                $selected_tag_slugs = $options['tag_terms'] ?? array();
                $tag_label = $options['tag_row_label'] ?? 'Tags';
                if(!empty($selected_tag_slugs)): ?>
                    <div class="stff-subgroup stff-tag-chips">
                        <p class="stff-subgroup-title"><?php echo esc_html($tag_label); ?>:</p>
                        <div class="stff-subgroup-chips">
                            <?php foreach($selected_tag_slugs as $t_slug): 
                                $tag_obj = get_term_by('slug', $t_slug, $tag_tax);
                                if($tag_obj) echo '<span class="stff-chip stff-tag-chip" data-slug="'.esc_attr($t_slug).'">'.esc_html($tag_obj->name).'</span>';
                            endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="stff-grid stff-grid-container"></div>
            <div class="stff-loader stff-message" style="display:none;"><?php echo esc_html($this->i18n['loading']); ?></div>
            <div class="stff-load-more-container" style="display:none;"><button class="stff-load-more stff-btn-more"><?php echo esc_html($this->i18n['load_more']); ?></button></div>
            <div class="stff-no-results stff-message" style="display:none;"><?php echo esc_html($this->i18n['no_results']); ?></div>
        </div>
        <?php
        return ob_get_clean();
    }

    public function handle_ajax() {
        check_ajax_referer('stff_filter_nonce', 'nonce');
        
        $section = sanitize_text_field(wp_unslash($_POST['section'] ?? 'default'));
        $instances = get_option('stff_instances', array());
        $options = $instances[$section] ?? array();
        
        $parent_slug = sanitize_text_field(wp_unslash($_POST['parent'] ?? ''));
        $chip_slugs = isset($_POST['chips']) ? array_map('sanitize_text_field', (array)wp_unslash($_POST['chips'])) : array();
        $tag_slugs = isset($_POST['tags']) ? array_map('sanitize_text_field', (array)wp_unslash($_POST['tags'])) : array();
        $search_text = sanitize_text_field(wp_unslash($_POST['search'] ?? ''));
        $page = intval($_POST['page'] ?? 1);
        $limit = intval($options['limit'] ?? 4);
        $eff_limit = ($limit == 0) ? 8 : $limit;
        $taxonomy = $options['taxonomy'] ?? 'project_category';
        $tag_taxonomy = $options['tag_taxonomy'] ?? 'post_tag';
        
        $is_initial_load = ($page === 1 && empty($parent_slug) && empty($chip_slugs) && empty($tag_slugs) && empty($search_text));

        $tax_query = array('relation' => 'AND');
        
        if (!empty($parent_slug)) $tax_query[] = array('taxonomy' => $taxonomy, 'field' => 'slug', 'terms' => $parent_slug);
        if (!empty($chip_slugs)) $tax_query[] = array('taxonomy' => $taxonomy, 'field' => 'slug', 'terms' => $chip_slugs, 'operator' => 'IN');
        if (!empty($tag_slugs)) $tax_query[] = array('taxonomy' => $tag_taxonomy, 'field' => 'slug', 'terms' => $tag_slugs, 'operator' => 'IN');

        $args = array(
            'post_type' => $options['post_type'] ?? 'project',
            'posts_per_page' => $eff_limit,
            'paged' => $page,
            's' => $search_text,
            'tax_query' => $tax_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
            'orderby' => 'date',
            'order' => 'DESC'
        );

        if ($is_initial_load) {
            $featured_cat = $options['featured_category'] ?? '';
            if (!empty($featured_cat)) {
                $args_featured = $args;
                $args_featured['tax_query'][] = array('taxonomy' => $taxonomy, 'field' => 'slug', 'terms' => $featured_cat);
                $query_featured = new WP_Query($args_featured);
                
                $html = '';
                foreach ($query_featured->posts as $post) $html .= $this->render_post_card($post->ID);
                
                $remaining = $eff_limit - count($query_featured->posts);
                if ($remaining > 0) {
                    $args_recent = $args;
                    $args_recent['posts_per_page'] = $remaining;
                    $args_recent['post__not_in'] = wp_list_pluck($query_featured->posts, 'ID'); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
                    $query_recent = new WP_Query($args_recent);
                    foreach ($query_recent->posts as $post) $html .= $this->render_post_card($post->ID);
                    
                    // Total count for pagination
                    $total_q_args = $args;
                    $total_q_args['posts_per_page'] = $eff_limit;
                    $total_query = new WP_Query($total_q_args);
                    $total_max = $total_query->max_num_pages;
                } else {
                    $total_max = $query_featured->max_num_pages;
                }
                
                wp_send_json_success(array('html' => $html, 'max' => $total_max));
                wp_die();
            }
        }

        $query = new WP_Query($args);
        $html = '';
        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                $html .= $this->render_post_card(get_the_ID());
            }
            wp_reset_postdata();
            wp_send_json_success(array('html' => $html, 'max' => $query->max_num_pages));
        } else {
            wp_reset_postdata();
            wp_send_json_error();
        }
        wp_die();
    }

    private function render_post_card($post_id) {
        $permalink = get_permalink($post_id);
        $html = '<div class="stff-card">';
        $html .= '<a href="' . esc_url($permalink) . '" class="stff-card-link">';
        $html .= '<div class="stff-img">' . get_the_post_thumbnail($post_id, 'medium_large') . '</div>';
        $html .= '<div class="stff-content"><h4>' . esc_html(get_the_title($post_id)) . '</h4></div>';
        $html .= '</a>';
        $html .= '</div>';
        return $html;
    }
}

new STFF_Free_Plugin();