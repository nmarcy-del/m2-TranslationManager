define([], function () {
    'use strict';
    return {
        load: function (name, req, onload, config) {
            if (config && config.isBuild) { onload(); return; }
            var ready = function () { onload(window.del001TranslationOverrides || {}); };
            if (Object.prototype.hasOwnProperty.call(window, 'del001TranslationOverrides') || document.readyState !== 'loading') {
                ready();
            } else {
                document.addEventListener('DOMContentLoaded', ready, {once: true});
            }
        }
    };
});
