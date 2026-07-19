/**
 * Interactive Map Pins — Frontend JavaScript
 * Handles:
 * - Hover interactions between map pins and city list items
 * - Click on pin or city → fetch and show dealers table via AJAX
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', init);

    function init() {
        var wrappers = document.querySelectorAll('.imp-wrapper');
        wrappers.forEach(setupWrapper);
    }

    function setupWrapper(wrapper) {
        var pins = wrapper.querySelectorAll('.imp-pin');
        var cityItems = wrapper.querySelectorAll('.imp-city-item');
        var currentCity = null;

        // Pin interactions
        pins.forEach(function (pin) {
            var pinId = pin.dataset.pinId;
            var city = pin.dataset.city;

            pin.addEventListener('mouseenter', function () {
                activateByPinId(wrapper, pinId, city);
            });

            pin.addEventListener('mouseleave', function () {
                deactivateAll(wrapper);
            });

            pin.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                showDealers(wrapper, city);
            });

            pin.addEventListener('touchstart', function (e) {
                e.preventDefault();
                deactivateAll(wrapper);
                activateByPinId(wrapper, pinId, city);
                showDealers(wrapper, city);
            });
        });

        // City list interactions
        cityItems.forEach(function (item) {
            var pinId = item.dataset.pinId;
            var city = item.dataset.city;

            item.addEventListener('mouseenter', function () {
                activateByPinId(wrapper, pinId, city);
            });

            item.addEventListener('mouseleave', function () {
                deactivateAll(wrapper);
            });

            item.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                showDealers(wrapper, city);
            });

            item.addEventListener('touchstart', function (e) {
                deactivateAll(wrapper);
                activateByPinId(wrapper, pinId, city);
            });
        });

        // Close button
        var closeBtn = wrapper.querySelector('#imp-dealers-close');
        if (closeBtn) {
            closeBtn.addEventListener('click', function () {
                hideDealers(wrapper);
            });
        }

        // Tap elsewhere to dismiss on mobile
        document.addEventListener('touchstart', function (e) {
            if (!wrapper.contains(e.target)) {
                deactivateAll(wrapper);
            }
        });
    }

    // ----------------------
    // Hover highlighting
    // ----------------------
    function activateByPinId(wrapper, pinId, city) {
        wrapper.querySelectorAll('.imp-pin').forEach(function (pin) {
            if (pin.dataset.pinId === pinId || pin.dataset.city === city) {
                pin.classList.add('imp-active');
            }
        });
        wrapper.querySelectorAll('.imp-city-item').forEach(function (item) {
            if (item.dataset.pinId === pinId || item.dataset.city === city) {
                item.classList.add('imp-active');
            }
        });
    }

    function deactivateAll(wrapper) {
        wrapper.querySelectorAll('.imp-active').forEach(function (el) {
            el.classList.remove('imp-active');
        });
    }

    // ----------------------
    // Dealers table
    // ----------------------
    function showDealers(wrapper, city) {
        if (!city) return;

        var section = wrapper.querySelector('#imp-dealers-section');
        var tbody = wrapper.querySelector('#imp-dealers-tbody');
        var loading = wrapper.querySelector('#imp-dealers-loading');
        var empty = wrapper.querySelector('#imp-dealers-empty');
        var cityName = wrapper.querySelector('#imp-dealers-city-name');
        var countEl = wrapper.querySelector('#imp-dealers-count');

        if (!section) return;

        // Show section with loading state
        section.style.display = 'block';
        loading.style.display = 'block';
        empty.style.display = 'none';
        tbody.innerHTML = '';
        cityName.textContent = city;
        countEl.textContent = '';

        // Smooth scroll into view
        section.scrollIntoView({ behavior: 'smooth', block: 'start' });

        // Fetch dealers via AJAX
        var url = (typeof impFront !== 'undefined' ? impFront.ajaxUrl : '/wp-admin/admin-ajax.php');
        url += '?action=imp_get_dealers&city=' + encodeURIComponent(city);

        fetch(url)
            .then(function (res) { return res.json(); })
            .then(function (json) {
                loading.style.display = 'none';

                if (!json.success || !json.data || !json.data.dealers || json.data.dealers.length === 0) {
                    empty.style.display = 'block';
                    countEl.textContent = '(0 dealers)';
                    return;
                }

                var dealers = json.data.dealers;
                countEl.textContent = '(' + dealers.length + ' dealer' + (dealers.length > 1 ? 's' : '') + ')';

                var html = '';
                dealers.forEach(function (d) {
                    html += '<tr>';
                    html += '<td data-label="Trade Type">' + escHtml(d.trade_type) + '</td>';
                    html += '<td data-label="City">' + escHtml(d.city) + '</td>';
                    html += '<td data-label="Province">' + escHtml(d.province) + '</td>';
                    html += '<td data-label="Shop Name">' + escHtml(d.shop_name) + '</td>';
                    html += '<td data-label="Contact">' + escHtml(d.contact_number) + '</td>';
                    html += '<td data-label="Address">' + escHtml(d.address) + '</td>';
                    html += '</tr>';
                });
                tbody.innerHTML = html;
            })
            .catch(function () {
                loading.style.display = 'none';
                empty.style.display = 'block';
                empty.textContent = 'Failed to load dealers.';
            });
    }

    function hideDealers(wrapper) {
        var section = wrapper.querySelector('#imp-dealers-section');
        if (section) {
            section.style.display = 'none';
        }
    }

    function escHtml(str) {
        if (!str) return '';
        var div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }

})();
