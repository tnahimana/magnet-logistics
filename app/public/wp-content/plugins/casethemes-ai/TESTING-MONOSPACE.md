# Monospace compatibility and demo-install audit — 2026-10-24

## Final site state

- themecheck.local was reset with WP Reset 2.08 and now runs MonoSpace 10.0.0.
- Active: Case Addons 1.3.4, Elementor 4.3.5, Redux 4.5.16, Contact Form 7 6.2.3, CaseThemes AI 0.2.0 and WP Reset.
- Official package downloaded with Pxl_Download_Demo. The existing importer ran in sequence: start, media, content, theme options, widgets, settings, finish. No importer/theme source was edited.
- 18 published pages; home is Home 1 (ID 36); primary menu assigned; Elementor kit ID 7. All 163 attachment originals exist.
- Existing bundled uploads were retained by WP Reset. Image recropping was disabled; the bundled attachment archive was used.
- Desktop and 390px mobile homepage rendered. No completed image elements had broken sources; no horizontal overflow was measured at 390px. This is not an exhaustive visual audit of all pages/effects.
- All 722 tracked Monospace/Case Addons/Bravis Addons files retained their hashes through reset, import and tests.

## Reset failure and recovery

The first WP Reset invocation loaded Elementor. During wp_install, an Elementor kit/page-settings callback threw `Invalid post`, interrupting database recreation. The preexisting just-created WP Reset snapshot was used to recover the interrupted operation, and WP Reset then completed with other plugins and the theme not loaded. Administrator credentials were preserved; browser sessions were logged out. No extra backup was created after the user's instruction to skip backups.

## AI checks on the imported demo

- 74 integration assertions passed using mocked provider HTTP responses, with no paid API requests.
- A draft copy of real imported Home 1 was used for generation/apply/restore, stale-write protection, image replacement/restore and unchanged-source checks. Fixtures were deleted.
- Home 1 after safe `pxl_*` control discovery and condition evaluation: 71 widgets, 132 editable text fragments and 11 direct images.
- Eligible public Elementor content: 33 documents, 744 widget instances, 1,240 text fragments and 99 direct images. Internal templates are deliberately outside the selectable post-type list; the demo package contains 56 Elementor documents including templates.
- Heading, text editor, button, direct image and accordion layout 1 work with current mappings.
- Monospace List, Accordion layouts, Marquee, Box, Image Text, List Box, Pricing, Testimonials and Counter now use registered Elementor content-control metadata when active settings contain editable text.
- Query widgets need source-post workflows; linked templates need an explicit separate review rather than blind recursive edits. Controls with complex Elementor visibility conditions remain excluded until an explicit adapter is available.
- The full authenticated admin preview/editor workflow has not been rechecked after reset because the browser session requires the user to log in again. Server-side preview preparation and source-preservation assertions passed; these do not substitute for a Monospace iframe visual test.

## Installation improvements identified (not applied)

1. Reset while Elementor is not loaded, or guard the conflicting Elementor callback in a separately scoped reset integration. Do not mix this into content-generation code.
2. Wait for `pxlart_import_start` before starting media/content. Monospace admin.js currently sends the start request without awaiting it, allowing overlap with table truncation.
3. Advance stages only after validated success. `ajaxRun` currently invokes the next callback from `complete`, which also runs on HTTP failures. Use structured results, stop on errors, and expose retry/resume by stage.
4. Validate extraction results and required files before reporting the package ready. Downloader extract currently does not inspect the unzip result; cached-package detection checks attachment.zip alone.
5. Finish with checks for homepage, menus, active kit and missing attachment files. Distinguish PHP notices from actual import failures. Existing PHP 8.4 deprecations were observed in Elementor and the legacy XML parser.

These are confirmed code paths or observed failures, not claims that every issue occurred during this successful sequential import. The CLI sequence bypasses the browser's ordering race, so the browser wizard itself is not certified by this run.

## Follow-up URL verification

A real post-import issue was found: `/service/brand-strategy/` returned a server 404 even though the published service existed. `.htaccess` contained an empty WordPress block after reset, while the imported settings restored `/%postname%/`. The Local backend was verified as Apache behind its nginx proxy with mod_rewrite and AllowOverride enabled. Standard WordPress hard rewrite generation restored the rules; the service URL then returned HTTP 200 and rendered Brand Strategy correctly. This changed only the site's generated WordPress rewrite configuration, not theme/addon source. Add a real pretty-URL HTTP check and rewrite regeneration to the install checklist.
