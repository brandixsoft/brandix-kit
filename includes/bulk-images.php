<?php
/**
 * Brandix PowerKit — compress images that are already in the Media Library.
 * File names and formats stay the same, so existing links keep working. Originals can be backed up and restored.
 */
if (!defined('ABSPATH')) exit;

function bx_bulk_backup_path($file) {
    $up = wp_upload_dir();
    $base = trailingslashit(wp_normalize_path($up['basedir']));
    $file = wp_normalize_path($file);
    if (strpos($file, $base) !== 0) return '';
    return $base . 'bx-originals/' . substr($file, strlen($base));
}

/** Re-save one file in place if that makes it clearly smaller. Returns bytes saved, or WP_Error. */
function bx_bulk_file($file, $max, $quality, $backup, &$new_size = null) {
    if (!is_file($file) || !wp_is_writable($file)) return 0;
    $info = wp_check_filetype($file);
    $type = $info['type'];
    if (!in_array($type, ['image/jpeg', 'image/png', 'image/webp'], true)) return 0;
    // Animated WebP would lose its animation.
    if ($type === 'image/webp' && strpos((string) file_get_contents($file, false, null, 0, 64), 'ANIM') !== false) return 0;

    $editor = wp_get_image_editor($file);
    if (is_wp_error($editor)) return $editor;
    if ($type === 'image/jpeg' && method_exists($editor, 'maybe_exif_rotate')) $editor->maybe_exif_rotate();
    $size = $editor->get_size();
    $resized = false;
    if ($max > 0 && !empty($size['width']) && ($size['width'] > $max || $size['height'] > $max)) {
        $resized = !is_wp_error($editor->resize($max, $max, false));
    }
    if ($type === 'image/png' && !$resized) return 0;

    $editor->set_quality($quality);
    $p = pathinfo($file);
    $saved = $editor->save($p['dirname'] . '/' . $p['filename'] . '-bxtmp.' . $p['extension'], $type);
    if (is_wp_error($saved)) return $saved;
    if (empty($saved['path']) || !is_file($saved['path'])) return 0;

    clearstatcache();
    $before = (int) filesize($file);
    $after = (int) filesize($saved['path']);
    // Require a real gain (5%): re-saving costs a little quality every time.
    if (($saved['mime-type'] ?? $type) !== $type || $after >= $before * 0.95) {
        wp_delete_file($saved['path']);
        return 0;
    }
    if ($backup) {
        $copy = bx_bulk_backup_path($file);
        if (!$copy || (!is_file($copy) && (!wp_mkdir_p(dirname($copy)) || !copy($file, $copy)))) {
            wp_delete_file($saved['path']);
            return new WP_Error('bx_backup', 'The backup copy could not be written, so the image was left unchanged.');
        }
    }
    if (!bx_img_move($saved['path'], $file)) {
        wp_delete_file($saved['path']);
        return new WP_Error('bx_move', 'The file could not be replaced.');
    }
    if ($resized) $new_size = ['width' => $saved['width'], 'height' => $saved['height']];
    return $before - $after;
}

/** Main file and every thumbnail of one attachment. */
function bx_bulk_attachment($id, $backup) {
    $s = bx_img_settings();
    $file = get_attached_file($id);
    if (!$file || !is_file($file)) return new WP_Error('bx_missing', 'File not found on the server.');
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $meta = wp_get_attachment_metadata($id);

    $main_size = null;
    $saved = bx_bulk_file($file, $s['max'], $s['quality'], $backup, $main_size);
    if (is_wp_error($saved)) return $saved;

    $dir = dirname($file);
    foreach ((array) ($meta['sizes'] ?? []) as $name => $size) {
        $thumb = $dir . '/' . wp_basename($size['file']);
        $gain = bx_bulk_file($thumb, 0, $s['quality'], $backup);
        if (is_wp_error($gain) || !$gain) continue;
        $saved += $gain;
        clearstatcache();
        $meta['sizes'][$name]['filesize'] = (int) filesize($thumb);
    }
    if (is_array($meta) && $saved > 0) {
        clearstatcache();
        if ($main_size) { $meta['width'] = $main_size['width']; $meta['height'] = $main_size['height']; }
        $meta['filesize'] = (int) filesize($file);
        // Keep the old metadata so Restore can put the dimensions back.
        if ($backup && !get_post_meta($id, '_bx_img_backup', true)) update_post_meta($id, '_bx_img_backup', wp_slash((array) wp_get_attachment_metadata($id)));
        wp_update_attachment_metadata($id, $meta);
    }
    return $saved;
}

/** Put the backed-up files of one attachment back. */
function bx_bulk_restore($id) {
    $file = get_attached_file($id);
    $old = get_post_meta($id, '_bx_img_backup', true);
    if ($file) {
        $files = [$file];
        foreach ((array) ($old['sizes'] ?? []) as $size) $files[] = dirname($file) . '/' . wp_basename($size['file']);
        foreach (array_unique($files) as $f) {
            $copy = bx_bulk_backup_path($f);
            if ($copy && is_file($copy) && copy($copy, $f)) wp_delete_file($copy);
        }
    }
    if (is_array($old) && $old) wp_update_attachment_metadata($id, $old);
    delete_post_meta($id, '_bx_img_backup');
    delete_post_meta($id, '_bx_img_done');
}

/** Query for attachments still to do (compress) or having a backup (restore). */
function bx_bulk_query($restore) {
    return new WP_Query([
        'post_type'      => 'attachment',
        'post_status'    => 'inherit',
        'post_mime_type' => ['image/jpeg', 'image/png', 'image/webp'],
        'posts_per_page' => 1,
        'fields'         => 'ids',
        'orderby'        => 'ID',
        'order'          => 'ASC',
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- manual maintenance tool.
        'meta_query'     => [['key' => $restore ? '_bx_img_backup' : '_bx_img_done', 'compare' => $restore ? 'EXISTS' : 'NOT EXISTS']],
    ]);
}

add_action('wp_ajax_bx_bulk_img', function () {
    check_ajax_referer('bx_bulk_img', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Access denied.');
    $restore = !empty($_POST['restore']);
    $q = bx_bulk_query($restore);
    if (!$q->posts) wp_send_json_success(['done' => true]);
    $id = (int) $q->posts[0];
    $name = wp_basename((string) get_attached_file($id));
    $saved = 0;
    $note = '';
    if ($restore) {
        bx_bulk_restore($id);
        $note = 'Restored';
    } else {
        $result = bx_bulk_attachment($id, !empty($_POST['backup']));
        if (is_wp_error($result)) $note = $result->get_error_message();
        else { $saved = $result; $note = $saved ? 'Saved ' . size_format($saved, 1) : 'Already small enough'; }
        // Marked even on errors, so one bad file cannot stop the run.
        update_post_meta($id, '_bx_img_done', time());
    }
    wp_send_json_success(['done' => false, 'left' => max(0, (int) $q->found_posts - 1), 'saved' => $saved, 'file' => $name, 'note' => $note]);
});

/** Card on the Tools page. */
function bx_bulk_img_card() {
    $todo = (int) bx_bulk_query(false)->found_posts;
    $backups = (int) bx_bulk_query(true)->found_posts;
    $s = bx_img_settings();
    ?>
    <div class="bx-tool-card">
        <h2>Compress existing images</h2>
        <p><strong id="bx-bulk-todo"><?php echo esc_html($todo); ?></strong> image(s) not processed yet. Uses quality <?php echo (int) $s['quality']; ?> and max side <?php echo $s['max'] ? (int) $s['max'] . ' px' : 'unlimited'; ?> (Images tab). File names and formats do not change. PNG files are only touched when larger than the max side.</p>
        <p><label><input type="checkbox" id="bx-bulk-backup" checked> Keep a backup of the originals in <code>uploads/bx-originals</code> (uses extra disk space, allows Restore)</label></p>
        <p><button type="button" class="button button-primary" id="bx-bulk-run">Compress images</button>
           <button type="button" class="button" id="bx-bulk-restore" <?php disabled(!$backups); ?>>Restore originals (<?php echo esc_html($backups); ?>)</button>
           <button type="button" class="button" id="bx-bulk-stop" hidden>Stop</button></p>
        <p id="bx-bulk-status" role="status" style="font-weight:600"></p>
        <ul id="bx-bulk-list" style="max-height:220px;overflow:auto;margin:0"></ul>
    </div>
    <script>
    (function () {
        var nonce = <?php echo wp_json_encode(wp_create_nonce('bx_bulk_img')); ?>;
        var run = document.getElementById('bx-bulk-run'), res = document.getElementById('bx-bulk-restore'), stop = document.getElementById('bx-bulk-stop');
        var status = document.getElementById('bx-bulk-status'), list = document.getElementById('bx-bulk-list');
        var stopped = false;
        async function loop(restore) {
            var count = 0, bytes = 0;
            var backup = document.getElementById('bx-bulk-backup').checked;
            while (!stopped) {
                var f = new FormData();
                f.append('action', 'bx_bulk_img'); f.append('nonce', nonce);
                if (restore) f.append('restore', '1');
                if (backup) f.append('backup', '1');
                var r = await (await fetch(ajaxurl, { method: 'POST', body: f, credentials: 'same-origin' })).json();
                if (!r.success) throw new Error(r.data || 'Request failed');
                if (r.data.done) break;
                count++; bytes += r.data.saved;
                var li = document.createElement('li');
                li.textContent = r.data.file + ' — ' + r.data.note;
                list.prepend(li);
                status.textContent = count + ' processed, ' + r.data.left + ' left' + (restore ? '' : ', ' + (bytes / 1048576).toFixed(1) + ' MB saved');
            }
            status.textContent = (stopped ? 'Stopped. ' : 'Finished. ') + count + ' image(s) processed' + (restore ? '.' : ', ' + (bytes / 1048576).toFixed(1) + ' MB saved.') + ' Reload the page to refresh the totals.';
        }
        function start(restore) {
            stopped = false; run.disabled = res.disabled = true; stop.hidden = false; list.textContent = ''; status.textContent = 'Working…';
            loop(restore).catch(function () { status.textContent = 'Stopped by a server error. Press the button again to continue.'; })
                .then(function () { run.disabled = res.disabled = false; stop.hidden = true; });
        }
        run.addEventListener('click', function () {
            var warn = document.getElementById('bx-bulk-backup').checked ? 'Compress all existing images?' : 'No backup is selected: the original files will be overwritten permanently. Continue?';
            if (confirm(warn)) start(false);
        });
        res.addEventListener('click', function () { if (confirm('Put the original files back?')) start(true); });
        stop.addEventListener('click', function () { stopped = true; });
    })();
    </script>
    <?php
}
