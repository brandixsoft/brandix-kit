<?php
/**
 * Brandix Nav Menu — Elementor widget (replacement for the Elementor Pro Nav Menu widget).
 * Shows a WordPress menu with dropdowns on desktop and a hamburger menu on mobile/tablet.
 */
if (!defined('ABSPATH')) exit;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Widget_Base;

class Bx_Nav_Menu_Widget extends Widget_Base {

    public function get_name() { return 'bx-nav-menu'; }
    public function get_title() { return 'Brandix Nav Menu'; }
    public function get_icon() { return 'eicon-nav-menu'; }
    public function get_categories() { return ['brandix']; }
    public function get_keywords() { return ['menu', 'nav', 'navigation', 'header', 'brandix']; }
    public function get_script_depends() { return ['bx-site-builder']; }
    public function get_style_depends() { return ['bx-site-builder']; }

    private function menus() {
        $out = [];
        foreach (wp_get_nav_menus() as $m) $out[$m->term_id] = $m->name;
        return $out;
    }

    protected function register_controls() {
        $menus = $this->menus();

        $this->start_controls_section('section_menu', ['label' => 'Menu']);
        if ($menus) {
            $this->add_control('menu', ['label' => 'Menu', 'type' => Controls_Manager::SELECT, 'options' => $menus, 'default' => (string) array_key_first($menus),
                'description' => 'Edit menus in <a href="' . esc_url(admin_url('nav-menus.php')) . '" target="_blank">Appearance → Menus</a>.']);
        } else {
            $this->add_control('menu_notice', ['type' => Controls_Manager::RAW_HTML,
                'raw' => 'No menus yet. Create one in <a href="' . esc_url(admin_url('nav-menus.php')) . '" target="_blank">Appearance → Menus</a>, then reload the editor.',
                'content_classes' => 'elementor-panel-alert elementor-panel-alert-info']);
        }
        $this->add_control('layout', ['label' => 'Layout', 'type' => Controls_Manager::SELECT, 'default' => 'horizontal',
            'options' => ['horizontal' => 'Horizontal', 'vertical' => 'Vertical']]);
        $this->add_responsive_control('align', ['label' => 'Alignment', 'type' => Controls_Manager::CHOOSE, 'default' => 'flex-start', 'options' => [
            'flex-start'    => ['title' => 'Left', 'icon' => 'eicon-h-align-left'],
            'center'        => ['title' => 'Center', 'icon' => 'eicon-h-align-center'],
            'flex-end'      => ['title' => 'Right', 'icon' => 'eicon-h-align-right'],
            'space-between' => ['title' => 'Justify', 'icon' => 'eicon-h-align-stretch'],
        ], 'selectors' => ['{{WRAPPER}} .bx-nav__menu' => 'justify-content: {{VALUE}};'], 'condition' => ['layout' => 'horizontal']]);
        $this->add_control('pointer', ['label' => 'Hover Effect', 'type' => Controls_Manager::SELECT, 'default' => 'underline',
            'options' => ['none' => 'None', 'underline' => 'Underline', 'overline' => 'Overline', 'background' => 'Background']]);
        $this->add_control('submenu_icon', ['label' => 'Submenu Arrow', 'type' => Controls_Manager::SWITCHER, 'default' => 'yes']);

        $this->add_control('heading_mobile', ['label' => 'Mobile Menu', 'type' => Controls_Manager::HEADING, 'separator' => 'before']);
        $this->add_control('breakpoint', ['label' => 'Show Hamburger On', 'type' => Controls_Manager::SELECT, 'default' => 'tablet', 'options' => [
            'mobile' => 'Mobile (767px and below)', 'tablet' => 'Tablet & mobile (1024px and below)', 'none' => 'Never',
        ]]);
        $this->add_responsive_control('toggle_align', ['label' => 'Hamburger Alignment', 'type' => Controls_Manager::CHOOSE, 'default' => 'flex-end', 'options' => [
            'flex-start' => ['title' => 'Left', 'icon' => 'eicon-h-align-left'],
            'center'     => ['title' => 'Center', 'icon' => 'eicon-h-align-center'],
            'flex-end'   => ['title' => 'Right', 'icon' => 'eicon-h-align-right'],
        ], 'selectors' => ['{{WRAPPER}} .bx-nav__bar' => 'justify-content: {{VALUE}};'], 'condition' => ['breakpoint!' => 'none']]);
        $this->add_control('mobile_full', ['label' => 'Full Width Dropdown', 'type' => Controls_Manager::SWITCHER, 'default' => 'yes', 'condition' => ['breakpoint!' => 'none'],
            'description' => 'Stretch the mobile menu to the full screen width.']);
        $this->end_controls_section();

        /* ---------- Style: Main menu ---------- */
        $this->start_controls_section('style_main', ['label' => 'Main Menu', 'tab' => Controls_Manager::TAB_STYLE]);
        $link = '{{WRAPPER}} .bx-nav__menu > li > a';
        $dlink = '{{WRAPPER}} .bx-nav:not(.is-mobile) .bx-nav__menu > li > a'; // colours for the desktop menu only
        $this->add_group_control(Group_Control_Typography::get_type(), ['name' => 'menu_typo', 'selector' => $link]);
        $this->start_controls_tabs('menu_tabs');
        $this->start_controls_tab('menu_normal', ['label' => 'Normal']);
        $this->add_control('menu_color', ['label' => 'Color', 'type' => Controls_Manager::COLOR, 'selectors' => [$dlink => 'color: {{VALUE}};']]);
        $this->end_controls_tab();
        $this->start_controls_tab('menu_hover', ['label' => 'Hover']);
        $this->add_control('menu_hover_color', ['label' => 'Color', 'type' => Controls_Manager::COLOR, 'selectors' => [$dlink . ':hover' => 'color: {{VALUE}};']]);
        $this->add_control('pointer_color', ['label' => 'Effect Color', 'type' => Controls_Manager::COLOR, 'condition' => ['pointer!' => 'none'],
            'selectors' => ['{{WRAPPER}} .bx-nav--pointer-underline .bx-nav__menu > li > a::after, {{WRAPPER}} .bx-nav--pointer-overline .bx-nav__menu > li > a::after' => 'background-color: {{VALUE}};',
                            '{{WRAPPER}} .bx-nav--pointer-background .bx-nav__menu > li > a:hover' => 'background-color: {{VALUE}};']]);
        $this->end_controls_tab();
        $this->start_controls_tab('menu_active', ['label' => 'Active']);
        $this->add_control('menu_active_color', ['label' => 'Color', 'type' => Controls_Manager::COLOR,
            'selectors' => ['{{WRAPPER}} .bx-nav:not(.is-mobile) .bx-nav__menu > li.current-menu-item > a, {{WRAPPER}} .bx-nav:not(.is-mobile) .bx-nav__menu > li.current-menu-ancestor > a' => 'color: {{VALUE}};']]);
        $this->end_controls_tab();
        $this->end_controls_tabs();
        $this->add_responsive_control('menu_gap', ['label' => 'Space Between Items', 'type' => Controls_Manager::SLIDER, 'separator' => 'before',
            'default' => ['size' => 8, 'unit' => 'px'], 'range' => ['px' => ['min' => 0, 'max' => 80]],
            'selectors' => ['{{WRAPPER}} .bx-nav__menu' => 'gap: {{SIZE}}{{UNIT}};']]);
        $this->add_responsive_control('menu_padding', ['label' => 'Item Padding', 'type' => Controls_Manager::DIMENSIONS, 'size_units' => ['px', 'em'],
            'selectors' => [$link => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};']]);
        $this->add_responsive_control('menu_radius', ['label' => 'Item Border Radius', 'type' => Controls_Manager::SLIDER, 'range' => ['px' => ['min' => 0, 'max' => 40]],
            'selectors' => [$link => 'border-radius: {{SIZE}}{{UNIT}};']]);
        $this->end_controls_section();

        /* ---------- Style: Dropdown ---------- */
        $this->start_controls_section('style_dropdown', ['label' => 'Dropdown', 'tab' => Controls_Manager::TAB_STYLE]);
        $sub = '{{WRAPPER}} .bx-nav__menu .sub-menu';
        $sublink = '{{WRAPPER}} .bx-nav__menu .sub-menu a';
        $this->add_group_control(Group_Control_Typography::get_type(), ['name' => 'sub_typo', 'selector' => $sublink]);
        $this->add_control('sub_bg', ['label' => 'Background', 'type' => Controls_Manager::COLOR, 'selectors' => [$sub => 'background-color: {{VALUE}};']]);
        $this->add_control('sub_color', ['label' => 'Text Color', 'type' => Controls_Manager::COLOR, 'selectors' => [$sublink => 'color: {{VALUE}};']]);
        $this->add_control('sub_hover_bg', ['label' => 'Hover Background', 'type' => Controls_Manager::COLOR, 'selectors' => [$sublink . ':hover' => 'background-color: {{VALUE}};']]);
        $this->add_control('sub_hover_color', ['label' => 'Hover Text Color', 'type' => Controls_Manager::COLOR, 'selectors' => [$sublink . ':hover' => 'color: {{VALUE}};']]);
        $this->add_responsive_control('sub_width', ['label' => 'Width', 'type' => Controls_Manager::SLIDER, 'range' => ['px' => ['min' => 120, 'max' => 500]],
            'selectors' => ['(desktop+){{WRAPPER}} .bx-nav__menu .sub-menu' => 'min-width: {{SIZE}}{{UNIT}};']]);
        $this->add_responsive_control('sub_radius', ['label' => 'Border Radius', 'type' => Controls_Manager::SLIDER, 'range' => ['px' => ['min' => 0, 'max' => 30]],
            'selectors' => [$sub => 'border-radius: {{SIZE}}{{UNIT}};']]);
        $this->add_responsive_control('sub_padding', ['label' => 'Item Padding', 'type' => Controls_Manager::DIMENSIONS, 'size_units' => ['px', 'em'],
            'selectors' => [$sublink => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};']]);
        $this->add_group_control(Group_Control_Box_Shadow::get_type(), ['name' => 'sub_shadow', 'selector' => $sub]);
        $this->end_controls_section();

        /* ---------- Style: Mobile ---------- */
        $this->start_controls_section('style_mobile', ['label' => 'Mobile Menu & Hamburger', 'tab' => Controls_Manager::TAB_STYLE, 'condition' => ['breakpoint!' => 'none']]);
        $this->add_control('toggle_color', ['label' => 'Hamburger Color', 'type' => Controls_Manager::COLOR, 'selectors' => ['{{WRAPPER}} .bx-nav__toggle' => 'color: {{VALUE}};']]);
        $this->add_control('toggle_bg', ['label' => 'Hamburger Background', 'type' => Controls_Manager::COLOR, 'selectors' => ['{{WRAPPER}} .bx-nav__toggle' => 'background-color: {{VALUE}};']]);
        $this->add_control('toggle_size', ['label' => 'Hamburger Size', 'type' => Controls_Manager::SLIDER, 'range' => ['px' => ['min' => 16, 'max' => 50]],
            'selectors' => ['{{WRAPPER}} .bx-nav__toggle' => 'width: calc({{SIZE}}px + 18px); height: calc({{SIZE}}px + 18px);', '{{WRAPPER}} .bx-nav__toggle-lines' => 'width: {{SIZE}}px;']]);
        $this->add_control('mobile_bg', ['label' => 'Menu Background', 'type' => Controls_Manager::COLOR, 'separator' => 'before',
            'selectors' => ['{{WRAPPER}} .bx-nav.is-mobile .bx-nav__wrap' => 'background-color: {{VALUE}};']]);
        $this->add_control('mobile_color', ['label' => 'Menu Text Color', 'type' => Controls_Manager::COLOR, 'default' => '#111111',
            'selectors' => ['{{WRAPPER}} .bx-nav.is-mobile .bx-nav__menu a, {{WRAPPER}} .bx-nav.is-mobile .bx-sub-toggle' => 'color: {{VALUE}};']]);
        $this->add_control('mobile_divider', ['label' => 'Divider Color', 'type' => Controls_Manager::COLOR,
            'selectors' => ['{{WRAPPER}} .bx-nav.is-mobile .bx-nav__menu li' => 'border-color: {{VALUE}};']]);
        $this->add_control('mobile_top', ['label' => 'Distance From Hamburger', 'type' => Controls_Manager::SLIDER, 'range' => ['px' => ['min' => 0, 'max' => 60]],
            'selectors' => ['{{WRAPPER}} .bx-nav.is-mobile .bx-nav__wrap' => 'margin-top: {{SIZE}}{{UNIT}};']]);
        $this->end_controls_section();
    }

    protected function render() {
        $s = $this->get_settings_for_display();
        $menus = $this->menus();
        if (!$menus) {
            if (\Elementor\Plugin::instance()->editor->is_edit_mode()) echo '<p>Create a menu in Appearance → Menus first.</p>';
            return;
        }
        $menu_id = !empty($s['menu']) && isset($menus[$s['menu']]) ? (int) $s['menu'] : (int) array_key_first($menus);
        $html = wp_nav_menu([
            'menu'        => $menu_id,
            'container'   => false,
            'menu_class'  => 'bx-nav__menu',
            'menu_id'     => 'bx-menu-' . $this->get_id(),
            'fallback_cb' => '__return_empty_string',
            'depth'       => 4,
            'echo'        => false,
        ]);
        $bp = $s['breakpoint'] ?: 'tablet';
        $cls = 'bx-nav bx-nav--' . ($s['layout'] ?: 'horizontal') . ' bx-nav--pointer-' . ($s['pointer'] ?: 'none') . ' bx-nav--bp-' . $bp
             . (($s['submenu_icon'] ?? '') === 'yes' ? ' has-arrows' : '') . (($s['mobile_full'] ?? '') === 'yes' ? ' is-full' : '');
        $bpx = ['mobile' => 767, 'tablet' => 1024, 'none' => 0][$bp] ?? 1024;
        ?>
        <nav class="<?php echo esc_attr($cls); ?>" data-bx-nav data-bp="<?php echo (int) $bpx; ?>" aria-label="Menu">
            <div class="bx-nav__bar">
                <button type="button" class="bx-nav__toggle" aria-expanded="false" aria-controls="bx-menu-<?php echo esc_attr($this->get_id()); ?>" aria-label="Open menu">
                    <span class="bx-nav__toggle-lines"><span></span><span></span><span></span></span>
                </button>
            </div>
            <div class="bx-nav__wrap"><?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_nav_menu output. ?></div>
        </nav>
        <?php
    }
}
