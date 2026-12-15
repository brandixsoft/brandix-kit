<?php
/**
 * Brandix PowerKit — Extra Features: shared settings, Cloudflare Turnstile for the Brandix Form,
 * header / body / footer code box and Local Business schema.
 */
if (!defined('ABSPATH')) exit;

/** Module switch from Brandix Kit → Modules. */
function bx_on($key, $default = 0) {
    $o = get_option('sb_options', []);
    return !empty($o[$key] ?? $default);
}

function bx_ex_defaults() {
    return [
        'ts_site' => '', 'ts_secret' => '',
        'login_max' => 5, 'login_window' => 15, 'login_lock' => 30,
        'code_head' => '', 'code_head_cat' => '',
        'code_body' => '', 'code_body_cat' => '',
        'code_footer' => '', 'code_footer_cat' => '',
        'schema_type' => 'LocalBusiness', 'schema_name' => '', 'schema_street' => '', 'schema_city' => '',
        'schema_region' => '', 'schema_postcode' => '', 'schema_country' => '', 'schema_price' => '', 'schema_hours' => '',
    ];
}

function bx_ex_options() {
    return wp_parse_args((array) get_option('bx_extras', []), bx_ex_defaults());
}

function bx_ex_schema_types() {
    return ['LocalBusiness', 'ProfessionalService', 'HomeAndConstructionBusiness', 'RoofingContractor', 'Plumber', 'Electrician',
        'GeneralContractor', 'AutoRepair', 'AutomotiveBusiness', 'Dentist', 'MedicalBusiness', 'LegalService', 'AccountingService',
        'RealEstateAgent', 'Restaurant', 'Store', 'BeautySalon', 'EducationalOrganization'];
}

add_action('admin_init', function () {
    register_setting('bx_extras_group', 'bx_extras', ['sanitize_callback' => 'bx_ex_sanitize']);
});

function bx_ex_sanitize($in) {
    $d = bx_ex_defaults();
    $old = bx_ex_options();
    $in = (array) $in;
    $out = [];

    $out['ts_site'] = sanitize_text_field($in['ts_site'] ?? '');
    $secret = is_string($in['ts_secret'] ?? null) ? trim($in['ts_secret']) : '';
    $out['ts_secret'] = $old['ts_secret'];
    if (!empty($in['clear_ts_secret'])) {
        $out['ts_secret'] = '';
    } elseif ($secret !== '') {
        try { $out['ts_secret'] = bx_mail_secret($secret); }
        catch (Throwable $e) { add_settings_error('bx_extras', 'bx_ts_secret', $e->getMessage()); }
    }

    $out['login_max']    = max(3, min(50, absint($in['login_max'] ?? $d['login_max'])));
    $out['login_window'] = max(1, min(1440, absint($in['login_window'] ?? $d['login_window'])));
    $out['login_lock']   = max(1, min(1440, absint($in['login_lock'] ?? $d['login_lock'])));

    foreach (['code_head', 'code_body', 'code_footer'] as $k) {
        // Raw HTML / JavaScript: only users WordPress already trusts with it may change it.
        $out[$k] = current_user_can('unfiltered_html') ? trim((string) ($in[$k] ?? '')) : $old[$k];
        $cat = $in[$k . '_cat'] ?? '';
        $out[$k . '_cat'] = in_array($cat, ['analytics', 'marketing'], true) ? $cat : '';
    }

    $out['schema_type'] = in_array($in['schema_type'] ?? '', bx_ex_schema_types(), true) ? $in['schema_type'] : 'LocalBusiness';
    foreach (['schema_name', 'schema_street', 'schema_city', 'schema_region', 'schema_postcode', 'schema_country', 'schema_price'] as $k) {
        $out[$k] = sanitize_text_field($in[$k] ?? '');
    }
    $out['schema_hours'] = sanitize_textarea_field($in['schema_hours'] ?? '');
    return $out;
}

/* ------------------------------------------------------------------------- *
 * Cloudflare Turnstile (Brandix Form)
 * ------------------------------------------------------------------------- */
function bx_ts_active() {
    $x = bx_ex_options();
    return bx_on('enable_form_captcha') && $x['ts_site'] !== '' && $x['ts_secret'] !== '';
}

/** Placeholder inside the form; assets/site-builder/frontend.js draws the check into it. */
function bx_ts_field() {
    if (!bx_ts_active()) return;
    echo '<div class="bx-form__captcha" data-bx-turnstile="' . esc_attr(bx_ex_options()['ts_site']) . '"></div>';
}

/** Returns '' when the visitor passed, otherwise a message for them. */
function bx_ts_verify($token) {
    if (!bx_ts_active()) return '';
    $token = is_string($token) ? trim($token) : '';
    if ($token === '' || strlen($token) > 2048) return 'Please complete the security check and send again.';
    try { $secret = bx_mail_secret(bx_ex_options()['ts_secret'], true); }
    catch (Throwable $e) { return 'The security check is not set up correctly. Please contact us by phone or email.'; }
    $res = wp_remote_post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
        'timeout' => 10,
        'body'    => ['secret' => $secret, 'response' => $token, 'remoteip' => bx_client_ip()],
    ]);
    if (is_wp_error($res)) return 'The security check could not be verified. Please try again.';
    $data = json_decode(wp_remote_retrieve_body($res), true);
    return !empty($data['success']) ? '' : 'The security check failed. Please try again.';
}

/* ------------------------------------------------------------------------- *
 * Header / body / footer code
 * ------------------------------------------------------------------------- */

/** Turn script tags into the blocked form that the cookie banner switches on after consent. */
function bx_code_for_consent($code, $cat) {
    if ($cat === '' || !function_exists('bx_cc_enabled') || !bx_cc_enabled()) return $code;
    // <noscript> trackers cannot be held back, so they are dropped while the code needs consent.
    $code = preg_replace('~<noscript\b[^>]*>.*?</noscript>~is', '', $code);
    return preg_replace_callback('~<script\b([^>]*)>~i', function ($m) use ($cat) {
        $attrs = $m[1];
        if (stripos($attrs, 'data-bx-consent') !== false) return $m[0];
        if (preg_match('~\stype\s*=\s*["\']?([^"\'\s>]+)~i', $attrs, $t)
            && !in_array(strtolower($t[1]), ['text/javascript', 'application/javascript', 'module'], true)) return $m[0];
        $attrs = preg_replace('~\stype\s*=\s*(["\']?)[^"\'\s>]*\1~i', '', $attrs);
        return '<script type="text/plain" data-bx-consent="' . esc_attr($cat) . '"' . $attrs . '>';
    }, $code);
}

function bx_code_print($slot) {
    if (!bx_on('enable_code_box') || is_admin() || is_feed()) return;
    if (isset($_GET['elementor-preview'])) return; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only detects the Elementor preview.
    $x = bx_ex_options();
    $code = $x['code_' . $slot];
    if ($code === '') return;
    echo "\n" . bx_code_for_consent($code, $x['code_' . $slot . '_cat']) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- code entered by a user with unfiltered_html.
}
add_action('wp_head', function () { bx_code_print('head'); }, 20);
add_action('wp_body_open', function () { bx_code_print('body'); }, 1);
add_action('wp_footer', function () { bx_code_print('footer'); }, 30);

/* ------------------------------------------------------------------------- *
 * Local Business schema (home page)
 * ------------------------------------------------------------------------- */
function bx_schema_data() {
    $x = bx_ex_options();
    $biz = (array) get_option('bx_site_builder', []);
    $data = [
        '@context' => 'https://schema.org',
        '@type'    => $x['schema_type'],
        'name'     => $x['schema_name'] !== '' ? $x['schema_name'] : wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES),
        'url'      => home_url('/'),
    ];
    if (!empty($biz['biz_phone'])) $data['telephone'] = $biz['biz_phone'];
    if (!empty($biz['biz_email'])) $data['email'] = $biz['biz_email'];
    $logo = (int) get_theme_mod('custom_logo');
    if ($logo && ($url = wp_get_attachment_image_url($logo, 'full'))) { $data['logo'] = $url; $data['image'] = $url; }
    $address = array_filter([
        'streetAddress'   => $x['schema_street'] !== '' ? $x['schema_street'] : ($biz['biz_address'] ?? ''),
        'addressLocality' => $x['schema_city'],
        'addressRegion'   => $x['schema_region'],
        'postalCode'      => $x['schema_postcode'],
        'addressCountry'  => $x['schema_country'],
    ]);
    if ($address) $data['address'] = ['@type' => 'PostalAddress'] + $address;
    if ($x['schema_price'] !== '') $data['priceRange'] = $x['schema_price'];
    $hours = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $x['schema_hours']))));
    if ($hours) $data['openingHours'] = $hours;
    return $data;
}
add_action('wp_head', function () {
    if (!bx_on('enable_schema') || !is_front_page()) return;
    echo '<script type="application/ld+json">' . wp_json_encode(bx_schema_data(), JSON_HEX_TAG | JSON_HEX_AMP) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with < > & encoded.
}, 30);

/* ------------------------------------------------------------------------- *
 * Admin page: Brandix Kit → Extra Features
 * ------------------------------------------------------------------------- */
add_action('admin_menu', function () {
    add_submenu_page('brandix-powerkit', 'Extra Features', 'Extra Features', 'manage_options', 'brandix-extras', 'bx_ex_admin_page');
}, 24);

function bx_ex_admin_page() {
    if (!current_user_can('manage_options')) wp_die('Access denied.');
    $x = bx_ex_options();
    $text = function ($k, $label, $placeholder = '', $type = 'text') use ($x) {
        echo '<tr><th scope="row"><label for="bx-ex-' . esc_attr($k) . '">' . esc_html($label) . '</label></th><td><input id="bx-ex-' . esc_attr($k) . '" type="' . esc_attr($type) . '" class="' . ($type === 'number' ? 'small-text' : 'regular-text') . '" name="bx_extras[' . esc_attr($k) . ']" value="' . esc_attr($x[$k]) . '" placeholder="' . esc_attr($placeholder) . '"></td></tr>';
    };
    $state = function ($key, $default = 0) {
        $on = bx_on($key, $default);
        echo '<p><span class="bx-tag ' . ($on ? 'is-on' : 'is-off') . '">' . ($on ? 'On' : 'Off') . '</span> <a href="' . esc_url(admin_url('admin.php?page=brandix-powerkit#modules')) . '">Change in Modules</a></p>';
    };
    ?>
    <div class="wrap bx-page">
        <h1>Extra Features</h1>
        <?php settings_errors(); ?>
        <form method="post" action="options.php">
            <?php settings_fields('bx_extras_group'); ?>

            <div class="bx-ex-card">
                <h2>Form spam protection (Cloudflare Turnstile)</h2>
                <?php $state('enable_form_captcha'); ?>
                <p>Create a free widget at Cloudflare → Turnstile, add this website's domain, then paste the two keys. The check appears on every Brandix Form once the module is on and both keys are saved.</p>
                <table class="form-table" role="presentation">
                    <?php $text('ts_site', 'Site key'); ?>
                    <tr><th scope="row"><label for="bx-ex-ts_secret">Secret key</label></th><td>
                        <input id="bx-ex-ts_secret" type="password" autocomplete="new-password" class="regular-text" name="bx_extras[ts_secret]" value="" placeholder="<?php echo esc_attr($x['ts_secret'] !== '' ? 'Saved — leave blank to keep' : 'Enter secret key'); ?>">
                        <?php if ($x['ts_secret'] !== ''): ?><label style="display:block;margin-top:6px"><input type="checkbox" name="bx_extras[clear_ts_secret]" value="1"> Remove saved secret</label><?php endif; ?>
                    </td></tr>
                </table>
            </div>

            <div class="bx-ex-card">
                <h2>Login protection</h2>
                <?php $state('enable_login_protection'); ?>
                <table class="form-table" role="presentation">
                    <?php
                    $text('login_max', 'Wrong attempts allowed', '', 'number');
                    $text('login_window', 'Counted within (minutes)', '', 'number');
                    $text('login_lock', 'Block for (minutes)', '', 'number');
                    ?>
                </table>
                <p class="description">Blocking is by IP address. Behind Cloudflare or another proxy, make sure the server passes the real visitor IP, otherwise visitors share one counter. Locked out yourself? Add <code>define('BX_DISABLE_LOGIN_PROTECTION', true);</code> to wp-config.php.</p>
            </div>

            <div class="bx-ex-card">
                <h2>Header &amp; footer code</h2>
                <?php $state('enable_code_box'); ?>
                <p>For GA4, Google Tag Manager, Meta Pixel, verification tags and similar. "Wait for consent" works while the Cookie Consent Banner is on.</p>
                <?php if (!current_user_can('unfiltered_html')): ?><p style="color:#b91c1c">Your account is not allowed to edit code on this site.</p><?php endif; ?>
                <?php foreach (['head' => 'Inside &lt;head&gt;', 'body' => 'Just after &lt;body&gt; (theme must support it)', 'footer' => 'Before &lt;/body&gt;'] as $slot => $label): $k = 'code_' . $slot; ?>
                    <p style="margin-bottom:6px"><strong><?php echo wp_kses_post($label); ?></strong>
                        <select name="bx_extras[<?php echo esc_attr($k); ?>_cat]" style="margin-left:10px">
                            <option value="" <?php selected($x[$k . '_cat'], ''); ?>>Load always</option>
                            <option value="analytics" <?php selected($x[$k . '_cat'], 'analytics'); ?>>Wait for consent: Analytics</option>
                            <option value="marketing" <?php selected($x[$k . '_cat'], 'marketing'); ?>>Wait for consent: Marketing</option>
                        </select></p>
                    <textarea name="bx_extras[<?php echo esc_attr($k); ?>]" rows="6" aria-label="<?php echo esc_attr($slot . ' code'); ?>" <?php disabled(!current_user_can('unfiltered_html')); ?>><?php echo esc_textarea($x[$k]); ?></textarea>
                <?php endforeach; ?>
            </div>

            <div class="bx-ex-card">
                <h2>Local Business schema</h2>
                <?php $state('enable_schema'); ?>
                <p>Added to the home page for Google. Phone, email and (if Street is empty) address come from Site Builder → Business Details. Leave this off if an SEO plugin already outputs business schema.</p>
                <table class="form-table" role="presentation">
                    <tr><th scope="row"><label for="bx-ex-schema_type">Business type</label></th><td><select id="bx-ex-schema_type" name="bx_extras[schema_type]">
                        <?php foreach (bx_ex_schema_types() as $t): ?><option value="<?php echo esc_attr($t); ?>" <?php selected($x['schema_type'], $t); ?>><?php echo esc_html($t); ?></option><?php endforeach; ?>
                    </select></td></tr>
                    <?php
                    $text('schema_name', 'Business name', 'Site title if empty');
                    $text('schema_street', 'Street');
                    $text('schema_city', 'City / town');
                    $text('schema_region', 'County / state');
                    $text('schema_postcode', 'Postcode');
                    $text('schema_country', 'Country code', 'GB');
                    $text('schema_price', 'Price range', '££');
                    ?>
                    <tr><th scope="row"><label for="bx-ex-hours">Opening hours</label></th><td><textarea id="bx-ex-hours" name="bx_extras[schema_hours]" rows="3" placeholder="Mo-Fr 09:00-17:00&#10;Sa 10:00-14:00"><?php echo esc_textarea($x['schema_hours']); ?></textarea></td></tr>
                </table>
            </div>

            <?php submit_button('Save extra features'); ?>
        </form>
        <?php if (function_exists('bx_login_log_card')) bx_login_log_card(); ?>
    </div>
    <?php
}
