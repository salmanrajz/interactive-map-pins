/**
 * Interactive Map Pins — Frontend JavaScript
 * Handles hover interactions between map pins and city list items.
 * Hover a pin → highlight the matching city item.
 * Hover a city item → highlight + animate the matching pin.
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', init);

    function init() {
        const wrappers = document.querySelectorAll('.imp-wrapper');
        wrappers.forEach(setupWrapper);
    }

    function setupWrapper(wrapper) {
        const pins = wrapper.querySelectorAll('.imp-pin');
        const cityItems = wrapper.querySelectorAll('.imp-city-item');

        // Pin hover → highlight city
        pins.forEach(function (pin) {
            const pinId = pin.dataset.pinId;
            const city = pin.dataset.city;

            pin.addEventListener('mouseenter', function () {
                activateByPinId(wrapper, pinId, city);
            });

            pin.addEventListener('mouseleave', function () {
                deactivateAll(wrapper);
            });

            // Touch support
            pin.addEventListener('touchstart', function (e) {
                e.preventDefault();
                deactivateAll(wrapper);
                activateByPinId(wrapper, pinId, city);
            });
        });

        // City hover → highlight pin
        cityItems.forEach(function (item) {
            const pinId = item.dataset.pinId;
            const city = item.dataset.city;

            item.addEventListener('mouseenter', function () {
                activateByPinId(wrapper, pinId, city);
            });

            item.addEventListener('mouseleave', function () {
                deactivateAll(wrapper);
            });

            // Touch support
            item.addEventListener('touchstart', function (e) {
                // Don't prevent default on links
                deactivateAll(wrapper);
                activateByPinId(wrapper, pinId, city);
            });
        });

        // Tap elsewhere to dismiss on mobile
        document.addEventListener('touchstart', function (e) {
            if (!wrapper.contains(e.target)) {
                deactivateAll(wrapper);
            }
        });
    }

    function activateByPinId(wrapper, pinId, city) {
        // Activate matching pin(s)
        wrapper.querySelectorAll('.imp-pin').forEach(function (pin) {
            if (pin.dataset.pinId === pinId || pin.dataset.city === city) {
                pin.classList.add('imp-active');
            }
        });

        // Activate matching city item(s)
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

})();
