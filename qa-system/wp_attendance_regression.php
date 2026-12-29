<?php
// This test uses synthetic members on a disposable CI site with no SMS provider.
$root = getenv('WSM_WORDPRESS_ROOT');
if (!$root || !is_file($root . '/.wsm-isolated-test-site')) { exit(2); }
$_SERVER['HTTP_HOST'] = 'example.invalid';
$_SERVER['REQUEST_URI'] = '/wp-json/wsm/v1/club/attendance';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require $root . '/wp-load.php';
wp_set_current_user(1);
global $wpdb;
$state = get_option('wsm_ci_upgrade_state', array());
$member = (int) ($state['member_id'] ?? 0);
if (!$member || !class_exists('WSM_Club')) { exit(3); }
$now = current_time('mysql');
$today = current_time('Y-m-d');
$tomorrow = gmdate('Y-m-d', strtotime($today . ' +2 days'));
$inserted = $wpdb->insert($wpdb->prefix . 'wsm_club_memberships', array('member_id' => $member, 'plan_name' => 'CI test plan', 'start_date' => $today, 'end_date' => $tomorrow, 'status' => 'active', 'price' => 0, 'created_at' => $now, 'updated_at' => $now));
$checks = array('membership_created' => $inserted === 1);
$entry = WSM_Club::checkin(array('selected_member_id' => $member, 'direction' => 'in'));
$checks['entry_accepted'] = is_array($entry) && !empty($entry['accepted']) && ($entry['direction'] ?? '') === 'in' && ($entry['decision'] ?? '') === 'allowed';
$again = WSM_Club::checkin(array('selected_member_id' => $member, 'direction' => 'in'));
$checks['duplicate_entry_rejected'] = is_wp_error($again) && $again->get_error_code() === 'wsm_club_member_already_inside';
$exit = WSM_Club::checkin(array('selected_member_id' => $member, 'direction' => 'out'));
$checks['exit_accepted'] = is_array($exit) && !empty($exit['accepted']) && ($exit['direction'] ?? '') === 'out' && ($exit['decision'] ?? '') === 'allowed';
$entries = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . $wpdb->prefix . 'wsm_club_attendance WHERE member_id=%d AND direction=%s AND decision=%s', $member, 'in', 'allowed'));
$exits = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . $wpdb->prefix . 'wsm_club_attendance WHERE member_id=%d AND direction=%s AND decision=%s', $member, 'out', 'allowed'));
$checks['entry_and_exit_persisted_once'] = $entries === 1 && $exits === 1;
$settings = get_option('wsm_settings', array());
if (!is_array($settings)) { $settings = array(); }
$settings['portal']['general']['portal_enabled'] = true;
update_option('wsm_settings', $settings, false);
$otp = WSM_Club_Operations::athlete_portal_otp_request_rest(new WP_REST_Request('POST'));
$checks['athlete_otp_without_provider_fails_closed'] = is_wp_error($otp) && $otp->get_error_code() === 'wsm_athlete_sms_unconfigured';
$checks['no_sms_provider_configured'] = !WSM_SMS::is_active_for_dispatch('athlete_login_otp');
file_put_contents(getenv('WSM_ATTENDANCE_REPORT'), json_encode(array('checks' => $checks)));
if (in_array(false, $checks, true)) { exit(4); }
