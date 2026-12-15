<?php
/**
 * Brandix PowerKit — String Locator module (search only).
 *
 * - Finds a text in theme, plugin and WordPress core files (path, line number, preview).
 * - Finds it in the database: posts, post meta (including Elementor data), options, terms.
 * - Read-only: nothing is ever written to a file or to site content.
 * - Runs in short AJAX steps so large sites do not hit the PHP time limit.
 */
if (!defined('ABSPATH')) exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- a text search across core tables has no WordPress API and must read live data.

define('BX_SL_MAX_FILE_BYTES', 2 * 1024 * 1024);
define('BX_SL_CHUNK', 500);        // file paths per stored chunk
define('BX_SL_STEP_SECONDS', 4);   // time budget of one AJAX step
define('BX_SL_PER_FILE', 50);      // matching lines reported per file

function bx_sl_enabled() {
    return !empty(get_option('sb_options', [])['enable_string_locator']);
}

/** File contents and raw database rows are shown, so on multisite only network admins may search. */
function bx_sl_can() {
    return current_user_can(is_multisite() ? 'manage_network_options' : 'manage_options');
}

function bx_sl_scopes() {
    return ['themes' => 'Themes', 'plugins' => 'Plugins', 'database' => 'Database', 'core' => 'WordPress core'];
}

/* ------------------------------------------------------------------------- *
 * Files
 * ------------------------------------------------------------------------- */

/** Only readable text formats. Files holding credentials are never searched. */
function bx_sl_is_searchable($name) {
    $name = strtolower($name);
    if (strpos($name, 'wp-config') === 0 || strpos($name, '.env') === 0 || $name === '.htpasswd') return false;
    if ($name === '.htaccess') return true;
    $ext = pathinfo($name, PATHINFO_EXTENSION);
    return in_array($ext, ['php', 'phtml', 'inc', 'js', 'jsx', 'ts', 'tsx', 'vue', 'css', 'scss', 'less', 'html', 'htm', 'twig',
        'json', 'xml', 'svg', 'txt', 'md', 'ini', 'yml', 'yaml', 'po', 'pot'], true);
}

function bx_sl_walk($dir, array &$files) {
    if (!is_dir($dir) || !is_readable($dir)) return;
    $filter = new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        function ($item) {
            if ($item->isDir()) return !in_array($item->getFilename(), ['node_modules', '.git', '.svn'], true);
            return bx_sl_is_searchable($item->getFilename());
        }
    );
    // CATCH_GET_CHILD: skip folders the server will not let us open instead of failing the whole search.
    foreach (new RecursiveIteratorIterator($filter, RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD) as $item) {
        if ($item->isFile()) $files[] = wp_normalize_path($item->getPathname());
    }
}

function bx_sl_collect_files(array $scopes) {
    $files = [];
    if (in_array('themes', $scopes, true)) bx_sl_walk(get_theme_root(), $files);
    if (in_array('plugins', $scopes, true)) {
        bx_sl_walk(WP_PLUGIN_DIR, $files);
        bx_sl_walk(WPMU_PLUGIN_DIR, $files);
    }
    if (in_array('core', $scopes, true)) {
        bx_sl_walk(ABSPATH . 'wp-admin', $files);
        bx_sl_walk(ABSPATH . WPINC, $files);
        foreach ((array) scandir(ABSPATH) as $name) {
            if (is_file(ABSPATH . $name) && bx_sl_is_searchable($name)) $files[] = wp_normalize_path(ABSPATH . $name);
        }
    }
    return array_values(array_unique($files));
}

/** Path as shown on screen, relative to the WordPress folder. */
function bx_sl_display_path($path) {
    $content = wp_normalize_path(WP_CONTENT_DIR) . '/';
    if (strpos($path, $content) === 0) return 'wp-content/' . substr($path, strlen($content));
    $root = wp_normalize_path(ABSPATH);
    return strpos($path, $root) === 0 ? substr($path, strlen($root)) : $path;
}

/** Text around a match, split so the browser can highlight it without any HTML from the server. */
function bx_sl_snippet($text, $pos, $len) {
    $start = max(0, $pos - 80);
    $clean = function ($s) { return wp_check_invalid_utf8(preg_replace('/\s+/', ' ', (string) $s), true); };
    return [
        ($start > 0 ? '…' : '') . ltrim($clean(substr($text, $start, $pos - $start))),
        $clean(substr($text, $pos, $len)),
        rtrim($clean(substr($text, $pos + $len, 120))) . (strlen($text) > $pos + $len + 120 ? '…' : ''),
    ];
}

function bx_sl_search_file($path, $needle, $case) {
    if (!is_readable($path) || filesize($path) > BX_SL_MAX_FILE_BYTES) return [];
    $content = file_get_contents($path);
    $find = $case ? 'strpos' : 'stripos';
    // Cheap check of the whole file first; most files do not contain the text.
    if ($content === false || $find($content, $needle) === false || strpos($content, "\0") !== false) return [];

    $results = [];
    foreach (preg_split('/\r\n|\r|\n/', $content) as $n => $line) {
        $pos = $find($line, $needle);
        if ($pos === false) continue;
        $results[] = ['where' => bx_sl_display_path($path), 'detail' => 'Line ' . ($n + 1), 'snippet' => bx_sl_snippet($line, $pos, strlen($needle)), 'link' => ''];
        if (count($results) >= BX_SL_PER_FILE) break;
    }
    return $results;
}

/* ------------------------------------------------------------------------- *
 * Database
 * ------------------------------------------------------------------------- */
function bx_sl_db_sources() {
    return ['posts', 'postmeta', 'options', 'terms', 'termmeta'];
}

/** The same text as stored in plain content, in JSON (Elementor data) and in HTML-encoded content. */
function bx_sl_variants($needle) {
    $json = wp_json_encode($needle);
    return array_values(array_unique(array_filter([
        $needle,
        $json ? substr($json, 1, -1) : '',
        htmlspecialchars($needle, ENT_NOQUOTES, 'UTF-8'),
    ], 'strlen')));
}

/** Option names that normally hold passwords, keys or tokens. */
function bx_sl_is_secret_option($name) {
    return (bool) preg_match('/(pass|secret|token|salt|nonce|api_?key|private_?key|auth_key|session)/i', $name);
}

/**
 * Search up to 100 matching rows of one table after $after_id.
 * Returns ['results' => [], 'last' => id, 'done' => bool].
 */
function bx_sl_search_db($source, $after_id, $needle, $case) {
    global $wpdb;
    $variants = bx_sl_variants($needle);

    // id column, searched columns, SELECT ... FROM, extra condition. All values are fixed strings from this file.
    $map = [
        'posts'    => ['p.ID', ['p.post_title', 'p.post_content', 'p.post_excerpt'],
            "p.ID AS row_id, p.ID AS object_id, p.post_type, p.post_status, p.post_title AS name, p.post_title, p.post_content, p.post_excerpt FROM {$wpdb->posts} p", "p.post_type <> 'revision'"],
        'postmeta' => ['m.meta_id', ['m.meta_value'],
            "m.meta_id AS row_id, m.post_id AS object_id, p.post_type, p.post_status, p.post_title AS name, m.meta_key, m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id", "p.post_type <> 'revision'"],
        'options'  => ['o.option_id', ['o.option_name', 'o.option_value'],
            "o.option_id AS row_id, o.option_name AS name, o.option_name, o.option_value FROM {$wpdb->options} o",
            "o.option_name NOT LIKE '\\_transient%' AND o.option_name NOT LIKE '\\_site\\_transient%'"],
        'terms'    => ['tt.term_taxonomy_id', ['t.name', 't.slug', 'tt.description'],
            "tt.term_taxonomy_id AS row_id, t.term_id AS object_id, tt.taxonomy, t.name, t.slug, tt.description FROM {$wpdb->term_taxonomy} tt INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id", '1=1'],
        'termmeta' => ['tm.meta_id', ['tm.meta_value'],
            "tm.meta_id AS row_id, tm.term_id AS object_id, t.name, tm.meta_key, tm.meta_value FROM {$wpdb->termmeta} tm INNER JOIN {$wpdb->terms} t ON t.term_id = tm.term_id", '1=1'],
    ];
    list($id_col, $columns, $select, $extra) = $map[$source];

    $likes = [];
    $args = [(int) $after_id];
    foreach ($columns as $col) {
        foreach ($variants as $v) {
            $likes[] = "$col LIKE %s";
            $args[] = '%' . $wpdb->esc_like($v) . '%';
        }
    }
    // "%" inside the fixed condition must be doubled because the whole statement goes through prepare().
    $sql = "SELECT $select WHERE $id_col > %d AND " . str_replace('%', '%%', $extra) . ' AND (' . implode(' OR ', $likes) . ") ORDER BY $id_col ASC LIMIT 100";
    $rows = $wpdb->get_results($wpdb->prepare($sql, $args), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- identifiers are fixed above; every value is a placeholder.
    if ($wpdb->last_error) return new WP_Error('bx_sl_db', 'The database search failed on the ' . $source . ' table.');

    $find = $case ? 'strpos' : 'stripos';
    $results = [];
    $last = (int) $after_id;
    foreach ((array) $rows as $row) {
        $last = (int) $row['row_id'];
        if ($source === 'options' && bx_sl_is_secret_option($row['option_name'])) continue;

        foreach ($columns as $col) {
            $field = substr($col, strpos($col, '.') + 1);
            $value = (string) ($row[$field] ?? '');
            foreach ($variants as $v) {
                $pos = $find($value, $v);
                if ($pos === false) continue;
                $results[] = bx_sl_db_result($source, $row, $field, bx_sl_snippet($value, $pos, strlen($v)));
                break;
            }
        }
    }
    return ['results' => $results, 'last' => $last, 'done' => count((array) $rows) < 100];
}

function bx_sl_db_result($source, $row, $field, $snippet) {
    $link = '';
    $id = (int) ($row['object_id'] ?? 0);
    if ($source === 'posts' || $source === 'postmeta') {
        $where = ($row['post_type'] ?: 'post') . ' #' . $id . ' — ' . ($row['name'] !== '' ? $row['name'] : '(no title)') . ' (' . $row['post_status'] . ')';
        $link = (string) get_edit_post_link($id, 'raw');
    } elseif ($source === 'options') {
        $where = 'Option: ' . $row['option_name'];
    } else {
        $where = 'Term #' . $id . ' — ' . $row['name'];
        $link = (string) get_edit_term_link($id);
    }
    $detail = $field === 'meta_value' ? 'Meta: ' . $row['meta_key'] : $field;
    return ['where' => $where, 'detail' => $detail, 'snippet' => $snippet, 'link' => $link];
}

/* ------------------------------------------------------------------------- *
 * AJAX: start a search, then run it step by step
 * ------------------------------------------------------------------------- */
function bx_sl_ajax_guard() {
    check_ajax_referer('bx_sl', 'nonce');
    if (!bx_sl_enabled() || !bx_sl_can()) wp_send_json_error('Access denied.');
}

/** The search text exactly as typed: it may contain HTML or %20, so it must not be "sanitised" away. */
function bx_sl_posted_needle() {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- nonce checked in bx_sl_ajax_guard(); used only for matching, prepared before SQL, returned as JSON text.
    return isset($_POST['needle']) && is_string($_POST['needle']) ? wp_unslash($_POST['needle']) : '';
}

function bx_sl_job_key($job, $n) {
    return 'bx_sl_' . get_current_user_id() . '_' . $job . '_' . (int) $n;
}

add_action('wp_ajax_bx_sl_start', function () {
    bx_sl_ajax_guard();
    $needle = bx_sl_posted_needle();
    if (strlen(trim($needle)) < 2) wp_send_json_error('Enter at least 2 characters.');
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in bx_sl_ajax_guard().
    $scopes = array_values(array_intersect(array_map('sanitize_key', (array) wp_unslash($_POST['scopes'] ?? [])), array_keys(bx_sl_scopes())));
    if (!$scopes) wp_send_json_error('Choose at least one place to search.');

    $files = bx_sl_collect_files($scopes);
    $job = strtolower(wp_generate_password(12, false));
    $chunks = array_chunk($files, BX_SL_CHUNK);
    foreach ($chunks as $n => $chunk) set_transient(bx_sl_job_key($job, $n), $chunk, HOUR_IN_SECONDS);

    wp_send_json_success([
        'job'    => $job,
        'chunks' => count($chunks),
        'files'  => count($files),
        'db'     => in_array('database', $scopes, true) ? bx_sl_db_sources() : [],
    ]);
});

add_action('wp_ajax_bx_sl_step', function () {
    bx_sl_ajax_guard();
    $needle = bx_sl_posted_needle();
    if (strlen(trim($needle)) < 2) wp_send_json_error('Enter at least 2 characters.');
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in bx_sl_ajax_guard().
    $case = !empty($_POST['case']);
    $type = sanitize_key($_POST['type'] ?? '');

    if ($type === 'db') {
        $source = sanitize_key($_POST['source'] ?? '');
        if (!in_array($source, bx_sl_db_sources(), true)) wp_send_json_error('Unknown table.');
        $out = bx_sl_search_db($source, absint($_POST['after'] ?? 0), $needle, $case);
        if (is_wp_error($out)) wp_send_json_error($out->get_error_message());
        wp_send_json_success($out);
    }

    $job = sanitize_key($_POST['job'] ?? '');
    $n = absint($_POST['chunk'] ?? 0);
    $offset = absint($_POST['offset'] ?? 0);
    // phpcs:enable WordPress.Security.NonceVerification.Missing
    $chunk = get_transient(bx_sl_job_key($job, $n));
    if (!is_array($chunk)) wp_send_json_error('The search expired. Please start it again.');

    $results = [];
    $started = microtime(true);
    $total = count($chunk);
    while ($offset < $total) {
        $results = array_merge($results, bx_sl_search_file($chunk[$offset], $needle, $case));
        $offset++;
        if (microtime(true) - $started > BX_SL_STEP_SECONDS || count($results) >= 200) break;
    }
    $done = $offset >= $total;
    if ($done) delete_transient(bx_sl_job_key($job, $n));
    wp_send_json_success(['results' => $results, 'offset' => $offset, 'done' => $done]);
});

/* ------------------------------------------------------------------------- *
 * Admin page
 * ------------------------------------------------------------------------- */
add_action('admin_menu', function () {
    if (!bx_sl_enabled() || !bx_sl_can()) return; // hidden while the module is off
    add_submenu_page('brandix-powerkit', 'String Locator', 'String Locator', 'manage_options', 'brandix-string-locator', 'bx_sl_admin_page');
}, 23);

function bx_sl_admin_page() {
    if (!bx_sl_can()) wp_die('Access denied.');
    ?>
    <style>
        .bx-sl-wrap{max-width:1200px}
        .bx-sl-card{background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:20px;margin:16px 0}
        .bx-sl-row{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
        .bx-sl-row input[type=text]{flex:1 1 320px;min-height:36px}
        .bx-sl-opts{display:flex;gap:18px;flex-wrap:wrap;margin-top:14px}
        .bx-sl-help{color:#64748b;margin:12px 0 0}
        #bx-sl-status{margin:12px 0;font-weight:600}
        #bx-sl-table td{vertical-align:top;word-break:break-word}
        #bx-sl-table code{white-space:pre-wrap;word-break:break-all;background:none;padding:0}
        #bx-sl-table mark{background:#fde68a;padding:0 1px}
    </style>
    <div class="wrap bx-sl-wrap bx-page">
        <h1>String Locator</h1>
        <div class="bx-sl-card">
            <form id="bx-sl-form">
                <div class="bx-sl-row">
                    <input type="text" id="bx-sl-needle" placeholder="Text, phone number, class name, function, URL…" aria-label="Text to find" required>
                    <button type="submit" class="button button-primary" id="bx-sl-go">Search</button>
                    <button type="button" class="button" id="bx-sl-stop" hidden>Stop</button>
                </div>
                <div class="bx-sl-opts">
                    <?php foreach (bx_sl_scopes() as $key => $label): ?>
                        <label><input type="checkbox" name="scope" value="<?php echo esc_attr($key); ?>" <?php checked($key !== 'core'); ?>> <?php echo esc_html($label); ?></label>
                    <?php endforeach; ?>
                    <label style="margin-left:auto"><input type="checkbox" id="bx-sl-case"> Match case</label>
                </div>
            </form>
            <p class="bx-sl-help">Search only: nothing is changed. Files over 2 MB, <code>wp-config.php</code>, <code>.env</code> files, post revisions, temporary caches and options that hold passwords or keys are skipped.</p>
        </div>
        <div id="bx-sl-status" role="status"></div>
        <table class="wp-list-table widefat fixed striped" id="bx-sl-table" hidden>
            <thead><tr><th style="width:32%">File / item</th><th style="width:13%">Line / field</th><th>Preview</th><th style="width:70px">Open</th></tr></thead>
            <tbody></tbody>
        </table>
    </div>
    <script>
    (function () {
        var nonce = <?php echo wp_json_encode(wp_create_nonce('bx_sl')); ?>;
        var MAX = 2000;
        var form = document.getElementById('bx-sl-form'), go = document.getElementById('bx-sl-go'), stop = document.getElementById('bx-sl-stop');
        var statusEl = document.getElementById('bx-sl-status'), table = document.getElementById('bx-sl-table'), body = table.querySelector('tbody');
        var stopped = false, count = 0;

        function post(action, data) {
            var f = new FormData();
            f.append('action', action);
            f.append('nonce', nonce);
            Object.keys(data).forEach(function (k) {
                if (Array.isArray(data[k])) data[k].forEach(function (v) { f.append(k + '[]', v); });
                else f.append(k, data[k]);
            });
            return fetch(ajaxurl, { method: 'POST', body: f, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (!res || !res.success) throw new Error((res && typeof res.data === 'string') ? res.data : 'The search request failed.');
                    return res.data;
                });
        }
        function cell(tr, text) {
            var td = document.createElement('td');
            td.textContent = text || '';
            tr.appendChild(td);
            return td;
        }
        // Everything is added as text nodes, so code from searched files can never run here.
        function addRows(rows) {
            rows.forEach(function (r) {
                if (count >= MAX) return;
                count++;
                var tr = document.createElement('tr');
                cell(tr, r.where);
                cell(tr, r.detail);
                var code = document.createElement('code'), mark = document.createElement('mark');
                mark.textContent = r.snippet[1];
                code.appendChild(document.createTextNode(r.snippet[0]));
                code.appendChild(mark);
                code.appendChild(document.createTextNode(r.snippet[2]));
                cell(tr, '').appendChild(code);
                var last = cell(tr, r.link ? '' : '—');
                if (r.link) {
                    var a = document.createElement('a');
                    a.href = r.link; a.target = '_blank'; a.rel = 'noopener'; a.textContent = 'Edit';
                    last.appendChild(a);
                }
                body.appendChild(tr);
            });
            if (count) table.hidden = false;
        }
        function finished() { return stopped || count >= MAX; }

        async function run(needle, scopes, caseOn) {
            statusEl.textContent = 'Preparing the file list…';
            var job = await post('bx_sl_start', { needle: needle, scopes: scopes });
            var base = { needle: needle, case: caseOn ? 1 : '' };

            for (var d = 0; d < job.db.length && !finished(); d++) {
                var after = 0, res;
                do {
                    statusEl.textContent = 'Searching database (' + job.db[d] + ')… ' + count + ' match(es)';
                    res = await post('bx_sl_step', Object.assign({ type: 'db', source: job.db[d], after: after }, base));
                    addRows(res.results);
                    after = res.last;
                } while (!res.done && !finished());
            }

            var searched = 0;
            for (var c = 0; c < job.chunks && !finished(); c++) {
                var offset = 0, step;
                do {
                    step = await post('bx_sl_step', Object.assign({ type: 'files', job: job.job, chunk: c, offset: offset }, base));
                    searched += step.offset - offset;
                    offset = step.offset;
                    addRows(step.results);
                    statusEl.textContent = 'Searching files… ' + searched + ' of ' + job.files + ' — ' + count + ' match(es)';
                } while (!step.done && !finished());
            }

            var text = stopped ? 'Stopped. ' : 'Done. ';
            text += count + ' match(es) found.';
            if (count >= MAX) text += ' Only the first ' + MAX + ' are shown; search for something more specific.';
            statusEl.textContent = text;
        }

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (go.disabled) return;
            var needle = document.getElementById('bx-sl-needle').value;
            var scopes = Array.prototype.map.call(form.querySelectorAll('input[name="scope"]:checked'), function (i) { return i.value; });
            stopped = false; count = 0; body.innerHTML = ''; table.hidden = true;
            go.disabled = true; stop.hidden = false;
            run(needle, scopes, document.getElementById('bx-sl-case').checked)
                .catch(function (err) { statusEl.textContent = err.message; })
                .then(function () { go.disabled = false; stop.hidden = true; });
        });
        stop.addEventListener('click', function () { stopped = true; statusEl.textContent = 'Stopping…'; });
    })();
    </script>
    <?php
}
