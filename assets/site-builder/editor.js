/* Brandix Kit — live preview of the "Custom CSS" box inside the Elementor editor */
(function ($) {
  $(window).on('elementor:init', function () {
    if (!window.elementor || !elementor.hooks) return;
    elementor.hooks.addFilter('editor/style/styleText', function (css, context) {
      if (!context || !context.model) return css;
      var settings = context.model.get('settings');
      var custom = settings && settings.get ? settings.get('bx_custom_css') : '';
      if (!custom) return css;
      // Same specificity as the saved CSS file: .elementor-{document id} .elementor-element.elementor-element-{id}
      var doc = elementor.config && elementor.config.document ? '.elementor-' + elementor.config.document.id + ' ' : '';
      var selector = doc + '.elementor-element.elementor-element-' + context.model.get('id');
      return css + custom.replace(/selector/g, selector);
    });
  });
})(jQuery);
