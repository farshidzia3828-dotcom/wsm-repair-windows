<?php
/**
 * Tool registry for the WP Store Manager AI operations assistant.
 *
 * Each tool is a controlled wrapper around the plugin's real APIs. The language
 * model never touches SQL, files, shell, nonces or arbitrary endpoints. Every
 * tool declares its input schema, required permission, risk level, confirmation
 * requirement and redaction policy. Unknown tools are rejected by the engine.
 */

if (!defined('ABSPATH')) {
    exit;
}

class WSM_AI_Tools {

    const RISK_READ = 'read';
    const RISK_MUTATING = 'mutating';
    const RISK_HIGH = 'high_risk';

    /** Fields that must never be sent back to the model or stored in audit logs. */
    const MASKED_ARG_KEYS = array('phone', 'to', 'email', 'national_id', 'key', 'api_key', 'password', 'secret');

    private static $cache = null;

    public static function definitions() {
        if (self::$cache !== null) { return self::$cache; }
        $t = array();

        /* ------------------------------------------------------------ assistant */
        $t['assistant.tools'] = array(
            'title' => 'فهرست ابزارهای مجاز من',
            'description' => 'Lists the assistant tools that are allowed for the current user. Use when the user asks what you can do.',
            'input' => self::schema(array(), array()),
            'permission' => array(),
            'risk' => self::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                $items = array();
                foreach (self::definitions() as $name => $def) {
                    if (!WSM_AI_Assistant::user_can_tool($ctx['user_id'], $name)) { continue; }
                    $items[] = array('name' => $name, 'title' => $def['title'], 'risk' => $def['risk'], 'confirm' => $def['confirm']);
                }
                return array('count' => count($items), 'items' => $items);
            },
        );

        /* ---------------------------------------------------------------- members */
        $t['members.search'] = array(
            'title' => 'جست‌وجوی ورزشکار',
            'description' => 'Search club members by name, phone, member code, card number or id. Supports gender filter (male/female) and membership_status (active/expired/debtor). Returns paged results.',
            'input' => self::schema(array(
                'query' => self::str('Search text: name, phone, member code, card number or id.', 100),
                'status' => self::enum(array('active', 'paused', 'archived'), 'Member account status.'),
                'membership_status' => self::enum(array('active', 'expired', 'debtor'), 'Membership state filter.'),
                'gender' => self::enum(array('male', 'female', 'other', 'unspecified'), 'Gender filter.'),
                'page' => self::int(1, 100, 1),
                'per_page' => self::int(1, 50, 20),
            ), array()),
            'permission' => array('club.members.view', 'club.members.manage', 'club.attendance.view'),
            'risk' => self::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                $params = array('page' => isset($args['page']) ? $args['page'] : 1, 'per_page' => isset($args['per_page']) ? $args['per_page'] : 20);
                if (!empty($args['query'])) { $params['search'] = $args['query']; }
                if (!empty($args['status'])) { $params['status'] = $args['status']; }
                if (!empty($args['membership_status'])) { $params['membership_status'] = $args['membership_status']; }
                $listed = WSM_Club::list_members($params);
                if (is_wp_error($listed)) { return $listed; }
                $items = isset($listed['items']) && is_array($listed['items']) ? $listed['items'] : array();
                if (!empty($args['gender'])) {
                    $items = array_values(array_filter($items, function ($m) use ($args) {
                        return isset($m['gender']) && (string) $m['gender'] === $args['gender'];
                    }));
                }
                $out = array();
                foreach (array_slice($items, 0, 50) as $m) { $out[] = self::member_row($m); }
                return array(
                    'items' => $out,
                    'count' => count($out),
                    'total' => isset($listed['total']) ? (int) $listed['total'] : count($out),
                    'has_more' => !empty($listed['has_more']) || (isset($listed['total']) && (int) $listed['total'] > count($out)),
                    'gender_filter_applied' => !empty($args['gender']),
                );
            },
        );

        $t['members.get'] = array(
            'title' => 'پروندهٔ ورزشکار',
            'description' => 'Get one member summary: profile, memberships, debt, card balance and latest attendance. Pass member_id when known, otherwise query (name/phone). If the query matches several members the tool returns ambiguity candidates and you must ask the user which one.',
            'input' => self::schema(array(
                'member_id' => self::int(1, 999999999),
                'query' => self::str('Name, phone or member code when member_id is unknown.', 100),
            ), array()),
            'permission' => array('club.members.view', 'club.members.manage'),
            'risk' => self::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                $resolved = self::resolve_member($args, $ctx);
                if (is_wp_error($resolved)) { return $resolved; }
                $id = (int) $resolved['id'];
                $member = WSM_Club::get_member($id);
                if (is_wp_error($member)) { return $member; }
                $summary = self::member_row(is_array($member) ? $member : (array) $member);
                $memberships = WSM_Club::list_memberships(array('member_id' => $id, 'per_page' => 10));
                $ms = array();
                if (!is_wp_error($memberships) && isset($memberships['items']) && is_array($memberships['items'])) {
                    foreach (array_slice($memberships['items'], 0, 10) as $row) {
                        $ms[] = array(
                            'id' => (int) (isset($row['id']) ? $row['id'] : 0),
                            'plan_name' => isset($row['plan_name']) ? (string) $row['plan_name'] : '',
                            'status' => isset($row['status']) ? (string) $row['status'] : '',
                            'start_date' => isset($row['start_date']) ? (string) $row['start_date'] : '',
                            'end_date' => isset($row['end_date']) ? (string) $row['end_date'] : '',
                            'price' => isset($row['price']) ? (string) $row['price'] : '0',
                            'paid' => isset($row['paid']) ? (string) $row['paid'] : '0',
                            'balance_due' => isset($row['balance_due']) ? (string) $row['balance_due'] : '',
                        );
                    }
                }
                $balance = null;
                if (method_exists('WSM_Club', 'balance_due')) {
                    $b = WSM_Club::balance_due($id);
                    if (!is_wp_error($b)) { $balance = is_scalar($b) ? (string) $b : $b; }
                }
                $attendance = WSM_Club::list_attendance(array('member_id' => $id, 'per_page' => 5));
                $visits = array();
                if (!is_wp_error($attendance) && isset($attendance['items']) && is_array($attendance['items'])) {
                    foreach (array_slice($attendance['items'], 0, 5) as $row) {
                        $visits[] = array(
                            'occurred_at' => isset($row['occurred_at']) ? (string) $row['occurred_at'] : (isset($row['created_at']) ? (string) $row['created_at'] : ''),
                            'direction' => isset($row['direction']) ? (string) $row['direction'] : '',
                        );
                    }
                }
                return array('member' => $summary, 'memberships' => $ms, 'balance' => $balance, 'recent_attendance' => $visits);
            },
        );

        $t['members.expiring'] = array(
            'title' => 'اعضای نزدیک انقضا',
            'description' => 'List memberships expiring within the next N days (default 7).',
            'input' => self::schema(array(
                'days' => self::int(1, 90, 7),
                'limit' => self::int(1, 100, 30),
            ), array()),
            'permission' => array('club.members.view', 'club.reports.view', 'club.memberships.view'),
            'risk' => self::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                $days = isset($args['days']) ? (int) $args['days'] : 7;
                $limit = isset($args['limit']) ? (int) $args['limit'] : 30;
                $today = WSM_AI_Assistant::today();
                $until = gmdate('Y-m-d', strtotime($today . ' +' . $days . ' days'));
                $report = WSM_Club_Operations::report(array('type' => 'expiring_members', 'from' => $today, 'to' => $until, 'limit' => $limit));
                if (is_wp_error($report)) { return $report; }
                $items = array();
                foreach (array_slice((array) (isset($report['items']) ? $report['items'] : array()), 0, $limit) as $row) {
                    $items[] = array(
                        'member_id' => isset($row['member_id']) ? (int) $row['member_id'] : (isset($row['id']) ? (int) $row['id'] : 0),
                        'name' => trim((string) (isset($row['name']) ? $row['name'] : ((isset($row['first_name']) ? $row['first_name'] : '') . ' ' . (isset($row['last_name']) ? $row['last_name'] : '')))),
                        'phone' => self::mask_phone(isset($row['phone']) ? $row['phone'] : ''),
                        'plan_name' => isset($row['plan_name']) ? (string) $row['plan_name'] : '',
                        'end_date' => isset($row['end_date']) ? (string) $row['end_date'] : '',
                        'end_date_jalali' => WSM_AI_Assistant::jdate(isset($row['end_date']) ? $row['end_date'] : ''),
                    );
                }
                return array('from' => $today, 'to' => $until, 'days' => $days, 'items' => $items, 'count' => count($items), 'summary' => isset($report['summary']) ? $report['summary'] : array());
            },
        );

        $t['members.debtors'] = array(
            'title' => 'بدهکاران باشگاه',
            'description' => 'List club members with outstanding membership debt.',
            'input' => self::schema(array('limit' => self::int(1, 100, 30)), array()),
            'permission' => array('club.members.view', 'club.reports.view', 'club.billing.view', 'club.finance.view'),
            'risk' => self::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                $limit = isset($args['limit']) ? (int) $args['limit'] : 30;
                $report = WSM_Club_Operations::report(array('type' => 'debtors', 'sort' => 'highest', 'limit' => $limit));
                if (is_wp_error($report)) { return $report; }
                $items = array();
                foreach (array_slice((array) (isset($report['items']) ? $report['items'] : array()), 0, $limit) as $row) {
                    $items[] = array(
                        'member_id' => isset($row['member_id']) ? (int) $row['member_id'] : (isset($row['id']) ? (int) $row['id'] : 0),
                        'name' => trim((string) (isset($row['name']) ? $row['name'] : ((isset($row['first_name']) ? $row['first_name'] : '') . ' ' . (isset($row['last_name']) ? $row['last_name'] : '')))),
                        'phone' => self::mask_phone(isset($row['phone']) ? $row['phone'] : ''),
                        'balance_due' => isset($row['balance_due']) ? (string) $row['balance_due'] : (isset($row['debt']) ? (string) $row['debt'] : '0'),
                    );
                }
                return array('items' => $items, 'count' => count($items), 'summary' => isset($report['summary']) ? $report['summary'] : array());
            },
        );

        $t['members.attendance'] = array(
            'title' => 'تردد یک ورزشکار',
            'description' => 'List recent check-in/check-out rows of one member.',
            'input' => self::schema(array(
                'member_id' => self::int(1, 999999999),
                'query' => self::str('Name/phone when member_id is unknown.', 100),
                'limit' => self::int(1, 100, 20),
            ), array()),
            'permission' => array('club.attendance.view', 'club.attendance.manage', 'club.members.view'),
            'risk' => self::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                $resolved = self::resolve_member($args, $ctx);
                if (is_wp_error($resolved)) { return $resolved; }
                $listed = WSM_Club::list_attendance(array('member_id' => (int) $resolved['id'], 'per_page' => isset($args['limit']) ? (int) $args['limit'] : 20));
                if (is_wp_error($listed)) { return $listed; }
                $items = array();
                foreach (array_slice((array) (isset($listed['items']) ? $listed['items'] : array()), 0, 100) as $row) {
                    $items[] = array(
                        'occurred_at' => isset($row['occurred_at']) ? (string) $row['occurred_at'] : (isset($row['created_at']) ? (string) $row['created_at'] : ''),
                        'direction' => isset($row['direction']) ? (string) $row['direction'] : '',
                        'source' => isset($row['source']) ? (string) $row['source'] : '',
                    );
                }
                return array('member' => array('id' => (int) $resolved['id'], 'name' => $resolved['name']), 'items' => $items, 'count' => count($items));
            },
        );

        $t['plans.list'] = array(
            'title' => 'تعرفه‌ها',
            'description' => 'List club plans (tariffs) with price, duration and gender/section.',
            'input' => self::schema(array('include_inactive' => self::bool('Include inactive plans.')), array()),
            'permission' => array('club.plans.view', 'club.members.view', 'club.memberships.view', 'club.members.manage', 'club.memberships.manage'),
            'risk' => self::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                $listed = WSM_Club::list_plans(!empty($args['include_inactive']));
                if (is_wp_error($listed)) { return $listed; }
                $rows = isset($listed['items']) && is_array($listed['items']) ? $listed['items'] : (is_array($listed) ? $listed : array());
                $items = array();
                foreach (array_slice($rows, 0, 100) as $p) {
                    if (!is_array($p)) { continue; }
                    $items[] = array(
                        'id' => (int) (isset($p['id']) ? $p['id'] : 0),
                        'name' => isset($p['name']) ? (string) $p['name'] : '',
                        'price' => isset($p['price']) ? (string) $p['price'] : '0',
                        'duration_days' => isset($p['duration_days']) ? (int) $p['duration_days'] : 0,
                        'gender' => isset($p['gender']) ? (string) $p['gender'] : (isset($p['section']) ? (string) $p['section'] : ''),
                        'sport' => isset($p['sport']) ? (string) $p['sport'] : '',
                        'capacity' => isset($p['capacity']) ? (int) $p['capacity'] : 0,
                        'active' => !empty($p['active']),
                    );
                }
                return array('items' => $items, 'count' => count($items));
            },
        );

        $t['attendance.list'] = array(
            'title' => 'ترددهای یک روز',
            'description' => 'List club attendance rows for a date (YYYY-MM-DD, default today).',
            'input' => self::schema(array(
                'date' => self::str('Gregorian date YYYY-MM-DD.', 10),
                'limit' => self::int(1, 200, 50),
            ), array()),
            'permission' => array('club.attendance.view', 'club.attendance.manage'),
            'risk' => self::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                $date = !empty($args['date']) ? WSM_AI_Assistant::parse_date($args['date']) : WSM_AI_Assistant::today();
                if (is_wp_error($date)) { return $date; }
                $listed = WSM_Club::list_attendance(array('date' => $date, 'from' => $date, 'to' => $date, 'per_page' => isset($args['limit']) ? (int) $args['limit'] : 50));
                if (is_wp_error($listed)) { return $listed; }
                $items = array();
                foreach (array_slice((array) (isset($listed['items']) ? $listed['items'] : array()), 0, 200) as $row) {
                    $items[] = array(
                        'member_id' => isset($row['member_id']) ? (int) $row['member_id'] : 0,
                        'name' => trim((string) ((isset($row['first_name']) ? $row['first_name'] : '') . ' ' . (isset($row['last_name']) ? $row['last_name'] : ''))),
                        'occurred_at' => isset($row['occurred_at']) ? (string) $row['occurred_at'] : '',
                        'direction' => isset($row['direction']) ? (string) $row['direction'] : '',
                    );
                }
                return array('date' => $date, 'items' => $items, 'count' => count($items));
            },
        );

        /* ---------------------------------------------------------------- products */
        $t['products.search'] = array(
            'title' => 'جست‌وجوی کالا و موجودی',
            'description' => 'Search products by name/SKU/barcode, or list stock alerts using stock_filter=low_stock|out_of_stock|in_stock. Uses the real stock report for stock filters.',
            'input' => self::schema(array(
                'query' => self::str('Name, SKU or barcode.', 100),
                'stock_filter' => self::enum(array('low_stock', 'out_of_stock', 'in_stock'), 'Stock state filter.'),
                'page' => self::int(1, 100, 1),
                'per_page' => self::int(1, 50, 20),
            ), array()),
            'permission' => array('products.view', 'products.manage', 'products.edit', 'reports.stock', 'club.pos.create'),
            'risk' => self::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                if (!empty($args['stock_filter'])) {
                    if (!WSM_AI_Assistant::user_has_any_permission(array('reports.stock', 'reports.view', 'products.view', 'products.manage', 'products.edit'))) {
                        return new WP_Error('wsm_ai_tool_forbidden', 'مجوز مشاهدهٔ گزارش موجودی را ندارید.', array('status' => 403));
                    }
                    $stock = WSM_Reports::stock(array(
                        'status' => $args['stock_filter'],
                        'include_finance' => false,
                        'can_export' => false,
                        'page' => isset($args['page']) ? (int) $args['page'] : 1,
                        'per_page' => isset($args['per_page']) ? (int) $args['per_page'] : 20,
                        'search' => isset($args['query']) ? (string) $args['query'] : '',
                    ));
                    if (is_wp_error($stock)) { return $stock; }
                    $items = array();
                    foreach (array_slice((array) (isset($stock['items']) ? $stock['items'] : (isset($stock['rows']) ? $stock['rows'] : array())), 0, 50) as $row) {
                        if (!is_array($row)) { continue; }
                        $items[] = array(
                            'id' => (int) (isset($row['id']) ? $row['id'] : 0),
                            'name' => isset($row['name']) ? (string) $row['name'] : '',
                            'sku' => isset($row['sku']) ? (string) $row['sku'] : '',
                            'barcode' => isset($row['barcode']) ? (string) $row['barcode'] : '',
                            'stock_quantity' => isset($row['stock_quantity']) ? $row['stock_quantity'] : (isset($row['quantity']) ? $row['quantity'] : null),
                            'stock_state' => isset($row['stock_state']) ? (string) $row['stock_state'] : (isset($row['stock_status']) ? (string) $row['stock_status'] : ''),
                            'price' => isset($row['price']) ? (string) $row['price'] : '',
                        );
                    }
                    return array('filter' => $args['stock_filter'], 'items' => $items, 'count' => count($items), 'total' => isset($stock['filtered_total']) ? (int) $stock['filtered_total'] : (isset($stock['count']) ? (int) $stock['count'] : count($items)));
                }
                $listed = WSM_Products::list(array(
                    'search' => isset($args['query']) ? (string) $args['query'] : '',
                    'page' => isset($args['page']) ? (int) $args['page'] : 1,
                    'per_page' => isset($args['per_page']) ? (int) $args['per_page'] : 20,
                ));
                if (is_wp_error($listed)) { return $listed; }
                $items = array();
                foreach (array_slice((array) (isset($listed['items']) ? $listed['items'] : array()), 0, 50) as $row) {
                    if (!is_array($row)) { continue; }
                    $items[] = array(
                        'id' => (int) (isset($row['id']) ? $row['id'] : 0),
                        'name' => isset($row['name']) ? (string) $row['name'] : '',
                        'sku' => isset($row['sku']) ? (string) $row['sku'] : '',
                        'barcode' => isset($row['barcode']) ? (string) $row['barcode'] : '',
                        'price' => isset($row['price']) ? (string) $row['price'] : '',
                        'stock_quantity' => isset($row['stock_quantity']) ? $row['stock_quantity'] : null,
                        'stock_status' => isset($row['stock_status']) ? (string) $row['stock_status'] : '',
                    );
                }
                return array('items' => $items, 'count' => count($items), 'total' => isset($listed['total']) ? (int) $listed['total'] : count($items));
            },
        );

        $t['products.get'] = array(
            'title' => 'جزئیات کالا',
            'description' => 'Get one product by id.',
            'input' => self::schema(array('product_id' => self::int(1, 999999999)), array('product_id')),
            'permission' => array('products.view', 'products.manage', 'products.edit'),
            'risk' => self::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                $p = WSM_Products::get((int) $args['product_id']);
                if (is_wp_error($p)) { return $p; }
                $p = is_array($p) ? $p : (array) $p;
                return array(
                    'id' => (int) (isset($p['id']) ? $p['id'] : 0), 'name' => isset($p['name']) ? (string) $p['name'] : '',
                    'sku' => isset($p['sku']) ? (string) $p['sku'] : '', 'barcode' => isset($p['barcode']) ? (string) $p['barcode'] : '',
                    'price' => isset($p['price']) ? (string) $p['price'] : '', 'purchase_cost' => isset($p['purchase_cost']) ? $p['purchase_cost'] : null,
                    'stock_quantity' => isset($p['stock_quantity']) ? $p['stock_quantity'] : null, 'stock_status' => isset($p['stock_status']) ? (string) $p['stock_status'] : '',
                    'low_stock_amount' => isset($p['low_stock_amount']) ? $p['low_stock_amount'] : null, 'description' => isset($p['description']) ? (string) $p['description'] : '',
                );
            },
        );

        /* ---------------------------------------------------------------- orders */
        $t['orders.find'] = array(
            'title' => 'جست‌وجوی سفارش',
            'description' => 'Find orders by number, customer name, phone or date range.',
            'input' => self::schema(array(
                'query' => self::str('Order number, customer name or phone.', 100),
                'from' => self::str('Gregorian or Jalali start date.', 20),
                'to' => self::str('Gregorian or Jalali end date.', 20),
                'page' => self::int(1, 100, 1),
                'per_page' => self::int(1, 50, 20),
            ), array()),
            'permission' => array('orders.view', 'orders.manage', 'orders.create'),
            'risk' => self::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                $params = array('page' => isset($args['page']) ? (int) $args['page'] : 1, 'per_page' => isset($args['per_page']) ? (int) $args['per_page'] : 20);
                if (!empty($args['query'])) { $params['search'] = $args['query']; }
                if (!empty($args['from'])) { $d = WSM_AI_Assistant::parse_date($args['from']); if (is_wp_error($d)) { return $d; } $params['from'] = $d; $params['date_from'] = $d; }
                if (!empty($args['to'])) { $d = WSM_AI_Assistant::parse_date($args['to']); if (is_wp_error($d)) { return $d; } $params['to'] = $d; $params['date_to'] = $d; }
                $listed = WSM_Orders::list($params);
                if (is_wp_error($listed)) { return $listed; }
                $items = array();
                foreach (array_slice((array) (isset($listed['items']) ? $listed['items'] : array()), 0, 50) as $row) {
                    if (!is_array($row)) { continue; }
                    $items[] = array(
                        'id' => (int) (isset($row['id']) ? $row['id'] : 0),
                        'number' => isset($row['number']) ? (string) $row['number'] : (isset($row['order_number']) ? (string) $row['order_number'] : ''),
                        'customer' => isset($row['customer_name']) ? (string) $row['customer_name'] : (isset($row['customer']) ? (string) $row['customer'] : ''),
                        'status' => isset($row['status']) ? (string) $row['status'] : '',
                        'status_label' => isset($row['status_label']) ? (string) $row['status_label'] : '',
                        'total' => isset($row['total']) ? (string) $row['total'] : '',
                        'date' => isset($row['date']) ? (string) $row['date'] : (isset($row['created_at']) ? (string) $row['created_at'] : ''),
                        'payment_method' => isset($row['payment_method']) ? (string) $row['payment_method'] : '',
                    );
                }
                return array('items' => $items, 'count' => count($items), 'total' => isset($listed['total']) ? (int) $listed['total'] : count($items));
            },
        );

        $t['orders.get'] = array(
            'title' => 'جزئیات سفارش',
            'description' => 'Get one order with items, totals, tax, discount, payment method and status.',
            'input' => self::schema(array('order_id' => self::int(1, 999999999)), array('order_id')),
            'permission' => array('orders.view', 'orders.manage'),
            'risk' => self::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                $o = WSM_Orders::get((int) $args['order_id']);
                if (is_wp_error($o)) { return $o; }
                $o = is_array($o) ? $o : (array) $o;
                $items = array();
                foreach ((array) (isset($o['items']) ? $o['items'] : array()) as $it) {
                    if (!is_array($it)) { continue; }
                    $items[] = array(
                        'name' => isset($it['name']) ? (string) $it['name'] : '',
                        'qty' => isset($it['quantity']) ? (int) $it['quantity'] : (isset($it['qty']) ? (int) $it['qty'] : 0),
                        'total' => isset($it['total']) ? (string) $it['total'] : (isset($it['subtotal']) ? (string) $it['subtotal'] : ''),
                    );
                }
                return array(
                    'id' => (int) (isset($o['id']) ? $o['id'] : 0), 'number' => isset($o['number']) ? (string) $o['number'] : (isset($o['order_number']) ? (string) $o['order_number'] : ''),
                    'status' => isset($o['status']) ? (string) $o['status'] : '', 'status_label' => isset($o['status_label']) ? (string) $o['status_label'] : '',
                    'customer' => isset($o['customer_name']) ? (string) $o['customer_name'] : '', 'phone' => self::mask_phone(isset($o['phone']) ? $o['phone'] : (isset($o['billing_phone']) ? $o['billing_phone'] : '')),
                    'total' => isset($o['total']) ? (string) $o['total'] : '', 'tax' => isset($o['tax']) ? (string) $o['tax'] : (isset($o['total_tax']) ? (string) $o['total_tax'] : ''),
                    'discount' => isset($o['discount']) ? (string) $o['discount'] : (isset($o['total_discount']) ? (string) $o['total_discount'] : ''),
                    'payment_method' => isset($o['payment_method']) ? (string) $o['payment_method'] : '', 'payment_method_title' => isset($o['payment_method_title']) ? (string) $o['payment_method_title'] : '',
                    'date' => isset($o['date']) ? (string) $o['date'] : (isset($o['created_at']) ? (string) $o['created_at'] : ''),
                    'items' => $items, 'item_count' => count($items),
                );
            },
        );

        /* --------------------------------------------------------------- invoices */
        $t['invoices.find'] = array(
            'title' => 'جست‌وجوی فاکتور',
            'description' => 'Find invoices by number, order id, customer or date.',
            'input' => self::schema(array(
                'query' => self::str('Invoice number, order number or customer name.', 100),
                'page' => self::int(1, 100, 1),
                'per_page' => self::int(1, 50, 20),
            ), array()),
            'permission' => array('invoices.view', 'invoices.print', 'orders.view'),
            'risk' => self::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                $listed = WSM_Invoices::list(array(
                    'search' => isset($args['query']) ? (string) $args['query'] : '',
                    'page' => isset($args['page']) ? (int) $args['page'] : 1,
                    'per_page' => isset($args['per_page']) ? (int) $args['per_page'] : 20,
                ));
                if (is_wp_error($listed)) { return $listed; }
                $items = array();
                foreach (array_slice((array) (isset($listed['items']) ? $listed['items'] : array()), 0, 50) as $row) {
                    if (!is_array($row)) { continue; }
                    $items[] = array(
                        'id' => (int) (isset($row['id']) ? $row['id'] : 0),
                        'number' => isset($row['number']) ? (string) $row['number'] : (isset($row['invoice_number']) ? (string) $row['invoice_number'] : ''),
                        'order_id' => isset($row['order_id']) ? (int) $row['order_id'] : (isset($row['id']) ? (int) $row['id'] : 0),
                        'customer' => isset($row['customer_name']) ? (string) $row['customer_name'] : (isset($row['customer']) ? (string) $row['customer'] : ''),
                        'status' => isset($row['status']) ? (string) $row['status'] : '',
                        'total' => isset($row['total']) ? (string) $row['total'] : '',
                        'date' => isset($row['date']) ? (string) $row['date'] : (isset($row['created_at']) ? (string) $row['created_at'] : ''),
                        'email' => self::mask_email(isset($row['email']) ? $row['email'] : (isset($row['billing_email']) ? $row['billing_email'] : '')),
                    );
                }
                return array('items' => $items, 'count' => count($items), 'total' => isset($listed['total']) ? (int) $listed['total'] : count($items));
            },
        );

        $t['invoices.get'] = array(
            'title' => 'جزئیات فاکتور',
            'description' => 'Get one invoice with items, totals and status.',
            'input' => self::schema(array('invoice_id' => self::int(1, 999999999)), array('invoice_id')),
            'permission' => array('invoices.view', 'invoices.print', 'orders.view'),
            'risk' => self::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                $inv = WSM_Invoices::get((int) $args['invoice_id']);
                if (is_wp_error($inv)) { return $inv; }
                $inv = is_array($inv) ? $inv : (array) $inv;
                return array(
                    'id' => (int) (isset($inv['id']) ? $inv['id'] : 0), 'number' => isset($inv['number']) ? (string) $inv['number'] : (isset($inv['invoice_number']) ? (string) $inv['invoice_number'] : ''),
                    'status' => isset($inv['status']) ? (string) $inv['status'] : '', 'customer' => isset($inv['customer_name']) ? (string) $inv['customer_name'] : '',
                    'email' => self::mask_email(isset($inv['email']) ? $inv['email'] : (isset($inv['billing_email']) ? $inv['billing_email'] : '')),
                    'total' => isset($inv['total']) ? (string) $inv['total'] : '', 'date' => isset($inv['date']) ? (string) $inv['date'] : '',
                    'items' => array_slice((array) (isset($inv['items']) ? $inv['items'] : array()), 0, 100),
                );
            },
        );

        /* --------------------------------------------------------------- customers */
        $t['customers.find'] = array(
            'title' => 'جست‌وجوی مشتری',
            'description' => 'Search store customers / accounts by name, phone or email and show balance summary.',
            'input' => self::schema(array('query' => self::str('Name, phone or email.', 100), 'limit' => self::int(1, 50, 20)), array()),
            'permission' => array('customers.view', 'customers.account.manage'),
            'risk' => self::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                $listed = WSM_Customers::list(array('search' => isset($args['query']) ? (string) $args['query'] : '', 'per_page' => isset($args['limit']) ? (int) $args['limit'] : 20));
                if (is_wp_error($listed)) { return $listed; }
                $items = array();
                foreach (array_slice((array) (isset($listed['items']) ? $listed['items'] : array()), 0, 50) as $row) {
                    if (!is_array($row)) { continue; }
                    $items[] = array(
                        'id' => (int) (isset($row['id']) ? $row['id'] : 0), 'name' => isset($row['name']) ? (string) $row['name'] : '',
                        'phone' => self::mask_phone(isset($row['phone']) ? $row['phone'] : ''), 'email' => self::mask_email(isset($row['email']) ? $row['email'] : ''),
                        'balance' => isset($row['balance']) ? (string) $row['balance'] : (isset($row['balance_due']) ? (string) $row['balance_due'] : ''),
                    );
                }
                return array('items' => $items, 'count' => count($items), 'total' => isset($listed['total']) ? (int) $listed['total'] : count($items));
            },
        );

        /* ---------------------------------------------------------------- reports */
        $t['reports.sales'] = array(
            'title' => 'گزارش فروش',
            'description' => 'Sales report for a date range. Defaults to today. Dates accept Gregorian YYYY-MM-DD or Jalali YYYY/MM/DD and keywords like today/yesterday. Numbers come from the server report.',
            'input' => self::schema(array(
                'from' => self::str('Start date or keyword (today, yesterday, this_month).', 20),
                'to' => self::str('End date or keyword.', 20),
                'range' => self::enum(array('today', 'yesterday', 'this_week', 'this_month', 'last_month'), 'Named range instead of from/to.'),
            ), array()),
            'permission' => array('reports.sales', 'reports.finance', 'reports.view'),
            'risk' => self::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                $range = WSM_AI_Assistant::date_range($args);
                if (is_wp_error($range)) { return $range; }
                $rep = WSM_Reports::sales($range['from'], $range['to'], array('include_finance' => false, 'can_export' => false));
                if (is_wp_error($rep)) { return $rep; }
                $rep = is_array($rep) ? $rep : (array) $rep;
                $summary = isset($rep['summary']) && is_array($rep['summary']) ? $rep['summary'] : array();
                $totals = isset($rep['totals']) && is_array($rep['totals']) ? $rep['totals'] : array();
                $keep = array();
                foreach (array_merge($summary, $totals) as $k => $v) {
                    if (is_scalar($v) && preg_match('/total|sales|count|tax|discount|net|gross|order/i', (string) $k)) { $keep[$k] = $v; }
                }
                return array('from' => $range['from'], 'to' => $range['to'], 'timezone' => function_exists('wp_timezone_string') ? wp_timezone_string() : 'Asia/Tehran', 'summary' => $keep, 'totals' => array_slice($keep, 0, 20, true));
            },
        );

        $t['reports.club'] = array(
            'title' => 'گزارش باشگاه',
            'description' => 'Club report by type. Use debtors, expiring_members, expired_members or overview. Date range optional.',
            'input' => self::schema(array(
                'type' => self::enum(array('overview', 'debtors', 'expiring_members', 'expired_members'), 'Report type.'),
                'from' => self::str('Start date.', 20),
                'to' => self::str('End date.', 20),
                'limit' => self::int(1, 100, 30),
            ), array('type')),
            'permission' => array('club.reports.view', 'club.members.view'),
            'risk' => self::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                $params = array('type' => $args['type'], 'limit' => isset($args['limit']) ? (int) $args['limit'] : 30);
                if (!empty($args['from'])) { $d = WSM_AI_Assistant::parse_date($args['from']); if (is_wp_error($d)) { return $d; } $params['from'] = $d; }
                if (!empty($args['to'])) { $d = WSM_AI_Assistant::parse_date($args['to']); if (is_wp_error($d)) { return $d; } $params['to'] = $d; }
                $rep = WSM_Club_Operations::report($params);
                if (is_wp_error($rep)) { return $rep; }
                $rep = is_array($rep) ? $rep : (array) $rep;
                $items = array();
                foreach (array_slice((array) (isset($rep['items']) ? $rep['items'] : array()), 0, 100) as $row) {
                    if (!is_array($row)) { continue; }
                    unset($row['phone'], $row['email'], $row['national_id']);
                    $items[] = $row;
                }
                return array('type' => $args['type'], 'summary' => isset($rep['summary']) ? $rep['summary'] : array(), 'items' => $items, 'count' => isset($rep['count']) ? (int) $rep['count'] : count($items));
            },
        );

        /* ----------------------------------------------------------- staff/payroll */
        $t['staff.list'] = array(
            'title' => 'فهرست کارمندان و مربیان',
            'description' => 'List club staff / trainers.',
            'input' => self::schema(array(), array()),
            'permission' => array('club.staff.view', 'club.staff.manage', 'club.payroll.view', 'club.payroll.manage'),
            'risk' => self::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                $listed = WSM_Club::list_staff(array('per_page' => 100));
                if (is_wp_error($listed)) { return $listed; }
                $rows = isset($listed['items']) && is_array($listed['items']) ? $listed['items'] : (is_array($listed) ? $listed : array());
                $items = array();
                foreach (array_slice($rows, 0, 100) as $row) {
                    if (!is_array($row)) { $row = (array) $row; }
                    $items[] = array(
                        'id' => (int) (isset($row['id']) ? $row['id'] : 0), 'name' => isset($row['name']) ? (string) $row['name'] : '',
                        'role' => isset($row['role']) ? (string) $row['role'] : '', 'phone' => self::mask_phone(isset($row['phone']) ? $row['phone'] : ''),
                        'status' => isset($row['status']) ? (string) $row['status'] : '',
                    );
                }
                return array('items' => $items, 'count' => count($items));
            },
        );

        $t['payroll.overview'] = array(
            'title' => 'نمای کلی حقوق و حضور کارمندان',
            'description' => 'Monthly staff attendance and payroll overview from the staff-payroll module.',
            'input' => self::schema(array('month' => self::str('Month as YYYY-MM (Gregorian). Default current month.', 7)), array()),
            'permission' => array('club.payroll.view', 'club.payroll.manage', 'club.staff.manage'),
            'risk' => self::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                $month = !empty($args['month']) ? $args['month'] : WSM_AI_Assistant::current_month();
                if (!preg_match('/^\d{4}-\d{2}$/', $month)) { return new WP_Error('wsm_ai_invalid_month', 'ماه باید به شکل YYYY-MM باشد.', array('status' => 400)); }
                if (!class_exists('WSM_Staff_Payroll')) { return new WP_Error('wsm_ai_unavailable', 'ماژول حقوق کارمندان فعال نیست.', array('status' => 503)); }
                $res = WSM_Staff_Payroll::overview_rest(WSM_AI_Assistant::synthetic_request('GET', '/staff-payroll/overview', array('month' => $month)));
                if (is_wp_error($res)) { return $res; }
                $res = is_array($res) ? $res : (array) $res;
                $out = array('month' => $month);
                if (isset($res['payroll']) && is_array($res['payroll'])) { $out['payroll'] = array_slice($res['payroll'], 0, 60); }
                if (isset($res['employees']) && is_array($res['employees'])) {
                    $emps = array();
                    foreach (array_slice($res['employees'], 0, 60) as $e) {
                        if (!is_array($e)) { continue; }
                        $emps[] = array('id' => isset($e['id']) ? (int) $e['id'] : 0, 'name' => isset($e['name']) ? (string) $e['name'] : '', 'section' => isset($e['section']) ? (string) $e['section'] : '', 'role' => isset($e['role']) ? (string) $e['role'] : '', 'status' => isset($e['status']) ? (string) $e['status'] : '');
                    }
                    $out['employees'] = $emps;
                }
                if (isset($res['totals'])) { $out['totals'] = $res['totals']; }
                if (isset($res['rules'])) { $out['rules'] = $res['rules']; }
                if (!isset($out['payroll']) && !isset($out['employees'])) { $out['raw_keys'] = array_keys($res); }
                return $out;
            },
        );

        /* ---------------------------------------------------------------- settings */
        $t['settings.read'] = array(
            'title' => 'تنظیمات عمومی باشگاه',
            'description' => 'Read non-sensitive public club settings. Never returns secrets.',
            'input' => self::schema(array(), array()),
            'permission' => array('club.settings.manage', 'settings.view', 'club.settings.view'),
            'risk' => self::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                $s = WSM_Club_Operations::public_settings();
                if (is_wp_error($s)) { return $s; }
                return array('settings' => WSM_AI_Assistant::strip_secrets(is_array($s) ? $s : (array) $s));
            },
        );

        $t['devices.list'] = array(
            'title' => 'وضعیت دستگاه‌ها',
            'description' => 'List registered bridge/hardware devices and their connection status.',
            'input' => self::schema(array(), array()),
            'permission' => array('devices.view', 'club.bridge', 'bridge.devices.manage'),
            'risk' => self::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                if (class_exists('WSM_Devices') && method_exists('WSM_Devices', 'list_devices')) {
                    $listed = WSM_Devices::list_devices(array('per_page' => 100));
                    if (is_wp_error($listed)) { return $listed; }
                    $rows = isset($listed['items']) && is_array($listed['items']) ? $listed['items'] : (is_array($listed) ? $listed : array());
                    $items = array();
                    foreach (array_slice($rows, 0, 100) as $row) {
                        if (!is_array($row)) { $row = (array) $row; }
                        $items[] = array('id' => isset($row['id']) ? (int) $row['id'] : 0, 'name' => isset($row['name']) ? (string) $row['name'] : '', 'status' => isset($row['status']) ? (string) $row['status'] : '', 'last_seen_at' => isset($row['last_seen_at']) ? (string) $row['last_seen_at'] : '');
                    }
                    return array('items' => $items, 'count' => count($items), 'note' => 'فهرست از سرویس دستگاه‌ها خوانده شد.');
                }
                return array('items' => array(), 'count' => 0, 'note' => 'سرویس خواندن دستگاه‌ها در این نسخه از افزونه در دسترس نیست.');
            },
        );

        $t['lockers.list'] = array(
            'title' => 'وضعیت کمدها',
            'description' => 'List club lockers with free/occupied state.',
            'input' => self::schema(array('status' => self::enum(array('free', 'occupied'), 'Filter by locker state.')), array()),
            'permission' => array('club.members.view', 'club.attendance.view', 'bridge.devices.manage'),
            'risk' => self::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                $listed = WSM_Club::list_lockers(array());
                if (is_wp_error($listed)) { return $listed; }
                $rows = isset($listed['items']) && is_array($listed['items']) ? $listed['items'] : (is_array($listed) ? $listed : array());
                $items = array();
                foreach (array_slice($rows, 0, 200) as $row) {
                    if (!is_array($row)) { $row = (array) $row; }
                    $status = !empty($row['member_id']) || (isset($row['status']) && (string) $row['status'] === 'occupied') ? 'occupied' : 'free';
                    if (!empty($args['status']) && $args['status'] !== $status) { continue; }
                    $items[] = array('id' => isset($row['id']) ? (int) $row['id'] : 0, 'locker_number' => isset($row['locker_number']) ? (string) $row['locker_number'] : '', 'status' => $status, 'member_id' => isset($row['member_id']) ? (int) $row['member_id'] : 0);
                }
                return array('items' => $items, 'count' => count($items));
            },
        );

        $t['phonebook.search'] = array(
            'title' => 'دفتر تلفن',
            'description' => 'Search club phonebook contacts by name or phone (masked output).',
            'input' => self::schema(array('query' => self::str('Name or phone.', 100), 'limit' => self::int(1, 50, 20)), array()),
            'permission' => array('club.phonebook.view', 'club.phonebook.manage', 'club.directory.view', 'club.directory.manage'),
            'risk' => self::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                $listed = WSM_Club_Operations::list_entities('phonebook', array('search' => isset($args['query']) ? (string) $args['query'] : '', 'per_page' => isset($args['limit']) ? (int) $args['limit'] : 20));
                if (is_wp_error($listed)) { return $listed; }
                $items = array();
                foreach (array_slice((array) (isset($listed['items']) ? $listed['items'] : array()), 0, 50) as $row) {
                    if (!is_array($row)) { continue; }
                    $items[] = array('id' => isset($row['id']) ? (int) $row['id'] : 0, 'name' => isset($row['name']) ? (string) $row['name'] : (isset($row['full_name']) ? (string) $row['full_name'] : ''), 'phone' => self::mask_phone(isset($row['phone']) ? $row['phone'] : ''));
                }
                return array('items' => $items, 'count' => count($items));
            },
        );

        /* -------------------------------------------------------------- write tools */
        $t['members.create'] = array(
            'title' => 'ثبت ورزشکار جدید',
            'description' => 'Create a new club member. Requires first name, last name and phone. If similar members exist, call members.search first and ask the user.',
            'input' => self::schema(array(
                'first_name' => self::str('First name.', 100),
                'last_name' => self::str('Last name.', 100),
                'phone' => self::str('Mobile number.', 20),
                'gender' => self::enum(array('male', 'female', 'other', 'unspecified'), 'Gender.'),
                'notes' => self::str('Optional allowed notes.', 500),
            ), array('first_name', 'last_name', 'phone')),
            'permission' => array('club.members.manage', 'club.registration.manage'),
            'risk' => self::RISK_MUTATING,
            'confirm' => true,
            'redact' => array('phone'),
            'preview' => function ($args, $ctx) {
                $dupes = WSM_Club::list_members(array('search' => trim($args['first_name'] . ' ' . $args['last_name']), 'per_page' => 5));
                $similar = array();
                if (!is_wp_error($dupes) && !empty($dupes['items'])) {
                    foreach ($dupes['items'] as $m) { $similar[] = array('id' => (int) (isset($m['id']) ? $m['id'] : 0), 'name' => trim((string) (isset($m['first_name']) ? $m['first_name'] : '') . ' ' . (string) (isset($m['last_name']) ? $m['last_name'] : ''))); }
                }
                return array(
                    'title' => 'ثبت ورزشکار جدید',
                    'summary' => 'ورزشکار جدید «' . $args['first_name'] . ' ' . $args['last_name'] . '» ثبت می‌شود.',
                    'changes' => array(
                        array('field' => 'نام', 'before' => '—', 'after' => $args['first_name'] . ' ' . $args['last_name']),
                        array('field' => 'موبایل', 'before' => '—', 'after' => self::mask_phone($args['phone'])),
                        array('field' => 'جنسیت', 'before' => '—', 'after' => isset($args['gender']) ? $args['gender'] : 'unspecified'),
                    ),
                    'warnings' => count($similar) ? array('رکوردهای مشابه پیدا شد؛ در صورت تکراری‌بودن، تأیید نکنید.') : array(),
                    'similar' => $similar,
                );
            },
            'execute' => function ($args, $ctx) {
                $data = array('first_name' => $args['first_name'], 'last_name' => $args['last_name'], 'phone' => $args['phone'], 'status' => 'active');
                if (!empty($args['gender'])) { $data['gender'] = $args['gender']; }
                if (isset($args['notes'])) { $data['notes'] = $args['notes']; }
                $res = WSM_Club::save_member($data);
                if (is_wp_error($res)) { return $res; }
                $id = is_array($res) ? (int) (isset($res['id']) ? $res['id'] : 0) : (int) $res;
                return array('member_id' => $id, 'name' => $args['first_name'] . ' ' . $args['last_name'], 'message' => 'ورزشکار ثبت شد.');
            },
            'verify' => function ($args, $result, $ctx) {
                if (empty($result['member_id'])) { return array('ok' => false, 'message' => 'شناسهٔ رکورد جدید خوانده نشد.'); }
                $m = WSM_Club::get_member((int) $result['member_id']);
                if (is_wp_error($m) || !$m) { return array('ok' => false, 'message' => 'رکورد جدید در بازخوانی پیدا نشد.'); }
                $m = is_array($m) ? $m : (array) $m;
                $ok = isset($m['first_name']) && (string) $m['first_name'] === (string) $args['first_name'];
                return array('ok' => $ok, 'message' => $ok ? 'ثبت ورزشکار از سرور بازخوانی و تأیید شد.' : 'نام رکورد بازخوانی‌شده با ورودی مطابقت ندارد.');
            },
        );

        $t['members.update'] = array(
            'title' => 'ویرایش اطلاعات ورزشکار',
            'description' => 'Update allowed fields of an existing member (name, phone, email, gender, notes). Identify the member with member_id; if unknown, call members.get with query first and resolve ambiguity with the user.',
            'input' => self::schema(array(
                'member_id' => self::int(1, 999999999),
                'first_name' => self::str('First name.', 100),
                'last_name' => self::str('Last name.', 100),
                'phone' => self::str('Mobile number.', 20),
                'email' => self::str('Email address.', 190),
                'gender' => self::enum(array('male', 'female', 'other', 'unspecified'), 'Gender.'),
                'notes' => self::str('Allowed notes.', 500),
            ), array('member_id')),
            'permission' => array('club.members.manage'),
            'risk' => self::RISK_MUTATING,
            'confirm' => true,
            'redact' => array('phone', 'email'),
            'preview' => function ($args, $ctx) {
                $m = WSM_Club::get_member((int) $args['member_id']);
                if (is_wp_error($m)) { return $m; }
                $m = is_array($m) ? $m : (array) $m;
                $map = array('first_name' => 'نام', 'last_name' => 'نام خانوادگی', 'phone' => 'موبایل', 'email' => 'ایمیل', 'gender' => 'جنسیت', 'notes' => 'توضیحات');
                $changes = array();
                foreach ($map as $key => $label) {
                    if (!array_key_exists($key, $args)) { continue; }
                    $before = isset($m[$key]) ? (string) $m[$key] : '';
                    $after = (string) $args[$key];
                    if (in_array($key, array('phone', 'email'), true)) { $before = $key === 'phone' ? self::mask_phone($before) : self::mask_email($before); $after = $key === 'phone' ? self::mask_phone($after) : self::mask_email($after); }
                    if ($before === $after) { continue; }
                    $changes[] = array('field' => $label, 'before' => $before, 'after' => $after);
                }
                return array('title' => 'ویرایش ورزشکار', 'summary' => 'اطلاعات ورزشکار «' . trim((string) (isset($m['first_name']) ? $m['first_name'] : '') . ' ' . (string) (isset($m['last_name']) ? $m['last_name'] : '')) . '» ویرایش می‌شود.', 'changes' => $changes, 'warnings' => array());
            },
            'execute' => function ($args, $ctx) {
                $id = (int) $args['member_id'];
                $m = WSM_Club::get_member($id);
                if (is_wp_error($m)) { return $m; }
                $before = is_array($m) ? $m : (array) $m;
                $data = array();
                foreach (array('first_name', 'last_name', 'phone', 'email', 'gender', 'notes') as $key) {
                    if (array_key_exists($key, $args)) { $data[$key] = $args[$key]; }
                }
                if (!$data) { return new WP_Error('wsm_ai_nothing_to_update', 'فیلدی برای ویرایش مشخص نشده است.', array('status' => 400)); }
                foreach (array('first_name', 'last_name', 'phone', 'email', 'gender') as $key) {
                    if (!array_key_exists($key, $data) && isset($before[$key])) { $data[$key] = $before[$key]; }
                }
                $data['status'] = isset($before['status']) ? $before['status'] : 'active';
                $res = WSM_Club::save_member($data, $id);
                if (is_wp_error($res)) { return $res; }
                return array('member_id' => $id, 'updated_fields' => array_keys(array_intersect_key($args, array_flip(array('first_name', 'last_name', 'phone', 'email', 'gender', 'notes')))), 'message' => 'اطلاعات ورزشکار ویرایش شد.');
            },
            'verify' => function ($args, $result, $ctx) {
                $m = WSM_Club::get_member((int) $args['member_id']);
                if (is_wp_error($m) || !$m) { return array('ok' => false, 'message' => 'بازخوانی رکورد انجام نشد.'); }
                $m = is_array($m) ? $m : (array) $m;
                foreach (array('first_name', 'last_name', 'phone', 'gender') as $key) {
                    if (isset($args[$key]) && isset($m[$key]) && (string) $m[$key] !== (string) $args[$key]) { return array('ok' => false, 'message' => 'مقدار ذخیره‌شده با ورودی مطابقت ندارد.'); }
                }
                return array('ok' => true, 'message' => 'ویرایش از سرور بازخوانی و تأیید شد.');
            },
        );

        $t['memberships.register'] = array(
            'title' => 'ثبت‌نام در تعرفه',
            'description' => 'Register a member in a plan (tariff). Requires member_id and plan_id (call members.get / plans.list first). start_date accepts Gregorian or Jalali date; default next start date.',
            'input' => self::schema(array(
                'member_id' => self::int(1, 999999999),
                'plan_id' => self::int(1, 999999999),
                'start_date' => self::str('Start date (Gregorian YYYY-MM-DD or Jalali YYYY/MM/DD or today).', 20),
                'discount_amount' => self::num(0, 100000000000, 'Discount amount in store currency.'),
            ), array('member_id', 'plan_id')),
            'permission' => array('club.memberships.manage', 'club.registration.manage', 'club.members.manage'),
            'risk' => self::RISK_MUTATING,
            'confirm' => true,
            'redact' => array(),
            'preview' => function ($args, $ctx) {
                $member = WSM_Club::get_member((int) $args['member_id']);
                if (is_wp_error($member)) { return $member; }
                $member = is_array($member) ? $member : (array) $member;
                $plans = WSM_Club::list_plans(true);
                $plan = self::find_plan($plans, (int) $args['plan_id']);
                if (!$plan) { return new WP_Error('wsm_ai_plan_missing', 'تعرفه پیدا نشد.', array('status' => 404)); }
                $start = !empty($args['start_date']) ? WSM_AI_Assistant::parse_date($args['start_date']) : WSM_AI_Assistant::today();
                if (is_wp_error($start)) { return $start; }
                $days = isset($plan['duration_days']) ? (int) $plan['duration_days'] : 0;
                $end = $days > 0 ? gmdate('Y-m-d', strtotime($start . ' +' . max(0, $days - 1) . ' days')) : '';
                $price = isset($plan['price']) ? (float) $plan['price'] : 0;
                $discount = isset($args['discount_amount']) ? (float) $args['discount_amount'] : 0;
                return array(
                    'title' => 'ثبت‌نام در تعرفه',
                    'summary' => 'ثبت‌نام «' . trim((string) (isset($member['first_name']) ? $member['first_name'] : '') . ' ' . (string) (isset($member['last_name']) ? $member['last_name'] : '')) . '» در تعرفهٔ «' . (isset($plan['name']) ? $plan['name'] : '') . '».',
                    'changes' => array(
                        array('field' => 'تعرفه', 'before' => '—', 'after' => isset($plan['name']) ? $plan['name'] : ''),
                        array('field' => 'تاریخ شروع', 'before' => '—', 'after' => $start . ' (' . WSM_AI_Assistant::jdate($start) . ')'),
                        array('field' => 'تاریخ پایان', 'before' => '—', 'after' => $end . ($end ? ' (' . WSM_AI_Assistant::jdate($end) . ')' : '')),
                        array('field' => 'مبلغ تعرفه', 'before' => '—', 'after' => (string) $price),
                        array('field' => 'تخفیف', 'before' => '—', 'after' => (string) $discount),
                        array('field' => 'مانده قابل پرداخت', 'before' => '—', 'after' => (string) max(0, $price - $discount)),
                    ),
                    'warnings' => $discount > $price ? array('تخفیف از مبلغ تعرفه بیشتر است و رد می‌شود.') : array(),
                );
            },
            'execute' => function ($args, $ctx) {
                $data = array('member_id' => (int) $args['member_id'], 'plan_id' => (int) $args['plan_id']);
                if (!empty($args['start_date'])) {
                    $start = WSM_AI_Assistant::parse_date($args['start_date']);
                    if (is_wp_error($start)) { return $start; }
                    $data['start_date'] = $start;
                }
                if (isset($args['discount_amount'])) { $data['discount_amount'] = $args['discount_amount']; }
                $res = WSM_Club::create_membership($data);
                if (is_wp_error($res)) { return $res; }
                $row = is_array($res) ? $res : (array) $res;
                return array('membership_id' => isset($row['id']) ? (int) $row['id'] : 0, 'member_id' => (int) $args['member_id'], 'plan_id' => (int) $args['plan_id'], 'start_date' => isset($row['start_date']) ? (string) $row['start_date'] : (isset($data['start_date']) ? $data['start_date'] : ''), 'end_date' => isset($row['end_date']) ? (string) $row['end_date'] : '', 'price' => isset($row['price']) ? (string) $row['price'] : '', 'message' => 'عضویت ثبت شد.');
            },
            'verify' => function ($args, $result, $ctx) {
                $listed = WSM_Club::list_memberships(array('member_id' => (int) $args['member_id'], 'per_page' => 10));
                if (is_wp_error($listed)) { return array('ok' => false, 'message' => 'بازخوانی عضویت‌ها انجام نشد.'); }
                $ok = false;
                if (!empty($result['membership_id'])) {
                    foreach ((array) (isset($listed['items']) ? $listed['items'] : array()) as $row) {
                        if (is_array($row) && (int) (isset($row['id']) ? $row['id'] : 0) === (int) $result['membership_id']) { $ok = true; break; }
                    }
                }
                return array('ok' => $ok, 'message' => $ok ? 'عضویت جدید از سرور بازخوانی و تأیید شد.' : 'عضویت جدید در بازخوانی پیدا نشد.');
            },
        );

        $t['memberships.freeze'] = array(
            'title' => 'فریز یا رفع فریز عضویت',
            'description' => 'Freeze a membership for N days (default 7) or unfreeze it (action=unfreeze).',
            'input' => self::schema(array(
                'membership_id' => self::int(1, 999999999),
                'action' => self::enum(array('freeze', 'unfreeze'), 'freeze or unfreeze.'),
                'days' => self::int(1, 365, 7),
                'note' => self::str('Optional reason.', 200),
            ), array('membership_id')),
            'permission' => array('club.memberships.freeze', 'club.memberships.manage', 'club.members.manage'),
            'risk' => self::RISK_MUTATING,
            'confirm' => true,
            'redact' => array(),
            'preview' => function ($args, $ctx) {
                $action = isset($args['action']) ? $args['action'] : 'freeze';
                $days = isset($args['days']) ? (int) $args['days'] : 7;
                return array(
                    'title' => $action === 'unfreeze' ? 'رفع فریز عضویت' : 'فریز عضویت',
                    'summary' => $action === 'unfreeze' ? 'فریز عضویت شماره ' . (int) $args['membership_id'] . ' برداشته می‌شود.' : 'عضویت شماره ' . (int) $args['membership_id'] . ' به مدت ' . $days . ' روز فریز می‌شود.',
                    'changes' => array(
                        array('field' => 'وضعیت عضویت', 'before' => 'فعال / رزرو', 'after' => $action === 'unfreeze' ? 'فعال (بازگشت از فریز)' : 'فریز ' . $days . ' روزه'),
                    ),
                    'warnings' => array(),
                );
            },
            'execute' => function ($args, $ctx) {
                $action = isset($args['action']) ? $args['action'] : 'freeze';
                $data = array('action' => $action);
                if ($action === 'freeze') { $data['days'] = isset($args['days']) ? (int) $args['days'] : 7; }
                if (!empty($args['note'])) { $data['note'] = $args['note']; }
                $res = WSM_Club_Operations::freeze_membership((int) $args['membership_id'], $data);
                if (is_wp_error($res)) { return $res; }
                return array('membership_id' => (int) $args['membership_id'], 'action' => $action, 'message' => $action === 'unfreeze' ? 'فریز برداشته شد.' : 'عضویت فریز شد.');
            },
            'verify' => function ($args, $result, $ctx) {
                $listed = WSM_Club::list_memberships(array('membership_id' => (int) $args['membership_id'], 'per_page' => 5));
                if (is_wp_error($listed)) { return array('ok' => false, 'message' => 'بازخوانی عضویت انجام نشد.'); }
                $want = (isset($args['action']) && $args['action'] === 'unfreeze') ? 'active' : 'frozen';
                $rows = (array) (isset($listed['items']) ? $listed['items'] : array());
                $found = null;
                foreach ($rows as $row) { if (is_array($row) && (int) (isset($row['id']) ? $row['id'] : 0) === (int) $args['membership_id']) { $found = $row; break; } }
                if ($found === null) { return array('ok' => false, 'message' => 'عضویت در بازخوانی پیدا نشد.'); }
                $ok = (string) (isset($found['status']) ? $found['status'] : '') === $want;
                return array('ok' => $ok, 'message' => $ok ? 'وضعیت عضویت از سرور بازخوانی شد.' : 'وضعیت بازخوانی‌شده با عملیات مطابقت ندارد.');
            },
        );

        $t['memberships.cancel'] = array(
            'title' => 'لغو عضویت',
            'description' => 'Cancel a membership. High risk: requires a reason and fresh explicit confirmation. Does not run automatically for ambiguous requests.',
            'input' => self::schema(array(
                'membership_id' => self::int(1, 999999999),
                'reason' => self::str('Reason for cancellation (required).', 300),
            ), array('membership_id', 'reason')),
            'permission' => array('club.memberships.cancel', 'club.memberships.manage'),
            'risk' => self::RISK_HIGH,
            'confirm' => true,
            'redact' => array(),
            'preview' => function ($args, $ctx) {
                $listed = WSM_Club::list_memberships(array('membership_id' => (int) $args['membership_id'], 'per_page' => 5));
                $found = null;
                if (!is_wp_error($listed)) {
                    foreach ((array) (isset($listed['items']) ? $listed['items'] : array()) as $row) {
                        if (is_array($row) && (int) (isset($row['id']) ? $row['id'] : 0) === (int) $args['membership_id']) { $found = $row; break; }
                    }
                }
                return array(
                    'title' => 'لغو عضویت',
                    'summary' => 'عضویت شماره ' . (int) $args['membership_id'] . ' لغو می‌شود. این عملیات مالی/حساس است.',
                    'changes' => array(
                        array('field' => 'وضعیت عضویت', 'before' => $found ? (string) (isset($found['status']) ? $found['status'] : '') : 'نامشخص', 'after' => 'لغوشده'),
                        array('field' => 'دلیل', 'before' => '—', 'after' => $args['reason']),
                    ),
                    'warnings' => array('لغو عضویت ممکن است بازپرداخت یا اصلاح حساب را لازم داشته باشد؛ پس از اجرا وضعیت مالی را بررسی کنید.'),
                );
            },
            'execute' => function ($args, $ctx) {
                $res = WSM_Club_Operations::cancel_membership((int) $args['membership_id'], array('reason' => $args['reason'], 'note' => $args['reason']));
                if (is_wp_error($res)) { return $res; }
                return array('membership_id' => (int) $args['membership_id'], 'status' => 'cancelled', 'message' => 'عضویت لغو شد.');
            },
        );

        $t['payments.record'] = array(
            'title' => 'ثبت پرداخت شهریه',
            'description' => 'Record a membership payment. High risk financial operation: requires member_id, amount, payment method and confirmation.',
            'input' => self::schema(array(
                'member_id' => self::int(1, 999999999),
                'membership_id' => self::int(1, 999999999, 'Membership to credit; optional for on-account payments.'),
                'amount' => self::num(1, 100000000000, 'Amount in store currency.'),
                'method' => self::enum(array('cash', 'card', 'bank_transfer', 'online', 'other'), 'Payment method.'),
                'reference' => self::str('Tracking reference number.', 120),
                'note' => self::str('Optional note.', 255),
            ), array('member_id', 'amount', 'method')),
            'permission' => array('club.billing.manage', 'club.payments.create'),
            'risk' => self::RISK_HIGH,
            'confirm' => true,
            'redact' => array(),
            'preview' => function ($args, $ctx) {
                $member = WSM_Club::get_member((int) $args['member_id']);
                if (is_wp_error($member)) { return $member; }
                $member = is_array($member) ? $member : (array) $member;
                return array(
                    'title' => 'ثبت پرداخت شهریه',
                    'summary' => 'ثبت دریافتی ' . (string) $args['amount'] . ' برای «' . trim((string) (isset($member['first_name']) ? $member['first_name'] : '') . ' ' . (string) (isset($member['last_name']) ? $member['last_name'] : '')) . '».',
                    'changes' => array(
                        array('field' => 'پرداخت', 'before' => '—', 'after' => 'دریافت ' . (string) $args['amount'] . ' (' . $args['method'] . ')'),
                        array('field' => 'شماره پیگیری', 'before' => '—', 'after' => isset($args['reference']) ? (string) $args['reference'] : '—'),
                    ),
                    'warnings' => array('این عملیات مالی است و سابقهٔ پرداخت ثبت می‌کند.'),
                );
            },
            'execute' => function ($args, $ctx) {
                $data = array(
                    'member_id' => (int) $args['member_id'],
                    'amount' => (string) $args['amount'],
                    'method' => $args['method'],
                );
                if (!empty($args['membership_id'])) { $data['membership_id'] = (int) $args['membership_id']; }
                if (isset($args['reference'])) { $data['reference'] = $args['reference']; }
                if (isset($args['note'])) { $data['note'] = $args['note']; }
                if (!isset($data['membership_id'])) { $data['membership_id'] = 0; }
                $res = WSM_Club::record_payment($data);
                if (is_wp_error($res)) { return $res; }
                $row = is_array($res) ? $res : (array) $res;
                return array('payment_id' => isset($row['id']) ? (int) $row['id'] : 0, 'member_id' => (int) $args['member_id'], 'amount' => (string) $args['amount'], 'method' => $args['method'], 'message' => 'پرداخت ثبت شد.');
            },
            'verify' => function ($args, $result, $ctx) {
                $listed = WSM_Club::list_payments(array('member_id' => (int) $args['member_id'], 'per_page' => 5));
                if (is_wp_error($listed)) { return array('ok' => false, 'message' => 'بازخوانی پرداخت‌ها انجام نشد.'); }
                $ok = false;
                foreach ((array) (isset($listed['items']) ? $listed['items'] : array()) as $row) {
                    if (!is_array($row)) { continue; }
                    if (!empty($result['payment_id']) && (int) (isset($row['id']) ? $row['id'] : 0) === (int) $result['payment_id']) { $ok = true; break; }
                    if (isset($row['amount']) && abs((float) $row['amount'] - (float) $args['amount']) < 0.01 && (string) (isset($row['method']) ? $row['method'] : '') === (string) $args['method']) { $ok = true; break; }
                }
                return array('ok' => $ok, 'message' => $ok ? 'پرداخت از سرور بازخوانی و تأیید شد.' : 'پرداخت در بازخوانی پیدا نشد.');
            },
        );

        $t['products.create'] = array(
            'title' => 'ثبت کالای جدید',
            'description' => 'Create a simple product using the real WooCommerce product service. Rejects duplicate SKU/barcode through the product service.',
            'input' => self::schema(array(
                'name' => self::str('Product name.', 255),
                'sku' => self::str('SKU (optional, must be unique).', 100),
                'barcode' => self::str('Barcode (optional).', 100),
                'price' => self::num(0, 100000000000, 'Sale price in store currency.'),
                'purchase_cost' => self::num(0, 100000000000, 'Purchase cost.'),
                'stock_quantity' => self::int(0, 1000000000, 'Initial stock quantity.'),
                'status' => self::enum(array('publish', 'draft'), 'Product status.'),
                'description' => self::str('Description.', 2000),
            ), array('name', 'price')),
            'permission' => array('products.create'),
            'risk' => self::RISK_MUTATING,
            'confirm' => true,
            'redact' => array(),
            'preview' => function ($args, $ctx) {
                $changes = array(
                    array('field' => 'نام کالا', 'before' => '—', 'after' => $args['name']),
                    array('field' => 'قیمت', 'before' => '—', 'after' => (string) $args['price']),
                );
                if (isset($args['sku'])) { $changes[] = array('field' => 'SKU', 'before' => '—', 'after' => (string) $args['sku']); }
                if (isset($args['barcode'])) { $changes[] = array('field' => 'بارکد', 'before' => '—', 'after' => (string) $args['barcode']); }
                if (isset($args['stock_quantity'])) { $changes[] = array('field' => 'موجودی', 'before' => '—', 'after' => (string) $args['stock_quantity']); }
                return array('title' => 'ثبت کالای جدید', 'summary' => 'کالای «' . $args['name'] . '» ثبت می‌شود.', 'changes' => $changes, 'warnings' => array());
            },
            'execute' => function ($args, $ctx) {
                $data = array('name' => $args['name'], 'price' => (string) $args['price'], 'status' => isset($args['status']) ? $args['status'] : 'publish');
                foreach (array('sku', 'barcode', 'purchase_cost', 'description') as $key) { if (array_key_exists($key, $args)) { $data[$key] = $args[$key]; } }
                if (isset($args['stock_quantity'])) { $data['stock_quantity'] = (int) $args['stock_quantity']; $data['manage_stock'] = true; }
                $res = WSM_Products::create($data);
                if (is_wp_error($res)) { return $res; }
                $row = is_array($res) ? $res : (array) $res;
                return array('product_id' => isset($row['id']) ? (int) $row['id'] : 0, 'name' => isset($row['name']) ? (string) $row['name'] : $args['name'], 'sku' => isset($row['sku']) ? (string) $row['sku'] : (isset($args['sku']) ? $args['sku'] : ''), 'message' => 'کالا ثبت شد.');
            },
            'verify' => function ($args, $result, $ctx) {
                if (empty($result['product_id'])) { return array('ok' => false, 'message' => 'شناسهٔ کالای جدید خوانده نشد.'); }
                $p = WSM_Products::get((int) $result['product_id']);
                if (is_wp_error($p) || !$p) { return array('ok' => false, 'message' => 'کالای جدید در بازخوانی پیدا نشد.'); }
                $p = is_array($p) ? $p : (array) $p;
                $ok = isset($p['name']) && (string) $p['name'] === (string) $args['name'];
                return array('ok' => $ok, 'message' => $ok ? 'کالای جدید از سرور بازخوانی و تأیید شد.' : 'نام کالای بازخوانی‌شده مطابقت ندارد.');
            },
        );

        $t['products.update'] = array(
            'title' => 'ویرایش کالا',
            'description' => 'Update product fields (name, price, purchase_cost, sku, barcode, low_stock_amount, description) via the real product service.',
            'input' => self::schema(array(
                'product_id' => self::int(1, 999999999),
                'name' => self::str('Product name.', 255),
                'price' => self::num(0, 100000000000, 'Price.'),
                'purchase_cost' => self::num(0, 100000000000, 'Purchase cost.'),
                'sku' => self::str('SKU (unique).', 100),
                'barcode' => self::str('Barcode.', 100),
                'low_stock_amount' => self::int(0, 1000000000, 'Low stock threshold.'),
                'description' => self::str('Description.', 2000),
            ), array('product_id')),
            'permission' => array('products.edit'),
            'risk' => self::RISK_MUTATING,
            'confirm' => true,
            'redact' => array(),
            'preview' => function ($args, $ctx) {
                $p = WSM_Products::get((int) $args['product_id']);
                if (is_wp_error($p)) { return $p; }
                $p = is_array($p) ? $p : (array) $p;
                $labels = array('name' => 'نام', 'price' => 'قیمت', 'purchase_cost' => 'بهای خرید', 'sku' => 'SKU', 'barcode' => 'بارکد', 'low_stock_amount' => 'حد هشدار موجودی', 'description' => 'توضیحات');
                $changes = array();
                foreach ($labels as $key => $label) {
                    if (!array_key_exists($key, $args)) { continue; }
                    $changes[] = array('field' => $label, 'before' => isset($p[$key]) ? (string) $p[$key] : '', 'after' => (string) $args[$key]);
                }
                if (!$changes) { return new WP_Error('wsm_ai_nothing_to_update', 'فیلدی برای ویرایش مشخص نشده است.', array('status' => 400)); }
                return array('title' => 'ویرایش کالا', 'summary' => 'کالای «' . (isset($p['name']) ? (string) $p['name'] : '') . '» ویرایش می‌شود.', 'changes' => $changes, 'warnings' => array());
            },
            'execute' => function ($args, $ctx) {
                $id = (int) $args['product_id'];
                $data = array();
                foreach (array('name', 'price', 'purchase_cost', 'sku', 'barcode', 'low_stock_amount', 'description') as $key) {
                    if (array_key_exists($key, $args)) { $data[$key] = $args[$key]; }
                }
                $res = WSM_Products::update($id, $data);
                if (is_wp_error($res)) { return $res; }
                return array('product_id' => $id, 'updated_fields' => array_keys($data), 'message' => 'کالا ویرایش شد.');
            },
            'verify' => function ($args, $result, $ctx) {
                $p = WSM_Products::get((int) $args['product_id']);
                if (is_wp_error($p) || !$p) { return array('ok' => false, 'message' => 'بازخوانی کالا انجام نشد.'); }
                $p = is_array($p) ? $p : (array) $p;
                if (isset($args['name']) && isset($p['name']) && (string) $p['name'] !== (string) $args['name']) { return array('ok' => false, 'message' => 'نام ذخیره‌شده مطابقت ندارد.'); }
                return array('ok' => true, 'message' => 'ویرایش کالا از سرور بازخوانی شد.');
            },
        );

        $t['products.stock_adjust'] = array(
            'title' => 'اصلاح موجودی کالا',
            'description' => 'Set or adjust product stock quantity via WooCommerce product API with an audit reason. quantity is the new absolute stock (integer >= 0).',
            'input' => self::schema(array(
                'product_id' => self::int(1, 999999999),
                'quantity' => self::int(0, 1000000000, 'New absolute stock quantity.'),
                'reason' => self::str('Reason for the adjustment (required).', 200),
            ), array('product_id', 'quantity', 'reason')),
            'permission' => array('products.stock.edit', 'products.edit'),
            'risk' => self::RISK_MUTATING,
            'confirm' => true,
            'redact' => array(),
            'preview' => function ($args, $ctx) {
                $p = WSM_Products::get((int) $args['product_id']);
                if (is_wp_error($p)) { return $p; }
                $p = is_array($p) ? $p : (array) $p;
                return array(
                    'title' => 'اصلاح موجودی',
                    'summary' => 'موجودی «' . (isset($p['name']) ? (string) $p['name'] : '') . '» از ' . (isset($p['stock_quantity']) ? (string) $p['stock_quantity'] : '—') . ' به ' . (string) $args['quantity'] . ' تغییر می‌کند.',
                    'changes' => array(
                        array('field' => 'موجودی', 'before' => isset($p['stock_quantity']) ? (string) $p['stock_quantity'] : '—', 'after' => (string) $args['quantity']),
                        array('field' => 'دلیل', 'before' => '—', 'after' => $args['reason']),
                    ),
                    'warnings' => array(),
                );
            },
            'execute' => function ($args, $ctx) {
                $res = WSM_Products::update((int) $args['product_id'], array('manage_stock' => true, 'stock_quantity' => (int) $args['quantity']));
                if (is_wp_error($res)) { return $res; }
                if (class_exists('WSM_Activity_Log')) {
                    WSM_Activity_Log::log('stock_adjust', 'product', (int) $args['product_id'], 'اصلاح موجودی با دستیار', array('quantity' => isset($res['stock_quantity']) ? $res['stock_quantity'] : null), array('quantity' => (int) $args['quantity'], 'reason' => $args['reason']), 'success');
                }
                return array('product_id' => (int) $args['product_id'], 'quantity' => (int) $args['quantity'], 'reason' => $args['reason'], 'message' => 'موجودی ثبت شد.');
            },
            'verify' => function ($args, $result, $ctx) {
                $p = WSM_Products::get((int) $args['product_id']);
                if (is_wp_error($p) || !$p) { return array('ok' => false, 'message' => 'بازخوانی کالا انجام نشد.'); }
                $p = is_array($p) ? $p : (array) $p;
                $ok = isset($p['stock_quantity']) && (int) $p['stock_quantity'] === (int) $args['quantity'];
                return array('ok' => $ok, 'message' => $ok ? 'موجودی از سرور بازخوانی شد.' : 'موجودی بازخوانی‌شده مطابقت ندارد.');
            },
        );

        $t['orders.create'] = array(
            'title' => 'ثبت فروش حضوری',
            'description' => 'Create an in-person sale (POS order) from product ids and quantities. Totals are computed on the server. Requires confirmation as a financial operation.',
            'input' => self::schema(array(
                'items' => array('type' => 'array', 'description' => 'Items to sell.', 'minItems' => 1, 'maxItems' => 50, 'items' => array('type' => 'object', 'properties' => array('product_id' => array('type' => 'integer'), 'quantity' => array('type' => 'integer')), 'required' => array('product_id', 'quantity'), 'additionalProperties' => false)),
                'payment_type' => self::enum(array('cash', 'card', 'pos', 'online', 'other'), 'Payment type.'),
                'customer_id' => self::int(0, 999999999, 'Optional customer id.'),
                'note' => self::str('Optional order note.', 300),
            ), array('items', 'payment_type')),
            'permission' => array('orders.create', 'club.pos.create'),
            'risk' => self::RISK_HIGH,
            'confirm' => true,
            'redact' => array(),
            'preview' => function ($args, $ctx) {
                $changes = array();
                $total = 0.0;
                foreach ($args['items'] as $it) {
                    $p = WSM_Products::get((int) $it['product_id']);
                    $name = (is_wp_error($p) || !$p) ? ('#' . (int) $it['product_id']) : (isset($p['name']) ? (string) $p['name'] : ('#' . (int) $it['product_id']));
                    $price = (is_wp_error($p) || !$p) ? 0.0 : (float) (isset($p['price']) ? $p['price'] : 0);
                    $total += $price * (int) $it['quantity'];
                    $changes[] = array('field' => 'قلم کالا', 'before' => '—', 'after' => $name . ' × ' . (int) $it['quantity']);
                }
                $changes[] = array('field' => 'روش پرداخت', 'before' => '—', 'after' => (string) $args['payment_type']);
                $changes[] = array('field' => 'جمع تقریبی (محاسبهٔ نهایی سمت سرور)', 'before' => '—', 'after' => (string) $total);
                return array('title' => 'ثبت فروش حضوری', 'summary' => 'فروش با ' . count($args['items']) . ' قلم کالا ثبت می‌شود.', 'changes' => $changes, 'warnings' => array('مبلغ نهایی و موجودی در سرور محاسبه و کنترل می‌شود.'));
            },
            'execute' => function ($args, $ctx) {
                $items = array();
                foreach ($args['items'] as $it) {
                    $items[] = array('product_id' => (int) $it['product_id'], 'quantity' => (int) $it['quantity']);
                }
                $data = array('items' => $items, 'payment_type' => $args['payment_type'], 'sale_uuid' => $ctx['idempotency_key']);
                if (!empty($args['customer_id'])) { $data['customer_id'] = (int) $args['customer_id']; }
                if (isset($args['note'])) { $data['note'] = $args['note']; }
                $res = WSM_Orders::create_manual($data);
                if (is_wp_error($res)) { return $res; }
                $row = is_array($res) ? $res : (array) $res;
                return array('order_id' => isset($row['id']) ? (int) $row['id'] : 0, 'total' => isset($row['total']) ? (string) $row['total'] : '', 'status' => isset($row['status']) ? (string) $row['status'] : '', 'message' => 'فروش ثبت شد.');
            },
            'verify' => function ($args, $result, $ctx) {
                if (empty($result['order_id'])) { return array('ok' => false, 'message' => 'شناسهٔ سفارش خوانده نشد.'); }
                $o = WSM_Orders::get((int) $result['order_id']);
                if (is_wp_error($o) || !$o) { return array('ok' => false, 'message' => 'سفارش در بازخوانی پیدا نشد.'); }
                return array('ok' => true, 'message' => 'سفارش از سرور بازخوانی شد.');
            },
        );

        $t['orders.status'] = array(
            'title' => 'تغییر وضعیت سفارش',
            'description' => 'Change order status through the allowed lifecycle transitions.',
            'input' => self::schema(array(
                'order_id' => self::int(1, 999999999),
                'status' => self::str('Target status key (e.g. processing, completed, cancelled).', 30),
                'note' => self::str('Optional note.', 300),
            ), array('order_id', 'status')),
            'permission' => array('orders.change_status', 'orders.edit', 'orders.manage'),
            'risk' => self::RISK_MUTATING,
            'confirm' => true,
            'redact' => array(),
            'preview' => function ($args, $ctx) {
                $o = WSM_Orders::get((int) $args['order_id']);
                if (is_wp_error($o)) { return $o; }
                $o = is_array($o) ? $o : (array) $o;
                return array(
                    'title' => 'تغییر وضعیت سفارش',
                    'summary' => 'وضعیت سفارش ' . (int) $args['order_id'] . ' تغییر می‌کند.',
                    'changes' => array(array('field' => 'وضعیت', 'before' => isset($o['status']) ? (string) $o['status'] : '', 'after' => (string) $args['status'])),
                    'warnings' => array(),
                );
            },
            'execute' => function ($args, $ctx) {
                $res = WSM_Orders::set_status((int) $args['order_id'], $args['status'], isset($args['note']) ? $args['note'] : '');
                if (is_wp_error($res)) { return $res; }
                return array('order_id' => (int) $args['order_id'], 'status' => $args['status'], 'message' => 'وضعیت سفارش تغییر کرد.');
            },
            'verify' => function ($args, $result, $ctx) {
                $o = WSM_Orders::get((int) $args['order_id']);
                if (is_wp_error($o) || !$o) { return array('ok' => false, 'message' => 'بازخوانی سفارش انجام نشد.'); }
                $o = is_array($o) ? $o : (array) $o;
                $ok = isset($o['status']) && (string) $o['status'] === (string) $args['status'];
                return array('ok' => $ok, 'message' => $ok ? 'وضعیت سفارش از سرور بازخوانی شد.' : 'وضعیت بازخوانی‌شده مطابقت ندارد.');
            },
        );

        $t['orders.refund'] = array(
            'title' => 'بازپرداخت سفارش',
            'description' => 'Refund an order. High risk financial operation: requires reason and fresh confirmation. Never run automatically.',
            'input' => self::schema(array(
                'order_id' => self::int(1, 999999999),
                'amount' => self::num(0, 100000000000, 'Refund amount; omit for the plugin refund flow.'),
                'reason' => self::str('Reason for refund (required).', 300),
            ), array('order_id', 'reason')),
            'permission' => array('orders.refund', 'club.pos.refund', 'club.finance.manage'),
            'risk' => self::RISK_HIGH,
            'confirm' => true,
            'redact' => array(),
            'preview' => function ($args, $ctx) {
                $o = WSM_Orders::get((int) $args['order_id']);
                if (is_wp_error($o)) { return $o; }
                $o = is_array($o) ? $o : (array) $o;
                return array(
                    'title' => 'بازپرداخت سفارش',
                    'summary' => 'بازپرداخت سفارش ' . (int) $args['order_id'] . ' انجام می‌شود.',
                    'changes' => array(
                        array('field' => 'مبلغ سفارش', 'before' => isset($o['total']) ? (string) $o['total'] : '', 'after' => isset($args['amount']) ? (string) $args['amount'] : 'طبق رویهٔ بازپرداخت افزونه'),
                        array('field' => 'دلیل', 'before' => '—', 'after' => $args['reason']),
                    ),
                    'warnings' => array('بازپرداخت ممکن است موجودی و حساب مالی را تغییر دهد.'),
                );
            },
            'execute' => function ($args, $ctx) {
                $data = array('reason' => $args['reason']);
                if (isset($args['amount'])) { $data['amount'] = (string) $args['amount']; }
                $res = WSM_Club_Operations::refund_order((int) $args['order_id'], $data);
                if (is_wp_error($res)) { return $res; }
                return array('order_id' => (int) $args['order_id'], 'refund' => is_array($res) ? $res : array('ok' => true), 'message' => 'بازپرداخت ثبت شد.');
            },
        );

        $t['invoices.create_from_order'] = array(
            'title' => 'ساخت فاکتور برای سفارش',
            'description' => 'Create an invoice from an existing order using the invoice rules.',
            'input' => self::schema(array('order_id' => self::int(1, 999999999)), array('order_id')),
            'permission' => array('invoices.create'),
            'risk' => self::RISK_MUTATING,
            'confirm' => true,
            'redact' => array(),
            'preview' => function ($args, $ctx) {
                $o = WSM_Orders::get((int) $args['order_id']);
                if (is_wp_error($o)) { return $o; }
                $o = is_array($o) ? $o : (array) $o;
                return array(
                    'title' => 'ساخت فاکتور',
                    'summary' => 'برای سفارش ' . (int) $args['order_id'] . ' فاکتور ساخته می‌شود.',
                    'changes' => array(array('field' => 'فاکتور سفارش', 'before' => '—', 'after' => 'فاکتور جدید برای سفارش ' . (int) $args['order_id'] . ' (مبلغ ' . (isset($o['total']) ? (string) $o['total'] : '—') . ')')),
                    'warnings' => array(),
                );
            },
            'execute' => function ($args, $ctx) {
                $res = WSM_Invoices::create_from_order((int) $args['order_id']);
                if (is_wp_error($res)) { return $res; }
                $row = is_array($res) ? $res : (array) $res;
                return array('invoice_id' => isset($row['id']) ? (int) $row['id'] : 0, 'order_id' => (int) $args['order_id'], 'message' => 'فاکتور ساخته شد.');
            },
        );

        $t['invoices.send'] = array(
            'title' => 'ارسال فاکتور به ایمیل ثبت‌شده',
            'description' => 'Email an invoice to the customer billing email stored on the order/invoice. Never sends to an unverified or ambiguous address; the stored address is shown in preview and must be confirmed.',
            'input' => self::schema(array(
                'invoice_id' => self::int(1, 999999999),
                'order_id' => self::int(1, 999999999, 'Use when invoice_id is unknown; the linked invoice is resolved on the server.'),
            ), array()),
            'permission' => array('invoices.view', 'invoices.print', 'invoices.send'),
            'risk' => self::RISK_HIGH,
            'confirm' => true,
            'redact' => array(),
            'preview' => function ($args, $ctx) {
                $target = self::resolve_invoice_email($args);
                if (is_wp_error($target)) { return $target; }
                return array(
                    'title' => 'ارسال فاکتور به ایمیل',
                    'summary' => 'فاکتور ' . $target['invoice_id'] . ' برای سفارش ' . $target['order_id'] . ' به ایمیل ثبت‌شده ارسال می‌شود.',
                    'changes' => array(
                        array('field' => 'گیرنده', 'before' => '—', 'after' => self::mask_email($target['email'])),
                        array('field' => 'فایل', 'before' => '—', 'after' => 'فاکتور ' . $target['invoice_id'] . ' (HTML)'),
                    ),
                    'warnings' => array('ارسال ایمیل واقعی انجام می‌شود و در گزارش audit ثبت خواهد شد.'),
                );
            },
            'execute' => function ($args, $ctx) {
                $target = self::resolve_invoice_email($args);
                if (is_wp_error($target)) { return $target; }
                $html = WSM_Invoices::render_html($target['invoice_id']);
                if (is_wp_error($html)) { return $html; }
                $subject = 'فاکتور شمارهٔ ' . $target['invoice_id'];
                $sent = wp_mail($target['email'], $subject, (string) $html, array('Content-Type: text/html; charset=UTF-8'));
                if (!$sent) { return new WP_Error('wsm_ai_mail_failed', 'ارسال ایمیل توسط سرویس ایمیل تأیید نشد.', array('status' => 502)); }
                return array('invoice_id' => $target['invoice_id'], 'order_id' => $target['order_id'], 'recipient' => self::mask_email($target['email']), 'message' => 'ایمیل فاکتور به سرویس ارسال تحویل شد.');
            },
            'verify' => function ($args, $result, $ctx) {
                return array('ok' => true, 'message' => 'ارسال به سرویس ایمیل تحویل شد؛ تحویل نهایی به صندوق گیرنده باید در گزارش ایمیل سرور بررسی شود.');
            },
        );

        $t['sms.send'] = array(
            'title' => 'ارسال پیامک تکی',
            'description' => 'Send one SMS to an explicit phone number using the official SMS service. Shows recipient and text before confirmation.',
            'input' => self::schema(array(
                'phone' => self::str('Recipient mobile number.', 20),
                'message' => self::str('Message text (max 500 chars).', 500),
            ), array('phone', 'message')),
            'permission' => array('club.sms.send', 'club.sms.manage'),
            'risk' => self::RISK_MUTATING,
            'confirm' => true,
            'redact' => array('phone'),
            'preview' => function ($args, $ctx) {
                return array(
                    'title' => 'ارسال پیامک تکی',
                    'summary' => 'یک پیامک به شمارهٔ ' . self::mask_phone($args['phone']) . ' ارسال می‌شود.',
                    'changes' => array(
                        array('field' => 'گیرنده', 'before' => '—', 'after' => self::mask_phone($args['phone'])),
                        array('field' => 'متن پیامک', 'before' => '—', 'after' => (string) $args['message']),
                    ),
                    'warnings' => array('ارسال واقعی پیامک انجام می‌شود و هزینه/اعتبار پیامک ممکن است مصرف شود.'),
                );
            },
            'execute' => function ($args, $ctx) {
                $res = WSM_Club_Operations::send_sms(array('phone' => $args['phone'], 'message' => $args['message'], 'event' => 'single', 'consent_confirmed' => true));
                if (is_wp_error($res)) { return $res; }
                return array('phone' => self::mask_phone($args['phone']), 'result' => is_array($res) ? array_intersect_key($res, array_flip(array('id', 'status', 'sent', 'count', 'delivery', 'message'))) : array('ok' => true), 'message' => 'درخواست ارسال پیامک به سرویس داده شد.');
            },
        );

        $t['sms.bulk'] = array(
            'title' => 'ارسال پیامک گروهی',
            'description' => 'Send an SMS to a list of member ids. HIGH RISK: requires preview, recipient count and fresh explicit confirmation with reason. Members without valid phone/consent are skipped by the SMS service.',
            'input' => self::schema(array(
                'member_ids' => array('type' => 'array', 'minItems' => 1, 'maxItems' => 200, 'items' => array('type' => 'integer'), 'description' => 'Member ids from members.search / members.expiring.'),
                'message' => self::str('Message text (max 500 chars).', 500),
                'reason' => self::str('Reason for bulk send (required).', 300),
            ), array('member_ids', 'message', 'reason')),
            'permission' => array('club.sms.bulk_send', 'club.sms.manage'),
            'risk' => self::RISK_HIGH,
            'confirm' => true,
            'redact' => array(),
            'preview' => function ($args, $ctx) {
                return array(
                    'title' => 'ارسال پیامک گروهی',
                    'summary' => 'پیامک به ' . count($args['member_ids']) . ' عضو انتخاب‌شده ارسال می‌شود.',
                    'changes' => array(
                        array('field' => 'تعداد گیرندگان', 'before' => '—', 'after' => (string) count($args['member_ids'])),
                        array('field' => 'شناسهٔ اعضا', 'before' => '—', 'after' => implode('، ', array_slice(array_map('intval', $args['member_ids']), 0, 30))),
                        array('field' => 'متن پیامک', 'before' => '—', 'after' => (string) $args['message']),
                        array('field' => 'دلیل', 'before' => '—', 'after' => $args['reason']),
                    ),
                    'warnings' => array('ارسال گروهی واقعی است؛ فقط پس از بررسی فهرست گیرندگان تأیید کنید.'),
                );
            },
            'execute' => function ($args, $ctx) {
                $ids = array_values(array_unique(array_filter(array_map('intval', $args['member_ids']))));
                $res = WSM_Club_Operations::send_sms(array('member_ids' => $ids, 'message' => $args['message'], 'event' => 'announcement'));
                if (is_wp_error($res)) { return $res; }
                $row = is_array($res) ? $res : array();
                return array('recipient_count' => count($ids), 'result' => array_intersect_key($row, array_flip(array('id', 'status', 'sent', 'count', 'delivery', 'message', 'skipped', 'sent_count', 'failed_count'))), 'message' => 'درخواست ارسال گروهی به سرویس پیامک داده شد.');
            },
        );

        $t['settings.update'] = array(
            'title' => 'تغییر تنظیمات غیرحساس باشگاه',
            'description' => 'Update only non-sensitive club settings from an allowlist (e.g. attendance_start_time, late_grace_minutes, max_debt, sound_on_entry). Secret, security, payment, SMS provider and endpoint settings are rejected and need the settings screen with separate permission.',
            'input' => self::schema(array(
                'changes' => array('type' => 'object', 'description' => 'Key/value map of allowed setting keys.', 'additionalProperties' => false, 'properties' => array(
                    'attendance_start_time' => array('type' => 'string', 'maxLength' => 5),
                    'late_grace_minutes' => array('type' => 'integer', 'minimum' => 0, 'maximum' => 240),
                    'max_debt' => array('type' => 'number', 'minimum' => 0, 'maximum' => 100000000000),
                    'sound_on_entry' => array('type' => 'boolean'),
                    'capture_card_on_entry' => array('type' => 'boolean'),
                    'card_display_ms' => array('type' => 'integer', 'minimum' => 200, 'maximum' => 60000),
                    'pos_quick_access_limit' => array('type' => 'integer', 'minimum' => 0, 'maximum' => 100),
                    'debt_reminder_after_days' => array('type' => 'integer', 'minimum' => 0, 'maximum' => 365),
                )),
            ), array('changes')),
            'permission' => array('club.settings.manage'),
            'risk' => self::RISK_HIGH,
            'confirm' => true,
            'redact' => array(),
            'preview' => function ($args, $ctx) {
                $current = WSM_Club_Operations::public_settings();
                $current = is_array($current) ? $current : array();
                $changes = array();
                foreach ($args['changes'] as $key => $value) {
                    if (!self::is_safe_setting_key($key)) { return new WP_Error('wsm_ai_setting_forbidden', 'تغییر این تنظیم از دستیار مجاز نیست: ' . $key, array('status' => 403)); }
                    $before = isset($current[$key]) ? (is_scalar($current[$key]) ? (string) $current[$key] : json_encode($current[$key])) : '';
                    $changes[] = array('field' => $key, 'before' => $before, 'after' => is_scalar($value) ? (string) $value : json_encode($value));
                }
                return array('title' => 'تغییر تنظیمات باشگاه', 'summary' => 'تعداد ' . count($changes) . ' تنظیم غیرحساس تغییر می‌کند.', 'changes' => $changes, 'warnings' => array());
            },
            'execute' => function ($args, $ctx) {
                $safe = array();
                foreach ($args['changes'] as $key => $value) {
                    if (!self::is_safe_setting_key($key)) { return new WP_Error('wsm_ai_setting_forbidden', 'تغییر این تنظیم از دستیار مجاز نیست: ' . $key, array('status' => 403)); }
                    $safe[$key] = $value;
                }
                $res = WSM_Club_Operations::update_settings($safe);
                if (is_wp_error($res)) { return $res; }
                return array('updated' => array_keys($safe), 'message' => 'تنظیمات به‌روزرسانی شد.');
            },
            'verify' => function ($args, $result, $ctx) {
                $current = WSM_Club_Operations::public_settings();
                if (!is_array($current)) { return array('ok' => false, 'message' => 'بازخوانی تنظیمات انجام نشد.'); }
                foreach ($args['changes'] as $key => $value) {
                    if (!array_key_exists($key, $current)) { continue; }
                    if (is_bool($value)) { $want = $value ? 1 : 0; if ((int) $current[$key] !== $want) { return array('ok' => false, 'message' => 'تنظیم ' . $key . ' مطابقت ندارد.'); } }
                    elseif (is_numeric($value) && is_numeric($current[$key])) { if (abs((float) $current[$key] - (float) $value) > 0.0001) { return array('ok' => false, 'message' => 'تنظیم ' . $key . ' مطابقت ندارد.'); } }
                    elseif ((string) $current[$key] !== (string) $value) { return array('ok' => false, 'message' => 'تنظیم ' . $key . ' مطابقت ندارد.'); }
                }
                return array('ok' => true, 'message' => 'تنظیمات از سرور بازخوانی شد.');
            },
        );

        $t['payroll.mark_paid'] = array(
            'title' => 'ثبت پرداخت حقوق کارمند',
            'description' => 'Mark a finalized monthly payroll row as paid. High risk financial operation; requires the month, staff id, and fresh confirmation.',
            'input' => self::schema(array(
                'month' => self::str('Month YYYY-MM.', 7),
                'staff_id' => self::int(1, 999999999),
                'payment_note' => self::str('Payment note.', 255),
            ), array('month', 'staff_id')),
            'permission' => array('club.payroll.mark_paid', 'club.payroll.manage', 'club.staff.manage'),
            'risk' => self::RISK_HIGH,
            'confirm' => true,
            'redact' => array(),
            'preview' => function ($args, $ctx) {
                if (!preg_match('/^\d{4}-\d{2}$/', $args['month'])) { return new WP_Error('wsm_ai_invalid_month', 'ماه باید به شکل YYYY-MM باشد.', array('status' => 400)); }
                return array(
                    'title' => 'ثبت پرداخت حقوق',
                    'summary' => 'پرداخت فیش حقوق کارمند ' . (int) $args['staff_id'] . ' برای ماه ' . $args['month'] . ' ثبت می‌شود.',
                    'changes' => array(
                        array('field' => 'وضعیت فیش', 'before' => 'نهایی', 'after' => 'پرداخت‌شده'),
                        array('field' => 'یادداشت', 'before' => '—', 'after' => isset($args['payment_note']) ? (string) $args['payment_note'] : '—'),
                    ),
                    'warnings' => array('فیش باید قبلاً محاسبه و نهایی شده باشد.'),
                );
            },
            'execute' => function ($args, $ctx) {
                if (!class_exists('WSM_Staff_Payroll')) { return new WP_Error('wsm_ai_unavailable', 'ماژول حقوق کارمندان فعال نیست.', array('status' => 503)); }
                $body = array('month' => $args['month'], 'staff_id' => (int) $args['staff_id']);
                if (isset($args['payment_note'])) { $body['payment_note'] = $args['payment_note']; }
                $req = WSM_AI_Assistant::synthetic_request('POST', '/staff-payroll/paid', array(), $body);
                $res = WSM_Staff_Payroll::paid_rest($req);
                if (is_wp_error($res)) { return $res; }
                return array('month' => $args['month'], 'staff_id' => (int) $args['staff_id'], 'message' => is_array($res) && isset($res['notice']) ? (string) $res['notice'] : 'پرداخت حقوق ثبت شد.');
            },
        );

        $t['users.set_assistant_access'] = array(
            'title' => 'مدیریت دسترسی کارمند به دستیار',
            'description' => 'Grant or revoke a WordPress user\'s access to the assistant and choose exactly which tools that user may run. High risk security operation, admin only.',
            'input' => self::schema(array(
                'user_id' => self::int(1, 999999999),
                'enabled' => self::bool('Whether the assistant is enabled for this user.'),
                'all_tools' => self::bool('True grants every tool the user is otherwise permitted to use; false uses the tools list.'),
                'tools' => array('type' => 'array', 'maxItems' => 200, 'items' => array('type' => 'string', 'maxLength' => 80), 'description' => 'Allowed tool names when all_tools is false.'),
            ), array('user_id', 'enabled')),
            'permission' => array('users.super_admin.assign'),
            'risk' => self::RISK_HIGH,
            'confirm' => true,
            'redact' => array(),
            'admin_only' => true,
            'preview' => function ($args, $ctx) {
                $user = get_userdata((int) $args['user_id']);
                if (!$user) { return new WP_Error('wsm_ai_user_missing', 'کاربر پیدا نشد.', array('status' => 404)); }
                $record = WSM_AI_Assistant::access_record((int) $args['user_id']);
                $before = $record ? ('فعال: ' . ($record['enabled'] ? 'بله' : 'خیر') . ' / ابزارها: ' . ($record['all_tools'] ? 'همه' : implode('، ', $record['tools']))) : 'بدون دسترسی';
                $after = ($args['enabled'] ? 'فعال' : 'غیرفعال') . ($args['enabled'] ? ' / ابزارها: ' . (!empty($args['all_tools']) ? 'همه' : implode('، ', isset($args['tools']) ? $args['tools'] : array())) : '');
                return array(
                    'title' => 'تغییر دسترسی دستیار برای کارمند',
                    'summary' => 'دسترسی «' . (isset($user->display_name) ? (string) $user->display_name : ('#' . (int) $args['user_id'])) . '» به دستیار تغییر می‌کند.',
                    'changes' => array(array('field' => 'دسترسی', 'before' => $before, 'after' => $after)),
                    'warnings' => array('کاربر فقط ابزارهای انتخاب‌شده را می‌بیند و می‌تواند اجرا کند؛ مجوزهای پایهٔ افزونه همچنان جداگانه بررسی می‌شوند.'),
                );
            },
            'execute' => function ($args, $ctx) {
                $res = WSM_AI_Assistant::save_access((int) $args['user_id'], (bool) $args['enabled'], !empty($args['all_tools']), isset($args['tools']) ? (array) $args['tools'] : array(), (int) $ctx['user_id']);
                if (is_wp_error($res)) { return $res; }
                return array('user_id' => (int) $args['user_id'], 'access' => $res, 'message' => 'دسترسی دستیار ذخیره شد.');
            },
            'verify' => function ($args, $result, $ctx) {
                $record = WSM_AI_Assistant::access_record((int) $args['user_id'], true);
                if (!$record) { return array('ok' => false, 'message' => 'دسترسی ذخیره‌شده بازخوانی نشد.'); }
                $ok = (bool) $record['enabled'] === (bool) $args['enabled'];
                return array('ok' => $ok, 'message' => $ok ? 'دسترسی دستیار از سرور بازخوانی شد.' : 'دسترسی بازخوانی‌شده مطابقت ندارد.');
            },
        );

        $t['users.set_permissions'] = array(
            'title' => 'تغییر نقش و مجوزهای کاربر',
            'description' => 'Change a WordPress user\'s app permission preset and/or explicit permissions. High risk security operation, requires separate permission and explicit confirmation. Cannot change your own account and cannot grant permissions you do not hold.',
            'input' => self::schema(array(
                'user_id' => self::int(1, 999999999),
                'preset' => self::str('Preset key: super_admin, store_manager, cashier, reception, registration, finance, buffet_seller or custom.', 40),
                'permissions' => array('type' => 'array', 'maxItems' => 300, 'items' => array('type' => 'string', 'maxLength' => 80), 'description' => 'Explicit permission keys (only for preset=custom or to override).'),
                'reason' => self::str('Reason (required).', 300),
            ), array('user_id', 'reason')),
            'permission' => array('users.manage', 'club.users.manage'),
            'risk' => self::RISK_HIGH,
            'confirm' => true,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                $target = (int) $args['user_id'];
                if ($target === (int) $ctx['user_id']) { return new WP_Error('wsm_ai_self_permission_denied', 'دستیار نمی‌تواند مجوزهای حساب خودش را تغییر دهد.', array('status' => 403)); }
                if (!get_userdata($target)) { return new WP_Error('wsm_ai_user_missing', 'کاربر پیدا نشد.', array('status' => 404)); }
                $preset = isset($args['preset']) && $args['preset'] !== '' ? sanitize_key((string) $args['preset']) : 'custom';
                if (!array_key_exists('preset', $args) && !isset($args['permissions'])) { return new WP_Error('wsm_ai_nothing_to_update', 'نقش یا فهرست مجوزها مشخص نشده است.', array('status' => 400)); }
                $presets = WSM_Permissions::presets();
                if (!isset($presets[$preset])) { return new WP_Error('wsm_ai_preset_invalid', 'نقش انتخاب‌شده معتبر نیست.', array('status' => 400)); }
                $permissions = isset($args['permissions']) ? array_values(array_unique(array_map('strval', (array) $args['permissions']))) : $presets[$preset]['permissions'];
                if ($preset === 'super_admin' && !WSM_AI_Assistant::user_is_admin((int) $ctx['user_id'])) {
                    return new WP_Error('wsm_ai_super_admin_denied', 'فقط مدیر کل می‌تواند نقش مدیر کل را تخصیص دهد.', array('status' => 403));
                }
                $catalog = WSM_Devices::permission_catalog();
                $caller_all = (int) $ctx['user_id'] > 0 && WSM_AI_Assistant::user_is_admin((int) $ctx['user_id']);
                $caller_perms = $caller_all ? array_keys($catalog) : (array) WSM_Permissions::user_permissions((int) $ctx['user_id']);
                $clean = array();
                foreach ($permissions as $perm) {
                    if (!is_string($perm) || !isset($catalog[$perm])) { continue; }
                    if (!$caller_all && !in_array($perm, $caller_perms, true)) { return new WP_Error('wsm_ai_permission_escalation', 'نمی‌توانید مجوزی را اعطا کنید که خودتان ندارید: ' . $perm, array('status' => 403)); }
                    $clean[] = $perm;
                }
                if ($preset === 'custom' && empty($clean) && !empty($permissions)) { return new WP_Error('wsm_ai_permission_invalid', 'هیچ مجوز معتبری در فهرست نیست.', array('status' => 400)); }
                $before = WSM_Permissions::user_permissions_record($target);
                $ok = WSM_Permissions::save_user_permissions($target, $clean, $preset, (int) $ctx['user_id']);
                if (!$ok) { return new WP_Error('wsm_ai_permission_save_failed', 'ذخیرهٔ مجوزها انجام نشد.', array('status' => 500)); }
                return array('user_id' => $target, 'preset' => $preset, 'permission_count' => count($clean), 'message' => 'نقش و مجوزهای کاربر ذخیره شد.');
            },
            'verify' => function ($args, $result, $ctx) {
                $record = WSM_Permissions::user_permissions_record((int) $args['user_id']);
                if (!$record) { return array('ok' => false, 'message' => 'مجوزها در بازخوانی پیدا نشد.'); }
                $ok = !isset($args['preset']) || (string) $record['preset'] === (string) $args['preset'];
                return array('ok' => $ok, 'message' => $ok ? 'مجوزهای کاربر از سرور بازخوانی شد.' : 'نقش بازخوانی‌شده مطابقت ندارد.');
            },
        );

        if (class_exists('WSM_AI_WP_Tools')) {
            $t = array_merge($t, WSM_AI_WP_Tools::definitions());
        }
        self::$cache = $t;
        return self::$cache;
    }

    /* ------------------------------------------------------------- helpers */

    public static function schema($properties, $required, $additional = false) {
        return array('type' => 'object', 'properties' => $properties, 'required' => array_values($required), 'additionalProperties' => $additional);
    }
    public static function str($description, $maxLength) { return array('type' => 'string', 'description' => $description, 'maxLength' => $maxLength); }
    public static function int($min, $max, $default = null) {
        $s = array('type' => 'integer', 'minimum' => $min, 'maximum' => $max);
        if ($default !== null) { $s['default'] = $default; }
        return $s;
    }
    private static function num($min, $max, $description = '') { return array('type' => 'number', 'minimum' => $min, 'maximum' => $max, 'description' => $description); }
    public static function bool($description) { return array('type' => 'boolean', 'description' => $description); }
    public static function enum($values, $description) { return array('type' => 'string', 'enum' => $values, 'description' => $description); }

    public static function is_safe_setting_key($key) {
        return in_array((string) $key, array('attendance_start_time', 'late_grace_minutes', 'max_debt', 'sound_on_entry', 'capture_card_on_entry', 'card_display_ms', 'pos_quick_access_limit', 'debt_reminder_after_days'), true);
    }

    private static function mask_phone($phone) {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '') { return ''; }
        $len = strlen($digits);
        if ($len <= 4) { return str_repeat('*', $len); }
        return substr($digits, 0, 3) . str_repeat('*', max(1, $len - 6)) . substr($digits, -3);
    }

    private static function mask_email($email) {
        $email = trim((string) $email);
        if ($email === '' || strpos($email, '@') === false) { return ''; }
        list($user, $domain) = explode('@', $email, 2);
        $head = mb_substr($user, 0, 1);
        return $head . '***@' . $domain;
    }

    private static function member_row($m) {
        $first = isset($m['first_name']) ? (string) $m['first_name'] : '';
        $last = isset($m['last_name']) ? (string) $m['last_name'] : '';
        return array(
            'id' => (int) (isset($m['id']) ? $m['id'] : 0),
            'name' => trim($first . ' ' . $last),
            'first_name' => $first,
            'last_name' => $last,
            'member_code' => isset($m['member_code']) ? (string) $m['member_code'] : '',
            'phone' => self::mask_phone(isset($m['phone']) ? $m['phone'] : ''),
            'gender' => isset($m['gender']) ? (string) $m['gender'] : '',
            'status' => isset($m['status']) ? (string) $m['status'] : '',
            'membership_status' => isset($m['membership_status']) ? (string) $m['membership_status'] : (isset($m['subscription_status']) ? (string) $m['subscription_status'] : ''),
            'plan_name' => isset($m['plan_name']) ? (string) $m['plan_name'] : '',
            'end_date' => isset($m['end_date']) ? (string) $m['end_date'] : '',
            'balance_due' => isset($m['balance_due']) ? (string) $m['balance_due'] : '',
        );
    }

    /** Resolve a member from member_id or a unique query. Returns WP_Error('wsm_ai_ambiguous_entity') on doubt. */
    public static function resolve_member($args, $ctx) {
        if (!empty($args['member_id'])) {
            $m = WSM_Club::get_member((int) $args['member_id']);
            if (is_wp_error($m)) { return $m; }
            if (!$m) { return new WP_Error('wsm_ai_member_missing', 'ورزشکار پیدا نشد.', array('status' => 404)); }
            $m = is_array($m) ? $m : (array) $m;
            return array('id' => (int) $m['id'], 'name' => trim((string) (isset($m['first_name']) ? $m['first_name'] : '') . ' ' . (string) (isset($m['last_name']) ? $m['last_name'] : '')));
        }
        $query = isset($args['query']) ? trim((string) $args['query']) : '';
        if ($query === '') { return new WP_Error('wsm_ai_member_required', 'برای شناسایی ورزشکار، شناسه یا نام/شماره لازم است.', array('status' => 400)); }
        $listed = WSM_Club::list_members(array('search' => $query, 'per_page' => 6));
        if (is_wp_error($listed)) { return $listed; }
        $items = isset($listed['items']) && is_array($listed['items']) ? $listed['items'] : array();
        if (count($items) === 0) { return new WP_Error('wsm_ai_member_missing', 'ورزشکاری با این مشخصات پیدا نشد.', array('status' => 404)); }
        if (count($items) > 1) {
            $cands = array();
            foreach ($items as $m) {
                $cands[] = array('id' => (int) (isset($m['id']) ? $m['id'] : 0), 'name' => trim((string) (isset($m['first_name']) ? $m['first_name'] : '') . ' ' . (string) (isset($m['last_name']) ? $m['last_name'] : '')), 'member_code' => isset($m['member_code']) ? (string) $m['member_code'] : '');
            }
            return new WP_Error('wsm_ai_ambiguous_entity', 'چند رکورد با این مشخصات پیدا شد. کدام مورد نظر شماست؟', array('status' => 409, 'candidates' => $cands));
        }
        $m = $items[0];
        return array('id' => (int) (isset($m['id']) ? $m['id'] : 0), 'name' => trim((string) (isset($m['first_name']) ? $m['first_name'] : '') . ' ' . (string) (isset($m['last_name']) ? $m['last_name'] : '')));
    }

    private static function find_plan($plans, $id) {
        if (is_wp_error($plans)) { return null; }
        $rows = isset($plans['items']) && is_array($plans['items']) ? $plans['items'] : (is_array($plans) ? $plans : array());
        foreach ($rows as $p) {
            if (is_array($p) && (int) (isset($p['id']) ? $p['id'] : 0) === (int) $id) { return $p; }
            if (is_object($p) && (int) (isset($p->id) ? $p->id : 0) === (int) $id) { return (array) $p; }
        }
        return null;
    }

    private static function resolve_invoice_email($args) {
        $invoice_id = !empty($args['invoice_id']) ? (int) $args['invoice_id'] : 0;
        $order_id = !empty($args['order_id']) ? (int) $args['order_id'] : 0;
        if (!$invoice_id && $order_id) {
            $inv = WSM_Invoices::list(array('order_id' => $order_id, 'per_page' => 1));
            if (is_wp_error($inv)) { return $inv; }
            $items = isset($inv['items']) ? (array) $inv['items'] : array();
            if (empty($items)) { return new WP_Error('wsm_ai_invoice_missing', 'برای این سفارش فاکتوری پیدا نشد.', array('status' => 404)); }
            $first = is_array($items[0]) ? $items[0] : (array) $items[0];
            $invoice_id = (int) (isset($first['id']) ? $first['id'] : 0);
            if (!$order_id) { $order_id = (int) (isset($first['order_id']) ? $first['order_id'] : 0); }
        }
        if (!$invoice_id) { return new WP_Error('wsm_ai_invoice_required', 'شناسهٔ فاکتور یا سفارش لازم است.', array('status' => 400)); }
        $inv = WSM_Invoices::get($invoice_id);
        if (is_wp_error($inv)) { return $inv; }
        $inv = is_array($inv) ? $inv : (array) $inv;
        if (!$order_id) { $order_id = (int) (isset($inv['order_id']) ? $inv['order_id'] : (isset($inv['id']) ? $inv['id'] : 0)); }
        $email = isset($inv['email']) ? trim((string) $inv['email']) : (isset($inv['billing_email']) ? trim((string) $inv['billing_email']) : '');
        if ($email === '' && $order_id && function_exists('wc_get_order')) {
            $order = wc_get_order($order_id);
            if ($order && method_exists($order, 'get_billing_email')) { $email = trim((string) $order->get_billing_email()); }
        }
        if ($email === '' || !is_email($email)) { return new WP_Error('wsm_ai_invoice_email_missing', 'ایمیل ثبت‌شده و معتبری برای این فاکتور/سفارش پیدا نشد؛ ارسال انجام نمی‌شود.', array('status' => 422)); }
        return array('invoice_id' => $invoice_id, 'order_id' => $order_id, 'email' => $email);
    }
}
