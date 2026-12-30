<?php

/*
 * Run with `wp eval-file` by run.sh. Checks that the settings page never
 * outputs the saved API key, and that saving it empty keeps the current key.
 */

require_once WC_ABSPATH . 'includes/admin/wc-admin-functions.php';
require_once WC_ABSPATH . 'includes/admin/class-wc-admin-settings.php';

$option = 'notifylk_sms_woo_api_key';
$failures = 0;

$check = function ($label, $passed) use (&$failures) {
    WP_CLI::log(($passed ? 'ok' : 'FAILED') . " - $label");
    $failures += $passed ? 0 : 1;
};
$render = function () {
    ob_start();
    do_action('woocommerce_settings_tabs_settings_tab_notifylk');
    return ob_get_clean();
};
$save = function ($key) use ($option) {
    $_POST = array($option => $key, 'notifylk_sms_woo_user_id' => 'saved-user');
    do_action('woocommerce_update_options_settings_tab_notifylk');
};

update_option($option, 'first-secret-key-1234');
$html = $render();
$check('API key field is shown', strpos($html, 'name="' . $option . '"') !== false);
$check('saved API key is not in the page', strpos($html, 'first-secret-key') === false);
$check('hint shows the last 4 characters', strpos($html, 'ends in 1234') !== false);

$save('');
$check('other settings are saved', get_option('notifylk_sms_woo_user_id') === 'saved-user');
$check('saving an empty field keeps the key', get_option($option) === 'first-secret-key-1234');

$save(' second-secret-key-5678 ');
$check('saving a new key replaces it', get_option($option) === 'second-secret-key-5678');

delete_option($option);
$check('no hint without a saved key', strpos($render(), 'Enter a new key') === false);

if ($failures) {
    WP_CLI::error("$failures check(s) failed.");
}
WP_CLI::success('All checks passed.');
