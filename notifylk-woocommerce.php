<?php

/**
 * Plugin Name:       Notify.lk SMS for WooCommerce
 * Description:       Send WooCommerce order updates to customers with Notify.lk SMS Gateway. 
 * Version:           1.1.3
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC tested up to:   11.4
 * Author:            Notify.lk
 * Author URI:        https://www.notify.lk/
 * License:           GPLv2 or later
 * Text Domain:       notifylk
 */

add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

include 'includes/core-import.php';
new NotifyLKSMS(__FILE__);
