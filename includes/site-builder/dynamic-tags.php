<?php
/**
 * Brandix Kit — dynamic tags for free Elementor (replacement for Elementor Pro dynamic tags).
 * Links are built from the site address at page load, so nothing breaks when a site moves
 * from staging (e.g. buildwithbs.com/client) to the live domain.
 */
if (!defined('ABSPATH')) exit;

use Elementor\Controls_Manager;
use Elementor\Core\DynamicTags\Data_Tag;
use Elementor\Core\DynamicTags\Tag;
use Elementor\Modules\DynamicTags\Module as DT;

/** Pages, posts and other public content for the "Internal Link" picker. */
function bx_dt_content_options() {
    static $opts = null;
    if ($opts !== null) return $opts;
    $opts = [];
    $types = get_post_types(['public' => true], 'objects');
    unset($types['attachment'], $types['bx_template'], $types['elementor_library'], $types['e-landing-page']);
    foreach ($types as $pt) {
        $ids = get_posts(['post_type' => $pt->name, 'post_status' => 'publish', 'posts_per_page' => 300, 'orderby' => 'title', 'order' => 'ASC', 'fields' => 'ids', 'no_found_rows' => true]);
        foreach ($ids as $id) $opts[(string) $id] = $pt->labels->singular_name . ': ' . (get_the_title($id) ?: '(no title)');
    }
    return $opts;
}

/** Internal Link — pick a page/post; the URL follows the site and the page slug automatically. */
class Bx_DT_Internal_Link extends Data_Tag {
    public function get_name() { return 'bx-internal-link'; }
    public function get_title() { return 'Internal Link (page / post)'; }
    public function get_group() { return 'brandix'; }
    public function get_categories() { return [DT::URL_CATEGORY]; }
    protected function register_controls() {
        $this->add_control('post_id', ['label' => 'Page / Post', 'type' => Controls_Manager::SELECT2, 'options' => bx_dt_content_options(), 'label_block' => true]);
        $this->add_control('anchor', ['label' => 'Section Anchor (optional)', 'type' => Controls_Manager::TEXT, 'placeholder' => 'contact-form',
            'description' => 'Jumps to the section with this CSS ID. Without #.']);
    }
    public function get_value(array $options = []) {
        $id = absint($this->get_settings('post_id'));
        $url = $id && get_post_status($id) === 'publish' ? get_permalink($id) : home_url('/');
        $anchor = ltrim(trim((string) $this->get_settings('anchor')), '#');
        return $anchor !== '' ? $url . '#' . rawurlencode($anchor) : $url;
    }
}

/** Site URL + path — e.g. /contact/ becomes https://live-domain.co.uk/contact/ (or the staging folder). */
class Bx_DT_Site_Url extends Data_Tag {
    public function get_name() { return 'bx-site-url'; }
    public function get_title() { return 'Site URL + Path'; }
    public function get_group() { return 'brandix'; }
    public function get_categories() { return [DT::URL_CATEGORY]; }
    protected function register_controls() {
        $this->add_control('path', ['label' => 'Path', 'type' => Controls_Manager::TEXT, 'default' => '/', 'placeholder' => '/contact/',
            'description' => 'Part after the domain, e.g. /contact/ or /#quote. Works on staging and live without changes.']);
    }
    public function get_value(array $options = []) {
        $path = trim((string) $this->get_settings('path'));
        if ($path === '' || $path === '/') return home_url('/');
        if ($path[0] === '#') return home_url('/') . $path;
        return home_url('/' . ltrim($path, '/'));
    }
}

/** Popup link — opens a Brandix popup (returns #bx-popup-ID). */
class Bx_DT_Popup extends Data_Tag {
    public function get_name() { return 'bx-popup-link'; }
    public function get_title() { return 'Open Popup'; }
    public function get_group() { return 'brandix'; }
    public function get_categories() { return [DT::URL_CATEGORY]; }
    protected function register_controls() {
        $opts = [];
        foreach (get_posts(['post_type' => 'bx_template', 'post_status' => 'publish', 'posts_per_page' => 100, 'fields' => 'ids']) as $id) {
            if (get_post_meta($id, 'bx_tpl_type', true) === 'popup') $opts[(string) $id] = get_the_title($id);
        }
        $opts['close'] = '— Close the open popup —';
        $this->add_control('popup', ['label' => 'Popup', 'type' => Controls_Manager::SELECT, 'options' => $opts, 'default' => (string) array_key_first($opts)]);
    }
    public function get_value(array $options = []) {
        $p = (string) $this->get_settings('popup');
        return $p === 'close' ? '#bx-popup-close' : '#bx-popup-' . absint($p);
    }
}

/** Contact links — phone / email / WhatsApp from one place (Site Builder settings). */
class Bx_DT_Contact_Link extends Data_Tag {
    public function get_name() { return 'bx-contact-link'; }
    public function get_title() { return 'Contact Link (phone / email / WhatsApp)'; }
    public function get_group() { return 'brandix'; }
    public function get_categories() { return [DT::URL_CATEGORY]; }
    protected function register_controls() {
        $this->add_control('kind', ['label' => 'Type', 'type' => Controls_Manager::SELECT, 'default' => 'phone',
            'options' => ['phone' => 'Phone (tel:)', 'email' => 'Email (mailto:)', 'whatsapp' => 'WhatsApp']]);
        $this->add_control('note', ['type' => Controls_Manager::RAW_HTML, 'content_classes' => 'elementor-descriptor',
            'raw' => 'Numbers and email come from Brandix Kit → Site Builder → Business Details.']);
    }
    public function get_value(array $options = []) {
        $s = bx_sb_settings();
        switch ($this->get_settings('kind')) {
            case 'email':    return $s['biz_email'] ? 'mailto:' . $s['biz_email'] : '';
            case 'whatsapp': $n = preg_replace('/\D+/', '', $s['biz_whatsapp'] ?: $s['biz_phone']); return $n ? 'https://wa.me/' . $n : '';
            default:         $n = preg_replace('/[^\d+]+/', '', $s['biz_phone']); return $n ? 'tel:' . $n : '';
        }
    }
}

/** Text tags: site title, tagline, page title, current year, business details. */
class Bx_DT_Text extends Tag {
    public function get_name() { return 'bx-site-text'; }
    public function get_title() { return 'Site Info (title, year, phone…)'; }
    public function get_group() { return 'brandix'; }
    public function get_categories() { return [DT::TEXT_CATEGORY]; }
    protected function register_controls() {
        $this->add_control('field', ['label' => 'Show', 'type' => Controls_Manager::SELECT, 'default' => 'site_title', 'options' => [
            'site_title' => 'Site Title', 'tagline' => 'Site Tagline', 'page_title' => 'Current Page Title', 'year' => 'Current Year',
            'biz_phone' => 'Business Phone', 'biz_email' => 'Business Email', 'biz_address' => 'Business Address',
        ]]);
    }
    public function render() {
        $s = bx_sb_settings();
        switch ($this->get_settings('field')) {
            case 'tagline':     $v = get_bloginfo('description'); break;
            case 'page_title':  $v = is_singular() ? get_the_title(get_queried_object_id()) : wp_get_document_title(); break;
            case 'year':        $v = wp_date('Y'); break;
            case 'biz_phone':   $v = $s['biz_phone']; break;
            case 'biz_email':   $v = $s['biz_email']; break;
            case 'biz_address': $v = $s['biz_address']; break;
            default:            $v = get_bloginfo('name');
        }
        echo wp_kses_post($v);
    }
}

/** Site logo image (Appearance → Customize → Site Identity). */
class Bx_DT_Site_Logo extends Data_Tag {
    public function get_name() { return 'bx-site-logo'; }
    public function get_title() { return 'Site Logo'; }
    public function get_group() { return 'brandix'; }
    public function get_categories() { return [DT::IMAGE_CATEGORY]; }
    public function get_value(array $options = []) {
        $id = (int) get_theme_mod('custom_logo');
        return $id ? ['id' => $id, 'url' => wp_get_attachment_image_url($id, 'full')] : ['id' => null, 'url' => ''];
    }
}
