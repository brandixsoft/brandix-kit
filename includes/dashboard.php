<?php
/**
 * Brandix PowerKit — Dashboard: overview stats and charts, module cards, daily quote,
 * blocked IP list and a cookie-free visitor counter.
 */
if (!defined('ABSPATH')) exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- statistics are read from the plugin's own tables and must be live.

function bx_visits_table() { global $wpdb; return $wpdb->prefix . 'bx_visits'; }

/** Modern look for every Brandix Kit sub-page (logs, extras, tools, redirects ...). */
add_action('admin_enqueue_scripts', function ($hook) {
    if ($hook === 'toplevel_page_brandix-powerkit') return;
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads the page slug to decide whether to load a stylesheet.
    $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    if (strpos($page, 'brandix-') !== 0) return;
    wp_enqueue_style('bx-pages', plugin_dir_url(BX_POWERKIT_FILE) . 'assets/admin/pages.css', [], BX_POWERKIT_DB_VERSION . '.' . filemtime(plugin_dir_path(BX_POWERKIT_FILE) . 'assets/admin/pages.css'));
});

add_action('admin_enqueue_scripts', function ($hook) {
    if ($hook !== 'toplevel_page_brandix-powerkit') return;
    $base = plugin_dir_url(BX_POWERKIT_FILE) . 'assets/admin/';
    wp_enqueue_style('bx-dashboard', $base . 'dashboard.css', [], BX_POWERKIT_DB_VERSION);
    wp_enqueue_script('bx-dashboard', $base . 'dashboard.js', ['jquery'], BX_POWERKIT_DB_VERSION, true);
});

/* ------------------------------------------------------------------------- *
 * Visitor counter. No cookies; the IP address is never stored, only a hash that changes every day.
 * Counted by a small script so that cached pages are included.
 * ------------------------------------------------------------------------- */
add_action('wp_footer', function () {
    if (!bx_on('enable_visitor_stats', 1) || is_preview() || is_404() || current_user_can('edit_posts')) return;
    $url = wp_json_encode(admin_url('admin-ajax.php'), JSON_HEX_TAG | JSON_HEX_AMP);
    wp_print_inline_script_tag('(function(){if(!navigator.sendBeacon)return;var d=new FormData();d.append("action","bx_hit");navigator.sendBeacon(' . $url . ',d);})();');
}, 99);

function bx_visit_record() {
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only pattern-matched and hashed.
    $agent = isset($_SERVER['HTTP_USER_AGENT']) ? (string) wp_unslash($_SERVER['HTTP_USER_AGENT']) : '';
    $is_bot = $agent === '' || preg_match('/bot|crawl|spider|slurp|preview|headless|lighthouse|monitor|curl|wget|python/i', $agent);
    if (bx_on('enable_visitor_stats', 1) && !$is_bot && !current_user_can('edit_posts')) {
        global $wpdb;
        $day = wp_date('Y-m-d');
        $wpdb->query($wpdb->prepare(
            'INSERT INTO %i (day, visitor, views) VALUES (%s, %s, 1) ON DUPLICATE KEY UPDATE views = LEAST(views + 1, 1000)',
            bx_visits_table(), $day, wp_hash($day . '|' . bx_client_ip() . '|' . $agent)
        ));
    }
    wp_die('', '', ['response' => 204]);
}
add_action('wp_ajax_bx_hit', 'bx_visit_record');
add_action('wp_ajax_nopriv_bx_hit', 'bx_visit_record');

add_action('bx_powerkit_daily_cleanup', function () {
    global $wpdb;
    $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE day < %s', bx_visits_table(), wp_date('Y-m-d', time() - 90 * DAY_IN_SECONDS)));
});

/* ------------------------------------------------------------------------- *
 * Blocked IP addresses (from Login Protection)
 * ------------------------------------------------------------------------- */
function bx_dash_blocked_ips() {
    $now = time();
    $out = [];
    foreach (bx_login_state() as $key => $entry) {
        if ((int) ($entry['until'] ?? 0) <= $now) continue;
        $out[$key] = ['ip' => $entry['ip'] ?? 'Unknown', 'until' => (int) $entry['until'], 'count' => (int) ($entry['count'] ?? 0)];
    }
    return $out;
}

add_action('admin_post_bx_login_unblock_one', function () {
    if (!current_user_can('manage_options')) wp_die('Access denied.');
    $key = sanitize_key(wp_unslash($_GET['key'] ?? ''));
    check_admin_referer('bx_unblock_' . $key);
    $state = bx_login_state();
    unset($state[$key]);
    update_option('bx_login_state', $state, false);
    wp_safe_redirect(admin_url('admin.php?page=brandix-powerkit#overview'));
    exit;
});

/* ------------------------------------------------------------------------- *
 * Data helpers
 * ------------------------------------------------------------------------- */

/** The last $days dates (oldest first), all set to zero. */
function bx_dash_days($days) {
    $out = [];
    $today = new DateTimeImmutable('today', wp_timezone());
    for ($i = $days - 1; $i >= 0; $i--) $out[$today->modify("-{$i} days")->format('Y-m-d')] = 0;
    return $out;
}

/** Fill a day series from query rows that have a "d" column. */
function bx_dash_fill(array $series, $rows, $column) {
    foreach ((array) $rows as $row) {
        if (isset($series[$row->d])) $series[$row->d] = (int) $row->$column;
    }
    return $series;
}

function bx_dash_stats() {
    global $wpdb;
    $empty = bx_dash_days(30);
    $from = array_key_first($empty);

    $visits = $wpdb->get_results($wpdb->prepare('SELECT day AS d, COUNT(*) AS visitors, SUM(views) AS views FROM %i WHERE day >= %s GROUP BY day', bx_visits_table(), $from));
    $forms = $wpdb->get_results($wpdb->prepare(
        "SELECT DATE(post_date) AS d, COUNT(*) AS c FROM {$wpdb->posts} WHERE post_type = 'bx_submission' AND post_status = 'publish' AND post_date >= %s GROUP BY DATE(post_date)",
        $from . ' 00:00:00'
    ));
    $emails = $wpdb->get_results($wpdb->prepare(
        "SELECT DATE(sent_at) AS d, COUNT(*) AS c, SUM(status = 'Failed') AS failed FROM %i WHERE sent_at >= %s GROUP BY DATE(sent_at)",
        $wpdb->prefix . 'bx_email_logs', $from . ' 00:00:00'
    ));

    $failed_logins = $empty;
    foreach ((array) get_option('bx_failed_logins', []) as $row) {
        $day = wp_date('Y-m-d', (int) ($row['time'] ?? 0));
        if (isset($failed_logins[$day])) $failed_logins[$day]++;
    }

    return [
        'visitors'      => bx_dash_fill($empty, $visits, 'visitors'),
        'views'         => bx_dash_fill($empty, $visits, 'views'),
        'forms'         => bx_dash_fill($empty, $forms, 'c'),
        'emails'        => bx_dash_fill($empty, $emails, 'c'),
        'email_failed'  => bx_dash_fill($empty, $emails, 'failed'),
        'failed_logins' => $failed_logins,
    ];
}

/** Total of the last 7 days and the change against the 7 days before. */
function bx_dash_week(array $series) {
    $values = array_values($series);
    $now = array_sum(array_slice($values, -7));
    $before = array_sum(array_slice($values, -14, 7));
    return ['total' => $now, 'change' => $before > 0 ? (int) round(($now - $before) / $before * 100) : null];
}

function bx_dash_quote() {
    $quotes = apply_filters('bx_daily_quotes', [
        ['The only way to do great work is to love what you do.', 'Steve Jobs'],
        ['Design is not just what it looks like and feels like. Design is how it works.', 'Steve Jobs'],
        ['The best way to predict the future is to invent it.', 'Alan Kay'],
        ['Make it work, make it right, make it fast.', 'Kent Beck'],
        ['Simplicity is prerequisite for reliability.', 'Edsger W. Dijkstra'],
        ['Premature optimization is the root of all evil.', 'Donald Knuth'],
        ['Programs must be written for people to read, and only incidentally for machines to execute.', 'Harold Abelson'],
        ['Good design is as little design as possible.', 'Dieter Rams'],
        ['Perfection is achieved, not when there is nothing more to add, but when there is nothing left to take away.', 'Antoine de Saint-Exupéry'],
        ['Genius is one percent inspiration and ninety-nine percent perspiration.', 'Thomas Edison'],
        ['The journey of a thousand miles begins with a single step.', 'Lao Tzu'],
        ['Nothing in life is to be feared, it is only to be understood.', 'Marie Curie'],
        ['No great thing is created suddenly.', 'Epictetus'],
        ['What stands in the way becomes the way.', 'Marcus Aurelius'],
        ['Do what you can, with what you have, where you are.', 'Theodore Roosevelt'],
        ['We are what we repeatedly do. Excellence, then, is not an act but a habit.', 'Will Durant'],
        ['Real artists ship.', 'Steve Jobs'],
        ['Fall seven times, stand up eight.', 'Japanese proverb'],
        ['Well begun is half done.', 'Proverb'],
        ['Little by little, one travels far.', 'Proverb'],
        ['A stitch in time saves nine.', 'Proverb'],
    ]);
    return $quotes[(int) wp_date('z') % count($quotes)];
}

function bx_dash_greeting() {
    $hour = (int) wp_date('G');
    if ($hour >= 5 && $hour < 12) return 'Good morning';
    if ($hour >= 12 && $hour < 17) return 'Good afternoon';
    return 'Good evening';
}

/* ------------------------------------------------------------------------- *
 * Markup helpers
 * ------------------------------------------------------------------------- */
function bx_ui_icon($name) {
    $paths = [
        'grid'     => '<rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/>',
        'chart'    => '<path d="M4 20V11M10 20V4M16 20v-6M22 20H2"/>',
        'chat'     => '<path d="M21 12a8 8 0 0 1-11.5 7.2L4 21l1.8-5.5A8 8 0 1 1 21 12z"/>',
        'warning'  => '<path d="M12 3 2 20h20L12 3z"/><path d="M12 10v4M12 17h.01"/>',
        'replace'  => '<path d="M4 7h13l-3-3M20 17H7l3 3"/>',
        'image'    => '<rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="9" cy="10" r="1.6"/><path d="m4 18 5-5 4 4 3-3 4 4"/>',
        'shield'   => '<path d="M12 3 5 6v5c0 4.6 3 8.3 7 10 4-1.7 7-5.4 7-10V6l-7-3z"/>',
        'list'     => '<path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"/>',
        'mail'     => '<rect x="3" y="5" width="18" height="14" rx="3"/><path d="m4 7 8 6 8-6"/>',
        'users'    => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.5a3.5 3.5 0 0 1 0 7M18 14.5a6.5 6.5 0 0 1 3.5 5.5"/>',
        'form'     => '<rect x="5" y="3" width="14" height="18" rx="3"/><path d="M9 8h6M9 12h6M9 16h3"/>',
        'lock'     => '<rect x="5" y="11" width="14" height="10" rx="3"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
        'layout'   => '<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M3 9h18M9 9v12"/>',
        'phone'    => '<rect x="7" y="2" width="10" height="20" rx="3"/><path d="M11 18h2"/>',
        'cookie'   => '<path d="M12 3a9 9 0 1 0 9 9 4 4 0 0 1-4-4 4 4 0 0 1-5-5z"/><path d="M8.5 10h.01M9 15h.01M14 14h.01"/>',
        'tool'     => '<path d="M14.5 6a4 4 0 0 0 5 5L11 19.5a2.8 2.8 0 0 1-4-4L15.5 7"/><path d="M14.500 6 17 3.500"/>',
        'arrow'    => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'link'     => '<path d="M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1"/>',
        'code'     => '<path d="m8 7-5 5 5 5M16 7l5 5-5 5"/>',
        'map'      => '<path d="M12 21s-7-6-7-11a7 7 0 0 1 14 0c0 5-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>',
        'copy'     => '<rect x="8" y="8" width="12" height="12" rx="3"/><path d="M16 4H7a3 3 0 0 0-3 3v9"/>',
        'search'   => '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
        'check'    => '<path d="m5 13 4 4L19 7"/>',
    ];
    return '<svg class="bx-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? $paths['grid']) . '</svg>';
}

/** Bar chart. $tip is the unit shown in the hover text. */
function bx_dash_bars(array $series, $unit, $class = '') {
    $max = max(1, max($series));
    $html = '<div class="bx-bars ' . esc_attr($class) . '">';
    foreach ($series as $day => $value) {
        $tip = wp_date('j M', strtotime($day . ' 12:00:00 UTC')) . ': ' . number_format_i18n($value) . ' ' . $unit;
        $html .= '<span class="bx-bar' . ($value ? '' : ' is-zero') . '" style="height:' . esc_attr(max(4, (int) round($value / $max * 100))) . '%" data-tip="' . esc_attr($tip) . '" title="' . esc_attr($tip) . '"></span>';
    }
    return $html . '</div>';
}

/** Area chart for visitors, with page views in the hover text. */
function bx_dash_area(array $visitors, array $views) {
    $max = max(4, (int) ceil(max($visitors) / 4) * 4);
    $count = count($visitors);
    $points = [];
    $i = 0;
    foreach ($visitors as $value) {
        $points[] = round($count > 1 ? $i / ($count - 1) * 600 : 0, 2) . ',' . round(196 - $value / $max * 188, 2);
        $i++;
    }
    $line = implode(' ', $points);
    ?>
    <div class="bx-area">
        <div class="bx-area-y"><span><?php echo esc_html(number_format_i18n($max)); ?></span><span><?php echo esc_html(number_format_i18n($max / 2)); ?></span><span>0</span></div>
        <div class="bx-area-plot">
            <svg viewBox="0 0 600 200" preserveAspectRatio="none" aria-hidden="true">
                <defs><linearGradient id="bx-fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#0074FD" stop-opacity=".28"/><stop offset="1" stop-color="#0074FD" stop-opacity="0"/></linearGradient></defs>
                <polygon fill="url(#bx-fill)" points="0,200 <?php echo esc_attr($line); ?> 600,200"/>
                <polyline fill="none" stroke="#0074FD" stroke-width="2.5" stroke-linejoin="round" vector-effect="non-scaling-stroke" points="<?php echo esc_attr($line); ?>"/>
            </svg>
            <div class="bx-area-hover">
                <?php foreach ($visitors as $day => $value): $tip = wp_date('j M', strtotime($day . ' 12:00:00 UTC')) . ': ' . number_format_i18n($value) . ' visitors, ' . number_format_i18n($views[$day] ?? 0) . ' views'; ?>
                    <span data-tip="<?php echo esc_attr($tip); ?>" title="<?php echo esc_attr($tip); ?>"></span>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <div class="bx-area-x"><span><?php echo esc_html(wp_date('j M', strtotime(array_key_first($visitors) . ' 12:00:00 UTC'))); ?></span><span>Today</span></div>
    <?php
}

function bx_dash_stat_card($icon, $tone, $label, $value, $note, $change, $series, $unit, $higher_is_good = true) {
    ?>
    <div class="bx-stat bx-tone-<?php echo esc_attr($tone); ?>">
        <div class="bx-stat-top">
            <span class="bx-chip-icon"><?php echo bx_ui_icon($icon); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup. ?></span>
            <span class="bx-stat-label"><?php echo esc_html($label); ?></span>
        </div>
        <div class="bx-stat-value">
            <strong><?php echo esc_html(number_format_i18n($value)); ?></strong>
            <?php if ($change !== null): $good = ($change >= 0) === $higher_is_good; ?>
                <span class="bx-delta <?php echo $change === 0 ? '' : ($good ? 'is-good' : 'is-bad'); ?>"><?php echo esc_html(($change > 0 ? '↑ ' : ($change < 0 ? '↓ ' : '')) . abs($change) . '%'); ?></span>
            <?php endif; ?>
        </div>
        <div class="bx-stat-note"><?php echo esc_html($note); ?></div>
        <?php echo bx_dash_bars(array_slice($series, -14, null, true), $unit, 'bx-spark'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside the helper. ?>
    </div>
    <?php
}

/* ------------------------------------------------------------------------- *
 * Header with greeting and daily quote
 * ------------------------------------------------------------------------- */
function bx_dash_hero($options) {
    $user = wp_get_current_user();
    $name = $user->first_name ?: $user->display_name;
    list($quote, $author) = bx_dash_quote();
    ?>
    <header class="bx-hero">
        <div class="bx-hero-top">
            <span><?php echo esc_html(wp_date('l, j F Y')); ?></span>
            <div class="bx-hero-actions">
                <a class="bx-hero-btn" href="<?php echo esc_url(home_url('/')); ?>" target="_blank" rel="noopener">View site ↗</a>
                <button type="submit" name="submit" class="bx-save bx-save-light">Save changes</button>
            </div>
        </div>
        <h2 class="bx-hello"><?php echo esc_html(bx_dash_greeting()); ?>,<br><em><?php echo esc_html($name); ?></em></h2>
        <blockquote class="bx-quote">“<?php echo esc_html($quote); ?>” <cite><?php echo esc_html($author); ?></cite></blockquote>
        <div class="bx-pills">
            <span class="bx-pill">Brandix Kit <?php echo esc_html(BX_POWERKIT_DB_VERSION); ?></span>
            <?php if (!empty($options['maintenance_mode'])): ?>
                <span class="bx-pill is-warn">Maintenance mode is ON</span>
            <?php else: ?>
                <span class="bx-pill is-ok">Website is live</span>
            <?php endif; ?>
        </div>
    </header>
    <?php
}

/* ------------------------------------------------------------------------- *
 * Overview tab
 * ------------------------------------------------------------------------- */
function bx_dash_overview($options) {
    $s = bx_dash_stats();
    $blocked = bx_dash_blocked_ips();
    $visitors = bx_dash_week($s['visitors']);
    $forms = bx_dash_week($s['forms']);
    $emails = bx_dash_week($s['emails']);
    $logins = bx_dash_week($s['failed_logins']);
    $failed_mail = array_sum(array_slice($s['email_failed'], -7));

    $visit_on = bx_on('enable_visitor_stats', 1);
    $forms_on = function_exists('bx_sb_submissions_enabled') && bx_sb_submissions_enabled();
    $mail_on = bx_on('enable_email_logging');
    $guard_on = bx_login_active();

    $checks = [
        ['Login protection', $guard_on, 'modules'],
        ['PHP blocked in uploads folder', !empty($options['block_uploads_php']), 'security'],
        ['XML-RPC blocked', !empty($options['block_xmlrpc']), 'security'],
        ['New administrator alert', !empty($options['admin_creation_alert']), 'security'],
        ['Email sent through a mail provider', !empty($options['enable_smtp']), 'email'],
    ];
    $passed = count(array_filter(array_column($checks, 1)));
    $percent = (int) round($passed / count($checks) * 100);
    ?>
    <div class="bx-card bx-overview" data-tab="overview">
        <div class="bx-stats">
            <?php
            bx_dash_stat_card('users', 'blue', 'Visitors', $visitors['total'], $visit_on ? 'Last 7 days' : 'Visitor stats are off', $visitors['change'], $s['visitors'], 'visitors');
            bx_dash_stat_card('form', 'blue', 'Form entries', $forms['total'], $forms_on ? 'Last 7 days' : 'Needs Site Builder and Form Submissions', $forms['change'], $s['forms'], 'entries');
            bx_dash_stat_card('mail', 'amber', 'Emails', $emails['total'], $mail_on ? sprintf('Last 7 days · %d failed', $failed_mail) : 'Email logging is off', $emails['change'], $s['emails'], 'emails');
            bx_dash_stat_card('lock', 'rose', 'Blocked IPs', count($blocked), $guard_on ? sprintf('Right now · %d failed logins this week', $logins['total']) : 'Login protection is off', null, $s['failed_logins'], 'failed logins', false);
            ?>
        </div>

        <div class="bx-row bx-row-wide">
            <section class="bx-panel">
                <div class="bx-panel-head"><h3>Visitors</h3><span>Last 30 days · <?php echo esc_html(number_format_i18n(array_sum($s['views']))); ?> page views</span></div>
                <?php bx_dash_area($s['visitors'], $s['views']); ?>
                <?php if (!array_sum($s['views'])): ?><p class="bx-empty"><?php echo $visit_on ? 'Counting starts with the next visit. Logged-in editors are not counted.' : 'Turn on Visitor Stats in Modules to start counting.'; ?></p><?php endif; ?>
            </section>
            <section class="bx-panel">
                <div class="bx-panel-head"><h3>Site protection</h3><span><?php echo esc_html($passed . ' of ' . count($checks)); ?></span></div>
                <div class="bx-ring" style="--bx-percent:<?php echo esc_attr($percent); ?>"><strong><?php echo esc_html($percent); ?>%</strong></div>
                <ul class="bx-checks">
                    <?php foreach ($checks as $c): ?>
                        <li class="<?php echo $c[1] ? 'is-on' : ''; ?>"><i><?php echo $c[1] ? bx_ui_icon('check') : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup. ?></i><span><?php echo esc_html($c[0]); ?></span><?php if (!$c[1]): ?><a href="#<?php echo esc_attr($c[2]); ?>" class="bx-go-tab" data-tab="<?php echo esc_attr($c[2]); ?>">Turn on</a><?php endif; ?></li>
                    <?php endforeach; ?>
                </ul>
            </section>
        </div>

        <div class="bx-row">
            <section class="bx-panel">
                <div class="bx-panel-head"><h3>Form entries</h3><span>Last 30 days · <?php echo esc_html(number_format_i18n(array_sum($s['forms']))); ?></span></div>
                <?php echo bx_dash_bars($s['forms'], 'entries', 'bx-bars-big bx-tone-blue'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside the helper. ?>
                <?php $recent = $forms_on ? get_posts(['post_type' => 'bx_submission', 'post_status' => 'publish', 'posts_per_page' => 4]) : []; ?>
                <?php if ($recent): ?>
                    <ul class="bx-list">
                        <?php foreach ($recent as $p): ?>
                            <li><a href="<?php echo esc_url(admin_url('post.php?action=edit&post=' . (int) $p->ID)); ?>"><?php echo esc_html($p->post_title); ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                    <a class="bx-more" href="<?php echo esc_url(admin_url('edit.php?post_type=bx_submission')); ?>">View all entries →</a>
                <?php else: ?>
                    <p class="bx-empty"><?php echo $forms_on ? 'No form entries yet.' : 'Turn on Site Builder and Form Submissions to collect entries.'; ?></p>
                <?php endif; ?>
            </section>
            <section class="bx-panel">
                <div class="bx-panel-head"><h3>Blocked IP addresses</h3><span><?php echo esc_html(count($blocked)); ?> blocked now</span></div>
                <?php echo bx_dash_bars($s['failed_logins'], 'failed logins', 'bx-bars-big bx-tone-rose'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside the helper. ?>
                <?php if ($blocked): ?>
                    <ul class="bx-list">
                        <?php foreach (array_slice($blocked, 0, 6, true) as $key => $b): ?>
                            <li>
                                <span><code><?php echo esc_html($b['ip']); ?></code> <small><?php echo esc_html(sprintf('%d attempts · %d min left', $b['count'], (int) ceil(($b['until'] - time()) / 60))); ?></small></span>
                                <a class="bx-mini-btn" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=bx_login_unblock_one&key=' . $key), 'bx_unblock_' . $key)); ?>">Unblock</a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="bx-empty"><?php echo $guard_on ? 'No IP address is blocked right now.' : 'Turn on Login Protection in Modules to block repeated wrong logins.'; ?></p>
                <?php endif; ?>
                <a class="bx-more" href="<?php echo esc_url(admin_url('admin.php?page=brandix-extras')); ?>">Failed login log and limits →</a>
            </section>
        </div>
    </div>
    <?php
}

/* ------------------------------------------------------------------------- *
 * Modules tab: one card per feature
 * ------------------------------------------------------------------------- */

/** group => option key => [icon, title, description, default, settings page slug or "#tab"] */
function bx_dash_modules() {
    return [
        'Frontend' => [
            'enable_sticky_buttons' => ['chat', 'Sticky Contact Buttons', 'WhatsApp, call and custom buttons that stay on screen.', 1, '#sticky'],
            'enable_site_builder'   => ['layout', 'Site Builder', 'Headers, footers, popups, forms and menu widgets for free Elementor.', 0, 'brandix-site-builder'],
            'enable_bottom_nav'     => ['phone', 'Mobile Bottom Menu', 'App-style bottom bar on phones with ready-made designs.', 0, 'brandix-bottom-nav'],
            'enable_cookie_consent' => ['cookie', 'Cookie Consent', 'UK GDPR / PECR banner with Consent Mode v2 and tracker blocking.', 0, 'brandix-cookie-consent'],
            'maintenance_mode'      => ['warning', 'Under Construction Screen', 'Shows a 503 maintenance page to all visitors.', 0, ''],
            'phone_validation'      => ['phone', 'Phone Field Validation', 'Flag and digit length check for Elementor Pro and Brandix forms.', 0, ''],
        ],
        'SEO & URLs' => [
            'enable_redirection'    => ['link', 'Page & Post Redirects', '301 redirects, also for drafts and trashed pages.', 1, 'brandix-redirections'],
            'enable_url_redirects'  => ['replace', 'URL Redirects', 'Redirect any old URL or folder, or mark pages as 410 Gone.', 0, 'brandix-url-redirects'],
            'log_404'               => ['search', '404 Error Log', 'Records broken URLs so you can redirect them. Needs URL Redirects.', 0, ''],
            'auto_alt_tag'          => ['image', 'Auto Image Alt Text', 'Turns uploaded file names into alt text and titles.', 0, ''],
            'remove_trailing_slash' => ['link', 'Trailing Slash Remover', '301 redirects URLs to the version without a trailing slash. Home page is untouched.', 0, ''],
            'enable_schema'         => ['map', 'Local Business Schema', 'Business details for Google on the home page.', 0, 'brandix-extras'],
        ],
        'Protection' => [
            'enable_login_protection' => ['lock', 'Login Protection', 'Blocks an IP address after repeated wrong passwords.', 0, 'brandix-extras'],
            'enable_form_captcha'     => ['shield', 'Form Spam Protection', 'Cloudflare Turnstile on the Brandix Form. Needs keys.', 0, 'brandix-extras'],
            'enable_mail_alert'       => ['mail', 'Email Failure Alert', 'Warns you in wp-admin when website emails fail.', 1, ''],
        ],
        'Tools' => [
            'enable_visitor_stats'  => ['chart', 'Visitor Stats', 'Cookie-free visitor and page view counter for the Overview.', 1, '#overview'],
            'enable_duplicator'     => ['copy', 'Page Duplicator', '1-click duplicate for pages, posts and Elementor layouts.', 1, ''],
            'enable_code_box'       => ['code', 'Header & Footer Code', 'Add tracking and verification code without another plugin.', 0, 'brandix-extras'],
            'enable_svg_upload'     => ['image', 'Safe SVG Upload', 'Administrators can upload SVG files; unsafe code is removed.', 0, ''],
            'enable_string_locator' => ['search', 'String Locator', 'Find text in files or the database. Search only.', 0, 'brandix-string-locator'],
        ],
    ];
}

function bx_dash_module_cards($options) {
    ?>
    <div class="bx-card" data-tab="modules">
        <div class="bx-header"><div><h2>Modules</h2><p>Switch features on or off, then press Save changes.</p></div></div>
        <div class="bx-body">
            <div class="bx-toolbar">
                <input type="search" id="bx-module-search" class="bx-search" placeholder="Search features…" aria-label="Search features" autocomplete="off">
                <div class="bx-filters" role="group" aria-label="Filter features">
                    <button type="button" class="is-active" data-filter="all">All</button>
                    <button type="button" data-filter="on">Active</button>
                    <button type="button" data-filter="off">Inactive</button>
                </div>
            </div>
            <?php foreach (bx_dash_modules() as $group => $modules): ?>
                <div class="bx-group">
                    <div class="bx-group-title"><?php echo esc_html($group); ?></div>
                    <div class="bx-modules">
                        <?php foreach ($modules as $key => $m):
                            list($icon, $title, $desc, $default, $link) = $m;
                            $on = !empty($options[$key] ?? $default);
                            ?>
                            <div class="bx-module<?php echo $on ? ' is-on' : ''; ?>">
                                <div class="bx-module-main">
                                    <span class="bx-chip-icon"><?php echo bx_ui_icon($icon); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup. ?></span>
                                    <h4><?php echo esc_html($title); ?></h4>
                                    <p><?php echo esc_html($desc); ?></p>
                                    <?php if ($key === 'phone_validation'): ?>
                                        <select name="sb_options[phone_region]" class="bx-input" aria-label="Phone region">
                                            <?php foreach (['auto' => 'Region: from site language', 'gb' => 'Region: United Kingdom', 'us' => 'Region: United States', 'any' => 'Region: any country (length check only)'] as $rk => $rv): ?>
                                                <option value="<?php echo esc_attr($rk); ?>" <?php selected($options['phone_region'] ?? 'auto', $rk); ?>><?php echo esc_html($rv); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php endif; ?>
                                </div>
                                <div class="bx-module-foot">
                                    <?php if ($link !== '' && $link[0] === '#'): $tab = substr($link, 1); ?>
                                        <a class="bx-mini-btn bx-go-tab" href="<?php echo esc_attr($link); ?>" data-tab="<?php echo esc_attr($tab); ?>">Open</a>
                                    <?php elseif ($link !== '' && !empty($options[$key])): ?>
                                        <a class="bx-mini-btn" href="<?php echo esc_url(admin_url('admin.php?page=' . $link)); ?>">Settings</a>
                                    <?php else: ?>
                                        <span class="bx-status"><?php echo $link !== '' ? 'Save to open settings' : ''; ?></span>
                                    <?php endif; ?>
                                    <label class="bx-switch"><input type="checkbox" <?php if ($key === 'enable_sticky_buttons') echo 'id="bx-sticky-toggle"'; ?> name="sb_options[<?php echo esc_attr($key); ?>]" value="1" aria-label="<?php echo esc_attr($title); ?>" <?php checked($on); ?>><span class="bx-slider"></span></label>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
            <p class="bx-empty" id="bx-module-none" hidden>No feature matches your search.</p>
            <p class="bx-links"><a class="bx-mini-btn" href="<?php echo esc_url(admin_url('admin.php?page=brandix-extras')); ?>">Extra Features settings</a> <a class="bx-mini-btn" href="<?php echo esc_url(admin_url('admin.php?page=brandix-tools')); ?>">Export, import &amp; compress images</a></p>
        </div>
    </div>
    <?php
}
