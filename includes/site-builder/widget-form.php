<?php
/**
 * Brandix Form — Elementor widget (replacement for the Elementor Pro Form widget).
 * Multi-step forms, HTML blocks, file uploads, conditional fields, hidden tracking fields (UTM / page URL),
 * admin email + auto-reply, webhook, saved submissions, AJAX, spam protection, regional phone validation.
 */
if (!defined('ABSPATH')) exit;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Repeater;
use Elementor\Widget_Base;

class Bx_Form_Widget extends Widget_Base {

    public function get_name() { return 'bx-form'; }
    public function get_title() { return 'Brandix Form'; }
    public function get_icon() { return 'eicon-form-horizontal'; }
    public function get_categories() { return ['brandix']; }
    public function get_keywords() { return ['form', 'contact', 'brandix', 'enquiry', 'quote', 'multi step', 'upload']; }
    public function get_script_depends() { return ['bx-site-builder']; }
    public function get_style_depends() { return ['bx-site-builder']; }

    protected function register_controls() {
        /* ---------- Content: Fields ---------- */
        $this->start_controls_section('section_fields', ['label' => 'Form Fields']);

        $this->add_control('form_name', ['label' => 'Form Name', 'type' => Controls_Manager::TEXT, 'default' => 'Contact Form',
            'description' => 'Shown in the email and in Form Submissions.']);

        $r = new Repeater();
        $r->start_controls_tabs('field_tabs');
        $r->start_controls_tab('field_tab_content', ['label' => 'Content']);

        $r->add_control('field_type', ['label' => 'Type', 'type' => Controls_Manager::SELECT, 'default' => 'text', 'options' => [
            'text' => 'Text', 'email' => 'Email', 'tel' => 'Phone', 'textarea' => 'Textarea', 'number' => 'Number', 'url' => 'URL',
            'date' => 'Date', 'time' => 'Time', 'select' => 'Select (dropdown)', 'radio' => 'Radio', 'checkbox' => 'Checkbox',
            'acceptance' => 'Acceptance (terms tick box)', 'upload' => 'File Upload', 'hidden' => 'Hidden',
            'html' => 'HTML (text / heading / image)', 'step' => 'Step (start a new step)',
        ]]);
        $r->add_control('field_label', ['label' => 'Label', 'type' => Controls_Manager::TEXT, 'default' => '',
            'description' => 'For a Step this is the step title.', 'condition' => ['field_type!' => 'html']]);
        $r->add_control('placeholder', ['label' => 'Placeholder', 'type' => Controls_Manager::TEXT, 'default' => '',
            'condition' => ['field_type' => ['text', 'email', 'tel', 'textarea', 'number', 'url', 'select']]]);
        $r->add_control('field_options', ['label' => 'Options', 'type' => Controls_Manager::TEXTAREA, 'default' => '',
            'description' => 'One option per line.', 'condition' => ['field_type' => ['select', 'radio', 'checkbox']]]);
        $r->add_control('field_value', ['label' => 'Value / Text', 'type' => Controls_Manager::TEXT, 'default' => '',
            'description' => 'Hidden field value, or the text next to the acceptance tick box.', 'condition' => ['field_type' => ['hidden', 'acceptance']]]);
        $r->add_control('hidden_source', ['label' => 'Fill Hidden Field With', 'type' => Controls_Manager::SELECT, 'default' => 'static', 'options' => [
            'static' => 'The value above', 'page_url' => 'Page URL', 'page_title' => 'Page title', 'referrer' => 'Where the visitor came from (referrer)',
            'utm_source' => 'UTM source', 'utm_medium' => 'UTM medium', 'utm_campaign' => 'UTM campaign', 'utm_term' => 'UTM term', 'utm_content' => 'UTM content',
            'gclid' => 'Google Ads click ID (gclid)', 'fbclid' => 'Facebook click ID (fbclid)',
        ], 'description' => 'UTM / click IDs are remembered from the first page the visitor landed on.', 'condition' => ['field_type' => 'hidden']]);
        $r->add_control('field_html', ['label' => 'HTML', 'type' => Controls_Manager::TEXTAREA, 'rows' => 6, 'default' => '<p>Some text</p>',
            'condition' => ['field_type' => 'html']]);
        $r->add_control('field_default', ['label' => 'Default Value', 'type' => Controls_Manager::TEXT, 'default' => '',
            'condition' => ['field_type' => ['text', 'email', 'tel', 'textarea', 'number', 'url', 'select', 'radio']]]);
        $r->add_control('rows', ['label' => 'Rows', 'type' => Controls_Manager::NUMBER, 'default' => 4, 'min' => 2, 'condition' => ['field_type' => 'textarea']]);
        $r->add_control('num_min', ['label' => 'Min', 'type' => Controls_Manager::NUMBER, 'condition' => ['field_type' => 'number']]);
        $r->add_control('num_max', ['label' => 'Max', 'type' => Controls_Manager::NUMBER, 'condition' => ['field_type' => 'number']]);
        $r->add_control('inline', ['label' => 'Options in one line', 'type' => Controls_Manager::SWITCHER, 'condition' => ['field_type' => ['radio', 'checkbox']]]);
        $r->add_control('file_types', ['label' => 'Allowed File Types', 'type' => Controls_Manager::TEXT, 'default' => 'jpg,jpeg,png,webp,pdf,doc,docx',
            'condition' => ['field_type' => 'upload']]);
        $r->add_control('max_size', ['label' => 'Max File Size (MB)', 'type' => Controls_Manager::NUMBER, 'default' => 5, 'min' => 1, 'max' => 50, 'condition' => ['field_type' => 'upload']]);
        $r->add_control('multiple', ['label' => 'Allow Several Files', 'type' => Controls_Manager::SWITCHER, 'condition' => ['field_type' => 'upload']]);
        $r->add_control('max_files', ['label' => 'Max Files', 'type' => Controls_Manager::NUMBER, 'default' => 3, 'min' => 1, 'max' => 10,
            'condition' => ['field_type' => 'upload', 'multiple' => 'yes']]);
        $r->add_control('required', ['label' => 'Required', 'type' => Controls_Manager::SWITCHER, 'default' => '',
            'condition' => ['field_type!' => ['html', 'step', 'hidden']]]);
        $r->add_responsive_control('width', ['label' => 'Column Width', 'type' => Controls_Manager::SELECT, 'default' => '100', 'options' => [
            '100' => '100%', '75' => '75%', '66' => '66%', '50' => '50%', '33' => '33%', '25' => '25%',
        ], 'condition' => ['field_type!' => ['step', 'hidden']]]);
        $r->end_controls_tab();

        $r->start_controls_tab('field_tab_advanced', ['label' => 'Advanced']);
        $r->add_control('custom_id', ['label' => 'Field ID', 'type' => Controls_Manager::TEXT, 'default' => '', 'placeholder' => 'name',
            'description' => 'Short name, letters/numbers only. Use it in emails as [field id="name"], in webhooks, and for conditions.']);
        $r->add_control('cond_enable', ['label' => 'Show Only If…', 'type' => Controls_Manager::SWITCHER, 'separator' => 'before',
            'description' => 'Conditional logic: show this field only when another field has a certain answer.']);
        $r->add_control('cond_field', ['label' => 'Other Field ID', 'type' => Controls_Manager::TEXT, 'placeholder' => 'service', 'condition' => ['cond_enable' => 'yes']]);
        $r->add_control('cond_operator', ['label' => 'Condition', 'type' => Controls_Manager::SELECT, 'default' => 'is', 'options' => [
            'is' => 'is', 'not' => 'is not', 'contains' => 'contains', 'filled' => 'is filled in', 'empty' => 'is empty',
        ], 'condition' => ['cond_enable' => 'yes']]);
        $r->add_control('cond_value', ['label' => 'Value', 'type' => Controls_Manager::TEXT, 'placeholder' => 'Roofing',
            'condition' => ['cond_enable' => 'yes', 'cond_operator' => ['is', 'not', 'contains']]]);
        $r->end_controls_tab();
        $r->end_controls_tabs();

        $this->add_control('form_fields', [
            'type' => Controls_Manager::REPEATER,
            'fields' => $r->get_controls(),
            'title_field' => '{{{ field_type === "step" ? "— Step: " + (field_label || "") + " —" : (field_type === "html" ? "HTML" : (field_label || field_type)) }}}',
            'default' => [
                ['field_type' => 'text', 'field_label' => 'Name', 'custom_id' => 'name', 'placeholder' => 'Your name', 'required' => 'yes', 'width' => '100'],
                ['field_type' => 'email', 'field_label' => 'Email', 'custom_id' => 'email', 'placeholder' => 'you@example.com', 'required' => 'yes', 'width' => '50'],
                ['field_type' => 'tel', 'field_label' => 'Phone', 'custom_id' => 'phone', 'placeholder' => 'Phone number', 'width' => '50'],
                ['field_type' => 'textarea', 'field_label' => 'Message', 'custom_id' => 'message', 'placeholder' => 'How can we help?', 'width' => '100'],
            ],
        ]);
        $this->add_control('show_labels', ['label' => 'Show Labels', 'type' => Controls_Manager::SWITCHER, 'default' => 'yes', 'separator' => 'before']);
        $this->add_control('mark_required', ['label' => 'Required Mark (*)', 'type' => Controls_Manager::SWITCHER, 'default' => 'yes', 'condition' => ['show_labels' => 'yes']]);
        $this->end_controls_section();

        /* ---------- Content: Steps ---------- */
        $this->start_controls_section('section_steps', ['label' => 'Steps (multi-step form)']);
        $this->add_control('steps_help', ['type' => Controls_Manager::RAW_HTML, 'content_classes' => 'elementor-descriptor',
            'raw' => 'Add a field of type <strong>Step</strong> where each new step should start. The step\'s Label is its title.']);
        $this->add_control('step_indicator', ['label' => 'Progress Indicator', 'type' => Controls_Manager::SELECT, 'default' => 'numbers', 'options' => [
            'numbers' => 'Numbers + titles', 'progress' => 'Progress bar', 'text' => 'Step 1 of 3', 'none' => 'None',
        ]]);
        $this->add_control('next_text', ['label' => 'Next Button', 'type' => Controls_Manager::TEXT, 'default' => 'Next']);
        $this->add_control('prev_text', ['label' => 'Back Button', 'type' => Controls_Manager::TEXT, 'default' => 'Back']);
        $this->end_controls_section();

        /* ---------- Content: Button ---------- */
        $this->start_controls_section('section_button', ['label' => 'Submit Button']);
        $this->add_control('button_text', ['label' => 'Text', 'type' => Controls_Manager::TEXT, 'default' => 'Send Message']);
        $this->add_responsive_control('button_width', ['label' => 'Width', 'type' => Controls_Manager::SELECT, 'default' => '100', 'options' => [
            '100' => '100%', '50' => '50%', 'auto' => 'Auto',
        ]]);
        $this->add_responsive_control('button_align', ['label' => 'Alignment', 'type' => Controls_Manager::CHOOSE, 'default' => 'flex-start', 'options' => [
            'flex-start' => ['title' => 'Left', 'icon' => 'eicon-text-align-left'],
            'center'     => ['title' => 'Center', 'icon' => 'eicon-text-align-center'],
            'flex-end'   => ['title' => 'Right', 'icon' => 'eicon-text-align-right'],
        ], 'selectors' => ['{{WRAPPER}} .bx-form__submit' => 'justify-content: {{VALUE}};']]);
        $this->end_controls_section();

        /* ---------- Content: Actions ---------- */
        $this->start_controls_section('section_actions', ['label' => 'After Submit: Email']);
        $this->add_control('send_email', ['label' => 'Send Email To You', 'type' => Controls_Manager::SWITCHER, 'default' => 'yes']);
        $this->add_control('email_to', ['label' => 'Send To', 'type' => Controls_Manager::TEXT, 'default' => get_option('admin_email'),
            'description' => 'Separate several emails with commas.', 'condition' => ['send_email' => 'yes']]);
        $this->add_control('email_cc', ['label' => 'Cc / Bcc (optional)', 'type' => Controls_Manager::TEXT, 'placeholder' => 'bcc: office@site.co.uk',
            'description' => 'Plain emails are Cc. Start with "bcc:" for Bcc.', 'condition' => ['send_email' => 'yes']]);
        $this->add_control('email_subject', ['label' => 'Subject', 'type' => Controls_Manager::TEXT, 'default' => 'New message from [site-name]',
            'description' => 'You can use [site-name], [form-name] and [field id="name"].', 'condition' => ['send_email' => 'yes']]);
        $this->add_control('email_content', ['label' => 'Message', 'type' => Controls_Manager::TEXTAREA, 'default' => '[all-fields]',
            'description' => '[all-fields] = table of every answer. Also [field id="name"], [page-url]. Reply-To is set to the visitor\'s email.', 'condition' => ['send_email' => 'yes']]);
        $this->add_control('attach_files', ['label' => 'Attach Uploaded Files', 'type' => Controls_Manager::SWITCHER, 'default' => 'yes', 'condition' => ['send_email' => 'yes']]);

        $this->add_control('autoreply', ['label' => 'Auto-Reply To Visitor', 'type' => Controls_Manager::SWITCHER, 'separator' => 'before',
            'description' => 'Sends a confirmation to the first Email field.']);
        $this->add_control('autoreply_subject', ['label' => 'Auto-Reply Subject', 'type' => Controls_Manager::TEXT, 'default' => 'Thanks for contacting [site-name]',
            'condition' => ['autoreply' => 'yes']]);
        $this->add_control('autoreply_message', ['label' => 'Auto-Reply Message', 'type' => Controls_Manager::TEXTAREA, 'rows' => 6,
            'default' => "Hi [field id=\"name\"],\n\nThanks for getting in touch. We have received your message and will reply shortly.\n\nKind regards,\n[site-name]",
            'condition' => ['autoreply' => 'yes']]);
        $this->add_control('autoreply_copy', ['label' => 'Include Their Answers', 'type' => Controls_Manager::SWITCHER, 'condition' => ['autoreply' => 'yes']]);
        $this->end_controls_section();

        $this->start_controls_section('section_actions_more', ['label' => 'After Submit: More']);
        $this->add_control('save_submission', ['label' => 'Save in Form Submissions', 'type' => Controls_Manager::SWITCHER, 'default' => 'yes']);
        $this->add_control('webhook', ['label' => 'Send To Webhook (Zapier / Make / CRM)', 'type' => Controls_Manager::SWITCHER, 'separator' => 'before']);
        $this->add_control('webhook_url', ['label' => 'Webhook URL', 'type' => Controls_Manager::TEXT, 'placeholder' => 'https://hooks.zapier.com/…',
            'description' => 'Answers are sent as JSON, keyed by Field ID.', 'condition' => ['webhook' => 'yes']]);
        $this->add_control('redirect_url', ['label' => 'Redirect To (optional)', 'type' => Controls_Manager::URL, 'placeholder' => 'https://yoursite.com/thank-you/',
            'options' => false, 'separator' => 'before', 'dynamic' => ['active' => true]]);
        $this->add_control('hide_after', ['label' => 'Hide Form After Success', 'type' => Controls_Manager::SWITCHER, 'separator' => 'before']);
        $this->add_control('success_message', ['label' => 'Success Message', 'type' => Controls_Manager::TEXT, 'default' => 'Thank you! Your message has been sent.', 'separator' => 'before']);
        $this->add_control('error_message', ['label' => 'Error Message', 'type' => Controls_Manager::TEXT, 'default' => 'Something went wrong. Please try again.']);
        $this->add_control('required_message', ['label' => 'Required Field Message', 'type' => Controls_Manager::TEXT, 'default' => 'Please fill in all required fields.']);
        $this->end_controls_section();

        /* ---------- Style: Form ---------- */
        $this->start_controls_section('style_form', ['label' => 'Form', 'tab' => Controls_Manager::TAB_STYLE]);
        $this->add_responsive_control('column_gap', ['label' => 'Columns Gap', 'type' => Controls_Manager::SLIDER, 'default' => ['size' => 16, 'unit' => 'px'],
            'range' => ['px' => ['min' => 0, 'max' => 60]], 'selectors' => ['{{WRAPPER}} .bx-form__fields' => 'column-gap: {{SIZE}}{{UNIT}};']]);
        $this->add_responsive_control('row_gap', ['label' => 'Rows Gap', 'type' => Controls_Manager::SLIDER, 'default' => ['size' => 16, 'unit' => 'px'],
            'range' => ['px' => ['min' => 0, 'max' => 60]], 'selectors' => ['{{WRAPPER}} .bx-form__fields' => 'row-gap: {{SIZE}}{{UNIT}};']]);
        $this->add_control('html_color', ['label' => 'HTML Field Text Color', 'type' => Controls_Manager::COLOR, 'separator' => 'before',
            'selectors' => ['{{WRAPPER}} .bx-form__html' => 'color: {{VALUE}};']]);
        $this->end_controls_section();

        /* ---------- Style: Labels ---------- */
        $this->start_controls_section('style_label', ['label' => 'Labels', 'tab' => Controls_Manager::TAB_STYLE, 'condition' => ['show_labels' => 'yes']]);
        $this->add_control('label_color', ['label' => 'Color', 'type' => Controls_Manager::COLOR, 'selectors' => ['{{WRAPPER}} .bx-form__label' => 'color: {{VALUE}};']]);
        $this->add_control('mark_color', ['label' => 'Required Mark Color', 'type' => Controls_Manager::COLOR, 'selectors' => ['{{WRAPPER}} .bx-form__req' => 'color: {{VALUE}};']]);
        $this->add_group_control(Group_Control_Typography::get_type(), ['name' => 'label_typo', 'selector' => '{{WRAPPER}} .bx-form__label']);
        $this->add_responsive_control('label_spacing', ['label' => 'Spacing', 'type' => Controls_Manager::SLIDER, 'range' => ['px' => ['min' => 0, 'max' => 40]],
            'selectors' => ['{{WRAPPER}} .bx-form__label' => 'margin-bottom: {{SIZE}}{{UNIT}};']]);
        $this->end_controls_section();

        /* ---------- Style: Fields ---------- */
        $this->start_controls_section('style_field', ['label' => 'Fields', 'tab' => Controls_Manager::TAB_STYLE]);
        $input = '{{WRAPPER}} .bx-form__input';
        $this->add_control('field_text_color', ['label' => 'Text Color', 'type' => Controls_Manager::COLOR, 'selectors' => [$input => 'color: {{VALUE}};']]);
        $this->add_control('field_placeholder_color', ['label' => 'Placeholder Color', 'type' => Controls_Manager::COLOR, 'selectors' => [$input . '::placeholder' => 'color: {{VALUE}};']]);
        $this->add_group_control(Group_Control_Typography::get_type(), ['name' => 'field_typo', 'selector' => $input]);
        $this->add_control('field_bg', ['label' => 'Background', 'type' => Controls_Manager::COLOR, 'selectors' => [$input => 'background-color: {{VALUE}};']]);
        $this->add_group_control(Group_Control_Border::get_type(), ['name' => 'field_border', 'selector' => $input]);
        $this->add_control('field_focus_border', ['label' => 'Focus Border Color', 'type' => Controls_Manager::COLOR, 'selectors' => [$input . ':focus' => 'border-color: {{VALUE}};']]);
        $this->add_responsive_control('field_radius', ['label' => 'Border Radius', 'type' => Controls_Manager::DIMENSIONS, 'size_units' => ['px', '%'],
            'selectors' => [$input => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};']]);
        $this->add_responsive_control('field_padding', ['label' => 'Padding', 'type' => Controls_Manager::DIMENSIONS, 'size_units' => ['px', 'em'],
            'selectors' => [$input => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};']]);
        $this->add_control('option_color', ['label' => 'Radio / Checkbox Text Color', 'type' => Controls_Manager::COLOR, 'separator' => 'before',
            'selectors' => ['{{WRAPPER}} .bx-form__option' => 'color: {{VALUE}};']]);
        $this->add_control('accent_color', ['label' => 'Tick / Radio Colour', 'type' => Controls_Manager::COLOR,
            'selectors' => ['{{WRAPPER}} .bx-form__option input' => 'accent-color: {{VALUE}};']]);
        $this->end_controls_section();

        /* ---------- Style: Button ---------- */
        $this->start_controls_section('style_button', ['label' => 'Buttons', 'tab' => Controls_Manager::TAB_STYLE]);
        $btn = '{{WRAPPER}} .bx-form__button';
        $this->add_group_control(Group_Control_Typography::get_type(), ['name' => 'button_typo', 'selector' => $btn . ', {{WRAPPER}} .bx-form__prev']);
        $this->start_controls_tabs('button_tabs');
        $this->start_controls_tab('button_normal', ['label' => 'Normal']);
        $this->add_control('button_color', ['label' => 'Text Color', 'type' => Controls_Manager::COLOR, 'selectors' => [$btn => 'color: {{VALUE}};']]);
        $this->add_control('button_bg', ['label' => 'Background', 'type' => Controls_Manager::COLOR, 'selectors' => [$btn => 'background-color: {{VALUE}};']]);
        $this->end_controls_tab();
        $this->start_controls_tab('button_hover', ['label' => 'Hover']);
        $this->add_control('button_hover_color', ['label' => 'Text Color', 'type' => Controls_Manager::COLOR, 'selectors' => [$btn . ':hover' => 'color: {{VALUE}};']]);
        $this->add_control('button_hover_bg', ['label' => 'Background', 'type' => Controls_Manager::COLOR, 'selectors' => [$btn . ':hover' => 'background-color: {{VALUE}};']]);
        $this->add_control('button_hover_border', ['label' => 'Border Color', 'type' => Controls_Manager::COLOR, 'selectors' => [$btn . ':hover' => 'border-color: {{VALUE}};']]);
        $this->end_controls_tab();
        $this->end_controls_tabs();
        $this->add_group_control(Group_Control_Border::get_type(), ['name' => 'button_border', 'selector' => $btn, 'separator' => 'before']);
        $this->add_responsive_control('button_radius', ['label' => 'Border Radius', 'type' => Controls_Manager::DIMENSIONS, 'size_units' => ['px', '%'],
            'selectors' => [$btn => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};', '{{WRAPPER}} .bx-form__prev' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};']]);
        $this->add_responsive_control('button_padding', ['label' => 'Padding', 'type' => Controls_Manager::DIMENSIONS, 'size_units' => ['px', 'em'],
            'selectors' => [$btn => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};', '{{WRAPPER}} .bx-form__prev' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};']]);
        $this->add_group_control(Group_Control_Box_Shadow::get_type(), ['name' => 'button_shadow', 'selector' => $btn]);
        $this->add_control('prev_heading', ['label' => 'Back Button (steps)', 'type' => Controls_Manager::HEADING, 'separator' => 'before']);
        $this->add_control('prev_color', ['label' => 'Text Color', 'type' => Controls_Manager::COLOR, 'selectors' => ['{{WRAPPER}} .bx-form__prev' => 'color: {{VALUE}}; border-color: {{VALUE}};']]);
        $this->add_control('prev_bg', ['label' => 'Background', 'type' => Controls_Manager::COLOR, 'selectors' => ['{{WRAPPER}} .bx-form__prev' => 'background-color: {{VALUE}};']]);
        $this->end_controls_section();

        /* ---------- Style: Steps ---------- */
        $this->start_controls_section('style_steps', ['label' => 'Steps Indicator', 'tab' => Controls_Manager::TAB_STYLE]);
        $this->add_control('step_active_color', ['label' => 'Active Colour', 'type' => Controls_Manager::COLOR, 'selectors' => [
            '{{WRAPPER}} .bx-steps__item.is-active .bx-steps__num, {{WRAPPER}} .bx-steps__item.is-done .bx-steps__num' => 'background-color: {{VALUE}}; border-color: {{VALUE}};',
            '{{WRAPPER}} .bx-steps__bar span' => 'background-color: {{VALUE}};',
            '{{WRAPPER}} .bx-steps__item.is-active .bx-steps__title' => 'color: {{VALUE}};',
        ]]);
        $this->add_control('step_inactive_color', ['label' => 'Inactive Colour', 'type' => Controls_Manager::COLOR, 'selectors' => [
            '{{WRAPPER}} .bx-steps__num' => 'border-color: {{VALUE}}; color: {{VALUE}};', '{{WRAPPER}} .bx-steps__bar' => 'background-color: {{VALUE}};',
        ]]);
        $this->add_control('step_title_color', ['label' => 'Title Colour', 'type' => Controls_Manager::COLOR, 'selectors' => ['{{WRAPPER}} .bx-steps__title, {{WRAPPER}} .bx-steps__text' => 'color: {{VALUE}};']]);
        $this->add_group_control(Group_Control_Typography::get_type(), ['name' => 'step_typo', 'selector' => '{{WRAPPER}} .bx-steps__title, {{WRAPPER}} .bx-steps__text']);
        $this->add_responsive_control('step_spacing', ['label' => 'Space Below', 'type' => Controls_Manager::SLIDER, 'range' => ['px' => ['min' => 0, 'max' => 80]],
            'selectors' => ['{{WRAPPER}} .bx-steps' => 'margin-bottom: {{SIZE}}{{UNIT}};']]);
        $this->end_controls_section();

        /* ---------- Style: Messages ---------- */
        $this->start_controls_section('style_messages', ['label' => 'Messages', 'tab' => Controls_Manager::TAB_STYLE]);
        $this->add_control('success_color', ['label' => 'Success Color', 'type' => Controls_Manager::COLOR, 'selectors' => ['{{WRAPPER}} .bx-form__message.is-success' => 'color: {{VALUE}};']]);
        $this->add_control('error_color', ['label' => 'Error Color', 'type' => Controls_Manager::COLOR, 'selectors' => ['{{WRAPPER}} .bx-form__message.is-error' => 'color: {{VALUE}};']]);
        $this->add_group_control(Group_Control_Typography::get_type(), ['name' => 'message_typo', 'selector' => '{{WRAPPER}} .bx-form__message']);
        $this->end_controls_section();
    }

    /** Width class for a field, per device. */
    private function width_classes($item, $key) {
        $cls = 'bx-w-' . (($item[$key] ?? '') ?: '100');
        if (!empty($item[$key . '_tablet'])) $cls .= ' bx-w-t-' . $item[$key . '_tablet'];
        if (!empty($item[$key . '_mobile'])) $cls .= ' bx-w-m-' . $item[$key . '_mobile'];
        return $cls;
    }

    /** Render one field (everything except steps). */
    private function render_field($f, $i, $wid, $labels, $mark) {
        $type = ($f['field_type'] ?? '') ?: 'text';
        $fid  = bx_sb_field_key($f, $i);
        $name = 'fields[' . $fid . ']';
        $dom  = 'bx-' . $wid . '-' . $fid;
        $req  = ($f['required'] ?? '') === 'yes';
        $label = trim($f['field_label'] ?? '');
        $cid  = bx_sb_field_cid($f, $i);
        $default = (string) ($f['field_default'] ?? '');

        if ($type === 'hidden') {
            $src = ($f['hidden_source'] ?? '') ?: 'static';
            echo '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr($f['field_value'] ?? '') . '" data-bx-cid="' . esc_attr($cid) . '"'
                . ($src !== 'static' ? ' data-bx-source="' . esc_attr($src) . '"' : '') . '>';
            return;
        }

        $attrs = ' data-bx-cid="' . esc_attr($cid) . '"';
        if (($f['cond_enable'] ?? '') === 'yes' && trim($f['cond_field'] ?? '') !== '') {
            $attrs .= ' data-cond-field="' . esc_attr(sanitize_key($f['cond_field'])) . '" data-cond-op="' . esc_attr($f['cond_operator'] ?: 'is') . '" data-cond-value="' . esc_attr($f['cond_value'] ?? '') . '"';
        }
        echo '<div class="bx-form__field bx-type-' . esc_attr($type) . ' ' . esc_attr($this->width_classes($f, 'width')) . '"' . $attrs . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.

        if ($type === 'html') {
            echo '<div class="bx-form__html">' . wp_kses_post($f['field_html'] ?? '') . '</div></div>';
            return;
        }
        if ($labels && $label !== '' && $type !== 'acceptance') {
            echo '<label class="bx-form__label" for="' . esc_attr($dom) . '">' . esc_html($label) . (($req && $mark) ? '<span class="bx-form__req"> *</span>' : '') . '</label>';
        }

        $ph   = isset($f['placeholder']) && $f['placeholder'] !== '' ? ' placeholder="' . esc_attr($f['placeholder']) . '"' : '';
        $aria = (!$labels && $label !== '') ? ' aria-label="' . esc_attr($label) . '"' : '';
        $r    = $req ? ' required' : '';

        switch ($type) {
            case 'textarea':
                echo '<textarea class="bx-form__input" id="' . esc_attr($dom) . '" name="' . esc_attr($name) . '" rows="' . (int) (($f['rows'] ?? 0) ?: 4) . '"' . $ph . $aria . $r . '>' . esc_textarea($default) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                break;
            case 'select':
                echo '<select class="bx-form__input" id="' . esc_attr($dom) . '" name="' . esc_attr($name) . '"' . $aria . $r . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo '<option value="">' . esc_html(($f['placeholder'] ?? '') ?: '— Select —') . '</option>';
                foreach (bx_sb_lines($f['field_options'] ?? '') as $o) echo '<option value="' . esc_attr($o) . '"' . selected($default, $o, false) . '>' . esc_html($o) . '</option>';
                echo '</select>';
                break;
            case 'radio':
            case 'checkbox':
                $inline = ($f['inline'] ?? '') === 'yes' ? ' is-inline' : '';
                echo '<div class="bx-form__options' . esc_attr($inline) . '">';
                foreach (bx_sb_lines($f['field_options'] ?? '') as $k => $o) {
                    $oid = $dom . '-' . $k;
                    $nm  = $type === 'checkbox' ? $name . '[]' : $name;
                    $rq  = ($type === 'radio' && $req) ? ' required' : '';
                    $chk = ($type === 'radio' && $default === $o) ? ' checked' : '';
                    echo '<label class="bx-form__option" for="' . esc_attr($oid) . '"><input type="' . esc_attr($type) . '" id="' . esc_attr($oid) . '" name="' . esc_attr($nm) . '" value="' . esc_attr($o) . '"' . $rq . $chk . '> <span>' . esc_html($o) . '</span></label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                }
                echo '</div>';
                break;
            case 'acceptance':
                $txt = ($f['field_value'] ?? '') !== '' ? $f['field_value'] : ($label ?: 'I agree to the terms');
                echo '<label class="bx-form__option" for="' . esc_attr($dom) . '"><input type="checkbox" id="' . esc_attr($dom) . '" name="' . esc_attr($name) . '" value="1"' . $r . '> <span>' . wp_kses_post($txt) . '</span></label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                break;
            case 'upload':
                $exts  = array_filter(array_map('trim', explode(',', strtolower((string) ($f['file_types'] ?? '')))));
                $accept = $exts ? ' accept="' . esc_attr('.' . implode(',.', $exts)) . '"' : '';
                $multi = ($f['multiple'] ?? '') === 'yes';
                $mb    = max(1, (int) ($f['max_size'] ?? 5));
                echo '<input class="bx-form__input bx-form__file" type="file" id="' . esc_attr($dom) . '" name="' . esc_attr($name) . '[]"' . ($multi ? ' multiple' : '') . $accept . $aria . $r
                    . ' data-max-mb="' . (int) $mb . '" data-max-files="' . (int) ($multi ? max(1, (int) ($f['max_files'] ?? 3)) : 1) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo '<small class="bx-form__hint">' . esc_html(($exts ? strtoupper(implode(', ', $exts)) . ' · ' : '') . 'max ' . $mb . ' MB' . ($multi ? ' each' : '')) . '</small>';
                break;
            default:
                $auto = ['email' => 'email', 'tel' => 'tel', 'text' => (stripos($label, 'name') !== false ? 'name' : 'on')];
                $ac   = isset($auto[$type]) ? ' autocomplete="' . esc_attr($auto[$type]) . '"' : '';
                $mm   = '';
                if ($type === 'number') {
                    if (($f['num_min'] ?? '') !== '' && $f['num_min'] !== null) $mm .= ' min="' . esc_attr($f['num_min']) . '"';
                    if (($f['num_max'] ?? '') !== '' && $f['num_max'] !== null) $mm .= ' max="' . esc_attr($f['num_max']) . '"';
                }
                $val = $default !== '' ? ' value="' . esc_attr($default) . '"' : '';
                echo '<input class="bx-form__input" type="' . esc_attr($type) . '" id="' . esc_attr($dom) . '" name="' . esc_attr($name) . '"' . $ph . $aria . $ac . $mm . $val . $r . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
        echo '</div>';
    }

    protected function render() {
        $s = $this->get_settings_for_display();
        $doc = \Elementor\Plugin::instance()->documents->get_current();
        $post_id = $doc ? $doc->get_main_id() : get_the_ID();
        $wid = $this->get_id();
        $labels = ($s['show_labels'] ?? '') === 'yes';
        $mark = $labels && ($s['mark_required'] ?? '') === 'yes';
        $fields = array_values((array) ($s['form_fields'] ?? []));

        // Split fields into steps (a "step" field starts a new step).
        $steps = [];
        $current = null;
        foreach ($fields as $i => $f) {
            if (($f['field_type'] ?? '') === 'step') {
                if ($current !== null && ($current['items'] || $current['title'] !== '')) $steps[] = $current;
                $current = ['title' => trim($f['field_label'] ?? ''), 'items' => []];
                continue;
            }
            if ($current === null) $current = ['title' => '', 'items' => []];
            $current['items'][] = $i;
        }
        if ($current !== null) $steps[] = $current;
        $multi = count($steps) > 1;
        foreach ($steps as $k => $st) if ($steps[$k]['title'] === '') $steps[$k]['title'] = 'Step ' . ($k + 1);

        $indicator = ($s['step_indicator'] ?? '') ?: 'numbers';
        $btn_cls = 'bx-form__button elementor-button bx-btn-w-' . (($s['button_width'] ?? '') ?: '100') . (!empty($s['button_width_mobile']) ? ' bx-btn-w-m-' . $s['button_width_mobile'] : '');
        $has_upload = false;
        foreach ($fields as $f) if (($f['field_type'] ?? '') === 'upload') $has_upload = true;
        ?>
        <form class="bx-form<?php echo $multi ? ' is-multistep' : ''; ?><?php echo ($s['hide_after'] ?? '') === 'yes' ? ' hide-after' : ''; ?>" data-bx-form method="post"
              action="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"<?php echo $has_upload ? ' enctype="multipart/form-data"' : ''; ?> novalidate>
            <input type="hidden" name="action" value="bx_form_submit">
            <input type="hidden" name="post_id" value="<?php echo (int) $post_id; ?>">
            <input type="hidden" name="form_id" value="<?php echo esc_attr($wid); ?>">
            <input type="hidden" name="bx_ts" value="<?php echo (int) time(); ?>">
            <div class="bx-form__hp" aria-hidden="true"><label>Leave this empty<input type="text" name="bx_hp" tabindex="-1" autocomplete="off"></label></div>

            <?php if ($multi && $indicator !== 'none'): ?>
                <div class="bx-steps bx-steps--<?php echo esc_attr($indicator); ?>" aria-hidden="true">
                    <?php if ($indicator === 'progress'): ?>
                        <div class="bx-steps__bar"><span style="width:<?php echo esc_attr(round(100 / count($steps), 2)); ?>%"></span></div>
                        <div class="bx-steps__text"><span data-bx-step-title><?php echo esc_html($steps[0]['title']); ?></span></div>
                    <?php elseif ($indicator === 'text'): ?>
                        <div class="bx-steps__text">Step <span data-bx-step-num>1</span> of <?php echo (int) count($steps); ?> — <span data-bx-step-title><?php echo esc_html($steps[0]['title']); ?></span></div>
                    <?php else: ?>
                        <?php foreach ($steps as $k => $st): ?>
                            <div class="bx-steps__item<?php echo $k === 0 ? ' is-active' : ''; ?>"><span class="bx-steps__num"><?php echo (int) ($k + 1); ?></span><span class="bx-steps__title"><?php echo esc_html($st['title']); ?></span></div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php foreach ($steps as $k => $st): ?>
                <div class="bx-form__step<?php echo $k === 0 ? ' is-active' : ''; ?>" data-step="<?php echo (int) $k; ?>" data-title="<?php echo esc_attr($st['title']); ?>">
                    <div class="bx-form__fields">
                        <?php foreach ($st['items'] as $i) $this->render_field($fields[$i], $i, $wid, $labels, $mark); ?>
                        <div class="bx-form__submit bx-w-100">
                            <?php if ($multi && $k > 0): ?>
                                <button type="button" class="bx-form__prev" data-bx-prev><?php echo esc_html(($s['prev_text'] ?? '') ?: 'Back'); ?></button>
                            <?php endif; ?>
                            <?php if ($multi && $k < count($steps) - 1): ?>
                                <button type="button" class="<?php echo esc_attr($btn_cls); ?> bx-form__next" data-bx-next><span class="bx-form__button-text"><?php echo esc_html(($s['next_text'] ?? '') ?: 'Next'); ?></span></button>
                            <?php else: ?>
                                <button type="submit" class="<?php echo esc_attr($btn_cls); ?>"><span class="bx-form__button-text"><?php echo esc_html(($s['button_text'] ?? '') ?: 'Send'); ?></span></button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
            <?php bx_ts_field(); ?>
            <div class="bx-form__message" role="alert" aria-live="polite"></div>
        </form>
        <?php
    }
}
