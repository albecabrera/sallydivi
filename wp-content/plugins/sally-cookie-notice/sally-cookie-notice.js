(function (root, factory) {
    if (typeof module === 'object' && module.exports) {
        module.exports = factory();
    } else {
        root.SallyCookieNotice = factory();
        root.SallyCookieNotice.start(root);
    }
}(typeof self !== 'undefined' ? self : this, function () {
    'use strict';

    var KEY = 'bh-cookie-consent';

    function init(doc, storage, privacyUrl) {
        var consent = storage.getItem(KEY);
        if (consent === 'accepted' || consent === 'declined') {
            return false;
        }

        var banner = doc.createElement('div');
        banner.id = 'bh-cookie-banner';
        banner.setAttribute('role', 'dialog');
        banner.setAttribute('aria-labelledby', 'bh-cookie-msg');

        var inner = doc.createElement('div');
        inner.className = 'bh-cookie-inner';
        var message = doc.createElement('p');
        message.id = 'bh-cookie-msg';
        message.appendChild(doc.createTextNode('Wir verwenden ausschließlich technisch notwendige Cookies. Weitere Infos in unserer '));
        var link = doc.createElement('a');
        link.href = privacyUrl || '/datenschutz/';
        link.appendChild(doc.createTextNode('Datenschutzerklärung'));
        message.appendChild(link);

        var actions = doc.createElement('div');
        actions.className = 'bh-cookie-actions';
        var accept = doc.createElement('button');
        accept.id = 'bh-cookie-accept';
        accept.type = 'button';
        accept.appendChild(doc.createTextNode('Verstanden'));
        var decline = doc.createElement('button');
        decline.id = 'bh-cookie-decline';
        decline.type = 'button';
        decline.appendChild(doc.createTextNode('Nur notwendige'));
        actions.appendChild(accept);
        actions.appendChild(decline);
        inner.appendChild(message);
        inner.appendChild(actions);
        banner.appendChild(inner);
        doc.body.appendChild(banner);

        function finish(value) {
            storage.setItem(KEY, value);
            banner.remove();
        }
        accept.addEventListener('click', function () { finish('accepted'); });
        decline.addEventListener('click', function () { finish('declined'); });
        return banner;
    }

    function start(rootObject) {
        var doc = rootObject.document;
        var run = function () {
            init(doc, rootObject.localStorage, (rootObject.SallyCookieNoticeConfig || {}).privacyUrl);
        };
        if (doc.readyState === 'loading') {
            doc.addEventListener('DOMContentLoaded', run);
        } else {
            run();
        }
    }

    return { init: init, start: start, key: KEY };
}));
