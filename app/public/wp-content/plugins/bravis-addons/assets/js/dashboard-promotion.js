/* Remember the collapsed state in this browser, per WordPress user. No requests. */
(function () {
    'use strict';
    var panel = document.querySelector('.pxl-addons-dashboard .pxl-promo');
    if (!panel) { return; }
    var key = panel.getAttribute('data-storage-key');
    try { if (window.localStorage.getItem(key) === 'closed') { panel.open = false; } } catch (e) {}
    panel.addEventListener('toggle', function () {
        try { window.localStorage.setItem(key, panel.open ? 'open' : 'closed'); } catch (e) {}
    });
}());
