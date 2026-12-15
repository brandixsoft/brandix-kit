<?php
/**
 * Brandix PowerKit — Form Submissions tools: CSV export and "send the email again".
 */
if (!defined('ABSPATH')) exit;

function bx_ft_available() {
    return function_exists('bx_sb_enabled') && bx_sb_enabled() && bx_sb_submissions_enabled() && current_user_can('edit_others_posts');
}

/* ------------------------------------------------------------------------- *
 * CSV export
 * ------------------------------------------------------------------------- */

/** Spreadsheet programs run cells starting with = + - @ as formulas; visitors write these values. */
function bx_ft_csv_cell($value) {
    $value = (string) $value;
    if ($value !== '' && strpos("=+-@\t\r", $value[0]) !== false && !preg_match('/^\+?[\d\s().\-]+$/', $value)) return "'" . $value;
    return $value;
}

/** Returns [header row, data rows]. */
function bx_ft_export_rows($form, $from, $to) {
    $args = ['post_type' => 'bx_submission', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'DESC', 'no_found_rows' => true];
    if ($form !== '') $args['meta_query'] = [['key' => 'bx_form', 'value' => $form]]; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- manual export.
    $range = array_filter(['after' => $from, 'before' => $to]);
    if ($range) $args['date_query'] = [$range + ['inclusive' => true]];

    $labels = [];
    $items = [];
    foreach (get_posts($args) as $id) {
        $answers = [];
        foreach ((array) get_post_meta($id, 'bx_rows', true) as $r) {
            $label = (string) ($r['label'] ?? '');
            if ($label === '') continue;
            // Two fields may share a label: keep both values.
            $answers[$label] = isset($answers[$label]) ? $answers[$label] . ' | ' . ($r['value'] ?? '') : (string) ($r['value'] ?? '');
            $labels[$label] = true;
        }
        $items[] = [
            [get_the_date('Y-m-d H:i', $id), get_post_meta($id, 'bx_form', true), get_post_meta($id, 'bx_page', true), get_post_meta($id, 'bx_email_sent', true) ? 'Yes' : 'No', get_post_meta($id, 'bx_ip', true)],
            $answers,
        ];
    }
    $labels = array_map('strval', array_keys($labels));
    $head = array_merge(['Date', 'Form', 'Page', 'Email sent', 'IP'], $labels);
    $rows = [];
    foreach ($items as $item) {
        $row = $item[0];
        foreach ($labels as $l) $row[] = $item[1][$l] ?? '';
        $rows[] = $row;
    }
    return [$head, $rows];
}

add_action('admin_post_bx_ft_export', function () {
    if (!bx_ft_available()) wp_die('Access denied.');
    check_admin_referer('bx_ft_export');
    $form = sanitize_text_field(wp_unslash($_GET['bx_form'] ?? ''));
    $date = function ($key) {
        $v = sanitize_text_field(wp_unslash($_GET[$key] ?? '')); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked above.
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
    };
    $from = $date('from');
    $to = $date('to');
    list($head, $rows) = bx_ft_export_rows($form, $from ? $from . ' 00:00:00' : '', $to ? $to . ' 23:59:59' : '');

    nocache_headers();
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="form-submissions-' . wp_date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // phpcs:ignore WordPress.WP.AlternativeFunctions -- BOM so Excel reads UTF-8; output stream, not a file.
    foreach (array_merge([$head], $rows) as $row) fputcsv($out, array_map('bx_ft_csv_cell', $row), ',', '"', '\\');
    fclose($out); // phpcs:ignore WordPress.WP.AlternativeFunctions -- output stream.
    exit;
});

/** Export box above the Form Submissions list. */
add_action('admin_notices', function () {
    $screen = get_current_screen();
    if (!$screen || $screen->id !== 'edit-bx_submission' || !bx_ft_available()) return;
    global $wpdb;
    $forms = $wpdb->get_col("SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = 'bx_form' ORDER BY meta_value LIMIT 200"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    ?>
    <div class="notice notice-info" style="padding:10px 12px">
        <form method="get" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
            <input type="hidden" name="action" value="bx_ft_export">
            <?php wp_nonce_field('bx_ft_export', '_wpnonce', false); ?>
            <strong>Export to CSV (Excel):</strong>
            <select name="bx_form"><option value="">All forms</option><?php foreach ($forms as $f): ?><option value="<?php echo esc_attr($f); ?>"><?php echo esc_html($f); ?></option><?php endforeach; ?></select>
            <label>From <input type="date" name="from"></label>
            <label>To <input type="date" name="to"></label>
            <button type="submit" class="button button-primary">Download CSV</button>
        </form>
    </div>
    <?php
});

/* ------------------------------------------------------------------------- *
 * Send the email again
 * ------------------------------------------------------------------------- */
function bx_ft_resend_url($id) {
    return wp_nonce_url(admin_url('admin-post.php?action=bx_ft_resend&id=' . (int) $id), 'bx_ft_resend_' . (int) $id);
}

/** The email as first built; older entries are sent to the site admin as a table of answers. */
function bx_ft_mail_for($id) {
    $mail = get_post_meta($id, 'bx_mail', true);
    if (is_array($mail) && !empty($mail['to'])) return $mail;
    $body = '<table cellpadding="8" cellspacing="0" style="border-collapse:collapse">';
    foreach ((array) get_post_meta($id, 'bx_rows', true) as $r) {
        $body .= '<tr><td style="border:1px solid #e5e5e5"><strong>' . esc_html($r['label'] ?? '') . '</strong></td><td style="border:1px solid #e5e5e5">' . nl2br(esc_html($r['value'] ?? '')) . '</td></tr>';
    }
    return [
        'to' => [get_option('admin_email')],
        'subject' => 'Form submission: ' . get_post_meta($id, 'bx_form', true),
        'body' => $body . '</table><p>Sent from: ' . esc_html(get_post_meta($id, 'bx_page', true)) . '</p>',
        'headers' => ['Content-Type: text/html; charset=UTF-8'],
        'files' => [],
    ];
}

add_action('admin_post_bx_ft_resend', function () {
    $id = absint($_GET['id'] ?? 0);
    if (!bx_ft_available()) wp_die('Access denied.');
    check_admin_referer('bx_ft_resend_' . $id);
    if (get_post_type($id) !== 'bx_submission') wp_die('Submission not found.');
    $m = bx_ft_mail_for($id);
    $sent = wp_mail($m['to'], $m['subject'], $m['body'], $m['headers'], array_filter((array) $m['files'], 'file_exists'));
    if ($sent) update_post_meta($id, 'bx_email_sent', 1);
    wp_safe_redirect(add_query_arg('bx_resent', $sent ? 1 : 0, admin_url('post.php?post=' . $id . '&action=edit')));
    exit;
});

add_action('add_meta_boxes_bx_submission', function () {
    if (!bx_ft_available()) return;
    add_meta_box('bx_sub_resend', 'Email', function ($post) {
        $m = bx_ft_mail_for($post->ID);
        echo '<p>Will be sent to: <strong>' . esc_html(implode(', ', (array) $m['to'])) . '</strong></p>';
        echo '<p><a class="button button-primary" href="' . esc_url(bx_ft_resend_url($post->ID)) . '">Send email again</a></p>';
    }, 'bx_submission', 'side', 'high');
});

add_filter('post_row_actions', function ($actions, $post) {
    if ($post->post_type === 'bx_submission' && bx_ft_available()) {
        $actions['bx_resend'] = '<a href="' . esc_url(bx_ft_resend_url($post->ID)) . '">Resend email</a>';
    }
    return $actions;
}, 20, 2);

add_action('admin_notices', function () {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice flag.
    if (!isset($_GET['bx_resent'])) return;
    $ok = !empty($_GET['bx_resent']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    echo '<div class="notice notice-' . ($ok ? 'success' : 'error') . ' is-dismissible"><p>' . ($ok ? 'Email accepted by the mail provider.' : 'The email could not be sent. Check Email Delivery settings and Email Logs.') . '</p></div>';
});
