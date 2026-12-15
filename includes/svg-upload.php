<?php
/**
 * Brandix PowerKit — Safe SVG upload (Administrators only).
 * Every file is rebuilt from an allow-list of drawing elements: scripts, event handlers,
 * external links and embedded HTML are removed before the file is stored.
 */
if (!defined('ABSPATH')) exit;

function bx_svg_allowed() {
    return bx_on('enable_svg_upload') && current_user_can('manage_options');
}

/** Returns clean SVG markup, or '' when the file cannot be made safe. */
function bx_svg_sanitize($svg) {
    if (!class_exists('DOMDocument') || trim((string) $svg) === '') return '';
    // A DOCTYPE can define entities (file reading, memory bombs); drawings do not need one.
    $svg = preg_replace('/<!DOCTYPE[^>\[]*>/i', '', $svg);
    if (preg_match('/<!(DOCTYPE|ENTITY)/i', $svg)) return '';

    $doc = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $ok = $doc->loadXML($svg, LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $ns = 'http://www.w3.org/2000/svg';
    if (!$ok || $doc->doctype || !$doc->documentElement || $doc->documentElement->localName !== 'svg' || $doc->documentElement->namespaceURI !== $ns) return '';

    $elements = ['svg', 'g', 'defs', 'symbol', 'use', 'title', 'desc', 'metadata', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon',
        'text', 'tspan', 'textPath', 'image', 'lineargradient', 'radialgradient', 'stop', 'clippath', 'mask', 'pattern', 'marker', 'style', 'a', 'switch', 'view',
        'filter', 'feblend', 'fecolormatrix', 'fecomponenttransfer', 'fecomposite', 'feconvolvematrix', 'fediffuselighting', 'fedisplacementmap', 'fedistantlight',
        'fedropshadow', 'feflood', 'fefunca', 'fefuncb', 'fefuncg', 'fefuncr', 'fegaussianblur', 'femerge', 'femergenode', 'femorphology', 'feoffset',
        'fepointlight', 'fespecularlighting', 'fespotlight', 'fetile', 'feturbulence'];
    $elements = array_map('strtolower', $elements);

    // CSS may only point inside the file; escapes and imports could hide an outside address.
    $bad_css = function ($css) {
        return (bool) preg_match('/\\\\|@import|expression\s*\(|javascript:|url\s*\(\s*(?![\'"]?\s*#)/i', $css);
    };

    $xpath = new DOMXPath($doc);
    foreach (iterator_to_array($xpath->query('//processing-instruction() | //comment()')) as $node) {
        $node->parentNode->removeChild($node);
    }
    foreach (iterator_to_array($doc->getElementsByTagName('*')) as $el) {
        if (!$el->parentNode) continue;
        if ($el->namespaceURI !== $ns || !in_array(strtolower($el->localName), $elements, true)
            || (strtolower($el->localName) === 'style' && $bad_css($el->textContent))) {
            $el->parentNode->removeChild($el);
            continue;
        }
        foreach (iterator_to_array($el->attributes) as $attr) {
            $name = strtolower($attr->localName);
            $value = trim($attr->value);
            $remove = strpos($name, 'on') === 0 || $name === 'base';
            if (!$remove && $name === 'href') {
                $remove = !($value === '' || $value[0] === '#' || preg_match('#^data:image/(png|jpe?g|gif|webp);base64,[a-z0-9+/=\s]+$#i', $value));
            }
            if (!$remove && ($name === 'style' || stripos($value, 'url') !== false)) $remove = $bad_css($value);
            if (!$remove && preg_match('/(javascript|vbscript):/i', preg_replace('/[\x00-\x20]+/', '', $value))) $remove = true;
            if ($remove) $el->removeAttributeNode($attr);
        }
    }
    return (string) $doc->saveXML($doc->documentElement);
}

add_filter('upload_mimes', function ($mimes) {
    if (bx_svg_allowed()) $mimes['svg'] = 'image/svg+xml';
    return $mimes;
});

// PHP often reports SVG as plain text or XML, which WordPress would reject.
add_filter('wp_check_filetype_and_ext', function ($data, $file, $filename) {
    if (bx_svg_allowed() && strtolower(pathinfo($filename, PATHINFO_EXTENSION)) === 'svg') {
        $data['ext'] = 'svg';
        $data['type'] = 'image/svg+xml';
    }
    return $data;
}, 10, 3);

function bx_svg_prefilter($file) {
    if (empty($file['name']) || strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'svg' || !bx_svg_allowed()) return $file;
    $path = $file['tmp_name'] ?? '';
    $clean = '';
    if ($path && is_file($path) && filesize($path) <= 2 * MB_IN_BYTES) $clean = bx_svg_sanitize((string) file_get_contents($path));
    if ($clean === '' || file_put_contents($path, $clean) === false) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- rewriting the temporary upload.
        $file['error'] = 'This SVG could not be checked for safety (invalid file, larger than 2 MB, or PHP DOM missing).';
    } else {
        clearstatcache();
        $file['size'] = filesize($path);
    }
    return $file;
}
add_filter('wp_handle_upload_prefilter', 'bx_svg_prefilter');
add_filter('wp_handle_sideload_prefilter', 'bx_svg_prefilter');
