(function ($, config) {
    'use strict';
    if (!config) return;

    $(function () {
        const form = $('form.variations_form').first();
        const select = form.find('select').filter((i, node) => node.name === config.attribute);
        if (!select.length) return;

        function showColor() {
            const selected = select.val();
            const image = config.images[config.values[selected] || selected];
            // WooCommerce handles the image once an individual size is selected.
            if (image && !Number(form.find('input.variation_id').val())) {
                form.wc_variations_image_update(image);
            }
        }

        select.on('change', () => window.setTimeout(showColor, 0));
        form.on('reset_image wc_variation_form', () => window.setTimeout(showColor, 0));
        showColor();
    });
})(window.jQuery, window.sunstreakerMockupGallery);
