(function () {
    'use strict';

    var fieldId = 'rutery_delivery_phone';

    function isHidden(element) {
        var current = element;
        while (current && current !== document.body) {
            if (current.hidden) {
                return true;
            }

            var style = window.getComputedStyle(current);
            if (style.display === 'none' || style.visibility === 'hidden') {
                return true;
            }

            current = current.parentElement;
        }

        return false;
    }

    function updatePhoneRequirement() {
        var field = document.getElementById(fieldId);
        if (!field) {
            return;
        }

        var carrierWrapper = field.closest('.delivery-option__extra');
        var active = true;

        // Hummingbird marks the selected carrier extra-content with data-active.
        if (carrierWrapper && !carrierWrapper.hasAttribute('data-active')) {
            active = false;
        }

        // Classic and compatible themes hide the unselected carrier content.
        var contentWrapper = field.closest(
            '.js-carrier-extra-content, .delivery-option__extra-content, .carrier-extra-content'
        );
        if (contentWrapper && isHidden(contentWrapper)) {
            active = false;
        }

        field.disabled = !active;
        field.required = active;
        field.setAttribute('aria-required', active ? 'true' : 'false');
    }

    function scheduleUpdate() {
        window.requestAnimationFrame(updatePhoneRequirement);
    }

    document.addEventListener('change', function (event) {
        var target = event.target;
        if (
            target
            && target.matches
            && target.matches('input[type="radio"][name^="delivery_option"]')
        ) {
            scheduleUpdate();
        }
    });

    function initialize() {
        scheduleUpdate();

        if (window.MutationObserver) {
            var observer = new MutationObserver(scheduleUpdate);
            observer.observe(document.body, {
                subtree: true,
                childList: true,
                attributes: true,
                attributeFilter: ['class', 'style', 'data-active', 'hidden', 'checked']
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize);
    } else {
        initialize();
    }

    window.addEventListener('pageshow', scheduleUpdate);
})();
