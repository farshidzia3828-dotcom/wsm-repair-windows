<?php
// CI-only mocked SMS transport. This test never sends messages or logs payloads, codes or session data.
$root = getenv('WSM_WORDPRESS_ROOT');
if (!$root || !is_file($root . '/.wsm-isolated-test-site')) { exit(2); }
$_SERVER['HTTP_HOST'] = 'example.invalid';
$_SERVER['REQUEST_URI'] = '/wp-json/wsm/v1/auth/otp/request';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require $root . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_set_current_user(0);
$mock_code = '';
$mock_calls = 0;
$other_calls = 0;
add_filter('pre_http_request', function ($pre, $args, $url) use (&$mock_code, &$mock_calls, &$other_calls) {
    // Intercept every HTTP request. Only the exact configured SMS endpoint receives a simulated success.
    if ($url !== WSM_SMS::ENDPOINT) { $other_calls++; return new WP_Error('wsm_ci_network_blocked', 'CI network disabled'); }
    $mock_calls++;
    $fields = array();
    if (isset($args['body']) && is_string($args['body'])) { parse_str($args['body'], $fields); }
    if (isset($fields['text']) && preg_match('/(?<![0-9])[0-9]{6}(?![0-9])/', (string) $fields['text'], $m)) { $mock_code = $m[0]; }
    return array('headers' => array(), 'response' => array('code' => 200, 'message' => 'OK'), 'body' => '{"RetStatus":1,"Value":"12345"}', 'cookies' => array());
}, 0, 3);
update_option('wsm_sms', array('mode' => 'manual', 'enabled' => false, 'username' => 'ci-local', 'password_enc' => WSM_Crypto::encrypt(bin2hex(random_bytes(16))), 'from' => '100000'), false);
$checks = array('mock_provider_ready' => WSM_SMS::is_configured_for_dispatch('staff_login_otp'), 'alerts_disabled' => !WSM_SMS::is_enabled());
$staff_phone = '09120000001';
$user = wp_insert_user(array('user_login' => 'wsm_ci_otp', 'user_pass' => bin2hex(random_bytes(24)), 'user_email' => 'ci-otp@example.invalid', 'role' => 'administrator'));
if (is_wp_error($user)) { exit(3); }
update_user_meta($user, 'wsm_app_phone', $staff_phone);
$staff_request = WSM_Auth::request_login_otp($staff_phone);
$checks['staff_request_generic'] = is_array($staff_request) && isset($staff_request['message']);
$checks['staff_mock_intercepted'] = $mock_calls === 1 && strlen($mock_code) === 6;
if ($checks['staff_mock_intercepted']) {
    $info = array('client_id' => 'wsm_ci_otp_device_1234567890', 'device_name' => 'CI mock SMS');
    $staff = WSM_Auth::verify_login_otp($staff_phone, $mock_code, $info);
    $checks['staff_otp_login'] = is_array($staff) && !empty($staff['token']);
    $again = WSM_Auth::verify_login_otp($staff_phone, $mock_code, $info);
    $checks['staff_otp_single_use'] = is_wp_error($again);
}
wp_delete_user($user);
$state = get_option('wsm_ci_upgrade_state', array());
$member = (int) ($state['member_id'] ?? 0);
$athlete_phone = '09120000002';
global $wpdb;
$updated = $wpdb->update($wpdb->prefix . 'wsm_club_members', array('phone' => $athlete_phone), array('id' => $member));
$checks['athlete_member_ready'] = $member > 0 && $updated !== false;
$mock_code = '';
function wsm_ci_sms_request($values) {
    $request = new WP_REST_Request('POST');
    $request->set_header('content-type', 'application/json');
    $request->set_body(wp_json_encode($values));
    return $request;
}
$athlete_request = WSM_Club_Operations::athlete_portal_otp_request_rest(wsm_ci_sms_request(array('phone' => $athlete_phone)));
$checks['athlete_request_generic'] = !is_wp_error($athlete_request) && is_array($athlete_request);
$checks['athlete_mock_intercepted'] = $mock_calls === 2 && strlen($mock_code) === 6;
if ($checks['athlete_mock_intercepted']) {
    $athlete = WSM_Club_Operations::athlete_portal_otp_verify_rest(wsm_ci_sms_request(array('phone' => $athlete_phone, 'otp' => $mock_code)));
    $checks['athlete_otp_login'] = is_array($athlete) && !empty($athlete['token']);
    $again = WSM_Club_Operations::athlete_portal_otp_verify_rest(wsm_ci_sms_request(array('phone' => $athlete_phone, 'otp' => $mock_code)));
    $checks['athlete_otp_single_use'] = is_wp_error($again);
}
$checks['all_non_sms_http_blocked'] = $other_calls === 0;
file_put_contents(getenv('WSM_SMS_REPORT'), json_encode(array('mock_transport' => true, 'checks' => $checks)));
if (count($checks) !== 12 || in_array(false, $checks, true)) { exit(4); }
