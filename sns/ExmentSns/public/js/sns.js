/*
 * Exment Plugin SNS: the small helps of its screens (Exment loads public/js/*.js on the plugin's pages).
 * - a form with data-sns-confirm asks before it is sent (a broadcast, a message, a new webhook key)
 *   and cannot be sent twice by a double click
 * - a textarea with data-sns-count shows how many characters it has (as LINE counts them)
 */
(function (root) {
    'use strict';

    // characters as LINE counts a text message (code points; an emoji of two UTF-16 units is one)
    function countChars(text) {
        return Array.from(String(text || '')).length;
    }

    function bind(doc) {
        doc.addEventListener('submit', function (e) {
            var form = e.target;
            if (!form || !form.getAttribute) {
                return;
            }
            var question = form.getAttribute('data-sns-confirm');
            if (!question) {
                return;
            }
            if (form.getAttribute('data-sns-sent') === '1' || !root.confirm(question)) {
                e.preventDefault();
                return;
            }
            form.setAttribute('data-sns-sent', '1');
        }, true);
        doc.addEventListener('input', function (e) {
            var area = e.target;
            var id = area && area.getAttribute ? area.getAttribute('data-sns-count') : null;
            var out = id ? doc.getElementById(id) : null;
            if (out) {
                out.textContent = String(countChars(area.value));
            }
        });
    }

    var api = { countChars: countChars, bind: bind };
    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    }
    if (root.document && !root.__exmentSnsBound) {
        root.__exmentSnsBound = true;
        bind(root.document);
    }
})(typeof window !== 'undefined' ? window : globalThis);
