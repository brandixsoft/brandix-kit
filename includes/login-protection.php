<?php
/**
 * Brandix PowerKit — Login protection: limits wrong password attempts per IP and logs failed logins.
 * Passwords are never stored.
 */
if (!defined('ABSPATH')) exit;

function bx_login_active() {
    return bx_on('enable_login_protection') && !(defined('BX_DISABLE_LOGIN_PROTECTION') && BX_DISABLE_LOGIN_PROTECTION);
}

function bx_login_ip_key() {
    return md5(bx_client_ip() . wp_salt('nonce'));
}

/** Counters per IP, without expired entries. */
function bx_login_state() {
    $now = time();
    $window = bx_ex_options()['login_window'] * MINUTE_IN_SECONDS;
    return array_filter((array) get_option('bx_login_state', []), function ($e) use ($now, $window) {
        return ($e['until'] ?? 0) > $now || ($e['first'] ?? 0) > $now - $window;
    });
}

/** Seconds this visitor is still blocked for (0 = not blocked). */
function bx_login_locked_for() {
    $state = bx_login_state();
    return max(0, (int) ($state[bx_login_ip_key()]['until'] ?? 0) - time());
}

// Runs after WordPress has checked the password, so a blocked visitor gets no answer either way.
add_filter('authenticate', function ($user, $username) {
    if (!bx_login_active() || (string) $username === '') return $user;
    $left = bx_login_locked_for();
    if (!$left) return $user;
    return new WP_Error('bx_locked', sprintf('Too many failed login attempts. Please try again in %d minute(s).', (int) ceil($left / 60)));
}, 100, 2);

add_action('wp_login_failed', function ($username) {
    if (!bx_login_active() || bx_login_locked_for()) return; // attempts made while blocked do not extend the block
    $x = bx_ex_options();
    $state = bx_login_state();
    $key = bx_login_ip_key();
    $entry = $state[$key] ?? ['count' => 0, 'first' => time(), 'until' => 0];
    // A finished block starts a fresh count.
    if (!empty($entry['until'])) $entry = ['count' => 0, 'first' => time(), 'until' => 0];
    $entry['count']++;
    $blocked = $entry['count'] >= $x['login_max'];
    if ($blocked) {
        $entry['until'] = time() + $x['login_lock'] * MINUTE_IN_SECONDS;
        $entry['ip'] = bx_client_ip(); // shown in the dashboard's blocked list
    }
    $state[$key] = $entry;
    update_option('bx_login_state', array_slice($state, -500, null, true), false);

    $log = (array) get_option('bx_failed_logins', []);
    array_unshift($log, [
        'time' => time(), 'user' => substr(sanitize_text_field((string) $username), 0, 60),
        'ip' => bx_client_ip(), 'blocked' => $blocked ? 1 : 0,
    ]);
    update_option('bx_failed_logins', array_slice($log, 0, 100), false);
});

add_action('wp_login', function () {
    if (!bx_login_active()) return;
    $state = bx_login_state();
    unset($state[bx_login_ip_key()]);
    update_option('bx_login_state', $state, false);
});

foreach (['bx_login_unblock' => 'bx_login_state', 'bx_login_clear' => 'bx_failed_logins'] as $bx_action => $bx_option) {
    add_action('admin_post_' . $bx_action, function () use ($bx_action, $bx_option) {
        if (!current_user_can('manage_options')) wp_die('Access denied.');
        check_admin_referer($bx_action);
        delete_option($bx_option);
        wp_safe_redirect(admin_url('admin.php?page=brandix-extras'));
        exit;
    });
}

/** Card on the Extra Features page. */
function bx_login_log_card() {
    $log = (array) get_option('bx_failed_logins', []);
    $url = function ($action) { return wp_nonce_url(admin_url('admin-post.php?action=' . $action), $action); };
    ?>
    <div class="bx-ex-card">
        <h2>Failed logins (last 100)</h2>
        <p class="bx-actions"><a class="button" href="<?php echo esc_url($url('bx_login_unblock')); ?>">Unblock all IP addresses</a>
           <a class="button bx-danger" href="<?php echo esc_url($url('bx_login_clear')); ?>" onclick="return confirm('Clear the failed login log?');">Clear Log</a></p>
        <table class="widefat fixed striped"><thead><tr><th>Date</th><th>Username tried</th><th>IP address</th><th>Result</th></tr></thead><tbody>
        <?php if ($log): foreach ($log as $r): ?>
            <tr><td><?php echo esc_html(wp_date('j M Y, H:i', (int) $r['time'])); ?></td><td><?php echo esc_html($r['user']); ?></td><td><code><?php echo esc_html($r['ip']); ?></code></td><td><?php echo !empty($r['blocked']) ? '<span class="bx-tag is-bad">IP blocked</span>' : 'Wrong login'; ?></td></tr>
        <?php endforeach; else: ?>
            <tr><td colspan="4">No failed logins recorded.</td></tr>
        <?php endif; ?>
        </tbody></table>
    </div>
    <?php
}
