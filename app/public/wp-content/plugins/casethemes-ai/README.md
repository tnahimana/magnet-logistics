# CaseThemes AI — 1.0.0

An independent WordPress plugin for personalizing an **already imported** Elementor demo. No theme, Case Addons, Bravis Addons, importer or Elementor source file is patched. Brand colors follow casethemes.net; the supplied CaseThemes logo is bundled locally.

## Start

1. Import your demo using the theme's existing importer.
2. Activate CaseThemes AI. Open **Proactive → CaseThemes AI** (or the CaseThemes AI tab on the theme dashboard). Other compatible `pxlart` dashboards receive the same submenu. Without that dashboard, a standalone menu is used.
3. Open Settings, enter your own API key, choose text/image provider and model IDs, then save. Test the saved connection. API usage is billed by your provider, not by this plugin.
4. Save a Business Profile with a name, industry, language and verified facts.
5. Save any open Elementor edits. Choose a page in Personalize website and scan its saved content.
6. Generate proposals, review unsupported items and factual claims, edit individual results, select changes and Apply. Applying to a published page updates it immediately.
7. Inspect the page on desktop and mobile. Restore from History if necessary. Restore intentionally refuses to overwrite subsequent edits.

## Implemented in this first release

- Brand-styled dashboard, supplied logo, theme submenu and dashboard tab link, automatic standalone fallback.
- Administrator-only settings, AES-256-GCM encrypted server-side API keys, editable model IDs and connection/model listing.
- Text adapters: OpenAI Responses, Google Gemini generateContent, Anthropic Messages, DeepSeek chat completions, xAI Responses.
- Image adapters: OpenAI GPT Image-compatible image generations, Gemini image-capable generateContent, xAI image generations. One raster image per request, validated before insertion into Media Library.
- Business Profile, page/element scan, six-fragment generation batches, pause/resume through History, editable comparison and selective apply.
- Exact content patching with preservation of IDs, settings, empty JSON objects, markup, shortcode attributes and repeater structure.
- Recovery snapshots, atomic comparison against original Elementor JSON and conflicts detected when page settings, theme or plugin configuration changes.
- Image selection/replacement through Media Library with a separate explicit Apply action and recovery snapshot.
- Elementor launch controls on supported widgets/sections/containers and a page-level button. Opens the AI workspace in a modal; unsaved editor changes must be saved first. After applying, the editor reloads to avoid overwriting new data with its stale state.
- Content Studio (write/rewrite/shorten/expand/translate/proofread/blog), copy result and save a WordPress draft.
- AI Help for documented **plugin workflows only**, without automatic site actions or claims of access to theme documentation.
- Website-wide hourly request cap, one provider request at a time, no automatic paid-request retry or provider failover. Recent success usage records do not contain prompts or keys.

## Supported content

Elementor: Heading, Text Editor, Button, Image, Icon Box, Image Box, Accordion, Toggle, Icon List.

Case/Bravis `pxl` widgets: Heading, Text Editor, Button, Image, Icon Box, Accordion, List, Text Marquee. Mapping is owned by this plugin. Registered controls are checked before extracting text fields.

Only direct content of `page` documents is changed in this version. Unknown widgets, dynamic tags, shortcode attributes, shared template references, query-driven posts, Slider Revolution, theme options, headers/footers, custom post types and hardcoded PHP content are **not automatically rewritten**. They are reported for manual review where encountered. A content-length budget helps fit the existing design but is not a guarantee of identical line wrapping.

## Data and security

- Only administrators can use this initial release. REST requests require capability checks and a WordPress nonce; reviews are restricted to their creator and editable target pages.
- Keys live in the non-autoloaded `ctai_settings` option as authenticated ciphertext. Encryption derives from WordPress salts and site ID. Moving the database or rotating salts requires re-entering keys. This protects a database-only disclosure, not a fully compromised server.
- Proposals and original/applied snapshots are private `ctai_change` records. They contain page content. They are not public, not REST-exposed and not exportable through the CPT export flag. They remain until explicitly removed; uninstall does not silently erase recovery data.
- Only the chosen profile and text batch are transmitted on generation. AI Help sends the question, not the business profile. Image generation sends the entered description. No telemetry or CaseThemes proxy is used.
- Provider hosts are fixed, redirects are disabled, TLS verification remains enabled. Provider error bodies and credentials are never returned to the UI.
- Generated raster attachments remain after deactivation. Existing saved pages continue to render with the theme and Elementor.
- Snapshots and settings are WordPress database data. Generated images are WordPress uploads. All implementation source lives inside this plugin directory.

## Known operational limits

- Text requests have a 60-second server timeout; images 120 seconds. A host with shorter gateway/PHP timeouts can fail earlier. Do not automatically resend an uncertain paid request. Durable background workers and provider-side job reconciliation are planned, not implemented.
- A paused text job resumes completed batches from History. A request whose response was lost before persistence may need a manual retry after checking provider usage.
- The listed model IDs are editable starting points, not an availability guarantee. A model-list connection test verifies authentication, not permission for every generation model. Different image model families (e.g. Imagen vs Gemini, legacy DALL-E vs GPT Image) require their own adapters.
- Browser reload or switching tabs discards unsaved form/review edits; generated proposals remain saved. Keep the workspace open during generation.
- English admin interface in this development release. Generated content language is configurable. Full UI localization, role configuration, pagination beyond the first 200 pages, retention controls and site-wide multi-page processing are follow-up work.
- Frontend public chatbot/generators, audio/video/music, monetized memberships, theme-documentation retrieval and automatic admin actions are roadmap features, not included or advertised as working in this release.
- Case/Bravis use overlapping global classes and constants: never activate both addons together. Bravis live-theme testing remains separate from the Proactive/Case validation.

## Developer verification

Run `wp eval-file wp-content/plugins/casethemes-ai/tests/integration.php` on a disposable/local WordPress site with Proactive demo data and this plugin active. It creates a draft clone, intercepts HTTP in-process (no real paid requests), tests adapters, security, patching, apply/restore and conflicts, then deletes its own fixtures and restores pre-test settings/usage.

PHP lint and JavaScript syntax checks are also required. A live provider acceptance test still requires the customer's configured key and billing access. Never report mocked responses as successful live AI generation.

### Post types
Content Studio discovers public post types that expose an admin UI and support the WordPress editor, subject to the current user's creation capabilities. Choose the content type before generating and saving a draft. Posts, pages and compatible service/portfolio types are supported. Internal records, attachments, private template types and types without an editor are excluded. Saving creates a new draft; it does not change existing entries, taxonomy terms, custom fields or Elementor layout. Existing Elementor documents in supported types can use the reviewed personalization workflow. The legacy `blog` endpoint remains compatible; new clients use `draft`.

## 0.2.0 — existing content and private layout preview

- Personalize website → Edit existing posts, services & portfolio: filter by type, search and page through existing content. Review post fields scans title, excerpt and supported body text; an empty excerpt can be generated. Review layout uses the Elementor scanner.
- Existing post edits use text fragments, preserving HTML and supported static block markup. Synced/dynamic/custom blocks are skipped; Elementor bodies are never overwritten by the native post-field workflow. Taxonomies, custom fields, status and slug are not part of the change set.
- Generated fragments can be edited, selected and compared before applying. History supports exact restore with conflict checks. Saves use an atomic original-value comparison and WordPress post-save hooks.
- Preview in layout renders the checked proposals through the active theme in an authenticated iframe. Switch Original/Proposed and Desktop/Mobile. Source posts are not changed. Preview links require the review owner's administrator session, a valid nonce and an unchanged source; applied/restored reviews invalidate previews. Elementor's shared HTML cache is disabled for this request. No preview clone is created.
- The preview represents the singular page, not every archive/card that may display its title/excerpt. Custom theme renderers that bypass standard WordPress/Elementor filters need separate adapters. Header/footer templates and dynamic query widgets are not rewritten. Preview again after editing selected fields; the preview is a saved comparison, not live typing.
- No live provider billing test has been performed; integration tests mock responses.

## 0.3.0 — CaseThemes widget discovery and Monospace

- CaseThemes `pxl_*` widgets can expose plain text, textarea, WYSIWYG and repeater text controls through Elementor metadata. Reviewed mappings remain in place; safe discovered fields extend coverage across themes without editing theme or addon source.
- Technical controls, URLs, numeric controls, selectors, styles, dynamic fields and controls with unsupported complex visibility rules are excluded. Simple Elementor conditions are evaluated so inactive layout fields are not proposed.
- On the imported Monospace Home 1, coverage increased from 42 to 132 text fragments. Across 33 selectable public Elementor documents it increased from 497 to 1,240 fragments after active layout conditions were evaluated. Marquee, Box, List, List Box, Pricing, Testimonial, Counter and Image Text content are covered where their active settings contain editable text.
- Query widgets still point to source posts and are intentionally handled through the existing Posts/Services/Portfolio workflow. Template selectors, contact forms, icons, effects and widgets without active text remain untouched.

## 1.0.0 — distribution release

- Consolidates the existing 0.3.0 feature set under release version 1.0.0.
- Distribution ZIP: `casethemes-ai.zip`.
- Installation source for Case/Bravis Addons: `https://api.casethemes.net/plugins/casethemes-ai.zip`.
- See `change_log.txt` for release notes. Historical verification results remain labeled with the version originally tested.
