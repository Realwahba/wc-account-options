<?php
/**
 * Plugin Name: WooCommerce Account Options (All Product Types)
 * Description: Adds account options to Simple, Variable, and Grouped products. Password only visible to admins.
 * Author: Wahba
 * Author URI: https://github.com/Realwahba
 * Version: 2.2.0
 * License: GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class WC_Account_Options_All_Products {
    const META_KEY = '_show_account_options';

    public function __construct() {
        // Product admin checkbox
        add_action('woocommerce_product_options_advanced', [$this, 'add_product_checkbox']);
        add_action('woocommerce_admin_process_product_object', [$this, 'save_product_checkbox']);

        // Render fields for different product types
        add_action('woocommerce_before_add_to_cart_button', [$this, 'render_fields'], 15);
        add_action('woocommerce_before_single_variation', [$this, 'render_fields_variable'], 15);
        add_action('woocommerce_grouped_product_list_before_label', [$this, 'render_fields_grouped'], 10, 1);

        // Validate, save to cart item, show in cart/checkout, save to order
        add_filter('woocommerce_add_to_cart_validation', [$this, 'validate_before_add_to_cart'], 10, 5);
        add_filter('woocommerce_add_cart_item_data', [$this, 'save_to_cart_item'], 10, 3);
        add_filter('woocommerce_get_item_data', [$this, 'display_cart_item_data'], 10, 2);
        add_action('woocommerce_checkout_create_order_line_item', [$this, 'save_to_order_item'], 10, 3);
        
        // Hide password from customer views
        add_filter('woocommerce_order_item_get_formatted_meta_data', [$this, 'hide_password_from_customers'], 10, 2);
        
        // Format admin display
        add_filter('woocommerce_order_item_display_meta_key', [$this, 'format_meta_key'], 10, 3);
        add_filter('woocommerce_order_item_display_meta_value', [$this, 'format_meta_value'], 10, 3);
    }

    /** Admin: add checkbox with product type check */
    public function add_product_checkbox() {
        global $post;
        $product = wc_get_product($post->ID);
        if (!$product) return;
        
        $product_type = $product->get_type();
        
        if ($product_type === 'external') {
            echo '<div class="options_group"><p>' . __('Account options not available for External/Affiliate products', 'wc-account-options') . '</p></div>';
            return;
        }
        
        echo '<div class="options_group">';
        woocommerce_wp_checkbox([
            'id'          => self::META_KEY,
            'label'       => __('Show account options', 'wc-account-options'),
            'desc_tip'    => true,
            'description' => __('Enable account options for this product. Works with Simple, Variable, and Grouped products.', 'wc-account-options'),
        ]);
        echo '</div>';
    }

    /** Admin: save checkbox */
    public function save_product_checkbox($product) {
        if ($product->get_type() === 'external') return;
        
        $checked = isset($_POST[self::META_KEY]) ? 'yes' : 'no';
        $product->update_meta_data(self::META_KEY, $checked);
    }

    /** Helper: check if enabled for product */
    private function is_enabled_for_product($product = null) {
        if (!$product) $product = wc_get_product();
        if (!$product) return false;
        
        if ($product->get_type() === 'external') return false;
        
        if ($product->get_type() === 'variation') {
            $parent = wc_get_product($product->get_parent_id());
            return $parent && $parent->get_meta(self::META_KEY) === 'yes';
        }
        
        if ($product->get_type() === 'simple' && isset($_REQUEST['grouped_product_id'])) {
            $grouped = wc_get_product($_REQUEST['grouped_product_id']);
            return $grouped && $grouped->get_meta(self::META_KEY) === 'yes';
        }
        
        return $product->get_meta(self::META_KEY) === 'yes';
    }

    /** Render fields for simple products */
    public function render_fields() {
        if (!is_product()) return;
        
        $product = wc_get_product();
        if (!$product) return;
        
        if (in_array($product->get_type(), ['variable', 'grouped', 'external'])) return;
        
        if (!$this->is_enabled_for_product($product)) return;
        
        $this->output_fields_html();
    }

    /** Render fields for variable products */
    public function render_fields_variable() {
        static $rendered = false;
        if ($rendered) return;
        
        $product = wc_get_product();
        if (!$product || $product->get_type() !== 'variable') return;
        if (!$this->is_enabled_for_product($product)) return;
        
        $rendered = true;
        $this->output_fields_html();
    }

    /** Render fields for grouped products */
    public function render_fields_grouped($product) {
        static $rendered = false;
        if ($rendered) return;
        
        global $post;
        $grouped_product = wc_get_product($post->ID);
        
        if (!$grouped_product || !$this->is_enabled_for_product($grouped_product)) return;
        
        $rendered = true;
        ?>
        <tr>
            <td colspan="3">
                <?php $this->output_fields_html('grouped'); ?>
            </td>
        </tr>
        <?php
    }

    /** Output the actual fields HTML */
    private function output_fields_html($context = 'default') {
        $unique_id = $context === 'grouped' ? 'grouped' : 'default';
        ?>
        <div id="account-options-<?php echo esc_attr($unique_id); ?>" class="account-options-wrapper" style="margin:14px 0; <?php echo $context === 'grouped' ? 'background:#f9f9f9; padding:15px; border-radius:5px;' : ''; ?>">
            <p style="margin-bottom:8px;"><strong><?php esc_html_e('Account Option', 'wc-account-options'); ?></strong></p>

            <label style="margin-right:14px; display:inline-block;">
                <input type="radio" name="account_option" value="new" checked>
                <?php esc_html_e('Create new account', 'wc-account-options'); ?>
            </label>

            <label style="display:inline-block;">
                <input type="radio" name="account_option" value="upgrade">
                <?php esc_html_e('Upgrade current account', 'wc-account-options'); ?>
            </label>

            <div class="upgrade-fields" style="display:none; margin-top:12px;">
                <p>
                    <label for="upgrade_username_<?php echo esc_attr($unique_id); ?>"><?php esc_html_e('Username or Email', 'wc-account-options'); ?></label><br>
                    <input type="text" id="upgrade_username_<?php echo esc_attr($unique_id); ?>" name="upgrade_username" style="width:100%;max-width:420px;">
                </p>
                <p>
                    <label for="upgrade_password_<?php echo esc_attr($unique_id); ?>"><?php esc_html_e('Password', 'wc-account-options'); ?></label><br>
                    <input type="password" id="upgrade_password_<?php echo esc_attr($unique_id); ?>" name="upgrade_password" style="width:100%;max-width:420px;">
                </p>
                <small><?php esc_html_e("Your password will be securely stored and only visible to administrators.", 'wc-account-options'); ?></small>
            </div>
        </div>

        <script>
        jQuery(document).ready(function($) {
            function setupAccountOptions() {
                $('.account-options-wrapper').each(function() {
                    var wrapper = $(this);
                    wrapper.find('input[name="account_option"]').on('change', function() {
                        var showUpgrade = $(this).val() === 'upgrade';
                        wrapper.find('.upgrade-fields').toggle(showUpgrade);
                    });
                });
                
                $('form.variations_form').on('found_variation', function() {
                    var form = $(this);
                    var options = $('#account-options-default');
                    if (options.length && !form.find('#account-options-default').length) {
                        options.insertBefore(form.find('.single_add_to_cart_button'));
                    }
                });
                
                $('.grouped_form').on('submit', function() {
                    var form = $(this);
                    var options = $('#account-options-grouped');
                    if (options.length) {
                        options.find('input').each(function() {
                            if ($(this).is(':checked') || $(this).val()) {
                                form.append($('<input>').attr({
                                    type: 'hidden',
                                    name: $(this).attr('name'),
                                    value: $(this).val()
                                }));
                            }
                        });
                    }
                });
            }
            
            setupAccountOptions();
        });
        </script>
        <?php
    }

    /** Validate before add to cart */
    public function validate_before_add_to_cart($pass, $product_id, $qty, $variation_id = 0, $variations = array()) {
        $check_product_id = $variation_id ? $variation_id : $product_id;
        $product = wc_get_product($check_product_id);
        
        if ($variation_id) {
            $parent = wc_get_product($product_id);
            if (!$this->is_enabled_for_product($parent)) return $pass;
        } else {
            if (!$this->is_enabled_for_product($product)) return $pass;
        }

        $option = isset($_POST['account_option']) ? sanitize_text_field(wp_unslash($_POST['account_option'])) : 'new';
        if ($option === 'upgrade') {
            $user = isset($_POST['upgrade_username']) ? trim(wp_unslash($_POST['upgrade_username'])) : '';
            $pwd = isset($_POST['upgrade_password']) ? trim(wp_unslash($_POST['upgrade_password'])) : '';
            if ($user === '' || $pwd === '') {
                wc_add_notice(__('Please enter username/email and password to upgrade.', 'wc-account-options'), 'error');
                return false;
            }
        }
        return $pass;
    }

    /** Save to cart item */
    public function save_to_cart_item($cart_item, $product_id, $variation_id = 0) {
        $check_id = $variation_id ? $variation_id : $product_id;
        $product = wc_get_product($check_id);
        
        if ($variation_id) {
            $parent = wc_get_product($product_id);
            if (!$this->is_enabled_for_product($parent)) return $cart_item;
        } else {
            if (!$this->is_enabled_for_product($product)) return $cart_item;
        }

        if (!empty($_POST['account_option'])) {
            $cart_item['account_option'] = sanitize_text_field(wp_unslash($_POST['account_option']));
        }
        if (!empty($_POST['upgrade_username'])) {
            $cart_item['upgrade_username'] = sanitize_text_field(wp_unslash($_POST['upgrade_username']));
        }
        if (!empty($_POST['upgrade_password'])) {
            $cart_item['upgrade_password'] = sanitize_text_field(wp_unslash($_POST['upgrade_password']));
        }
        return $cart_item;
    }

    /** Display in cart & checkout */
    public function display_cart_item_data($data, $cart_item) {
        if (!empty($cart_item['account_option'])) {
            $data[] = [
                'name' => __('Account option', 'wc-account-options'),
                'value' => ($cart_item['account_option'] === 'upgrade') ? __('Upgrade current account', 'wc-account-options') : __('Create new account', 'wc-account-options'),
            ];
        }
        if (!empty($cart_item['upgrade_username']) && ($cart_item['account_option'] ?? '') === 'upgrade') {
            $data[] = ['name' => __('Username/Email', 'wc-account-options'), 'value' => $cart_item['upgrade_username']];
        }
        return $data;
    }

    /** Save to order item */
    public function save_to_order_item($item, $cart_item_key, $values) {
        if (!empty($values['account_option'])) {
            $item->add_meta_data(__('Account option', 'wc-account-options'),
                ($values['account_option'] === 'upgrade') ? __('Upgrade current account', 'wc-account-options') : __('Create new account', 'wc-account-options'));
        }
        if (!empty($values['upgrade_username']) && ($values['account_option'] ?? '') === 'upgrade') {
            $item->add_meta_data(__('Username/Email', 'wc-account-options'), $values['upgrade_username']);
        }
        if (!empty($values['upgrade_password']) && ($values['account_option'] ?? '') === 'upgrade') {
            // Save with custom key for admin only
            $item->add_meta_data('account_upgrade_password', $values['upgrade_password']);
        }
    }
    
    /** Hide password from customer views */
    public function hide_password_from_customers($formatted_meta, $item) {
        if (!is_admin()) {
            $formatted_meta = array_filter($formatted_meta, function($meta) {
                return $meta->key !== 'account_upgrade_password';
            });
        }
        return $formatted_meta;
    }
    
    /** Format meta key display in admin */
    public function format_meta_key($display_key, $meta, $item) {
        if ($meta->key === 'account_upgrade_password') {
            return __('Password', 'wc-account-options');
        }
        return $display_key;
    }
    
    /** Format meta value in admin */
    public function format_meta_value($display_value, $meta, $item) {
        // Keep password visible in admin as-is
        return $display_value;
    }
}

new WC_Account_Options_All_Products();