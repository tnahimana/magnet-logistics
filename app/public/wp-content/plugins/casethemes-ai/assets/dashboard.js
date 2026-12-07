/* global ctaiDashboard */
(() => {
    'use strict';
    const tabs = document.querySelector('.pxl-dsb-menu-left');
    if (!tabs || tabs.querySelector('[data-ctai-tab]')) return;
    const item = document.createElement('li');
    item.dataset.ctaiTab = 'true';
    const link = document.createElement('a');
    link.href = ctaiDashboard.url;
    const label = document.createElement('span');
    label.textContent = 'CaseThemes AI';
    link.append(label); item.append(link); tabs.append(item);
})();
