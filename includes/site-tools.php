<?php
/**
 * Brandix PowerKit — email failure alert and settings Export / Import.
 */
if (!defined('ABSPATH')) exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- redirect rules live in the plugin's own table.

/* ------------------------------------------------------------------------- *
 * Email failure alert
 * ------------------------------------------------------------------------- */
add_action('wp_mail_failed', function ($error) {
    $h = (array) get_option('bx_mail_health', []);
    update_option('bx_mail_health', [
        'count' => (int) ($h['count'] ?? 0) + 1,
        'time'  => time(),
        'error' => substr(sanitize_text_field($error->get_error_message()), 0, 300),
    ], false);
});
add_action('wp_mail_succeeded', function () {
    if (get_option('bx_mail_health')) delete_option('bx_mail_health');
});

add_action('admin_notices', function () {
    if (!bx_on('enable_mail_alert', 1) || !current_user_can('manage_options')) return;
    $h = get_option('bx_mail_health');
    if (empty($h['count'])) return;
    $links = '<a href="' . esc_url(admin_url('admin.php?page=brandix-powerkit#email')) . '">Check Email Delivery</a>';
    if (bx_on('enable_email_logging')) $links .= ' | <a href="' . esc_url(admin_url('admin.php?page=brandix-email-logs')) . '">Email Logs</a>';
    $links .= ' | <a href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=bx_mail_alert_dismiss'), 'bx_mail_alert_dismiss')) . '">Dismiss</a>';
    echo '<div class="notice notice-error"><p><strong>Brandix Kit: website email is failing.</strong> '
        . esc_html(sprintf('%d email(s) failed since the last successful one. Latest (%s): %s', $h['count'], wp_date('j M, H:i', $h['time']), $h['error']))
        . '<br>' . wp_kses_post($links) . '</p></div>';
});
add_action('admin_post_bx_mail_alert_dismiss', function () {
    if (!current_user_can('manage_options')) wp_die('Access denied.');
    check_admin_referer('bx_mail_alert_dismiss');
    delete_option('bx_mail_health');
    wp_safe_redirect(wp_get_referer() ?: admin_url());
    exit;
});

/* ------------------------------------------------------------------------- *
 * Export / Import
 * ------------------------------------------------------------------------- */
function bx_io_options() {
    return ['sb_options', 'bx_cookie_options', 'bx_bottom_nav', 'bx_site_builder', 'bx_extras'];
}

/** Passwords and API keys never leave the site. */
function bx_io_secret_keys() {
    return ['smtp_pass', 'google_client_secret', 'outlook_client_secret', 'smtp2go_api_key', 'ts_secret'];
}

function bx_io_export_data() {
    global $wpdb;
    $options = [];
    foreach (bx_io_options() as $name) {
        $value = get_option($name, null);
        if (!is_array($value)) continue;
        foreach (bx_io_secret_keys() as $k) unset($value[$k]);
        $options[$name] = $value;
    }
    return [
        'plugin'    => 'brandix-powerkit',
        'version'   => BX_POWERKIT_DB_VERSION,
        'site'      => home_url('/'),
        'exported'  => gmdate('c'),
        'options'   => $options,
        'redirects' => (array) $wpdb->get_results($wpdb->prepare("SELECT source, target, code FROM %i WHERE enabled = 1", bx_redir_table()), ARRAY_A),
    ];
}

/** Apply an export file. Returns a summary or WP_Error. */
function bx_io_import_data($data) {
    if (!is_array($data) || ($data['plugin'] ?? '') !== 'brandix-powerkit' || !is_array($data['options'] ?? null)) {
        return new WP_Error('bx_io', 'This is not a Brandix Kit settings file.');
    }
    $count = 0;
    foreach (bx_io_options() as $name) {
        $value = $data['options'][$name] ?? null;
        if (!is_array($value)) continue;
        $old = (array) get_option($name, []);
        // Keep this site's own passwords and keys, whatever the file contains.
        foreach (bx_io_secret_keys() as $k) unset($value[$k]);
        // Site Builder registers its sanitiser only while the module is on.
        if ($name === 'bx_site_builder' && !has_filter('sanitize_option_bx_site_builder')) {
            foreach ($value as $k => $v) $value[$k] = $k === 'save_pro_forms' ? (int) !empty($v) : str_replace('</style', '', sanitize_textarea_field(is_scalar($v) ? (string) $v : ''));
        }
        // The settings sanitisers treat a missing secret as "keep the saved one".
        update_option($name, $value);
        // Where no sanitiser ran, put the saved secrets back.
        $new = (array) get_option($name, []);
        $restored = false;
        foreach (bx_io_secret_keys() as $k) {
            if (!empty($old[$k]) && empty($new[$k])) { $new[$k] = $old[$k]; $restored = true; }
        }
        if ($restored) update_option($name, $new);
        $count++;
    }
    $rules = 0;
    foreach ((array) ($data['redirects'] ?? []) as $r) {
        $rule = bx_redir_validate((string) ($r['source'] ?? ''), (string) ($r['target'] ?? ''), (int) ($r['code'] ?? 301));
        if (is_wp_error($rule)) continue;
        bx_redir_upsert($rule);
        $rules++;
    }
    bx_redir_rebuild_cache();
    return sprintf('Imported %d settings group(s) and %d redirect rule(s).', $count, $rules);
}

add_action('admin_post_bx_io_export', function () {
    if (!current_user_can('manage_options')) wp_die('Access denied.');
    check_admin_referer('bx_io_export');
    nocache_headers();
    header('Content-Type: application/json; charset=UTF-8');
    $host = sanitize_file_name((string) wp_parse_url(home_url(), PHP_URL_HOST));
    header('Content-Disposition: attachment; filename="brandix-kit-' . $host . '-' . wp_date('Y-m-d') . '.json"');
    echo wp_json_encode(bx_io_export_data(), JSON_PRETTY_PRINT); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file download.
    exit;
});

add_action('admin_post_bx_io_import', function () {
    if (!current_user_can('manage_options') || !current_user_can('unfiltered_html')) wp_die('Access denied.');
    check_admin_referer('bx_io_import');
    $back = function ($msg, $error = 0) {
        wp_safe_redirect(add_query_arg(['bx_msg' => rawurlencode($msg), 'bx_err' => $error], admin_url('admin.php?page=brandix-tools')));
        exit;
    };
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- the temporary upload path is checked with is_uploaded_file().
    $tmp = $_FILES['bx_file']['tmp_name'] ?? '';
    if (!$tmp || !is_uploaded_file($tmp) || filesize($tmp) > 2 * MB_IN_BYTES) $back('Choose a settings file (max 2 MB).', 1);
    $result = bx_io_import_data(json_decode((string) file_get_contents($tmp), true));
    is_wp_error($result) ? $back($result->get_error_message(), 1) : $back($result);
});

/* ------------------------------------------------------------------------- *
 * Admin page: Brandix Kit → Tools
 * ------------------------------------------------------------------------- */
add_action('admin_menu', function () {
    add_submenu_page('brandix-powerkit', 'Brandix Tools', 'Tools', 'manage_options', 'brandix-tools', 'bx_tools_page');
}, 25);

function bx_tools_page() {
    if (!current_user_can('manage_options')) wp_die('Access denied.');
    ?>
    <div class="wrap bx-page">
        <h1>Tools</h1>
        <?php
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only notice.
        if (!empty($_GET['bx_msg'])) {
            echo '<div class="notice notice-' . (!empty($_GET['bx_err']) ? 'error' : 'success') . ' is-dismissible"><p>' . esc_html(sanitize_text_field(wp_unslash($_GET['bx_msg']))) . '</p></div>';
        }
        // phpcs:enable
        ?>
        <div class="bx-tool-card">
            <h2>Export settings</h2>
            <p>Downloads all Brandix Kit settings and active URL redirect rules. Passwords, API keys, logs, Site Templates and form submissions are not included.</p>
            <p><a class="button button-primary" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=bx_io_export'), 'bx_io_export')); ?>">Download settings file</a></p>
        </div>
        <div class="bx-tool-card">
            <h2>Import settings</h2>
            <p>Replaces this site's Brandix Kit settings with the file, including module switches such as Maintenance Mode and File Lockdown. Saved passwords and keys on this site are kept. Afterwards check sender email, phone numbers and links.</p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data" onsubmit="return confirm('Replace the settings on this site with the file?');">
                <input type="hidden" name="action" value="bx_io_import">
                <?php wp_nonce_field('bx_io_import'); ?>
                <input type="file" name="bx_file" accept=".json,application/json" required>
                <?php submit_button('Import', 'secondary', 'submit', false); ?>
            </form>
        </div>
        <?php if (function_exists('bx_bulk_img_card')) bx_bulk_img_card(); ?>
    </div>
    <?php
}
