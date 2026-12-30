<?php

/*
 * Run with `wp eval-file` by run.sh. Moves an order through the events the
 * plugin listens to, and checks the requests received by the mock API.
 */

use Automattic\WooCommerce\Utilities\FeaturesUtil;
use Automattic\WooCommerce\Utilities\OrderUtil;

$plugin = 'notifylk-sms-for-woocommerce/notifylk-woocommerce.php';
$log = getenv('MOCK_LOG');
$failures = array();
$notices = array();

$check = function ($label, $expected, $actual) use (&$failures) {
    if ($expected === $actual) {
        WP_CLI::log("ok - $label");
        return;
    }
    $failures[] = $label;
    WP_CLI::log("FAILED - $label\n  expected: " . json_encode($expected) . "\n  actual:   " . json_encode($actual));
};

// Collect PHP notices raised by the plugin, and WooCommerce misuse notices.
set_error_handler(function ($level, $message, $file) use (&$notices) {
    if (strpos($file, 'notifylk-sms-for-woocommerce') !== false) {
        $notices[] = "$message in $file";
    }
    return false;
});
add_action('doing_it_wrong_run', function ($function, $message) use (&$notices) {
    $notices[] = "$function: $message";
}, 10, 2);
add_filter('pre_wp_mail', '__return_true');

file_put_contents($log, '');

$check('order storage mode', getenv('HPOS') === 'yes', OrderUtil::custom_orders_table_usage_is_enabled());
$features = FeaturesUtil::get_compatible_features_for_plugin($plugin);
$check('declares HPOS compatibility', true, in_array('custom_order_tables', $features['compatible'], true));

$order = wc_create_order();
$order->set_billing_first_name('nimal');
$order->set_billing_last_name('perera');
$order->set_billing_email('nimal@example.com');
$order->set_billing_address_1('1 Main Street');
$order->set_billing_address_2('Floor 2');
$order->set_billing_city('Colombo');
$order->set_shipping_postcode('00100');
$order->set_billing_phone('077 123 4567');
$order->save();

$order->update_status('processing');
$order->add_order_note('Parcel is ready', 1);

$requests = array_map(function ($line) {
    return json_decode($line, true);
}, file($log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));

$sent = array_map(function ($request) {
    return $request['body']['to'] . ': ' . $request['body']['message'];
}, $requests);
sort($sent);

$id = $order->get_order_number();
$expected = array(
    "94711111111: New order #$id",
    "94722222222: New order #$id",
    "94771234567: Hi Nimal Perera, #$id is Processing (Colombo, 077 123 4567)",
    '94771234567: Note: Parcel is ready',
);
$check('SMS sent for the status change, admin alert and customer note', $expected, $sent);

$first = isset($requests[0]) ? $requests[0] : array('path' => null, 'body' => array());
$check('API path', '/api/v1/send', $first['path']);
$check('API credentials and contact details', array(
    'user_id' => 'test-user',
    'api_key' => 'test-key',
    'sender_id' => 'TestSender',
    'contact_fname' => 'nimal',
    'contact_lname' => 'perera',
    'contact_email' => 'nimal@example.com',
    'contact_address' => '1 Main Street, Floor 2, Colombo, 00100',
), array_diff_key($first['body'], array('message' => 1, 'to' => 1)));
$check('no notices from the plugin', array(), $notices);

$order->delete(true);

if ($failures) {
    WP_CLI::error(count($failures) . ' check(s) failed.');
}
WP_CLI::success('All checks passed.');
