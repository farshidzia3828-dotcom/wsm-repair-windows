<?php
/**
 * General WordPress site editing tools for the AI assistant.
 *
 * Additive: only registered when WSM_AI_Tools merges definitions.
 */
if (!defined('ABSPATH')) { exit; }

class WSM_AI_WP_Tools {

    public static function definitions() {
        $t = array();
        $schema = array('WSM_AI_Tools', 'schema');
        $str = array('WSM_AI_Tools', 'str');
        $int = array('WSM_AI_Tools', 'int');
        $bool = array('WSM_AI_Tools', 'bool');
        $enum = array('WSM_AI_Tools', 'enum');
        // helper references
        $S = 'WSM_AI_Tools::schema';
        // We'll call WSM_AI_Tools methods via strings not possible for protected; they are public static.
        $t['wp.site.info'] = array(
            'title' => 'اطلاعات سایت',
            'description' => 'Returns basic site info: title, tagline, url, language, theme, permalink structure.',
            'input' => WSM_AI_Tools::schema(array(), array()),
            'permission' => array(),
            'admin_only' => true,
            'risk' => WSM_AI_Tools::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                if (!WSM_AI_Assistant::user_is_admin($ctx['user_id'])) { return new WP_Error('wsm_ai_admin_required', 'فقط مدیر می‌تواند اطلاعات سایت را ببیند.', array('status' => 403)); }
                $theme = function_exists('wp_get_theme') ? wp_get_theme() : null;
                return array(
                    'name' => get_bloginfo('name'),
                    'description' => get_bloginfo('description'),
                    'url' => home_url(),
                    'admin_email' => get_bloginfo('admin_email'),
                    'language' => get_bloginfo('language'),
                    'theme' => $theme ? $theme->get('Name') : '',
                    'theme_version' => $theme ? $theme->get('Version') : '',
                    'permalink_structure' => get_option('permalink_structure'),
                    'wp_version' => get_bloginfo('version'),
                );
            },
        );

        $t['wp.posts.search'] = array(
            'title' => 'جست‌وجوی نوشته/برگه',
            'description' => 'Search posts/pages by keyword, type and status.',
            'input' => WSM_AI_Tools::schema(array(
                'query' => WSM_AI_Tools::str('Search keyword.', 100),
                'post_type' => WSM_AI_Tools::enum(array('post', 'page'), 'Content type.'),
                'status' => WSM_AI_Tools::enum(array('publish', 'draft', 'pending', 'private', 'any'), 'Post status.'),
                'limit' => WSM_AI_Tools::int(1, 50, 20),
            ), array()),
            'permission' => array(),
            'admin_only' => true,
            'risk' => WSM_AI_Tools::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                if (!WSM_AI_Assistant::user_is_admin($ctx['user_id'])) { return new WP_Error('wsm_ai_admin_required', 'فقط مدیر می‌تواند محتوا را ببیند.', array('status' => 403)); }
                $q = new WP_Query(array(
                    's' => isset($args['query']) ? (string) $args['query'] : '',
                    'post_type' => isset($args['post_type']) ? $args['post_type'] : 'post',
                    'post_status' => isset($args['status']) && $args['status'] !== 'any' ? $args['status'] : 'any',
                    'posts_per_page' => isset($args['limit']) ? (int) $args['limit'] : 20,
                    'orderby' => 'date',
                    'order' => 'DESC',
                ));
                $out = array();
                foreach ((array) $q->posts as $p) {
                    $out[] = array('id' => (int) $p->ID, 'title' => (string) $p->post_title, 'slug' => (string) $p->post_name, 'status' => (string) $p->post_status, 'type' => (string) $p->post_type, 'date' => (string) $p->post_date, 'excerpt' => wp_trim_words(strip_tags($p->post_content), 30));
                }
                return array('total' => (int) $q->found_posts, 'items' => $out);
            },
        );

        $t['wp.post.get'] = array(
            'title' => 'خواندن یک نوشته/برگه',
            'description' => 'Returns full content of a post/page by id.',
            'input' => WSM_AI_Tools::schema(array('id' => WSM_AI_Tools::int(1, 1000000, 0)), array('id')),
            'permission' => array(),
            'admin_only' => true,
            'risk' => WSM_AI_Tools::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                if (!WSM_AI_Assistant::user_is_admin($ctx['user_id'])) { return new WP_Error('wsm_ai_admin_required', 'فقط مدیر می‌تواند محتوا را ببیند.', array('status' => 403)); }
                $p = get_post((int) $args['id']);
                if (!$p) { return new WP_Error('wsm_ai_post_not_found', 'نوشته پیدا نشد.', array('status' => 404)); }
                return array('id' => (int) $p->ID, 'title' => (string) $p->post_title, 'slug' => (string) $p->post_name, 'status' => (string) $p->post_status, 'type' => (string) $p->post_type, 'content' => (string) $p->post_content, 'excerpt' => (string) $p->post_excerpt, 'date' => (string) $p->post_date);
            },
        );

        $t['wp.post.create'] = array(
            'title' => 'ساخت نوشته/برگه',
            'description' => 'Creates a new post or page with HTML content.',
            'input' => WSM_AI_Tools::schema(array(
                'post_type' => WSM_AI_Tools::enum(array('post', 'page'), 'Content type.'),
                'title' => WSM_AI_Tools::str('Title.', 200),
                'content' => WSM_AI_Tools::str('HTML content.', 50000),
                'excerpt' => WSM_AI_Tools::str('Excerpt.', 500),
                'status' => WSM_AI_Tools::enum(array('draft', 'publish', 'pending', 'private'), 'Status.'),
                'slug' => WSM_AI_Tools::str('Slug.', 120),
            ), array('title')),
            'permission' => array(),
            'admin_only' => true,
            'risk' => WSM_AI_Tools::RISK_MUTATING,
            'confirm' => true,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                if (!WSM_AI_Assistant::user_is_admin($ctx['user_id'])) { return new WP_Error('wsm_ai_admin_required', 'فقط مدیر می‌تواند محتوا بسازد.', array('status' => 403)); }
                $data = array(
                    'post_type' => isset($args['post_type']) ? $args['post_type'] : 'post',
                    'post_title' => (string) $args['title'],
                    'post_content' => isset($args['content']) ? (string) $args['content'] : '',
                    'post_excerpt' => isset($args['excerpt']) ? (string) $args['excerpt'] : '',
                    'post_status' => isset($args['status']) ? $args['status'] : 'draft',
                    'post_author' => (int) $ctx['user_id'],
                );
                if (!empty($args['slug'])) { $data['post_name'] = sanitize_title((string) $args['slug']); }
                $id = wp_insert_post($data, true);
                if (is_wp_error($id)) { return $id; }
                return array('id' => (int) $id, 'title' => (string) $args['title'], 'status' => isset($args['status']) ? $args['status'] : 'draft', 'message' => 'نوشته ساخته شد.');
            },
            'preview' => function ($args, $ctx) {
                return array('title' => 'ساخت نوشته', 'summary' => 'ساخت ' . (isset($args['post_type']) ? $args['post_type'] : 'post') . ': «' . (isset($args['title']) ? $args['title'] : '') . '»', 'changes' => array(array('field' => 'status', 'before' => null, 'after' => isset($args['status']) ? $args['status'] : 'draft')), 'warnings' => array());
            },
            'verify' => function ($args, $result, $ctx) {
                $p = get_post((int) $result['id']);
                return array('ok' => (bool) $p, 'message' => $p ? 'نوشته در پایگاه داده تأیید شد.' : 'نوشته در بازخوانی پیدا نشد.');
            },
        );

        $t['wp.post.update'] = array(
            'title' => 'ویرایش نوشته/برگه',
            'description' => 'Updates title/content/status/excerpt/slug of an existing post/page by id.',
            'input' => WSM_AI_Tools::schema(array(
                'id' => WSM_AI_Tools::int(1, 1000000, 0),
                'title' => WSM_AI_Tools::str('New title.', 200),
                'content' => WSM_AI_Tools::str('New HTML content.', 50000),
                'excerpt' => WSM_AI_Tools::str('New excerpt.', 500),
                'status' => WSM_AI_Tools::enum(array('draft', 'publish', 'pending', 'private', 'trash'), 'Status.'),
                'slug' => WSM_AI_Tools::str('New slug.', 120),
            ), array('id')),
            'permission' => array(),
            'admin_only' => true,
            'risk' => WSM_AI_Tools::RISK_MUTATING,
            'confirm' => true,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                if (!WSM_AI_Assistant::user_is_admin($ctx['user_id'])) { return new WP_Error('wsm_ai_admin_required', 'فقط مدیر می‌تواند محتوا ویرایش کند.', array('status' => 403)); }
                $p = get_post((int) $args['id']);
                if (!$p) { return new WP_Error('wsm_ai_post_not_found', 'نوشته پیدا نشد.', array('status' => 404)); }
                $data = array('ID' => (int) $args['id']);
                if (isset($args['title'])) { $data['post_title'] = (string) $args['title']; }
                if (isset($args['content'])) { $data['post_content'] = (string) $args['content']; }
                if (isset($args['excerpt'])) { $data['post_excerpt'] = (string) $args['excerpt']; }
                if (isset($args['status'])) { $data['post_status'] = (string) $args['status']; }
                if (isset($args['slug']) && $args['slug'] !== '') { $data['post_name'] = sanitize_title((string) $args['slug']); }
                $r = wp_update_post($data, true);
                if (is_wp_error($r)) { return $r; }
                return array('id' => (int) $args['id'], 'message' => 'نوشته ویرایش شد.');
            },
            'preview' => function ($args, $ctx) {
                $p = get_post((int) $args['id']);
                return array('title' => 'ویرایش نوشته', 'summary' => 'ویرایش نوشتهٔ #' . (int) $args['id'] . ($p ? ' («' . $p->post_title . '»)' : ''), 'changes' => array(array('field' => 'content/title/status', 'before' => $p ? $p->post_title : '', 'after' => isset($args['title']) ? $args['title'] : '(بدون تغییر عنوان)')), 'warnings' => array());
            },
            'verify' => function ($args, $result, $ctx) {
                $p = get_post((int) $args['id']);
                return array('ok' => (bool) $p, 'message' => $p ? 'نوشته بازخوانی شد.' : 'نوشته پیدا نشد.');
            },
        );

        $t['wp.post.delete'] = array(
            'title' => 'حذف نوشته/برگه',
            'description' => 'Moves a post/page to trash (or permanently deletes if force=true).',
            'input' => WSM_AI_Tools::schema(array(
                'id' => WSM_AI_Tools::int(1, 1000000, 0),
                'force' => WSM_AI_Tools::bool('Permanently delete instead of trash.', false),
            ), array('id')),
            'permission' => array(),
            'admin_only' => true,
            'risk' => WSM_AI_Tools::RISK_HIGH,
            'confirm' => true,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                if (!WSM_AI_Assistant::user_is_admin($ctx['user_id'])) { return new WP_Error('wsm_ai_admin_required', 'فقط مدیر می‌تواند محتوا حذف کند.', array('status' => 403)); }
                $r = wp_delete_post((int) $args['id'], !empty($args['force']));
                if (!$r) { return new WP_Error('wsm_ai_post_delete_failed', 'حذف انجام نشد.', array('status' => 500)); }
                return array('id' => (int) $args['id'], 'message' => 'نوشته حذف/زباله‌دان شد.');
            },
            'preview' => function ($args, $ctx) {
                $p = get_post((int) $args['id']);
                return array('title' => 'حذف نوشته', 'summary' => 'حذف نوشتهٔ #' . (int) $args['id'] . ($p ? ' («' . $p->post_title . '»)' : ''), 'changes' => array(array('field' => 'status', 'before' => $p ? $p->post_status : '', 'after' => !empty($args['force']) ? 'deleted' : 'trash')), 'warnings' => array('این عملیات ممکن است برگشت‌ناپذیر باشد.'));
            },
        );

        $t['wp.option.get'] = array(
            'title' => 'خواندن تنظیم سایت',
            'description' => 'Reads a safe WordPress option by name.',
            'input' => WSM_AI_Tools::schema(array('name' => WSM_AI_Tools::str('Option name.', 80)), array('name')),
            'permission' => array(),
            'admin_only' => true,
            'risk' => WSM_AI_Tools::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                if (!WSM_AI_Assistant::user_is_admin($ctx['user_id'])) { return new WP_Error('wsm_ai_admin_required', 'فقط مدیر می‌تواند تنظیمات را ببیند.', array('status' => 403)); }
                $allowed = array('blogname','blogdescription','timezone_string','date_format','time_format','start_of_week','posts_per_page','default_category','default_post_format','show_on_front','page_on_front','page_for_posts','admin_email');
                if (!in_array($args['name'], $allowed, true)) { return new WP_Error('wsm_ai_option_not_allowed', 'این تنظیم در allowlist نیست.', array('status' => 403)); }
                return array('name' => $args['name'], 'value' => get_option($args['name']));
            },
        );

        $t['wp.option.update'] = array(
            'title' => 'تغییر تنظیم سایت',
            'description' => 'Updates a safe WordPress option.',
            'input' => WSM_AI_Tools::schema(array(
                'name' => WSM_AI_Tools::str('Option name.', 80),
                'value' => WSM_AI_Tools::str('New value.', 500),
            ), array('name', 'value')),
            'permission' => array(),
            'admin_only' => true,
            'risk' => WSM_AI_Tools::RISK_MUTATING,
            'confirm' => true,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                if (!WSM_AI_Assistant::user_is_admin($ctx['user_id'])) { return new WP_Error('wsm_ai_admin_required', 'فقط مدیر می‌تواند تنظیمات را تغییر دهد.', array('status' => 403)); }
                $allowed = array('blogname','blogdescription','timezone_string','date_format','time_format','start_of_week','posts_per_page','default_category','default_post_format','show_on_front','page_on_front','page_for_posts');
                if (!in_array($args['name'], $allowed, true)) { return new WP_Error('wsm_ai_option_not_allowed', 'این تنظیم در allowlist نیست.', array('status' => 403)); }
                $old = get_option($args['name']);
                update_option($args['name'], $args['value']);
                return array('name' => $args['name'], 'old' => $old, 'new' => $args['value'], 'message' => 'تنظیم ذخیره شد.');
            },
            'preview' => function ($args, $ctx) {
                return array('title' => 'تغییر تنظیم', 'summary' => 'تغییر «' . $args['name'] . '» به «' . $args['value'] . '»', 'changes' => array(array('field' => $args['name'], 'before' => get_option($args['name']), 'after' => $args['value'])), 'warnings' => array());
            },
        );

        $t['wp.custom_css.get'] = array(
            'title' => 'خواندن CSS سفارشی',
            'description' => 'Returns the theme custom CSS.',
            'input' => WSM_AI_Tools::schema(array(), array()),
            'permission' => array(),
            'admin_only' => true,
            'risk' => WSM_AI_Tools::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                if (!WSM_AI_Assistant::user_is_admin($ctx['user_id'])) { return new WP_Error('wsm_ai_admin_required', 'فقط مدیر می‌تواند CSS را ببیند.', array('status' => 403)); }
                return array('css' => (string) wp_get_custom_css());
            },
        );

        $t['wp.custom_css.update'] = array(
            'title' => 'تغییر CSS سفارشی',
            'description' => 'Replaces the theme custom CSS for design tweaks.',
            'input' => WSM_AI_Tools::schema(array('css' => WSM_AI_Tools::str('CSS code.', 100000)), array('css')),
            'permission' => array(),
            'admin_only' => true,
            'risk' => WSM_AI_Tools::RISK_MUTATING,
            'confirm' => true,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                if (!WSM_AI_Assistant::user_is_admin($ctx['user_id'])) { return new WP_Error('wsm_ai_admin_required', 'فقط مدیر می‌تواند CSS را تغییر دهد.', array('status' => 403)); }
                if (function_exists('wp_update_custom_css_post')) { wp_update_custom_css_post((string) $args['css']); }
                else { set_theme_mod('custom_css', (string) $args['css']); }
                return array('message' => 'CSS سفارشی ذخیره شد.', 'length' => strlen((string) $args['css']));
            },
            'preview' => function ($args, $ctx) {
                return array('title' => 'تغییر CSS', 'summary' => 'جایگزینی CSS سفارشی (' . strlen((string) $args['css']) . ' کاراکتر)', 'changes' => array(array('field' => 'custom_css', 'before' => '(قبلی)', 'after' => mb_substr((string) $args['css'], 0, 200, 'UTF-8'))), 'warnings' => array('CSS نامعتبر می‌تواند ظاهر سایت را خراب کند.'));
            },
        );

        $t['wp.snippet.list'] = array(
            'title' => 'فهرست Snippetها',
            'description' => 'Lists code snippets (CSS/JS/HTML/PHP) managed by the assistant.',
            'input' => WSM_AI_Tools::schema(array(), array()),
            'permission' => array(),
            'admin_only' => true,
            'risk' => WSM_AI_Tools::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                if (!WSM_AI_Assistant::user_is_admin($ctx['user_id'])) { return new WP_Error('wsm_ai_admin_required', 'فقط مدیر می‌تواند Snippetها را ببیند.', array('status' => 403)); }
                return array('items' => WSM_AI_Assistant::list_snippets());
            },
        );

        $t['wp.snippet.save'] = array(
            'title' => 'ذخیرهٔ Snippet',
            'description' => 'Creates or updates a snippet (css/js/html/php). Active snippets are injected into site head/footer.',
            'input' => WSM_AI_Tools::schema(array(
                'id' => WSM_AI_Tools::int(0, 1000000, 0),
                'name' => WSM_AI_Tools::str('Name.', 120),
                'type' => WSM_AI_Tools::enum(array('css', 'js', 'html', 'php'), 'Snippet type.'),
                'code' => WSM_AI_Tools::str('Code.', 100000),
                'active' => WSM_AI_Tools::bool('Activate after save.', false),
                'priority' => WSM_AI_Tools::int(1, 100, 10),
            ), array('name', 'type', 'code')),
            'permission' => array(),
            'admin_only' => true,
            'risk' => WSM_AI_Tools::RISK_MUTATING,
            'confirm' => true,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                if (!WSM_AI_Assistant::user_is_admin($ctx['user_id'])) { return new WP_Error('wsm_ai_admin_required', 'فقط مدیر می‌تواند Snippet ذخیره کند.', array('status' => 403)); }
                $id = isset($args['id']) ? (int) $args['id'] : 0;
                return WSM_AI_Assistant::save_snippet($args, $id);
            },
            'preview' => function ($args, $ctx) {
                return array('title' => 'ذخیرهٔ Snippet', 'summary' => (isset($args['id']) && (int) $args['id'] > 0 ? 'ویرایش' : 'ساخت') . ' Snippet «' . (isset($args['name']) ? $args['name'] : '') . '» (' . (isset($args['type']) ? $args['type'] : 'css') . ')', 'changes' => array(array('field' => 'active', 'before' => null, 'after' => !empty($args['active']) ? 'فعال' : 'غیرفعال')), 'warnings' => array('Snippetهای PHP می‌توانند سایت را خراب کنند؛ فقط در صورت اطمینان فعال کنید.'));
            },
        );

        $t['wp.snippet.delete'] = array(
            'title' => 'حذف Snippet',
            'description' => 'Deletes a snippet by id.',
            'input' => WSM_AI_Tools::schema(array('id' => WSM_AI_Tools::int(1, 1000000, 0)), array('id')),
            'permission' => array(),
            'admin_only' => true,
            'risk' => WSM_AI_Tools::RISK_HIGH,
            'confirm' => true,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                if (!WSM_AI_Assistant::user_is_admin($ctx['user_id'])) { return new WP_Error('wsm_ai_admin_required', 'فقط مدیر می‌تواند Snippet حذف کند.', array('status' => 403)); }
                return WSM_AI_Assistant::delete_snippet((int) $args['id']);
            },
            'preview' => function ($args, $ctx) {
                return array('title' => 'حذف Snippet', 'summary' => 'حذف Snippet #' . (int) $args['id'], 'changes' => array(), 'warnings' => array('این عملیات برگشت‌ناپذیر است.'));
            },
        );

        $t['wp.menus.list'] = array(
            'title' => 'فهرست منوها',
            'description' => 'Lists navigation menus.',
            'input' => WSM_AI_Tools::schema(array(), array()),
            'permission' => array(),
            'admin_only' => true,
            'risk' => WSM_AI_Tools::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                if (!WSM_AI_Assistant::user_is_admin($ctx['user_id'])) { return new WP_Error('wsm_ai_admin_required', 'فقط مدیر می‌تواند منوها را ببیند.', array('status' => 403)); }
                $menus = function_exists('wp_get_nav_menus') ? wp_get_nav_menus() : array();
                $out = array();
                foreach ((array) $menus as $m) {
                    $items = wp_get_nav_menu_items($m->term_id);
                    $out[] = array('id' => (int) $m->term_id, 'name' => (string) $m->name, 'slug' => (string) $m->slug, 'item_count' => is_array($items) ? count($items) : 0);
                }
                return array('items' => $out);
            },
        );

        $t['wp.widgets.list'] = array(
            'title' => 'فهرست ویجت‌ها',
            'description' => 'Lists registered sidebars and active widgets.',
            'input' => WSM_AI_Tools::schema(array(), array()),
            'permission' => array(),
            'admin_only' => true,
            'risk' => WSM_AI_Tools::RISK_READ,
            'confirm' => false,
            'redact' => array(),
            'execute' => function ($args, $ctx) {
                if (!WSM_AI_Assistant::user_is_admin($ctx['user_id'])) { return new WP_Error('wsm_ai_admin_required', 'فقط مدیر می‌تواند ویجت‌ها را ببیند.', array('status' => 403)); }
                global $wp_registered_sidebars;
                $sidebars = is_array($wp_registered_sidebars) ? $wp_registered_sidebars : array();
                $out = array();
                foreach ($sidebars as $id => $sb) {
                    $out[] = array('id' => (string) $id, 'name' => isset($sb['name']) ? (string) $sb['name'] : (string) $id);
                }
                return array('sidebars' => $out, 'active_widgets' => get_option('sidebars_widgets'));
            },
        );

        return $t;
    }
}
