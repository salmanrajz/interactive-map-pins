/**
 * Interactive Map Pins — Dealers Admin JavaScript
 * Handles: city dropdown population, add dealer AJAX, delete dealer AJAX.
 */
(function ($) {
    'use strict';

    $(document).ready(function () {
        populateCities();
        bindForm();
        bindDelete();
    });

    function populateCities() {
        const $select = $('#imp-dealer-city');
        (impDealers.cities || []).forEach(function (city) {
            $select.append('<option value="' + escHtml(city) + '">' + escHtml(city) + '</option>');
        });
    }

    function bindForm() {
        $('#imp-add-dealer-form').on('submit', function (e) {
            e.preventDefault();
            const $status = $('#imp-dealer-status');
            $status.text('Saving...').css('color', '#555');

            $.post(impDealers.ajaxUrl, {
                action: 'imp_save_dealer',
                nonce: impDealers.nonce,
                city: $('#imp-dealer-city').val(),
                trade_type: $('#imp-dealer-trade-type').val(),
                shop_name: $('#imp-dealer-shop-name').val(),
                contact_number: $('#imp-dealer-contact').val(),
                address: $('#imp-dealer-address').val(),
            })
            .done(function (res) {
                if (res.success) {
                    $status.text('Added!').css('color', '#46b450');
                    addRowToTable(res.data);
                    // Clear form
                    $('#imp-dealer-trade-type, #imp-dealer-shop-name, #imp-dealer-contact, #imp-dealer-address').val('');
                } else {
                    $status.text('Error: ' + (res.data || 'Unknown')).css('color', '#dc3545');
                }
            })
            .fail(function () {
                $status.text('Request failed.').css('color', '#dc3545');
            });

            setTimeout(function () { $status.text(''); }, 3000);
        });
    }

    function addRowToTable(d) {
        $('.imp-no-dealers').remove();
        const $tbody = $('#imp-dealers-tbody');
        const $row = $(
            '<tr data-dealer-id="' + d.id + '">' +
                '<td>' + escHtml(d.city) + '</td>' +
                '<td>' + escHtml(d.trade_type) + '</td>' +
                '<td>' + escHtml(d.shop_name) + '</td>' +
                '<td>' + escHtml(d.contact_number) + '</td>' +
                '<td>' + escHtml(d.address) + '</td>' +
                '<td><button class="button button-small imp-delete-dealer" data-id="' + d.id + '">Delete</button></td>' +
            '</tr>'
        );
        $tbody.append($row);
        bindDeleteBtn($row.find('.imp-delete-dealer'));
        updateCount();
    }

    function bindDelete() {
        $('.imp-delete-dealer').each(function () {
            bindDeleteBtn($(this));
        });
    }

    function bindDeleteBtn($btn) {
        $btn.on('click', function () {
            if (!confirm('Delete this dealer?')) return;
            const id = $(this).data('id');
            const $row = $(this).closest('tr');

            $.post(impDealers.ajaxUrl, {
                action: 'imp_delete_dealer',
                nonce: impDealers.nonce,
                dealer_id: id,
            })
            .done(function (res) {
                if (res.success) {
                    $row.fadeOut(300, function () {
                        $(this).remove();
                        updateCount();
                    });
                }
            });
        });
    }

    function updateCount() {
        const count = $('#imp-dealers-tbody tr').not('.imp-no-dealers').length;
        $('#imp-dealer-count').text('(' + count + ')');
    }

    function escHtml(str) {
        return (str || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

})(jQuery);
