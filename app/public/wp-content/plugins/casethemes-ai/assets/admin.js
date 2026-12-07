/* global ctaiConfig, wp */
(() => {
    'use strict';
    const root = document.getElementById('ctai-app');
    const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const icons = {overview:'◈',personalize:'✦',profile:'◎',content:'≡',images:'▧',help:'?',history:'↶',settings:'⚙'};
    const nav = {overview:'Overview',personalize:'Personalize website',profile:'Business profile',content:'Content studio',images:'Image studio',help:'AI Help',history:'History & usage',settings:'Settings'};
    let state = {tab:ctaiConfig.pageId ? 'personalize' : 'overview', data:null, job:null, busy:false, stop:false, output:'', image:null, entries:[], entryPage:1, entryPages:0, entryType:'post', entrySearch:''};
    async function api(path, data) {
        const response = await fetch(ctaiConfig.api + path, {method:data === undefined ? 'GET' : 'POST', credentials:'same-origin',
            headers:{'X-WP-Nonce':ctaiConfig.nonce,'Content-Type':'application/json'}, body:data === undefined ? undefined : JSON.stringify(data)});
        let result;
        try { result = await response.json(); } catch { throw new Error('The server returned an invalid response. A request may still be running; do not immediately generate again.'); }
        if (!response.ok) { throw new Error(result.message || 'Request failed.'); }
        return result;
    }
    function notice(message, error = false) {
        const el = root.querySelector('#ctai-notice');
        if (!el) { return; }
        el.textContent = message; el.className = `ctai-notice ${error ? 'is-error' : 'is-success'}`; el.hidden = false;
        el.scrollIntoView({block:'nearest',behavior:'smooth'});
    }
    async function task(work, message) {
        if (state.busy) { return; }
        state.busy = true; setBusy(true);
        try { await work(); if (message) notice(message); }
        catch (error) { notice(error.message, true); }
        finally { state.busy = false; setBusy(false); }
    }
    function setBusy(busy) {
        root.setAttribute('aria-busy', String(busy));
        root.querySelectorAll('button:not([data-action="stop"])').forEach(el => {
            if (busy) { el.dataset.wasDisabled = el.disabled ? '1' : '0'; el.disabled = true; }
            else if (el.dataset.wasDisabled !== undefined) { el.disabled = el.dataset.wasDisabled === '1'; delete el.dataset.wasDisabled; }
        });
        root.querySelector('#ctai-progress')?.toggleAttribute('hidden', !busy);
    }
    const button = (text, action, cls = 'primary', extra = '') => `<button type="button" class="ctai-btn ${cls}" data-action="${action}" ${extra}>${text}</button>`;
    const lead = (eyebrow, title, desc) => `<header class="ctai-page-head"><span class="ctai-eyebrow">${eyebrow}</span><h1>${title}</h1><p>${desc}</p></header>`;
    function providerSelect(id, kind = 'text') {
        const selected = kind === 'image' ? state.data.settings.image_provider : state.data.settings.provider;
        return `<label class="ctai-field">AI provider<select id="${id}">${Object.entries(state.data.catalog).filter(([,p]) => kind !== 'image' || p.image).map(([key,p]) =>
            `<option value="${key}" ${key === selected ? 'selected' : ''}>${esc(p.name)}${state.data.settings.providers[key]?.configured ? '' : ' — key needed'}</option>`).join('')}</select></label>`;
    }
    function field(id, label, value = '', multi = false, placeholder = '') {
        return `<label class="ctai-field">${label}${multi ? `<textarea id="${id}" rows="4" placeholder="${esc(placeholder)}">${esc(value)}</textarea>` : `<input id="${id}" value="${esc(value)}" placeholder="${esc(placeholder)}">`}</label>`;
    }
    function overview() {
        const {settings,pages,environment} = state.data;
        const ready = Object.values(settings.providers).filter(p=>p.configured).length;
        return `<div class="ctai-hero"><div><span class="ctai-eyebrow">YOUR DESIGN. YOUR BUSINESS.</span><h1>A familiar design.<br><em>A story of your own.</em></h1><p>Turn your imported demo into content that feels like your business. Keep the design you fell in love with.</p><div class="ctai-actions">${button('Personalize your website ↗','nav-personalize')}${button('Set up your business','nav-profile','secondary')}</div><div class="ctai-hero-foot"><span>✓ Review every change</span><span>✓ Restore saved content</span></div></div><div class="ctai-demo-card" aria-label="Illustrative content transformation"><div class="ctai-browser-dots">● ● ● <span>Content transformation · example</span></div><div class="ctai-demo-before"><small>DEMO CONTENT</small><strong>Medical Clinic</strong><p>General Healthcare Services</p></div><div class="ctai-transform">✦</div><div class="ctai-demo-after"><small>YOUR BUSINESS</small><strong>Dental Clinic</strong><p>Professional Dental Care</p></div><div class="ctai-design-note">◈ Same layout. A new story.</div></div></div>
            <div class="ctai-stats"><div><span>ACTIVE THEME</span><strong>${esc(environment.theme)}</strong><small>${esc(environment.addons)}</small></div><div><span>ELEMENTOR CONTENT</span><strong>${pages.length}</strong><small>Available to personalize</small></div><div><span>CONNECTED PROVIDERS</span><strong>${ready} <i>/ 5</i></strong><small>Your keys, your choice</small></div></div>
            <div class="ctai-section-title"><h2>Make it yours, step by step</h2><span>AFTER DEMO IMPORT</span></div><div class="ctai-grid three">${[
                ['01','Connect your AI','Add your API key and choose the models you want to use.','settings'],
                ['02','Tell your story','Share your business details, services and preferred voice.','profile'],
                ['03','Review and personalize','Choose content, review the text and apply what you love.','personalize']
            ].map(([n,t,d,tab])=>`<button class="ctai-step" data-action="nav-${tab}"><span>${n}</span><h3>${t} ↗</h3><p>${d}</p></button>`).join('')}</div>
            <div class="ctai-note">Works with imported Elementor content. Theme files, addon files and the demo importer remain untouched. This release supports selected text widgets and direct image fields.</div>`;
    }
    function profile() {
        const p = state.data.settings.profile;
        return lead('BUSINESS PROFILE','The context behind every word.','Save the facts AI should use across your website. Add only information you want to share with your chosen provider.') +
            `<form id="ctai-profile" class="ctai-card"><div class="ctai-grid two">${field('profile-name','Business name *',p.name,false,'Your business name')}${field('profile-industry','Industry *',p.industry,false,'e.g. Dental clinic')}${field('profile-language','Content language',p.language)}${field('profile-tone','Tone of voice',p.tone)}${field('profile-services','Services and products',p.services,true,'List the services you actually offer')}${field('profile-audience','Who you serve',p.audience,true,'Location, audience and their needs')}</div>${field('profile-facts','Verified business facts',p.facts,true,'Contact details, opening hours, qualifications and other facts you want AI to use. Leave unknown information out.')}<div class="ctai-note">AI must not invent team members, reviews, certifications, prices or business statistics. Review factual statements before applying.</div><div class="ctai-actions"><button class="ctai-btn primary" type="submit">Save business profile</button></div></form>`;
    }
    function existingContent() {
        return `<details class="ctai-card" ${state.entries.length ? 'open' : ''}><summary><strong>Edit existing posts, services & portfolio</strong></summary><p>Review title, excerpt and supported body text. For Elementor bodies, choose Review layout.</p><div class="ctai-grid two"><label class="ctai-field">Existing content type<select id="entry-type">${state.data.post_types.map(t=>`<option value="${esc(t.name)}" ${t.name===state.entryType?'selected':''}>${esc(t.label)}</option>`).join('')}</select></label>${field('entry-search','Search existing content',state.entrySearch)}</div><div class="ctai-actions">${button('Find content','find-entries','secondary')}</div>${state.entries.map(p=>`<div class="ctai-entry-row"><div><strong>${esc(p.title || '(Untitled)')}</strong><small>${esc(p.status)}</small></div><div class="ctai-actions">${button('Review post fields','scan-record','secondary',`data-id="${p.id}"`)}${p.elementor ? button('Review layout','scan-layout','secondary',`data-id="${p.id}"`) : ''}</div></div>`).join('')}${state.entryPages ? `<div class="ctai-actions">${button('Previous','entries-prev','secondary',state.entryPage<=1?'disabled':'')}<span>Page ${state.entryPage} / ${state.entryPages}</span>${button('Next','entries-next','secondary',state.entryPage>=state.entryPages?'disabled':'')}</div>` : ''}</details>`;
    }
    function selectedChanges() {
        const changes = {};
        root.querySelectorAll('[data-field]').forEach(row=>{ if (row.querySelector('.ctai-include').checked) changes[row.dataset.field] = row.querySelector('.ctai-proposal').value; });
        if (!Object.keys(changes).length) throw new Error('Select at least one generated field.');
        return changes;
    }
    function previewDialog(links) {
        let dialog = document.getElementById('ctai-preview-dialog');
        if (dialog) dialog.remove();
        dialog = document.createElement('dialog'); dialog.id='ctai-preview-dialog'; dialog.className='ctai-preview-dialog';
        dialog.innerHTML=`<div class="ctai-preview-toolbar"><strong>Private layout preview</strong><div><button type="button" data-view="before">Original</button><button type="button" data-view="after" aria-pressed="true">Proposed</button><button type="button" data-size="desktop">Desktop</button><button type="button" data-size="mobile">Mobile</button><button type="button" data-close>Close</button></div></div><p>Only the checked fields are included. Preview again after editing. Links and forms are disabled in this preview.</p><div class="ctai-preview-stage"><iframe title="Content layout preview" sandbox="allow-same-origin allow-scripts" src="${esc(links.after)}"></iframe></div>`;
        document.body.append(dialog);
        const frame=dialog.querySelector('iframe');
        // Restrict interactions with the rendered site while retaining scripts needed by the layout.
        frame.addEventListener('load',()=>{ try { frame.contentDocument.addEventListener('click',e=>{if(e.target.closest('a,button,input,form'))e.preventDefault();},true);frame.contentDocument.addEventListener('submit',e=>e.preventDefault(),true); } catch {} });
        dialog.addEventListener('click',e=>{
            const b=e.target.closest('button'); if(!b)return;
            if(b.hasAttribute('data-close'))dialog.close();
            if(b.dataset.view){frame.src=links[b.dataset.view];dialog.querySelectorAll('[data-view]').forEach(x=>x.setAttribute('aria-pressed',String(x===b)));}
            if(b.dataset.size)frame.style.width=b.dataset.size==='mobile'?'390px':'100%';
        });
        dialog.addEventListener('close',()=>dialog.remove()); dialog.showModal();
    }
    function personalize() {
        const job = state.job;
        const controls = `${existingContent()}<div class="ctai-card"><div class="ctai-grid two"><label class="ctai-field">Imported Elementor content<select id="ctai-page"><option value="">Choose content</option>${state.data.pages.map(p=>`<option value="${p.id}" ${p.id === (job?.page_id || ctaiConfig.pageId) ? 'selected' : ''}>${esc(p.title || '(Untitled)')} · ${esc(p.type)} · ${esc(p.status)}</option>`).join('')}</select></label>${providerSelect('ctai-provider')}</div><div class="ctai-actions">${button('Scan saved content','scan')}${ctaiConfig.scope ? `<span class="ctai-pill">Selected element: ${esc(ctaiConfig.scope)}</span>` : '<span class="ctai-muted">Save Elementor edits before scanning.</span>'}</div></div>`;
        let html = lead('DEMO PERSONALIZER','Your website, in your words.','Scan an existing page, generate a proposal, then choose exactly what to change. Layout and style settings are preserved.') + controls;
        if (!state.data.pages.length) html += `<div class="ctai-empty"><h3>No Elementor content yet</h3><p>Import your theme demo using its existing importer, then refresh this page.</p></div>`;
        if (!job) return html;
        const count = Object.keys(job.proposed).length;
        const complete = job.fields.length === count;
        html += `<div class="ctai-section-title"><div><h2>${esc(job.page_title)}</h2><p>${job.kind === 'record' ? 'Post fields' : job.widgets + ' widgets scanned'} · ${job.fields.length} text fragments · ${count} generated</p></div><span class="ctai-pill">${esc(job.state)}</span></div>`;
        if (job.state !== 'review') {
            html += `<div class="ctai-card"><h3>${job.state === 'restored' ? 'Original content restored' : 'Changes saved'}</h3><p>Open the page to check line wrapping and responsive layout. Start a new scan for further changes.</p><div class="ctai-actions"><a class="ctai-btn secondary" href="${esc(job.preview_url)}" target="_blank" rel="noopener">Preview page ↗</a>${['applied','applying'].includes(job.state) ? button('Restore original content','restore','secondary') : ''}</div></div>`;
        } else if (job.fields.length) {
            html += `<div class="ctai-review-toolbar"><div><strong>${complete ? 'Ready for your review' : 'Generate your personalized content'}</strong><p>Business facts and selected text are sent to your chosen AI provider. API charges apply.</p></div>${!complete ? button(count ? 'Continue generation ✦' : 'Generate content ✦','generate') : ''}</div>`;
        }
        if (job.skipped.length) html += `<details class="ctai-note"><summary>${job.skipped.length} items need manual review</summary><ul>${job.skipped.map(s=>`<li>${esc(s)}</li>`).join('')}</ul></details>`;
        if (job.fields.length) html += `<div class="ctai-review-list">${job.fields.map(f=>{
            const exists = Object.hasOwn(job.proposed,f.id);
            return `<article class="ctai-review-card" data-field="${f.id}"><div class="ctai-review-label"><label><input type="checkbox" class="ctai-include" ${exists && job.state === 'review' ? 'checked' : 'disabled'}> ${esc(f.widget)} <span>/ ${esc(f.label)}</span></label><small>#${esc(f.element)}</small></div><div class="ctai-comparison"><div><small>ORIGINAL</small><p>${esc(f.before)}</p></div><div><small>YOUR CONTENT</small>${exists ? `<textarea aria-label="Proposed ${esc(f.label)}" class="ctai-proposal" rows="3" maxlength="${f.max_length}" ${job.state !== 'review' ? 'readonly' : ''}>${esc(job.proposed[f.id])}</textarea><small class="ctai-counter">${job.proposed[f.id].length} / ${f.max_length} characters</small>` : '<p class="ctai-placeholder">Ready to generate</p>'}</div></div></article>`;
        }).join('')}</div>`;
        if (count && job.state === 'review') html += `<div class="ctai-apply-bar"><div><strong>Apply only what you approve.</strong><p>Published pages update immediately. A recovery snapshot is saved first.</p></div><div class="ctai-actions">${button('Preview in layout','preview','secondary')}${button('Apply selected changes','apply')}</div></div>`;
        if (job.images.length && job.state === 'review') html += `<div class="ctai-section-title"><h2>Page images</h2><span>OPTIONAL</span></div><div class="ctai-grid three">${job.images.map(f=>`<div class="ctai-card"><img class="ctai-image-thumb" src="${esc(f.value.url)}" alt="Current page image" loading="lazy"><p>${esc(f.widget)} · #${esc(f.element)}</p>${button('Choose replacement','replace-image','secondary',`data-field-id="${f.id}"`)}<small class="ctai-muted">Applies one image and saves a recovery snapshot. Rescan before further edits.</small></div>`).join('')}</div>`;
        return html;
    }
    function studio(help = false) {
        return lead(help ? 'AI HELP' : 'CONTENT STUDIO', help ? 'A little help along the way.' : 'Find the right words.', help ? 'Ask about CaseThemes AI workflows. This assistant explains features; it does not change your website.' : 'Write, refine or translate with your preferred provider. Review the result before using it.') +
            `${help ? '' : `<div class="ctai-actions">${button('Edit existing content','nav-personalize','secondary')}</div>`}<div class="ctai-grid two"><form id="ctai-studio" class="ctai-card">${providerSelect('studio-provider')}${help ? '' : `<label class="ctai-field">Content type<select id="studio-post-type">${state.data.post_types.map(t=>`<option value="${esc(t.name)}">${esc(t.label)}</option>`).join('')}</select></label><label class="ctai-field">Task<select id="studio-mode"><option value="write">Write new content</option><option value="rewrite">Rewrite</option><option value="shorten">Shorten</option><option value="expand">Expand</option><option value="translate">Translate</option><option value="proofread">Proofread</option><option value="blog">Draft an article or service description</option></select></label>`}${field('studio-prompt',help ? 'Your question' : 'Instructions and source text','',true,help ? 'How do I personalize my imported demo?' : 'Describe what you want to write, or paste text to edit…')}<p class="ctai-muted">Your prompt${help ? '' : ' and business profile'} will be sent to the selected provider. API charges apply.</p><button class="ctai-btn primary" type="submit">${help ? 'Ask AI Help' : 'Generate text'} ✦</button></form><div class="ctai-card"><h3>${help ? 'Answer' : 'Your draft'}</h3><textarea id="studio-output" class="ctai-output" rows="16" placeholder="Your result will appear here.">${esc(state.output)}</textarea><div class="ctai-actions">${button('Copy text','copy','secondary')}</div>${help ? '' : `${field('blog-title','Content title (required)')} ${button('Save as draft','save-blog','secondary')}`}<p id="studio-result-link"></p></div></div>`;
    }
    function images() {
        return lead('IMAGE STUDIO','An image that tells your story.','Create an image, then choose where it belongs. Generated images are saved to your WordPress Media Library.') +
            `<div class="ctai-grid two"><form id="ctai-image" class="ctai-card">${providerSelect('image-provider','image')}${field('image-prompt','Describe your image','',true,'Subject, setting, lighting, colors and composition…')}<label class="ctai-field">Aspect ratio<select id="image-ratio"><option value="1:1">Square · 1:1</option><option value="3:2">Landscape · 3:2</option><option value="2:3">Portrait · 2:3</option></select></label><p class="ctai-muted">Your description is sent to the selected provider. One image per request. Generation may take up to two minutes and incurs API charges.</p><button class="ctai-btn primary" type="submit">Generate image ✦</button></form><div class="ctai-card ctai-image-result">${state.image ? `<img src="${esc(state.image.url)}" alt="Generated image"><h3>Saved to Media Library</h3><a class="ctai-btn secondary" href="${esc(state.image.edit_url)}" target="_blank" rel="noopener">Edit image details ↗</a><p>Use Personalize website → Page images, or the Elementor image picker, to insert this image.</p>` : '<div class="ctai-image-empty"><span>▧</span><h3>Room for your next idea</h3><p>Your generated image will appear here.</p></div>'}</div></div>`;
    }
    function history() {
        return lead('HISTORY & USAGE','Every change has a trail.','Resume a review or restore an applied change. Restore is blocked when later edits would be overwritten.') +
            `<div class="ctai-card"><h2>Recent reviews</h2>${state.data.history.length ? `<div class="ctai-table-wrap"><table class="ctai-table"><thead><tr><th>Page</th><th>Created</th><th>Status</th><th></th></tr></thead><tbody>${state.data.history.map(j=>`<tr><td>${esc(j.title)}</td><td>${esc(j.date)}</td><td><span class="ctai-pill">${esc(j.state)}</span></td><td>${button('Open review','open-job','secondary',`data-id="${j.id}"`)}</td></tr>`).join('')}</tbody></table></div>` : '<p>No reviews yet. Scan a page to begin.</p>'}</div>
            <div class="ctai-card"><h2>Recent successful AI requests</h2><p class="ctai-muted">Last 100 successful requests. Token counts are provider-reported; billing and failed requests must be checked in your provider account.</p>${state.data.usage.length ? `<div class="ctai-table-wrap"><table class="ctai-table"><thead><tr><th>Time (UTC)</th><th>Provider / model</th><th>Type</th><th>Tokens</th></tr></thead><tbody>${state.data.usage.map(u=>`<tr><td>${esc(u.time)}</td><td>${esc(u.provider)} / ${esc(u.model)}</td><td>${esc(u.type)}</td><td>${u.tokens || '—'}</td></tr>`).join('')}</tbody></table></div>` : '<p>No API requests recorded.</p>'}</div>`;
    }
    function settings() {
        const s = state.data.settings;
        return lead('PROVIDERS & SETTINGS','Your AI. Your choice.','Connect only the services you want to use. API keys stay on your server and are never sent to the browser.') +
            `<form id="ctai-settings"><div class="ctai-card"><div class="ctai-grid three">${providerSelect('default-text')}${providerSelect('default-image','image')}<label class="ctai-field">Website requests per hour<input id="hourly-limit" type="number" min="1" max="200" value="${s.hourly_limit}"></label></div><p class="ctai-muted">Content provider · image provider · website-wide limit (includes connection checks and failed attempts).</p></div><div class="ctai-grid two">${Object.entries(state.data.catalog).map(([id,p])=>{
                const config = s.providers[id];
                return `<section class="ctai-card ctai-provider" data-provider="${id}"><div class="ctai-section-title"><h2>${esc(p.name)}</h2><span class="ctai-pill ${config.configured ? 'connected' : ''}">${config.configured ? 'Key saved' : 'Not connected'}</span></div><label class="ctai-field">API key<input type="password" autocomplete="new-password" data-key placeholder="${config.configured ? 'Saved securely — leave blank to keep' : 'Paste your API key'}"></label>${field(id+'-text','Text model ID',config.text_model)}${p.image ? field(id+'-image','Image model ID',config.image_model) : '<p class="ctai-muted">Text generation provider</p>'}<div class="ctai-actions">${button('Test saved connection','test','secondary',`data-provider="${id}"`)}<a href="${esc(p.keys_url)}" target="_blank" rel="noopener">Get API key ↗</a></div><label class="ctai-check"><input type="checkbox" data-remove> Remove saved key</label><div id="models-${id}" class="ctai-muted"></div></section>`;
            }).join('')}</div><div class="ctai-note">Model availability depends on your provider account. Model IDs are editable; use a text model for content and a supported image model for images. Save changes before testing. Keys are encrypted using this WordPress installation’s salts; after moving a site or rotating salts, re-enter them. Access in this release is limited to administrators.</div><div class="ctai-actions"><button class="ctai-btn primary" type="submit">Save settings</button></div></form>`;
    }
    function render() {
        const views = {overview,personalize,profile,content:()=>studio(),images,help:()=>studio(true),history,settings};
        root.innerHTML = `<aside class="ctai-sidebar"><a class="ctai-brand" href="#overview" data-action="nav-overview"><img class="ctai-brand-logo" src="${esc(ctaiConfig.logo)}" alt="CaseThemes"><span>CaseThemes <b>AI</b><small>Built for your business</small></span></a><span class="ctai-nav-label">WORKSPACE</span><nav aria-label="CaseThemes AI">${Object.entries(nav).map(([id,label])=>`<button type="button" data-action="nav-${id}" class="${state.tab === id ? 'active' : ''}" ${state.tab === id ? 'aria-current="page"' : ''}><span>${icons[id]}</span>${label}</button>`).join('')}</nav><div class="ctai-sidebar-bottom">${ctaiConfig.themeDashboard ? `<a href="${esc(ctaiConfig.themeDashboard)}">← Theme dashboard</a>` : ''}<span class="ctai-status-dot"></span> Independent plugin<small>CaseThemes AI · ${esc(ctaiConfig.version)}</small><a href="https://casethemes.net/support/" target="_blank" rel="noopener">CaseThemes support ↗</a></div></aside><main class="ctai-main"><div class="ctai-topbar"><span>WORKSPACE <b>/ ${esc(nav[state.tab])}</b></span><span class="ctai-theme-badge">◈ ${esc(state.data.environment.theme)}</span></div><div id="ctai-notice" role="status" aria-live="polite" hidden></div><div id="ctai-progress" class="ctai-progress" hidden><span class="ctai-spinner"></span> Working… Please keep this workspace open. ${button('Stop after current request','stop','secondary')}</div><div class="ctai-content">${views[state.tab]()}</div><footer class="ctai-footer">Crafted by CaseThemes <span>Your design stays yours.</span></footer></main>`;
        if (state.busy) setBusy(true);
    }
    const val = id => root.querySelector('#'+id)?.value || '';
    async function refresh() { state.data = await api('bootstrap'); }
    function notifyEditor() {
        if (ctaiConfig.embedded && window.parent !== window) window.parent.postMessage({type:'ctai-page-updated'}, window.location.origin);
    }
    root.addEventListener('click', event => {
        const el = event.target.closest('[data-action]'); if (!el) return;
        event.preventDefault(); const action = el.dataset.action;
        if (action === 'stop') { state.stop = true; notice('Will stop after the current request. Completed results remain in History.'); return; }
        if (state.busy) return;
        if (action.startsWith('nav-')) {
            task(async()=>{ state.tab = action.slice(4); if (state.tab === 'history') await refresh(); render(); }); return;
        }
        task(async()=>{
            if (['find-entries','entries-prev','entries-next'].includes(action)) {
                if(action==='find-entries'){state.entryType=val('entry-type');state.entrySearch=val('entry-search');state.entryPage=1;}
                else state.entryPage += action==='entries-next'?1:-1;
                const result=await api('entries?type='+encodeURIComponent(state.entryType)+'&search='+encodeURIComponent(state.entrySearch)+'&page='+state.entryPage);
                state.entries=result.items;state.entryPages=result.pages;render();
                if(!result.items.length)notice('No matching content found.');
            }
            if (action === 'scan-record' || action === 'scan-layout') {
                state.job=await api('scan',{page_id:Number(el.dataset.id),kind:action==='scan-record'?'record':'elementor'});render();
                notice('Review created. Generate proposals before previewing or applying.');
            }
            if (action === 'preview') { previewDialog(await api('preview',{id:state.job.id,changes:selectedChanges()})); }
            if (action === 'scan') {
                if (!val('ctai-page')) throw new Error('Choose an imported Elementor page.');
                state.job = await api('scan',{page_id:Number(val('ctai-page')),scope:ctaiConfig.scope}); render();
                notice('Scan complete. Review unsupported items before generating.');
            }
            if (action === 'generate') {
                const provider = val('ctai-provider'); state.stop = false;
                do {
                    state.job = await api('generate',{id:state.job.id,provider}); render();
                    root.querySelector('#ctai-provider').value = provider;
                    notice(`${Object.keys(state.job.proposed).length} of ${state.job.fields.length} text fragments generated.`);
                } while (!state.stop && Object.keys(state.job.proposed).length < state.job.fields.length);
            }
            if (action === 'apply') {
                const changes = selectedChanges();
                state.job = await api('apply',{id:state.job.id,changes}); await refresh(); render(); notice('Selected changes saved. Check your page on desktop and mobile.'); notifyEditor();
            }
            if (action === 'restore') { state.job = await api('restore',{id:state.job.id}); await refresh(); render(); notice('Original content restored.'); notifyEditor(); }
            if (action === 'open-job') { state.job = await api('job?id='+encodeURIComponent(el.dataset.id)); state.tab='personalize'; render(); }
            if (action === 'test') {
                const result = await api('test',{provider:el.dataset.provider}); notice(result.message);
                const models = root.querySelector('#models-'+el.dataset.provider);
                models.textContent = result.models.length ? 'Available model IDs: '+result.models.join(', ') : 'The key is accepted; verify the configured model when generating.';
            }
            if (action === 'copy') { await navigator.clipboard.writeText(val('studio-output')); notice('Text copied.'); }
            if (action === 'save-blog') {
                const result = await api('draft',{post_type:val('studio-post-type'),title:val('blog-title'),text:val('studio-output')});
                root.querySelector('#studio-result-link').innerHTML = `<a href="${esc(result.edit_url)}" target="_blank" rel="noopener">Open saved draft ↗</a>`; notice('Content draft saved.');
            }
            if (action === 'replace-image') {
                // Media picker selection is followed by an explicit apply button, never an automatic replacement.
                const frame = wp.media({title:'Choose a replacement image',multiple:false,library:{type:'image'},button:{text:'Select image'}});
                const fieldId = el.dataset.fieldId;
                frame.on('select',()=>{
                    const item = frame.state().get('selection').first().toJSON();
                    const card = el.closest('.ctai-card');
                    let preview = card.querySelector('.ctai-replace-confirm'); if (!preview) { preview=document.createElement('div'); preview.className='ctai-replace-confirm'; card.append(preview); }
                    preview.innerHTML=`<p>Selected: ${esc(item.title)}</p>${button('Apply this image','confirm-image','primary',`data-field-id="${fieldId}" data-attachment="${item.id}"`)}`;
                }); frame.open();
            }
            if (action === 'confirm-image') {
                state.job = await api('replace-image',{id:state.job.id,field_id:el.dataset.fieldId,attachment_id:Number(el.dataset.attachment)}); await refresh(); render(); notice('Image replaced. Original image data can be restored from this review.'); notifyEditor();
            }
        });
    });
    root.addEventListener('input',event=>{
        if (event.target.matches('.ctai-proposal')) event.target.parentElement.querySelector('.ctai-counter').textContent=`${event.target.value.length} / ${event.target.maxLength} characters`;
        if (event.target.id === 'studio-output') state.output=event.target.value;
    });
    root.addEventListener('submit',event=>{
        event.preventDefault(); const id=event.target.id;
        task(async()=>{
            if (id === 'ctai-profile') {
                const profile={}; Object.keys(state.data.settings.profile).forEach(key=>profile[key]=val('profile-'+key));
                if (!profile.name || !profile.industry) throw new Error('Business name and industry are required.');
                state.data.settings=await api('settings',{profile}); notice('Business profile saved.');
            }
            if (id === 'ctai-settings') {
                const providers={}; root.querySelectorAll('.ctai-provider').forEach(card=>{
                    const key=card.dataset.provider; providers[key]={key:card.querySelector('[data-key]').value,remove_key:card.querySelector('[data-remove]').checked,text_model:val(key+'-text'),image_model:val(key+'-image')};
                });
                state.data.settings=await api('settings',{provider:val('default-text'),image_provider:val('default-image'),hourly_limit:Number(val('hourly-limit')),providers}); render(); notice('Settings saved securely.');
            }
            if (id === 'ctai-studio') {
                const result=await api('studio',{provider:val('studio-provider'),mode:state.tab==='help'?'help':val('studio-mode'),prompt:val('studio-prompt'),post_type:val('studio-post-type') || 'post'});
                state.output=result.text; root.querySelector('#studio-output').value=result.text; notice('Result ready. Review before using it.');
            }
            if (id === 'ctai-image') {
                state.image=await api('image',{provider:val('image-provider'),prompt:val('image-prompt'),ratio:val('image-ratio')}); render(); notice('Image saved to Media Library.');
            }
        });
    });
    refresh().then(render).catch(error=>{root.innerHTML=`<div class="ctai-card"><h2>CaseThemes AI could not load</h2><p>${esc(error.message)}</p><p>Refresh the page and confirm you are signed in as an administrator.</p></div>`;});
})();
