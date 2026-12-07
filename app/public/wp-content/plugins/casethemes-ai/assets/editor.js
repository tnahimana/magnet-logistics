/* global elementor, ctaiEditor */
(() => {
    'use strict';
    const open = (scope = '') => {
        if (window.elementor?.saver?.isEditorChanged?.()) {
            window.alert('Save your Elementor changes before opening CaseThemes AI.');
            return;
        }
        const id = window.elementor?.config?.document?.id || window.elementor?.config?.post_id;
        if (!id) { window.alert('Save this page and reopen Elementor first.'); return; }
        const dialog = document.createElement('dialog');
        dialog.className = 'ctai-editor-dialog';
        const close = document.createElement('button');
        close.className = 'ctai-editor-close'; close.textContent = 'Close AI';
        const frame = document.createElement('iframe');
        frame.title = 'CaseThemes AI';
        frame.src = `${ctaiEditor.url}&page_id=${encodeURIComponent(id)}&scope=${encodeURIComponent(scope)}`;
        const hint = document.createElement('p');
        hint.textContent = 'After applying or restoring content, reload Elementor to load the updated page.';
        close.onclick = () => { dialog.close(); dialog.remove(); };
        dialog.addEventListener('cancel', () => dialog.remove());
        dialog.append(close, hint, frame); document.body.append(dialog); dialog.showModal();
    };
    document.addEventListener('click', (event) => {
        if (!event.target.closest('.ctai-editor-launch')) { return; }
        event.preventDefault();
        const view = window.elementor?.getPanelView?.()?.getCurrentPageView?.()?.getOption?.('editedElementView');
        open(view?.model?.get?.('id') || '');
    });
    const button = document.createElement('button');
    button.type = 'button'; button.className = 'ctai-editor-fab'; button.textContent = '✦ CaseThemes AI';
    button.onclick = () => open(); document.body.append(button);
    // A saved page changed in the embedded workspace must not be overwritten by stale editor data.
    window.addEventListener('message', (event) => {
        if (event.origin !== window.location.origin || event.data?.type !== 'ctai-page-updated') { return; }
        const frame = document.querySelector('.ctai-editor-dialog iframe');
        if (!frame || event.source !== frame.contentWindow) { return; }
        window.location.reload();
    });
})();
