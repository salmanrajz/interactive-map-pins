/**
 * Interactive Map Pins — Admin JavaScript
 * Handles: image upload via WP Media, click-to-place pins, drag pins, AJAX save.
 */
(function ($) {
    'use strict';

    let mapImage = impAdmin.settings.map_image || '';
    let pins = impAdmin.settings.pins || [];

    const $container = $('#imp-map-container');
    const $overlay = $('#imp-pins-overlay');
    const $listInner = $('#imp-pins-list-inner');

    // -------------------------
    // Initialize
    // -------------------------
    function init() {
        renderPins();
        renderList();

        if (mapImage) {
            $container.addClass('has-image');
        }

        // Upload image
        $('#imp-upload-image').on('click', openMediaUploader);

        // Click on map to place pin
        $container.on('click', function (e) {
            if (!mapImage) return;
            if ($(e.target).closest('.imp-admin-pin').length) return;

            const rect = this.getBoundingClientRect();
            const x = ((e.clientX - rect.left) / rect.width) * 100;
            const y = ((e.clientY - rect.top) / rect.height) * 100;

            const pin = {
                id: 'pin_' + Date.now(),
                city: '',
                tooltip: '',
                x: parseFloat(x.toFixed(2)),
                y: parseFloat(y.toFixed(2)),
                link: '',
            };

            pins.push(pin);
            renderPins();
            renderList();
            focusLastInput();
        });

        // Save
        $('#imp-save').on('click', saveSettings);
    }

    // -------------------------
    // Media uploader
    // -------------------------
    function openMediaUploader(e) {
        e.preventDefault();
        const frame = wp.media({
            title: 'Select Map Image',
            multiple: false,
            library: { type: 'image' },
        });
        frame.on('select', function () {
            const attachment = frame.state().get('selection').first().toJSON();
            mapImage = attachment.url;
            $container.html(
                '<img id="imp-map-image" src="' + mapImage + '" alt="Map">' +
                '<div id="imp-pins-overlay"></div>'
            );
            $container.addClass('has-image');
            renderPins();
        });
        frame.open();
    }

    // -------------------------
    // Render pins on the map
    // -------------------------
    function renderPins() {
        const $ov = $container.find('#imp-pins-overlay');
        $ov.empty();
        pins.forEach(function (pin) {
            const $pin = $(
                '<div class="imp-admin-pin" data-pin-id="' + pin.id + '" ' +
                'style="left:' + pin.x + '%; top:' + pin.y + '%;">' +
                '<svg viewBox="0 0 24 36" fill="none" xmlns="http://www.w3.org/2000/svg">' +
                '<path d="M12 0C5.373 0 0 5.373 0 12c0 9 12 24 12 24s12-15 12-24c0-6.627-5.373-12-12-12z" fill="currentColor"/>' +
                '<circle cx="12" cy="12" r="5" fill="#fff"/>' +
                '</svg></div>'
            );
            $ov.append($pin);
            makeDraggable($pin, pin);
        });
    }

    // -------------------------
    // Make a pin draggable
    // -------------------------
    function makeDraggable($el, pin) {
        let dragging = false;

        $el.on('mousedown', function (e) {
            e.preventDefault();
            e.stopPropagation();
            dragging = true;
            $(document).on('mousemove.impDrag', function (ev) {
                if (!dragging) return;
                const rect = $container[0].getBoundingClientRect();
                let x = ((ev.clientX - rect.left) / rect.width) * 100;
                let y = ((ev.clientY - rect.top) / rect.height) * 100;
                x = Math.max(0, Math.min(100, x));
                y = Math.max(0, Math.min(100, y));
                pin.x = parseFloat(x.toFixed(2));
                pin.y = parseFloat(y.toFixed(2));
                $el.css({ left: pin.x + '%', top: pin.y + '%' });
            });
            $(document).on('mouseup.impDrag', function () {
                dragging = false;
                $(document).off('.impDrag');
                renderList();
            });
        });
    }

    // -------------------------
    // Render pin list
    // -------------------------
    function renderList() {
        $listInner.empty();
        pins.forEach(function (pin, index) {
            const $row = $(
                '<div class="imp-pin-row" data-pin-id="' + pin.id + '">' +
                    '<div class="imp-pin-row-header">' +
                        '<span>Pin #' + (index + 1) + '</span>' +
                        '<button type="button" class="imp-pin-remove" data-index="' + index + '">&times;</button>' +
                    '</div>' +
                    '<input type="text" class="imp-pin-city" placeholder="City name" value="' + escAttr(pin.city) + '">' +
                    '<input type="text" class="imp-pin-tooltip" placeholder="Tooltip (e.g. 30 Dealers in Karachi)" value="' + escAttr(pin.tooltip) + '">' +
                    '<input type="url" class="imp-pin-link" placeholder="Link URL (optional)" value="' + escAttr(pin.link) + '">' +
                    '<div class="imp-pin-coords">x: ' + pin.x + '%, y: ' + pin.y + '%</div>' +
                '</div>'
            );
            $listInner.append($row);

            // Bind inputs
            $row.find('.imp-pin-city').on('input', function () {
                pin.city = $(this).val();
            });
            $row.find('.imp-pin-tooltip').on('input', function () {
                pin.tooltip = $(this).val();
            });
            $row.find('.imp-pin-link').on('input', function () {
                pin.link = $(this).val();
            });
            $row.find('.imp-pin-remove').on('click', function () {
                pins.splice(index, 1);
                renderPins();
                renderList();
            });
        });
    }

    // -------------------------
    // Save via AJAX
    // -------------------------
    function saveSettings() {
        const $status = $('#imp-save-status');
        $status.text('Saving...');

        $.post(impAdmin.ajaxUrl, {
            action: 'imp_save_settings',
            nonce: impAdmin.nonce,
            map_image: mapImage,
            pins: JSON.stringify(pins),
        })
        .done(function (res) {
            if (res.success) {
                $status.text('Saved!');
            } else {
                $status.css('color', '#dc3545').text('Error: ' + (res.data || 'Unknown'));
            }
        })
        .fail(function () {
            $status.css('color', '#dc3545').text('Request failed.');
        });

        setTimeout(function () {
            $status.text('').css('color', '#46b450');
        }, 3000);
    }

    // -------------------------
    // Helpers
    // -------------------------
    function escAttr(str) {
        return (str || '').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function focusLastInput() {
        setTimeout(function () {
            $listInner.find('.imp-pin-row:last .imp-pin-city').focus();
        }, 50);
    }

    // Init on document ready
    $(document).ready(init);

})(jQuery);
