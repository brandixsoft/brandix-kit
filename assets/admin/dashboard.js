/* Brandix Kit dashboard: module search / filter and the "unsaved changes" bar. */
jQuery(function ($) {
    var $form = $('.bx-wrap form');
    var $bar = $('.bx-savebar');
    var filter = 'all';
    var dirty = false;

    function applyFilter() {
        var term = $.trim($('#bx-module-search').val() || '').toLowerCase();
        var shown = 0;
        $('.bx-module').each(function () {
            var $card = $(this);
            var on = $card.find('.bx-switch input').prop('checked');
            var match = (!term || $card.find('.bx-module-main').text().toLowerCase().indexOf(term) !== -1)
                && (filter === 'all' || (filter === 'on') === on);
            this.hidden = !match;
            if (match) shown++;
        });
        $('.bx-modules').each(function () {
            $(this).closest('.bx-group').prop('hidden', !$(this).children(':not([hidden])').length);
        });
        $('#bx-module-none').prop('hidden', shown > 0);
    }

    $('#bx-module-search').on('input search', applyFilter);
    // Enter in the search box must not submit the settings form.
    $('#bx-module-search').on('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    $('.bx-filters button').on('click', function () {
        filter = $(this).data('filter');
        $(this).addClass('is-active').siblings().removeClass('is-active');
        applyFilter();
    });
    $('.bx-module .bx-switch input').on('change', function () {
        $(this).closest('.bx-module').toggleClass('is-on', this.checked);
    });

    function markDirty() {
        dirty = true;
        $bar.prop('hidden', false);
    }
    $form.on('change input', ':input[name]', markDirty);
    $form.on('click', '.remove-btn, .remove-replace-btn, #add-more-btns, #add-more-replace', markDirty);
    $form.on('sortupdate', markDirty);
    $form.on('submit', function () { dirty = false; });
    $(window).on('beforeunload', function (e) {
        if (!dirty) return undefined;
        e.preventDefault();
        return '';
    });
});
