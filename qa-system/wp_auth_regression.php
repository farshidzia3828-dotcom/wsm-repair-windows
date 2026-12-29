<?php
// Authentication functional checks on a disposable CI site only. No credentials or payloads are reported.
$root = getenv('WSM_WORDPRESS_ROOT');
if (!$root || !is_file($root . '/.wsm-isolated-test-site')) { exit(2); }
$_SERVER['HTTP_HOST'] = 'example.invalid';
$_SERVER['REQUEST_URI'] = '/wp-json/wsm/v1/auth/login';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require $root . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_set_current_user(0);
$checks = array();
$user = wp_insert_user(array('user_login' => 'wsm_ci_employee', 'user_pass' => bin2hex(random_bytes(24)), 'user_email' => 'ci-employee@example.invalid', 'role' => 'administrator'));
if (is_wp_error($user)) { exit(3); }
$secret = bin2hex(random_bytes(24));
wp_set_password($secret, $user);
function wsm_ci_post($route, $payload) {
    $request = new WP_REST_Request('POST', $route);
    $request->set_header('content-type', 'application/json');
    $request->set_body(wp_json_encode($payload));
    return rest_do_request($request);
}
function wsm_ci_me($session, $signing) {
    $request = new WP_REST_Request('GET', '/wsm/v1/me');
    $time = (string) time();
    $nonce = bin2hex(random_bytes(16));
    $canonical = WSM_Security::canonical_string('GET', '/wsm/v1/me', $time, $nonce, hash('sha256', ''));
    $request->set_header('authorization', 'Bearer ' . $session);
    $request->set_header('x-wsm-timestamp', $time);
    $request->set_header('x-wsm-nonce', $nonce);
    $request->set_header('x-wsm-signature', hash_hmac('sha256', $canonical, $signing));
    return rest_do_request($request);
}
$login = wsm_ci_post('/wsm/v1/auth/login', array('identifier' => 'wsm_ci_employee', 'password' => $secret, 'client_id' => 'wsm_ci_device_1234567890123456', 'device_name' => 'CI device'));
$login_data = $login->get_data();
$checks['staff_login'] = $login->get_status() === 200 && is_array($login_data) && !empty($login_data['token']) && !empty($login_data['refresh_token']) && !empty($login_data['signing_key']);
if ($checks['staff_login']) {
    $me = wsm_ci_me($login_data['token'], $login_data['signing_key']);
    $data = $me->get_data();
    $checks['signed_me'] = $me->get_status() === 200 && is_array($data) && (int) ($data['user_id'] ?? 0) === (int) $user;
    $refresh = wsm_ci_post('/wsm/v1/refresh', array('refresh_token' => $login_data['refresh_token']));
    $refresh_data = $refresh->get_data();
    $checks['refresh'] = $refresh->get_status() === 200 && is_array($refresh_data) && !empty($refresh_data['token']) && !empty($refresh_data['refresh_token']);
    if ($checks['refresh']) {
        $me = wsm_ci_me($refresh_data['token'], $login_data['signing_key']);
        $checks['signed_me_after_refresh'] = $me->get_status() === 200;
        $old = wsm_ci_me($login_data['token'], $login_data['signing_key']);
        $checks['old_session_invalidated'] = in_array($old->get_status(), array(401, 403), true);
        update_user_meta($user, 'wsm_app_user_status', 'inactive');
        $disabled = wsm_ci_me($refresh_data['token'], $login_data['signing_key']);
        $checks['inactive_user_denied'] = in_array($disabled->get_status(), array(401, 403), true);
    }
}
// An empty identifier exits before the SMS dispatch path; no messages or remote calls are made.
$otp = WSM_Auth::request_login_otp('');
$checks['empty_staff_otp_does_not_dispatch'] = is_array($otp) && isset($otp['message']);
wp_delete_user($user);
$report = array('checks' => $checks);
file_put_contents(getenv('WSM_AUTH_REPORT'), json_encode($report));
if (in_array(false, $checks, true) || count($checks) !== 7) { exit(4); }
