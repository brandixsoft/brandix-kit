<?php
/**
 * Brandix PowerKit — Site Builder module (Elementor Free toolkit).
 *
 * Gives free Elementor + Hello theme the main Elementor Pro features, so new sites do not need Pro:
 *   - Header / Footer templates with display conditions (Theme Builder replacement)
 *   - Popups: on click, after a delay, on scroll or on exit intent, with show-frequency control
 *   - "Brandix Form" widget: email notification, saved submissions, AJAX, spam protection
 *   - "Brandix Nav Menu" widget: dropdowns + mobile hamburger menu
 *   - Custom CSS box on every element (Advanced tab) + site-wide custom CSS
 *   - Reusable sections through the [bx_template id="123"] shortcode
 */
if (!defined('ABSPATH')) exit;

define('BX_SB_URL', plugin_dir_url(BX_POWERKIT_FILE) . 'assets/site-builder/');

function bx_sb_enabled() {
    return !empty(get_option('sb_options', [])['enable_site_builder']);
}

/** Brandix Kit → Logs & Activity → Form Submissions. On unless switched off, so existing sites keep saving. */
function bx_sb_submissions_enabled() {
    return !empty(get_option('sb_options', [])['enable_form_submissions'] ?? 1);
}

function bx_sb_settings() {
    return wp_parse_args(get_option('bx_site_builder', []), [
        'global_css'        => '',
        'hide_header_sel'   => '#site-header, .site-header, #masthead',
        'hide_footer_sel'   => '#site-footer, .site-footer, #colophon',
        'biz_phone'         => '',
        'biz_whatsapp'      => '',
        'biz_email'         => '',
        'biz_address'       => '',
        'save_pro_forms'    => 1,
    ]);
}

function bx_sb_elementor_ready() {
    return did_action('elementor/loaded') && class_exists('\Elementor\Plugin');
}

if (!bx_sb_enabled()) return;

/* ------------------------------------------------------------------------- *
 * 1. Post types: templates (header / footer / popup / section) and form submissions
 * ------------------------------------------------------------------------- */
add_action('init', function () {
    register_post_type('bx_template', [
        'labels' => [
            'name'          => 'Site Templates',
            'singular_name' => 'Site Template',
            'menu_name'     => 'Site Templates',
            'all_items'     => 'Site Templates',
            'add_new'       => 'Add Template',
            'add_new_item'  => 'Add New Template',
            'edit_item'     => 'Edit Template',
            'not_found'     => 'No templates yet.',
        ],
        // Public + queryable is needed for the Elementor editor preview; direct visits are blocked below.
        'public'              => true,
        'publicly_queryable'  => true,
        'exclude_from_search' => true,
        'show_in_nav_menus'   => false,
        'show_in_admin_bar'   => false,
        'show_ui'             => true,
        'show_in_menu'        => false, // added under Brandix Kit manually (see admin_menu below)
        'show_in_rest'        => true,
        'has_archive'         => false,
        'rewrite'             => false,
        'query_var'           => true,
        'capability_type'     => 'page',
        'map_meta_cap'        => true,
        'supports'            => ['title', 'editor', 'elementor', 'revisions'],
    ]);

    register_post_type('bx_submission', [
        'labels' => [
            'name'          => 'Form Submissions',
            'singular_name' => 'Form Submission',
            'menu_name'     => 'Form Submissions',
            'all_items'     => 'Form Submissions',
            'edit_item'     => 'Form Submission',
            'not_found'     => 'No form submissions yet.',
        ],
        'public'       => false,
        'show_ui'      => bx_sb_submissions_enabled(), // off: screens (and direct URLs) are blocked, saved entries are kept
        'show_in_menu' => false,
        'supports'     => ['title'],
        'capability_type' => 'post',
        // Entries hold visitors' personal data: Editors and Administrators only.
        'capabilities' => [
            'create_posts'           => 'do_not_allow',
            'edit_posts'             => 'edit_others_posts',
            'edit_published_posts'   => 'edit_others_posts',
            'edit_private_posts'     => 'edit_others_posts',
            'publish_posts'          => 'edit_others_posts',
            'read_private_posts'     => 'edit_others_posts',
            'delete_posts'           => 'delete_others_posts',
            'delete_published_posts' => 'delete_others_posts',
            'delete_private_posts'   => 'delete_others_posts',
        ],
        'map_meta_cap' => true,
    ]);

    add_post_type_support('bx_template', 'elementor');
    add_shortcode('bx_template', 'bx_sb_shortcode');
}, 5);

// Templates are not real pages: visitors get a 404, editors can still preview them.
add_action('template_redirect', function () {
    if (is_singular('bx_template') && !current_user_can('edit_posts')) {
        global $wp_query;
        $wp_query->set_404();
        status_header(404);
        nocache_headers();
    }
});

/** Template types shown in the admin. */
function bx_sb_types() {
    return [
        'header'  => 'Header',
        'footer'  => 'Footer',
        'popup'   => 'Popup',
        'section' => 'Section (use with shortcode)',
    ];
}

/** Meta defaults for a template. */
function bx_sb_meta($id) {
    $get = function ($k, $d) use ($id) {
        $v = get_post_meta($id, $k, true);
        return ($v === '' || $v === null) ? $d : $v;
    };
    return [
        'type'          => $get('bx_tpl_type', 'section'),
        'location'      => $get('bx_tpl_location', 'all'),
        'pages'         => array_map('intval', (array) $get('bx_tpl_pages', [])),
        'exclude'       => array_map('intval', (array) $get('bx_tpl_exclude', [])),
        'sticky'        => (int) $get('bx_tpl_sticky', 0),
        'overlay'       => (int) $get('bx_tpl_overlay', 0),
        'pop_trigger'   => $get('bx_pop_trigger', 'click'),
        'pop_delay'     => (int) $get('bx_pop_delay', 3),
        'pop_scroll'    => (int) $get('bx_pop_scroll', 50),
        'pop_freq'      => $get('bx_pop_freq', 'always'),
        'pop_days'      => (int) $get('bx_pop_days', 7),
        'pop_width'     => (int) $get('bx_pop_width', 640),
        'pop_position'  => $get('bx_pop_position', 'center'),
        'pop_bg'        => $get('bx_pop_bg', '#ffffff'),
        'pop_overlay'   => $get('bx_pop_overlay', 'rgba(0,0,0,0.6)'),
        'pop_radius'    => (int) $get('bx_pop_radius', 10),
        'pop_padding'   => (int) $get('bx_pop_padding', 30),
        'pop_close_bg'  => (int) $get('bx_pop_close_bg', 1),
    ];
}

/* ------------------------------------------------------------------------- *
 * 2. Template edit screen: settings meta box
 * ------------------------------------------------------------------------- */
add_action('add_meta_boxes_bx_template', function () {
    add_meta_box('bx_tpl_settings', 'Template Settings', 'bx_sb_meta_box', 'bx_template', 'normal', 'high');
});

function bx_sb_meta_box($post) {
    $m = bx_sb_meta($post->ID);
    // New template opened from a quick link (Add Header / Add Footer / Add Popup).
    if ($post->post_status === 'auto-draft' && isset($_GET['bx_type'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only preselects a dropdown.
        $t = sanitize_key(wp_unslash($_GET['bx_type'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (isset(bx_sb_types()[$t])) $m['type'] = $t;
    }
    $pages = get_pages(['number' => 500, 'sort_column' => 'post_title']);
    wp_nonce_field('bx_tpl_save', 'bx_tpl_nonce');
    $opt = function ($val, $cur, $label) {
        return '<option value="' . esc_attr($val) . '"' . selected($cur, $val, false) . '>' . esc_html($label) . '</option>';
    };
    $page_select = function ($name, $selected) use ($pages) {
        $out = '<select name="' . esc_attr($name) . '[]" multiple style="width:100%;min-height:120px">';
        foreach ($pages as $p) {
            $out .= '<option value="' . (int) $p->ID . '"' . (in_array((int) $p->ID, $selected, true) ? ' selected' : '') . '>' . esc_html($p->post_title ?: '(no title)') . '</option>';
        }
        return $out . '</select><p class="description">Hold Ctrl (Cmd on Mac) to pick more than one page.</p>';
    };
    ?>
    <style>
        .bx-tpl-table th { width: 200px; text-align: left; padding: 10px 10px 10px 0; vertical-align: top; }
        .bx-tpl-table td { padding: 8px 0; }
        .bx-tpl-table input[type=number] { width: 90px; }
        .bx-tpl-hint { background: #f0f6fc; border-left: 4px solid #2271b1; padding: 10px 14px; margin: 6px 0 12px; }
        .bx-tpl-hint code { background: #fff; }
    </style>
    <table class="bx-tpl-table">
        <tr>
            <th><label for="bx_tpl_type">Template type</label></th>
            <td><select name="bx_tpl_type" id="bx_tpl_type">
                <?php foreach (bx_sb_types() as $k => $label) echo $opt($k, $m['type'], $label); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_attr/esc_html above. ?>
            </select></td>
        </tr>
        <tr class="bx-row-display">
            <th><label for="bx_tpl_location">Show on</label></th>
            <td><select name="bx_tpl_location" id="bx_tpl_location">
                <?php
                echo $opt('all', $m['location'], 'Entire site'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo $opt('front', $m['location'], 'Home page only'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo $opt('pages', $m['location'], 'Selected pages only'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo $opt('none', $m['location'], 'Nowhere (off)'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                ?>
            </select></td>
        </tr>
        <tr class="bx-row-display bx-row-pages">
            <th>Pages</th>
            <td><?php echo $page_select('bx_tpl_pages', $m['pages']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
        </tr>
        <tr class="bx-row-display">
            <th>Hide on these pages</th>
            <td><?php echo $page_select('bx_tpl_exclude', $m['exclude']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
        </tr>

        <tr class="bx-row-header">
            <th>Sticky header</th>
            <td><label><input type="checkbox" name="bx_tpl_sticky" value="1" <?php checked($m['sticky'], 1); ?>> Stay at the top while scrolling</label></td>
        </tr>
        <tr class="bx-row-header">
            <th>Transparent header</th>
            <td><label><input type="checkbox" name="bx_tpl_overlay" value="1" <?php checked($m['overlay'], 1); ?>> Sit on top of the first section (for hero banners)</label>
                <p class="description">After scrolling the header gets the class <code>is-scrolled</code>. Example in Custom CSS: <code>.bx-site-header.is-scrolled { background: #ffffff; }</code></p></td>
        </tr>

        <tr class="bx-row-popup">
            <th>Open popup</th>
            <td><select name="bx_pop_trigger">
                <?php
                echo $opt('click', $m['pop_trigger'], 'When a button/link is clicked'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo $opt('load', $m['pop_trigger'], 'After the page loads (delay)'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo $opt('scroll', $m['pop_trigger'], 'After scrolling down'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo $opt('exit', $m['pop_trigger'], 'When the visitor is about to leave (exit intent)'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                ?>
            </select>
            <div class="bx-tpl-hint">
                <?php if ($post->post_status === 'auto-draft'): ?>
                    Save the template first to get its button link.
                <?php else: ?>
                    <strong>Button link to open this popup:</strong> <code>#bx-popup-<?php echo (int) $post->ID; ?></code><br>
                    Put it in any Elementor button or link (Link field). It works with every trigger above.
                    Link to close a popup: <code>#bx-popup-close</code>
                <?php endif; ?>
            </div></td>
        </tr>
        <tr class="bx-row-popup">
            <th>Delay / scroll</th>
            <td>After <input type="number" min="0" name="bx_pop_delay" value="<?php echo (int) $m['pop_delay']; ?>"> seconds (page load)
                &nbsp; · &nbsp; after <input type="number" min="1" max="100" name="bx_pop_scroll" value="<?php echo (int) $m['pop_scroll']; ?>"> % of the page (scroll)</td>
        </tr>
        <tr class="bx-row-popup">
            <th>Show automatic popup</th>
            <td><select name="bx_pop_freq">
                <?php
                echo $opt('always', $m['pop_freq'], 'On every page view'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo $opt('session', $m['pop_freq'], 'Once per visit (session)'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo $opt('days', $m['pop_freq'], 'Once every X days'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                ?>
            </select> &nbsp; X = <input type="number" min="1" name="bx_pop_days" value="<?php echo (int) $m['pop_days']; ?>"> days
            <p class="description">Clicking a popup link always opens it.</p></td>
        </tr>
        <tr class="bx-row-popup">
            <th>Popup box</th>
            <td>Width <input type="number" min="200" name="bx_pop_width" value="<?php echo (int) $m['pop_width']; ?>"> px
                &nbsp; Padding <input type="number" min="0" name="bx_pop_padding" value="<?php echo (int) $m['pop_padding']; ?>"> px
                &nbsp; Corners <input type="number" min="0" name="bx_pop_radius" value="<?php echo (int) $m['pop_radius']; ?>"> px<br><br>
                Position <select name="bx_pop_position">
                    <?php
                    echo $opt('center', $m['pop_position'], 'Centre'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    echo $opt('bottom-right', $m['pop_position'], 'Bottom right'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    echo $opt('bottom-left', $m['pop_position'], 'Bottom left'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    ?>
                </select>
                &nbsp; Background <input type="text" name="bx_pop_bg" value="<?php echo esc_attr($m['pop_bg']); ?>" size="10">
                &nbsp; Overlay <input type="text" name="bx_pop_overlay" value="<?php echo esc_attr($m['pop_overlay']); ?>" size="16"><br><br>
                <label><input type="checkbox" name="bx_pop_close_bg" value="1" <?php checked($m['pop_close_bg'], 1); ?>> Close when the dark background is clicked</label></td>
        </tr>

        <tr class="bx-row-section">
            <th>Shortcode</th>
            <td><?php if ($post->post_status === 'auto-draft'): ?>Save the template first.<?php else: ?>
                <code>[bx_template id="<?php echo (int) $post->ID; ?>"]</code>
                <p class="description">Paste into an Elementor <strong>Shortcode</strong> widget on any page. Edit this template once, it updates everywhere.</p>
            <?php endif; ?></td>
        </tr>
    </table>
    <p><strong>Next:</strong> click <strong>Publish / Update</strong>, then <strong>Edit with Elementor</strong> to design it.</p>
    <script>
    (function () {
        var type = document.getElementById('bx_tpl_type'), loc = document.getElementById('bx_tpl_location');
        function sync() {
            var t = type.value;
            document.querySelectorAll('.bx-row-header').forEach(function (r) { r.style.display = t === 'header' ? '' : 'none'; });
            document.querySelectorAll('.bx-row-popup').forEach(function (r) { r.style.display = t === 'popup' ? '' : 'none'; });
            document.querySelectorAll('.bx-row-section').forEach(function (r) { r.style.display = t === 'section' ? '' : 'none'; });
            document.querySelectorAll('.bx-row-display').forEach(function (r) { r.style.display = t === 'section' ? 'none' : ''; });
            document.querySelectorAll('.bx-row-pages').forEach(function (r) { r.style.display = (t !== 'section' && loc.value === 'pages') ? '' : 'none'; });
        }
        type.addEventListener('change', sync); loc.addEventListener('change', sync); sync();
    })();
    </script>
    <?php
}

add_action('save_post_bx_template', function ($post_id) {
    if (!isset($_POST['bx_tpl_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['bx_tpl_nonce'])), 'bx_tpl_save')) return;
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;

    $p = wp_unslash($_POST);
    $type = sanitize_key($p['bx_tpl_type'] ?? 'section');
    update_post_meta($post_id, 'bx_tpl_type', isset(bx_sb_types()[$type]) ? $type : 'section');
    $loc = sanitize_key($p['bx_tpl_location'] ?? 'all');
    update_post_meta($post_id, 'bx_tpl_location', in_array($loc, ['all', 'front', 'pages', 'none'], true) ? $loc : 'all');
    update_post_meta($post_id, 'bx_tpl_pages', array_values(array_filter(array_map('absint', (array) ($p['bx_tpl_pages'] ?? [])))));
    update_post_meta($post_id, 'bx_tpl_exclude', array_values(array_filter(array_map('absint', (array) ($p['bx_tpl_exclude'] ?? [])))));
    update_post_meta($post_id, 'bx_tpl_sticky', empty($p['bx_tpl_sticky']) ? 0 : 1);
    update_post_meta($post_id, 'bx_tpl_overlay', empty($p['bx_tpl_overlay']) ? 0 : 1);

    $trig = sanitize_key($p['bx_pop_trigger'] ?? 'click');
    update_post_meta($post_id, 'bx_pop_trigger', in_array($trig, ['click', 'load', 'scroll', 'exit'], true) ? $trig : 'click');
    $freq = sanitize_key($p['bx_pop_freq'] ?? 'always');
    update_post_meta($post_id, 'bx_pop_freq', in_array($freq, ['always', 'session', 'days'], true) ? $freq : 'always');
    $pos = sanitize_key($p['bx_pop_position'] ?? 'center');
    update_post_meta($post_id, 'bx_pop_position', in_array($pos, ['center', 'bottom-right', 'bottom-left'], true) ? $pos : 'center');
    update_post_meta($post_id, 'bx_pop_delay', min(600, absint($p['bx_pop_delay'] ?? 3)));
    update_post_meta($post_id, 'bx_pop_scroll', max(1, min(100, absint($p['bx_pop_scroll'] ?? 50))));
    update_post_meta($post_id, 'bx_pop_days', max(1, absint($p['bx_pop_days'] ?? 7)));
    update_post_meta($post_id, 'bx_pop_width', max(200, min(2000, absint($p['bx_pop_width'] ?? 640))));
    update_post_meta($post_id, 'bx_pop_padding', min(200, absint($p['bx_pop_padding'] ?? 30)));
    update_post_meta($post_id, 'bx_pop_radius', min(100, absint($p['bx_pop_radius'] ?? 10)));
    update_post_meta($post_id, 'bx_pop_bg', bx_sb_clean_color($p['bx_pop_bg'] ?? '#ffffff', '#ffffff'));
    update_post_meta($post_id, 'bx_pop_overlay', bx_sb_clean_color($p['bx_pop_overlay'] ?? 'rgba(0,0,0,0.6)', 'rgba(0,0,0,0.6)'));
    update_post_meta($post_id, 'bx_pop_close_bg', empty($p['bx_pop_close_bg']) ? 0 : 1);

    // Design templates on the blank Elementor Canvas so the theme header/footer do not get in the way.
    if (!get_post_meta($post_id, '_wp_page_template', true)) update_post_meta($post_id, '_wp_page_template', 'elementor_canvas');
    bx_sb_flush_cache();
});

/** Accepts #hex, rgb() and rgba() colours only. */
function bx_sb_clean_color($v, $default) {
    $v = trim((string) $v);
    if (preg_match('/^#[0-9a-fA-F]{3,8}$/', $v)) return $v;
    if (preg_match('/^rgba?\(\s*[\d.\s,%]+\)$/', $v)) return $v;
    return $default;
}

// Admin list columns.
add_filter('manage_bx_template_posts_columns', function ($cols) {
    $new = [];
    foreach ($cols as $k => $v) {
        $new[$k] = $v;
        if ($k === 'title') { $new['bx_type'] = 'Type'; $new['bx_where'] = 'Shows on'; $new['bx_use'] = 'Link / Shortcode'; }
    }
    return $new;
});
add_action('manage_bx_template_posts_custom_column', function ($col, $id) {
    $m = bx_sb_meta($id);
    if ($col === 'bx_type') echo esc_html(bx_sb_types()[$m['type']] ?? $m['type']);
    if ($col === 'bx_where') {
        if ($m['type'] === 'section') { echo '—'; return; }
        $map = ['all' => 'Entire site', 'front' => 'Home page', 'pages' => count($m['pages']) . ' selected page(s)', 'none' => 'Off'];
        echo esc_html($map[$m['location']] ?? '');
    }
    if ($col === 'bx_use') {
        if ($m['type'] === 'popup') echo '<code>#bx-popup-' . (int) $id . '</code>';
        if ($m['type'] === 'section') echo '<code>[bx_template id="' . (int) $id . '"]</code>';
    }
}, 10, 2);

/* ------------------------------------------------------------------------- *
 * 3. Picking the right template for the current page
 * ------------------------------------------------------------------------- */
function bx_sb_flush_cache() {
    delete_transient('bx_sb_templates');
}
add_action('deleted_post', 'bx_sb_flush_cache');
add_action('trashed_post', 'bx_sb_flush_cache');
add_action('transition_post_status', function ($new, $old, $post) {
    if ($post && $post->post_type === 'bx_template') bx_sb_flush_cache();
}, 10, 3);

/** All published header/footer/popup templates, newest first (cached). */
function bx_sb_all_templates() {
    $list = get_transient('bx_sb_templates');
    if (is_array($list)) return $list;
    $ids = get_posts([
        'post_type'      => 'bx_template',
        'post_status'    => 'publish',
        'posts_per_page' => 100,
        'orderby'        => ['menu_order' => 'DESC', 'date' => 'DESC'],
        'fields'         => 'ids',
        'no_found_rows'  => true,
    ]);
    $list = [];
    foreach ($ids as $id) {
        $m = bx_sb_meta($id);
        if ($m['type'] === 'section' || $m['location'] === 'none') continue;
        $list[] = ['id' => (int) $id, 'meta' => $m];
    }
    set_transient('bx_sb_templates', $list, DAY_IN_SECONDS);
    return $list;
}

function bx_sb_rule_matches($m) {
    $cur = is_singular() ? (int) get_queried_object_id() : 0;
    if ($cur && in_array($cur, $m['exclude'], true)) return false;
    switch ($m['location']) {
        case 'all':   return true;
        case 'front': return is_front_page();
        case 'pages': return $cur && in_array($cur, $m['pages'], true);
    }
    return false;
}

/** Should site templates be skipped on this request? (template preview, Elementor Canvas pages) */
function bx_sb_skip_request() {
    if (is_admin() || is_singular('bx_template')) return true;
    if (is_singular() && get_page_template_slug(get_queried_object_id()) === 'elementor_canvas') return true;
    return false;
}

/** Header/footer id for this page, or popups list. */
function bx_sb_current($type) {
    static $cache = [];
    if (isset($cache[$type])) return $cache[$type];
    $found = $type === 'popup' ? [] : 0;
    if (!bx_sb_skip_request()) {
        foreach (bx_sb_all_templates() as $t) {
            if ($t['meta']['type'] !== $type || !bx_sb_rule_matches($t['meta'])) continue;
            if ($type === 'popup') { $found[] = $t; } else { $found = $t['id']; break; }
        }
    }
    return $cache[$type] = $found;
}

function bx_sb_render($id) {
    if (!bx_sb_elementor_ready()) return '';
    $doc = \Elementor\Plugin::instance()->documents->get($id);
    if ($doc && $doc->is_built_with_elementor()) {
        return \Elementor\Plugin::instance()->frontend->get_builder_content_for_display($id, false);
    }
    // Not designed with Elementor yet: show the normal editor content.
    $post = get_post($id);
    return $post ? apply_filters('the_content', $post->post_content) : ''; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
}

function bx_sb_shortcode($atts) {
    $atts = shortcode_atts(['id' => 0], $atts, 'bx_template');
    $id = absint($atts['id']);
    if (!$id || get_post_type($id) !== 'bx_template' || get_post_status($id) !== 'publish') return '';
    static $depth = 0; // stop a template from including itself forever
    if ($depth > 3) return '';
    $depth++;
    $out = '<div class="bx-template bx-template-' . $id . '">' . bx_sb_render($id) . '</div>';
    $depth--;
    return $out;
}

/* ------------------------------------------------------------------------- *
 * 4. Frontend output: header, footer, popups, CSS, scripts
 * ------------------------------------------------------------------------- */
add_action('wp_enqueue_scripts', function () {
    wp_register_style('bx-site-builder', BX_SB_URL . 'frontend.css', [], BX_POWERKIT_DB_VERSION);
    wp_register_script('bx-site-builder', BX_SB_URL . 'frontend.js', [], BX_POWERKIT_DB_VERSION, true);
    wp_localize_script('bx-site-builder', 'bxSB', ['ajax' => admin_url('admin-ajax.php')]);
    wp_enqueue_style('bx-site-builder');
    wp_enqueue_script('bx-site-builder');

    // Load the Elementor CSS of the header/footer/popups in <head> so there is no flash of unstyled content.
    if (!bx_sb_elementor_ready()) return;
    $ids = array_filter([bx_sb_current('header'), bx_sb_current('footer')]);
    foreach (bx_sb_current('popup') as $p) $ids[] = $p['id'];
    foreach ($ids as $id) {
        if (class_exists('\Elementor\Core\Files\CSS\Post')) \Elementor\Core\Files\CSS\Post::create($id)->enqueue();
    }
    if ($ids) \Elementor\Plugin::instance()->frontend->enqueue_styles();
}, 20);

// Hello theme: hide its own header/footer when we provide both; otherwise hide the one we replace with CSS.
add_filter('hello_elementor_header_footer', function ($show) {
    return (bx_sb_current('header') && bx_sb_current('footer')) ? false : $show;
});

add_action('wp_head', function () {
    $s = bx_sb_settings();
    $css = '';
    if (bx_sb_current('header') && trim($s['hide_header_sel'])) $css .= wp_strip_all_tags($s['hide_header_sel']) . '{display:none !important;}';
    if (bx_sb_current('footer') && trim($s['hide_footer_sel'])) $css .= wp_strip_all_tags($s['hide_footer_sel']) . '{display:none !important;}';
    if (trim($s['global_css'])) $css .= "\n" . $s['global_css'];
    if ($css) echo '<style id="bx-site-builder-css">' . str_replace('</style', '', $css) . "</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- admin-written CSS, tags stripped.
}, 99);

add_action('wp_body_open', function () {
    $id = bx_sb_current('header');
    if (!$id) return;
    $m = bx_sb_meta($id);
    $cls = 'bx-site-header bx-template-' . $id . ($m['sticky'] ? ' is-sticky' : '') . ($m['overlay'] ? ' is-overlay' : '');
    echo '<header class="' . esc_attr($cls) . '" data-bx-header>' . bx_sb_render($id) . '</header>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor output.
}, 5);

add_action('wp_footer', function () {
    $id = bx_sb_current('footer');
    if ($id) echo '<footer class="bx-site-footer bx-template-' . (int) $id . '">' . bx_sb_render($id) . '</footer>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor output.

    foreach (bx_sb_current('popup') as $p) {
        $m = $p['meta'];
        $box = sprintf('max-width:%dpx;padding:%dpx;border-radius:%dpx;background:%s;', $m['pop_width'], $m['pop_padding'], $m['pop_radius'], $m['pop_bg']);
        printf(
            '<div class="bx-popup bx-popup--%1$s" id="bx-popup-%2$d" data-id="%2$d" data-trigger="%3$s" data-delay="%4$d" data-scroll="%5$d" data-freq="%6$s" data-days="%7$d" data-close-bg="%8$d" role="dialog" aria-modal="true" aria-hidden="true">'
            . '<div class="bx-popup__overlay" style="background:%9$s"></div>'
            . '<div class="bx-popup__box" style="%10$s"><button type="button" class="bx-popup__close" aria-label="Close">&times;</button>'
            . '<div class="bx-popup__content">%11$s</div></div></div>',
            esc_attr($m['pop_position']), (int) $p['id'], esc_attr($m['pop_trigger']), (int) $m['pop_delay'], (int) $m['pop_scroll'],
            esc_attr($m['pop_freq']), (int) $m['pop_days'], (int) $m['pop_close_bg'], esc_attr($m['pop_overlay']), esc_attr($box),
            bx_sb_render($p['id']) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor output.
        );
    }
}, 1);

/* ------------------------------------------------------------------------- *
 * 5. Elementor: widgets, category, custom CSS per element
 * ------------------------------------------------------------------------- */
add_action('elementor/elements/categories_registered', function ($manager) {
    $manager->add_category('brandix', ['title' => 'Brandix Kit', 'icon' => 'eicon-apps']);
});

add_action('elementor/widgets/register', function ($widgets) {
    require_once __DIR__ . '/site-builder/widget-form.php';
    require_once __DIR__ . '/site-builder/widget-nav-menu.php';
    $widgets->register(new \Bx_Form_Widget());
    $widgets->register(new \Bx_Nav_Menu_Widget());
});

// Dynamic tags (links that follow the site address, popup links, site info) — work in free Elementor.
add_action('elementor/dynamic_tags/register', function ($tags) {
    require_once __DIR__ . '/site-builder/dynamic-tags.php';
    $tags->register_group('brandix', ['title' => 'Brandix Kit']);
    foreach (['Bx_DT_Internal_Link', 'Bx_DT_Site_Url', 'Bx_DT_Popup', 'Bx_DT_Contact_Link', 'Bx_DT_Text', 'Bx_DT_Site_Logo'] as $cls) {
        $tags->register(new $cls());
    }
});

// Replace Elementor's "Custom CSS — Go Pro" teaser with a working Custom CSS box.
add_action('elementor/element/after_section_end', function ($element, $section_id) {
    if ($section_id !== 'section_custom_css_pro') return;
    $element->remove_control('section_custom_css_pro');
    $element->remove_control('custom_css_pro');
    $element->start_controls_section('bx_section_custom_css', [
        'label' => 'Custom CSS',
        'tab'   => \Elementor\Controls_Manager::TAB_ADVANCED,
    ]);
    $element->add_control('bx_custom_css', [
        'type'        => \Elementor\Controls_Manager::CODE,
        'label'       => 'Custom CSS',
        'language'    => 'css',
        'render_type' => 'ui',
        'show_label'  => false,
        'separator'   => 'none',
    ]);
    $element->add_control('bx_custom_css_help', [
        'type'            => \Elementor\Controls_Manager::RAW_HTML,
        'raw'             => 'Write <code>selector</code> to target this element.<br>Example: <code>selector .elementor-button { border-radius: 30px; }</code>',
        'content_classes' => 'elementor-descriptor',
    ]);
    $element->end_controls_section();
}, 10, 2);

add_action('elementor/element/parse_css', function ($post_css, $element) {
    if (class_exists('\Elementor\Core\DynamicTags\Dynamic_CSS') && $post_css instanceof \Elementor\Core\DynamicTags\Dynamic_CSS) return;
    $css = trim((string) $element->get_settings('bx_custom_css'));
    if ($css === '') return;
    $css = str_replace('selector', $post_css->get_element_unique_selector($element), $css);
    $post_css->get_stylesheet()->add_raw_css($css);
}, 10, 2);

// Live preview of the Custom CSS box inside the editor.
add_action('elementor/editor/after_enqueue_scripts', function () {
    wp_enqueue_script('bx-site-builder-editor', BX_SB_URL . 'editor.js', ['jquery'], BX_POWERKIT_DB_VERSION, true);
});

/* ------------------------------------------------------------------------- *
 * 6. Brandix Form: AJAX submit, email, saved submissions
 * ------------------------------------------------------------------------- */
add_action('wp_ajax_bx_form_submit', 'bx_sb_form_submit');
add_action('wp_ajax_nopriv_bx_form_submit', 'bx_sb_form_submit');

/** Find an element by id inside Elementor data. */
function bx_sb_find_element($elements, $id) {
    foreach ((array) $elements as $el) {
        if (($el['id'] ?? '') === $id) return $el;
        if (!empty($el['elements'])) {
            $found = bx_sb_find_element($el['elements'], $id);
            if ($found) return $found;
        }
    }
    return null;
}

/** Form settings are read from the saved page on the server, never from the browser. */
function bx_sb_form_settings($post_id, $form_id) {
    if (!$post_id || !$form_id || !bx_sb_elementor_ready()) return null;
    $doc = \Elementor\Plugin::instance()->documents->get($post_id);
    if (!$doc) return null;
    $el = bx_sb_find_element($doc->get_elements_data(), $form_id);
    if (!$el || ($el['widgetType'] ?? '') !== 'bx-form') return null;
    \Elementor\Plugin::instance()->widgets_manager->get_widget_types(); // make sure widgets are registered
    $widget = \Elementor\Plugin::instance()->elements_manager->create_element_instance($el);
    return $widget ? $widget->get_settings_for_display() : null;
}

/** Stable key used in the field's name="fields[KEY]" attribute. */
function bx_sb_field_key($f, $i) {
    return !empty($f['_id']) ? sanitize_key($f['_id']) : 'field_' . (int) $i; // default fields may not have an id yet
}

/** Short Field ID for shortcodes, conditions and webhooks. */
function bx_sb_field_cid($f, $i) {
    $cid = sanitize_key($f['custom_id'] ?? '');
    return $cid !== '' ? $cid : bx_sb_field_key($f, $i);
}

/** Does a conditional field show, given the other answers (cid => value)? */
function bx_sb_condition_met($f, $answers) {
    if (($f['cond_enable'] ?? '') !== 'yes' || trim($f['cond_field'] ?? '') === '') return true;
    $other = $answers[sanitize_key($f['cond_field'])] ?? '';
    $vals  = is_array($other) ? array_map('strval', $other) : [(string) $other];
    $vals  = array_filter($vals, 'strlen');
    $want  = strtolower(trim((string) ($f['cond_value'] ?? '')));
    $lower = array_map('strtolower', array_map('trim', $vals));
    switch ($f['cond_operator'] ?? 'is') {
        case 'not':      return !in_array($want, $lower, true);
        case 'contains': foreach ($lower as $v) if ($want !== '' && strpos($v, $want) !== false) return true; return false;
        case 'filled':   return !empty($lower);
        case 'empty':    return empty($lower);
        default:         return in_array($want, $lower, true);
    }
}

/** Replace [field id="x"], [all-fields], [site-name], [form-name], [page-url] in a message. */
function bx_sb_merge_tags($text, $answers, $ctx, $html = true) {
    $text = (string) $text;
    // Email bodies are escaped before this runs, so the quotes may arrive as &quot; or &#039;.
    $q = '(?:["\']|&quot;|&#0?39;)?';
    $text = preg_replace_callback('/\[field\s+id=' . $q . '([a-z0-9_\-]+)' . $q . '\s*\]/i', function ($m) use ($answers, $html) {
        $v = $answers[sanitize_key($m[1])] ?? '';
        $v = is_array($v) ? implode(', ', $v) : (string) $v;
        return $html ? esc_html($v) : $v;
    }, $text);
    return str_replace(
        ['[site-name]', '[form-name]', '[page-url]', '[all-fields]'],
        [wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES), $ctx['form_name'], $ctx['page_url'], $html ? $ctx['table'] : $ctx['text']],
        $text
    );
}

/** Uploads go to wp-content/uploads/brandix-forms/YYYY/MM with random file names. */
function bx_sb_upload_dir($dirs) {
    $sub = '/brandix-forms' . $dirs['subdir'];
    $dirs['path'] = $dirs['basedir'] . $sub;
    $dirs['url']  = $dirs['baseurl'] . $sub;
    $dirs['subdir'] = $sub;
    return $dirs;
}

function bx_sb_form_submit() {
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- public form on cached pages; protected by honeypot, timing and rate limit instead of a nonce.
    $post    = wp_unslash($_POST);
    $uploads = [];     // ['url' => , 'path' => ]
    // A rejected submission must not leave its already-saved files on the server.
    $fail    = function ($msg) use (&$uploads) {
        foreach ($uploads as $u) wp_delete_file($u['path']);
        wp_send_json_error(['message' => $msg]);
    };
    $post_id = absint($post['post_id'] ?? 0);
    $form_id = sanitize_key($post['form_id'] ?? '');
    $s = bx_sb_form_settings($post_id, $form_id);
    if (!$s) $fail('This form could not be found. Please refresh the page and try again.');

    $error_msg = $s['error_message'] ?: 'Something went wrong. Please try again.';
    $ok_msg    = $s['success_message'] ?: 'Thank you! Your message has been sent.';
    $req_msg   = $s['required_message'] ?: 'Please fill in all required fields.';

    // Spam checks: hidden field filled, sent too fast, or too many submissions from one IP.
    if (!empty($post['bx_hp'])) wp_send_json_success(['message' => $ok_msg]);
    $ts = absint($post['bx_ts'] ?? 0);
    if (!$ts || (time() - $ts) < 2) $fail($error_msg);
    $rl_key = 'bx_form_rl_' . md5(bx_client_ip());
    $count = (int) get_transient($rl_key);
    if ($count >= 15) $fail('Too many messages sent. Please try again later.');

    $captcha_error = bx_ts_verify($post['cf-turnstile-response'] ?? '');
    if ($captcha_error !== '') $fail($captcha_error);

    $values = (array) ($post['fields'] ?? []);
    $fields = array_values((array) $s['form_fields']);

    // Pass 1: raw answers by Field ID, so conditions can be checked on the server too.
    $raw_answers = [];
    foreach ($fields as $i => $f) {
        $raw = $values[bx_sb_field_key($f, $i)] ?? '';
        $raw_answers[bx_sb_field_cid($f, $i)] = is_array($raw) ? array_map('sanitize_text_field', $raw) : sanitize_text_field((string) $raw);
    }

    $rows = [];        // label + value, for the email table / submissions
    $answers = [];     // cid => value, for merge tags / webhook
    $reply_to = '';
    foreach ($fields as $i => $f) {
        $type  = ($f['field_type'] ?? '') ?: 'text';
        if (in_array($type, ['step', 'html'], true)) continue;
        if (!bx_sb_condition_met($f, $raw_answers)) continue; // hidden by conditional logic: ignore
        $key   = bx_sb_field_key($f, $i);
        $cid   = bx_sb_field_cid($f, $i);
        $label = trim($f['field_label'] ?? '') ?: ucfirst($type);
        $raw   = $values[$key] ?? '';
        $required = ($f['required'] ?? '') === 'yes';

        if ($type === 'checkbox') {
            $opts = bx_sb_lines($f['field_options'] ?? '');
            $val = implode(', ', array_values(array_intersect(array_map('sanitize_text_field', (array) $raw), $opts)));
        } elseif ($type === 'select' || $type === 'radio') {
            $val = sanitize_text_field(is_array($raw) ? '' : $raw);
            if ($val !== '' && !in_array($val, bx_sb_lines($f['field_options'] ?? ''), true)) $val = '';
        } elseif ($type === 'acceptance') {
            $val = empty($raw) ? '' : 'Yes';
        } elseif ($type === 'textarea') {
            $val = sanitize_textarea_field(is_array($raw) ? '' : $raw);
        } elseif ($type === 'email') {
            $val = sanitize_email(is_array($raw) ? '' : $raw);
            if ($val === '' && trim((string) $raw) !== '') $fail('Please enter a valid email address.');
            if ($val && !$reply_to) $reply_to = $val;
        } elseif ($type === 'url') {
            $val = esc_url_raw(is_array($raw) ? '' : $raw);
        } elseif ($type === 'number') {
            $val = is_numeric($raw) ? (string) (0 + $raw) : '';
            if ($val !== '' && ($f['num_min'] ?? '') !== '' && $f['num_min'] !== null && $val < $f['num_min']) $fail($label . ': the number is too small.');
            if ($val !== '' && ($f['num_max'] ?? '') !== '' && $f['num_max'] !== null && $val > $f['num_max']) $fail($label . ': the number is too big.');
        } elseif ($type === 'tel') {
            $val = sanitize_text_field(is_array($raw) ? '' : $raw);
            // Brandix Kit → Modules → Regional Phone Validation (same rule as the Elementor Pro form)
            if (function_exists('bds_phone_validation_error')) {
                $phone_error = bds_phone_validation_error($val);
                if ($phone_error !== '') $fail($phone_error);
            }
        } elseif ($type === 'hidden') {
            $src = ($f['hidden_source'] ?? '') ?: 'static';
            $val = $src === 'static' ? sanitize_text_field($f['field_value'] ?? '') : sanitize_text_field(is_array($raw) ? '' : $raw);
        } elseif ($type === 'upload') {
            $files = bx_sb_collect_files($key);
            $max_files = ($f['multiple'] ?? '') === 'yes' ? max(1, (int) ($f['max_files'] ?? 3)) : 1;
            if (count($files) > $max_files) $fail($label . ': please upload no more than ' . $max_files . ' file(s).');
            $allowed = array_filter(array_map('trim', explode(',', strtolower((string) ($f['file_types'] ?? '')))));
            $max_bytes = max(1, (int) ($f['max_size'] ?? 5)) * MB_IN_BYTES;
            $urls = [];
            foreach ($files as $file) {
                if (!empty($file['error'])) $fail($label . ': the file could not be uploaded.');
                if ($file['size'] > $max_bytes) $fail($label . ': ' . sanitize_file_name($file['name']) . ' is too large.');
                $check = wp_check_filetype_and_ext($file['tmp_name'], $file['name']);
                $ext = strtolower((string) ($check['ext'] ?: pathinfo($file['name'], PATHINFO_EXTENSION)));
                if (!$check['ext'] || ($allowed && !in_array($ext, $allowed, true)) || in_array($ext, ['php', 'phtml', 'phar', 'js', 'html', 'htm', 'svg', 'exe'], true)) {
                    $fail($label . ': this file type is not allowed.');
                }
                $file['name'] = wp_generate_password(12, false) . '-' . sanitize_file_name($file['name']);
                require_once ABSPATH . 'wp-admin/includes/file.php';
                add_filter('upload_dir', 'bx_sb_upload_dir');
                $moved = wp_handle_upload($file, ['test_form' => false]);
                remove_filter('upload_dir', 'bx_sb_upload_dir');
                if (empty($moved['url'])) $fail($label . ': the file could not be saved.');
                // Stop folder listing in the uploads folder
                $base = trailingslashit(wp_upload_dir()['basedir']) . 'brandix-forms/';
                if (!file_exists($base . 'index.php')) { @file_put_contents($base . 'index.php', "<?php // Silence is golden.\n"); @file_put_contents($base . '.htaccess', "Options -Indexes\n"); } // phpcs:ignore
                $uploads[] = ['url' => $moved['url'], 'path' => $moved['file']];
                $urls[] = $moved['url'];
            }
            $val = implode("\n", $urls);
        } else {
            $val = sanitize_text_field(is_array($raw) ? '' : $raw);
        }
        if ($required && $val === '') $fail($req_msg . ' (' . $label . ')');
        $rows[] = ['label' => $label, 'value' => $val];
        $answers[$cid] = $val;
    }
    set_transient($rl_key, $count + 1, HOUR_IN_SECONDS);

    $page_url  = esc_url_raw($post['page_url'] ?? '');
    $form_name = $s['form_name'] ?: 'Website form';

    // Answers as an HTML table and as plain text
    $table = '<table cellpadding="8" cellspacing="0" style="border-collapse:collapse;font-family:Arial,sans-serif;font-size:14px">';
    $text  = '';
    foreach ($rows as $r) {
        $cell = esc_html($r['value']);
        if (preg_match('#^https?://\S+$#m', $r['value'])) $cell = preg_replace('#(https?://\S+)#', '<a href="$1">$1</a>', $cell);
        $table .= '<tr><td style="border:1px solid #e5e5e5;background:#f7f7f7;font-weight:bold;vertical-align:top">' . esc_html($r['label']) . '</td>'
                . '<td style="border:1px solid #e5e5e5">' . nl2br($cell) . '</td></tr>';
        $text  .= $r['label'] . ': ' . $r['value'] . "\n";
    }
    $table .= '</table>';
    $ctx = ['form_name' => $form_name, 'page_url' => $page_url, 'table' => $table, 'text' => $text];

    // 1. Email to the site owner
    $sent = true;
    $mail = null; // kept with the submission so the email can be sent again
    if (($s['send_email'] ?? 'yes') === 'yes') {
        $to = array_filter(array_map('sanitize_email', array_map('trim', explode(',', (string) $s['email_to']))));
        if (!$to) $to = [get_option('admin_email')];
        $subject = bx_sb_merge_tags((string) $s['email_subject'], $answers, $ctx, false);
        $body_raw = (string) ($s['email_content'] ?: '[all-fields]');
        if (strpos($body_raw, '[all-fields]') === false) $body_raw .= "\n\n[all-fields]";
        $body = bx_sb_merge_tags(nl2br(esc_html($body_raw)), $answers, $ctx, true);
        $headers = ['Content-Type: text/html; charset=UTF-8'];
        if ($reply_to) $headers[] = 'Reply-To: ' . $reply_to;
        foreach (array_filter(array_map('trim', explode(',', (string) ($s['email_cc'] ?? '')))) as $cc) {
            $is_bcc = stripos($cc, 'bcc:') === 0;
            $addr = sanitize_email($is_bcc ? substr($cc, 4) : $cc);
            if ($addr) $headers[] = ($is_bcc ? 'Bcc: ' : 'Cc: ') . $addr;
        }
        $attach = (($s['attach_files'] ?? 'yes') === 'yes') ? wp_list_pluck($uploads, 'path') : [];
        $meta_line = '<p style="font-family:Arial,sans-serif;font-size:12px;color:#888">Sent from: ' . esc_html($page_url) . '</p>';
        $mail = ['to' => array_values($to), 'subject' => wp_strip_all_tags($subject), 'body' => $body . $meta_line, 'headers' => $headers, 'files' => $attach];
        $sent = wp_mail($mail['to'], $mail['subject'], $mail['body'], $mail['headers'], $mail['files']);
    }

    // 2. Auto-reply to the visitor
    if (($s['autoreply'] ?? '') === 'yes' && $reply_to && bx_sb_autoreply_allowed($reply_to)) {
        // The visitor chooses the recipient, so links they typed are removed to make spam relaying pointless.
        $safe_answers = array_map('bx_sb_strip_links', $answers);
        $safe_ctx = array_merge($ctx, [
            'table'    => bx_sb_strip_links($table),
            'text'     => bx_sb_strip_links($text),
            'page_url' => wp_http_validate_url($page_url) && wp_parse_url($page_url, PHP_URL_HOST) === wp_parse_url(home_url(), PHP_URL_HOST) ? $page_url : home_url('/'),
        ]);
        $subject = bx_sb_merge_tags((string) $s['autoreply_subject'], $safe_answers, $safe_ctx, false);
        $body = bx_sb_merge_tags(nl2br(esc_html((string) $s['autoreply_message'])), $safe_answers, $safe_ctx, true);
        if (($s['autoreply_copy'] ?? '') === 'yes') $body .= '<br><br>' . $safe_ctx['table'];
        $first_to = trim(explode(',', (string) $s['email_to'])[0] ?? '');
        $h = ['Content-Type: text/html; charset=UTF-8'];
        if (is_email($first_to)) $h[] = 'Reply-To: ' . $first_to;
        wp_mail($reply_to, wp_strip_all_tags($subject), $body, $h);
    }

    // 3. Webhook (Zapier / Make / CRM)
    if (($s['webhook'] ?? '') === 'yes' && wp_http_validate_url((string) ($s['webhook_url'] ?? ''))) {
        wp_remote_post($s['webhook_url'], [
            'timeout'  => 5,
            'blocking' => false,
            'headers'  => ['Content-Type' => 'application/json'],
            'body'     => wp_json_encode(['form' => $form_name, 'page_url' => $page_url, 'submitted_at' => gmdate('c'), 'fields' => $answers]),
        ]);
    }

    // 4. Save a copy in Brandix Kit → Form Submissions
    $save = ($s['save_submission'] ?? 'yes') === 'yes' && bx_sb_submissions_enabled();
    if ($save) {
        $sub_id = bx_sb_save_submission($form_name, $rows, $page_url, $sent);
        if ($mail && $sub_id && !is_wp_error($sub_id)) update_post_meta($sub_id, 'bx_mail', wp_slash($mail));
    }

    // Never report success for a message that went nowhere (email failed, or every destination is off).
    $nowhere = !bx_sb_submissions_enabled() && ($s['send_email'] ?? 'yes') !== 'yes' && ($s['webhook'] ?? '') !== 'yes';
    if (!$save && (!$sent || $nowhere)) {
        // A webhook may already have received the file links, so keep the files in that case.
        if (($s['webhook'] ?? '') === 'yes') $uploads = [];
        $fail($error_msg);
    }
    do_action('bx_form_submitted', $answers, $form_name, $s);
    wp_send_json_success([
        'message'  => $ok_msg,
        'redirect' => !empty($s['redirect_url']['url']) ? esc_url_raw($s['redirect_url']['url']) : '',
    ]);
    // phpcs:enable
}

/** Auto-reply limits: 3 per recipient and 5 per visitor IP each hour. */
function bx_sb_autoreply_allowed($email) {
    $limits = [
        'bx_ar_to_' . md5(strtolower($email)) => 3,
        'bx_ar_ip_' . md5(bx_client_ip())     => 5,
    ];
    foreach ($limits as $key => $max) {
        if ((int) get_transient($key) >= $max) return false;
    }
    foreach ($limits as $key => $max) set_transient($key, (int) get_transient($key) + 1, HOUR_IN_SECONDS);
    return true;
}

/** Replace web addresses (and the links built from them) with a placeholder. */
function bx_sb_strip_links($text) {
    $text = preg_replace('#<a\s[^>]*>.*?</a>#is', '[link removed]', (string) $text);
    return preg_replace('#(?:https?://|www\.)[^\s<"\']+#i', '[link removed]', $text);
}

/** Files posted for one upload field, as a flat list. */
function bx_sb_collect_files($key) {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- validated per file in bx_sb_form_submit().
    $all = $_FILES['fields'] ?? null;
    if (!$all || !isset($all['name'][$key])) return [];
    $out = [];
    foreach ((array) $all['name'][$key] as $n => $name) {
        if ($name === '' || (int) $all['error'][$key][$n] === UPLOAD_ERR_NO_FILE) continue;
        $out[] = [
            'name'     => $name,
            'type'     => $all['type'][$key][$n],
            'tmp_name' => $all['tmp_name'][$key][$n],
            'error'    => (int) $all['error'][$key][$n],
            'size'     => (int) $all['size'][$key][$n],
        ];
    }
    return $out;
}

/** Store one submission (used by the Brandix Form and the Elementor Pro form). */
function bx_sb_save_submission($form_name, $rows, $page_url, $sent, $source = 'Brandix Form') {
    $sub_id = wp_insert_post([
        'post_type'   => 'bx_submission',
        'post_status' => 'publish',
        'post_title'  => $form_name . ' — ' . wp_date('j M Y, H:i'),
    ]);
    if ($sub_id && !is_wp_error($sub_id)) {
        update_post_meta($sub_id, 'bx_rows', wp_slash($rows)); // meta functions strip slashes
        update_post_meta($sub_id, 'bx_page', $page_url);
        update_post_meta($sub_id, 'bx_ip', bx_client_ip());
        update_post_meta($sub_id, 'bx_form', $form_name);
        update_post_meta($sub_id, 'bx_source', $source);
        update_post_meta($sub_id, 'bx_email_sent', $sent ? 1 : 0);
    }
    return $sub_id;
}

// Elementor Pro form: also save its entries in Brandix Kit → Form Submissions (one inbox for both forms).
add_action('elementor_pro/forms/new_record', function ($record, $handler) {
    if (!bx_sb_submissions_enabled() || empty(bx_sb_settings()['save_pro_forms'])) return;
    $rows = [];
    foreach ((array) $record->get('fields') as $field) {
        if (in_array($field['type'] ?? '', ['step', 'html', 'honeypot', 'recaptcha', 'recaptcha_v3'], true)) continue;
        $rows[] = ['label' => ($field['title'] ?? '') ?: ($field['id'] ?? ''), 'value' => is_array($field['value'] ?? '') ? implode(', ', $field['value']) : (string) ($field['value'] ?? '')];
    }
    $meta = (array) $record->get('meta');
    $page = $meta['page_url']['value'] ?? (wp_get_referer() ?: '');
    $name = (string) $record->get_form_settings('form_name');
    bx_sb_save_submission(($name ?: 'Elementor Form'), $rows, esc_url_raw($page), true, 'Elementor Pro Form');
}, 20, 2);

function bx_sb_lines($text) {
    $lines = array_map('trim', preg_split('/\r\n|\r|\n/', (string) $text));
    return array_values(array_filter($lines, 'strlen'));
}

// Submission screens
add_action('add_meta_boxes_bx_submission', function () {
    remove_meta_box('submitdiv', 'bx_submission', 'side');
    add_meta_box('bx_sub_data', 'Submission', function ($post) {
        $rows = (array) get_post_meta($post->ID, 'bx_rows', true);
        echo '<table class="widefat striped"><tbody>';
        foreach ($rows as $r) {
            echo '<tr><th style="width:200px">' . esc_html($r['label'] ?? '') . '</th><td>' . nl2br(esc_html($r['value'] ?? '')) . '</td></tr>';
        }
        echo '</tbody></table>';
        echo '<p><strong>Page:</strong> ' . esc_html(get_post_meta($post->ID, 'bx_page', true)) . '<br><strong>IP:</strong> ' . esc_html(get_post_meta($post->ID, 'bx_ip', true))
            . '<br><strong>Form type:</strong> ' . esc_html(get_post_meta($post->ID, 'bx_source', true) ?: 'Brandix Form') . '<br><strong>Email sent:</strong> ' . (get_post_meta($post->ID, 'bx_email_sent', true) ? 'Yes' : 'No — check Email Logs') . '<br><strong>Date:</strong> ' . esc_html(get_the_date('j M Y, H:i', $post)) . '</p>';
    }, 'bx_submission', 'normal', 'high');
});
add_filter('manage_bx_submission_posts_columns', function () {
    return ['cb' => '<input type="checkbox">', 'title' => 'Submission', 'bx_from' => 'From', 'bx_page' => 'Page', 'date' => 'Date'];
});
add_action('manage_bx_submission_posts_custom_column', function ($col, $id) {
    if ($col === 'bx_page') echo esc_html(wp_parse_url((string) get_post_meta($id, 'bx_page', true), PHP_URL_PATH) ?: '—');
    if ($col === 'bx_from') {
        $rows = (array) get_post_meta($id, 'bx_rows', true);
        $bits = [];
        foreach (array_slice($rows, 0, 2) as $r) if (!empty($r['value'])) $bits[] = $r['value'];
        echo esc_html(implode(' · ', $bits) ?: '—');
    }
}, 10, 2);
add_filter('post_row_actions', function ($actions, $post) {
    if ($post->post_type === 'bx_submission') {
        unset($actions['inline hide-if-no-js']);
        $actions['edit'] = '<a href="' . esc_url(get_edit_post_link($post->ID)) . '">View</a>';
    }
    return $actions;
}, 10, 2);

/* ------------------------------------------------------------------------- *
 * 7. Admin page: Brandix Kit → Site Builder
 * ------------------------------------------------------------------------- */
add_action('admin_init', function () {
    register_setting('bx_sb_group', 'bx_site_builder', ['sanitize_callback' => function ($in) {
        $in = (array) $in;
        return [
            'global_css'      => current_user_can('unfiltered_html') ? str_replace('</style', '', (string) ($in['global_css'] ?? '')) : wp_strip_all_tags((string) ($in['global_css'] ?? '')),
            'hide_header_sel' => sanitize_text_field($in['hide_header_sel'] ?? ''),
            'hide_footer_sel' => sanitize_text_field($in['hide_footer_sel'] ?? ''),
            'biz_phone'       => sanitize_text_field($in['biz_phone'] ?? ''),
            'biz_whatsapp'    => sanitize_text_field($in['biz_whatsapp'] ?? ''),
            'biz_email'       => sanitize_email($in['biz_email'] ?? ''),
            'biz_address'     => sanitize_textarea_field($in['biz_address'] ?? ''),
            'save_pro_forms'  => empty($in['save_pro_forms']) ? 0 : 1,
        ];
    }]);
});

add_action('admin_menu', function () {
    // Added after the main Brandix Kit page, so "Brandix Kit" still opens the main settings.
    add_submenu_page('brandix-powerkit', 'Site Builder', 'Site Builder', 'manage_options', 'brandix-site-builder', 'bx_sb_admin_page');
    add_submenu_page('brandix-powerkit', 'Site Templates', 'Site Templates', 'edit_pages', 'edit.php?post_type=bx_template');
    if (bx_sb_submissions_enabled()) {
        add_submenu_page('brandix-powerkit', 'Form Submissions', 'Form Submissions', 'edit_others_posts', 'edit.php?post_type=bx_submission');
    }
}, 20);

// Keep the Brandix Kit menu open and highlighted on template / submission screens.
add_filter('parent_file', function ($parent) {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    return ($screen && in_array($screen->post_type, ['bx_template', 'bx_submission'], true)) ? 'brandix-powerkit' : $parent;
});
add_filter('submenu_file', function ($sub) {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if ($screen && in_array($screen->post_type, ['bx_template', 'bx_submission'], true)) return 'edit.php?post_type=' . $screen->post_type;
    return $sub;
});

function bx_sb_admin_page() {
    $s = bx_sb_settings();
    $new = function ($type) { return esc_url(admin_url('post-new.php?post_type=bx_template&bx_type=' . $type)); };
    $count = function ($type) {
        $n = 0;
        foreach (get_posts(['post_type' => 'bx_template', 'post_status' => 'publish', 'posts_per_page' => 100, 'fields' => 'ids']) as $id) {
            if (bx_sb_meta($id)['type'] === $type) $n++;
        }
        return $n;
    };
    ?>
    <div class="wrap bx-page">
        <h1>Site Builder <span style="font-size:13px;color:#646970;font-weight:400">— Elementor Pro features for free Elementor</span></h1>
        <?php if (!bx_sb_elementor_ready()): ?>
            <div class="notice notice-error"><p>Elementor is not active. Install and activate the free Elementor plugin first.</p></div>
        <?php endif; ?>
        <?php if (defined('ELEMENTOR_PRO_VERSION')): ?>
            <div class="notice notice-warning"><p>Elementor Pro is also active. Do not use a Pro header/footer and a Brandix header/footer on the same site at the same time.</p></div>
        <?php endif; ?>
        <style>
            .bx-sb-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 16px; margin: 20px 0; }
            .bx-sb-card { background: #fff; border: 1px solid #dcdcde; border-radius: 8px; padding: 18px 20px; }
            .bx-sb-card h3 { margin: 0 0 6px; font-size: 15px; }
            .bx-sb-card p { margin: 0 0 12px; color: #50575e; }
            .bx-sb-card .count { float: right; background: #f0f0f1; border-radius: 20px; padding: 2px 10px; font-size: 12px; }
        </style>
        <div class="bx-sb-grid">
            <div class="bx-sb-card"><span class="count"><?php echo (int) $count('header'); ?></span><h3>Header</h3><p>Design the site header with Elementor. Sticky and transparent options.</p><a class="button button-primary" href="<?php echo $new('header'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">Add Header</a></div>
            <div class="bx-sb-card"><span class="count"><?php echo (int) $count('footer'); ?></span><h3>Footer</h3><p>Design the site footer with Elementor.</p><a class="button button-primary" href="<?php echo $new('footer'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">Add Footer</a></div>
            <div class="bx-sb-card"><span class="count"><?php echo (int) $count('popup'); ?></span><h3>Popup</h3><p>Opens on button click, after a delay, on scroll or on exit intent.</p><a class="button button-primary" href="<?php echo $new('popup'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">Add Popup</a></div>
            <div class="bx-sb-card"><span class="count"><?php echo (int) $count('section'); ?></span><h3>Reusable Section</h3><p>Design once, place on many pages with a shortcode.</p><a class="button button-primary" href="<?php echo $new('section'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">Add Section</a></div>
        </div>
        <p>
            <a class="button" href="<?php echo esc_url(admin_url('edit.php?post_type=bx_template')); ?>">All Site Templates</a>
            <?php if (bx_sb_submissions_enabled()): ?><a class="button" href="<?php echo esc_url(admin_url('edit.php?post_type=bx_submission')); ?>">Form Submissions</a><?php endif; ?>
            <a class="button" href="<?php echo esc_url(admin_url('nav-menus.php')); ?>">Menus</a>
        </p>
        <div class="bx-sb-card" style="max-width:900px">
            <h3>Elementor widgets added</h3>
            <p>In the Elementor panel search for <strong>Brandix Form</strong> and <strong>Brandix Nav Menu</strong> (category "Brandix Kit").
               Every element also gets a working <strong>Advanced → Custom CSS</strong> box.</p>
            <h3 style="margin-top:14px">Dynamic links (staging → live safe)</h3>
            <p>In any Link field click the <strong>Dynamic Tags</strong> icon (database icon) and pick from <strong>Brandix Kit</strong>:
               <strong>Internal Link</strong> (choose a page), <strong>Site URL + Path</strong>, <strong>Open Popup</strong>, <strong>Contact Link</strong>.
               Text fields get <strong>Site Info</strong> (site title, current year, phone…), image fields get <strong>Site Logo</strong>.
               These links are built from the current site address, so they keep working after moving from staging to the live domain.</p>
        </div>

        <form method="post" action="options.php" style="max-width:900px;margin-top:20px">
            <?php settings_fields('bx_sb_group'); ?>
            <div class="bx-sb-card">
                <h3>Site-wide Custom CSS</h3>
                <p>Loads on every page, after Elementor styles.</p>
                <textarea name="bx_site_builder[global_css]" rows="12" style="width:100%;font-family:monospace"><?php echo esc_textarea($s['global_css']); ?></textarea>
            </div>
            <div class="bx-sb-card" style="margin-top:16px">
                <h3>Forms</h3>
                <p><label><input type="hidden" name="bx_site_builder[save_pro_forms]" value="0"><input type="checkbox" name="bx_site_builder[save_pro_forms]" value="1" <?php checked($s['save_pro_forms'], 1); ?>>
                    Also save <strong>Elementor Pro form</strong> entries in Brandix Kit → Form Submissions (one inbox for both forms)</label></p>
                <p class="description">Regional phone validation (Modules tab) and Email Delivery / Email Logs work for both the Brandix Form and the Elementor Pro form.</p>
            </div>
            <div class="bx-sb-card" style="margin-top:16px">
                <h3>Business Details</h3>
                <p>Used by the dynamic tags <strong>Contact Link</strong> and <strong>Site Info</strong>. Change the number here once and every button and text updates.</p>
                <p><label>Phone<br><input type="text" class="regular-text" name="bx_site_builder[biz_phone]" value="<?php echo esc_attr($s['biz_phone']); ?>" placeholder="01202 080 151"></label></p>
                <p><label>WhatsApp number (if different, with country code)<br><input type="text" class="regular-text" name="bx_site_builder[biz_whatsapp]" value="<?php echo esc_attr($s['biz_whatsapp']); ?>" placeholder="447700900123"></label></p>
                <p><label>Email<br><input type="email" class="regular-text" name="bx_site_builder[biz_email]" value="<?php echo esc_attr($s['biz_email']); ?>" placeholder="info@yoursite.co.uk"></label></p>
                <p><label>Address<br><textarea name="bx_site_builder[biz_address]" rows="2" class="large-text"><?php echo esc_textarea($s['biz_address']); ?></textarea></label></p>
            </div>
            <div class="bx-sb-card" style="margin-top:16px">
                <h3>Theme header/footer to hide</h3>
                <p>When a Brandix header or footer is shown, these theme parts are hidden. The defaults work for Hello, Astra and most themes.</p>
                <p><label>Header selector<br><input type="text" class="large-text" name="bx_site_builder[hide_header_sel]" value="<?php echo esc_attr($s['hide_header_sel']); ?>"></label></p>
                <p><label>Footer selector<br><input type="text" class="large-text" name="bx_site_builder[hide_footer_sel]" value="<?php echo esc_attr($s['hide_footer_sel']); ?>"></label></p>
            </div>
            <?php submit_button('Save Settings'); ?>
        </form>
    </div>
    <?php
}
