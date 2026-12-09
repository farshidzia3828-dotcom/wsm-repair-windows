(function () {
    'use strict';
    var settings = window.wc.wcSettings.getSetting('wsm_club_wallet_data', {});
    var label = window.wp.htmlEntities.decodeEntities(settings.title || 'کیف پول باشگاه');
    var content = window.wp.element.createElement('span', null, settings.description || '');
    window.wc.wcBlocksRegistry.registerPaymentMethod({
        name: 'wsm_club_wallet',
        label: label,
        ariaLabel: label,
        content: content,
        edit: content,
        canMakePayment: function () { return settings.eligible === true; },
        supports: { features: settings.supports || ['products'] }
    });
}());
