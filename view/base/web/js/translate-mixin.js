define(['jquery', 'underscore', 'Del001_TranslationManager/js/overrides-ready!dictionary'], function ($, _) {
    'use strict';
    return function (original) {
        var base = $.mage.translate.translate;
        $.mage.translate.translate = function (text) {
            var data = window.del001TranslationOverrides || {};
            return Object.prototype.hasOwnProperty.call(data, text) ? data[text] : base.call(this, text);
        };
        var translate = function (text) { return $.mage.translate.translate(text); };
        $.mage.__ = translate;
        _.i18n = translate;
        return translate;
    };
});
