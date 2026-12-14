/**
 * Image upload field shared by the Custom Dashboard logos and the theme
 * preview image (spec docs/superpowers/specs/2026-12-14-dashboard-footer-design.md, D17).
 * Extracted from the Custom Dashboard's logo uploader: "Choose" opens the
 * file input, a valid file shows a preview, "Remove" clears it.
 *
 * Per field (all optional, the defaults are the logos'):
 * - accept on .sfx-logo-file-input: allowed types
 * - data-max-size, data-msg-type, data-msg-size on .sfx-logo-upload
 * - .sfx-logo-url (logos): cleared by "Remove"
 * - .sfx-logo-remove (preview image): ticked by "Remove", unticked by a new file
 * - [data-sfx-js] shown and .sfx-logo-nojs hidden once this script runs
 * The server decides what is saved; this only keeps the field honest.
 */
(function ($) {
    'use strict';

    var DEFAULT_TYPES = 'image/png,image/jpeg,image/jpg,image/svg+xml,image/webp';
    var IMG_STYLE = 'max-width: 200px; max-height: 100px; margin-top: 10px; border: 1px solid #ddd; border-radius: 4px; padding: 5px; background: #f9f9f9;';

    // The state a refused or cancelled selection returns to: the preview at load, or empty after
    // "Remove" — with that removal still ticked, so what is shown is what gets saved.
    function restore(container) {
        var html = container.data('sfxState') || '';
        container.find('.sfx-logo-preview').html(html).toggle(html !== '');
        container.find('.sfx-remove-logo-button').toggle(html !== '');
        container.find('.sfx-logo-remove').prop('checked', !!container.data('sfxRemoved'));
    }

    // Drop a pending selection: clear the input, ignore its read, show the remembered state.
    function discard(container) {
        container.data('sfxRead', (container.data('sfxRead') || 0) + 1);
        container.find('.sfx-logo-file-input').val('');
        restore(container);
    }

    $(function () {
        $('.sfx-logo-upload').each(function () {
            var container = $(this);
            container.data('sfxState', $.trim(container.find('.sfx-logo-preview').html()));
            container.data('sfxRead', 0);
            container.find('.sfx-logo-nojs').hide();
            container.find('[data-sfx-js]').show();
            container.find('.sfx-remove-logo-button[data-sfx-js]').toggle(container.data('sfxState') !== '');
        });
    });

    $(document).on('click', '.sfx-upload-logo-button', function (e) {
        e.preventDefault();
        $(this).closest('.sfx-logo-upload').find('.sfx-logo-file-input').click();
    });

    $(document).on('change', '.sfx-logo-file-input', function () {
        var input = $(this);
        var container = input.closest('.sfx-logo-upload');
        var preview = container.find('.sfx-logo-preview');
        var removeButton = container.find('.sfx-remove-logo-button');
        var file = this.files[0];
        if (!file) {
            discard(container);
            return;
        }
        var read = (container.data('sfxRead') || 0) + 1;
        container.data('sfxRead', read);

        var validTypes = (input.attr('accept') || DEFAULT_TYPES).split(',');
        if (validTypes.indexOf(file.type) === -1) {
            alert(container.data('msgType') || 'Invalid file type. Please use PNG, JPG, SVG, or WebP.');
            discard(container);
            return;
        }

        var maxSize = parseInt(container.data('maxSize'), 10) || 204800;
        if (file.size > maxSize) {
            alert(container.data('msgSize') || 'File too large. Maximum size is 200KB.');
            discard(container);
            return;
        }

        container.find('.sfx-logo-remove').prop('checked', false);
        var reader = new FileReader();
        reader.onload = function (e) {
            // A newer selection or "Remove" came first: this read is obsolete.
            if (container.data('sfxRead') !== read) {
                return;
            }
            preview.html($('<img>').attr('src', e.target.result).attr('style', IMG_STYLE));
            preview.show();
            removeButton.show();
        };
        reader.readAsDataURL(file);
    });

    // No "cancel" handler: browsers also fire it when the same file is picked again. A dialog
    // cancelled with the old selection kept leaves that selection, shown and submitted alike;
    // one that empties the input arrives as an empty "change" and restores the state.

    $(document).on('click', '.sfx-remove-logo-button', function (e) {
        e.preventDefault();
        var container = $(this).closest('.sfx-logo-upload');
        container.data('sfxRead', (container.data('sfxRead') || 0) + 1);
        container.data('sfxState', '');
        container.data('sfxRemoved', true);
        container.find('.sfx-logo-url').val('');
        container.find('.sfx-logo-remove').prop('checked', true);
        container.find('.sfx-logo-file-input').val('');
        container.find('.sfx-logo-preview').html('').hide();
        $(this).hide();
    });
}(jQuery));
