# Paired maintenance verification — 2026-10-25

Scope: installed Case Addons and Bravis Addons source directories, version 1.3.5. The 1.3.5 changelogs include the paired maintenance changes; versioned 1.3.5 ZIP archives were rebuilt and checked against source.

Shared updates: Table Control and its assets; tab repeaters; opt-in popup menu metadata/editor/walker; Slick and opt-in Swiper 11; bundled SCSS 1.12.0; legacy and current icon data filenames. Case admin CSS now uses the plugin version for cache invalidation.

Importer updates in both plugins: explicit JSON success required; empty/zero/malformed responses stop the sequence; progress output is buffered, with legacy error messages preserved as failures; failed media extraction stops; malformed widget/settings JSON stops; optional settings file must be readable.

Verification:
- PHP 8.4 syntax: all 98 PHP files in each plugin passed.
- Node syntax: import reliability, Table Control and iconpicker scripts passed in both plugins.
- 12 response validation checks per plugin passed (including false success, login HTML, empty and malformed responses).
- 5 isolated importer checks per plugin passed: invalid settings, invalid widgets, extraction failure, clean JSON output and legacy error output.
- SCSS compilation of variables, mixins and nested selectors passed for both plugins.
- Table Control type/assets and tab repeater field registration passed with Elementor API stubs.
- Shared feature files, SCSS tree and bundled AI archive match between plugins.

Intentional differences preserved: names/update endpoints; remote Case template library versus local Bravis template library; Case event-specific demo transformations; existing template-list filtering; Bravis one-page menu option visibility. These require theme context and must not be overwritten mechanically.

Limits: isolated regression tests and syntax checks, not a complete live browser/demo import acceptance test. No site reset or database import was performed. AI plugin source was not changed.

Distribution update: AI installer source is https://api.bravisthemes.com/plugins/casethemes-ai.zip, version 1.0.0. Addons remain 1.3.5. Bundled AI ZIP retained at 1.0.0; the registered installer now uses the remote source. Remote installation awaits server upload.

## Merlin download fix — 2026-10-26

- Root cause in source: download AJAX requires pxl_demo_import nonce, but the nonce prefilter was only enqueued on the normal Import Demo screen. Merlin renders its own document and omitted this script. Its legacy download callback had no failure cleanup.
- Fix: enqueue on admin_print_scripts when Merlin and the theme admin script are present; retain normal import screen support. Require valid stat responses before the legacy callback, always remove the download loader, and show a retry/reload message on HTTP or parse errors.
- Verification: 16 JavaScript nonce/download regression checks per plugin; PHP hook/page-scoping/nonce checks for both; changed PHP and JavaScript syntax checks passed. Nonce authorization remains enabled.

### Final wizard and manual upload verification

- Live Proactive wizard in the existing Firefox session: after reload and Import Demo click, download completed and the component-selection popup appeared. The database import button was not pressed.
- Real bundled WordPress jQuery in a temporary browser fixture: 22 checks passed for each addon, including successful download conversion, nonce in GET and multipart requests, HTTP 403/500 and malformed responses, manual URL, missing/oversized file, upload errors, duplicate-upload prevention, success transition and popup close. AJAX responses were simulated in this fixture.
- PHP with temporary real ZIP files and WordPress function stubs: 7 upload/extraction checks passed per addon, covering missing file, invalid demo identifier, oversized file, corrupt ZIP, incomplete package, successful nested archive extraction and exclusion of PHP files.
- Theme files were only read. All production changes are confined to Case Addons and Bravis Addons; both remain version 1.3.5. Versioned ZIP distributions were rebuilt and compared byte-for-byte to source contents.
- Full manual upload through the live WordPress HTTP endpoint and a complete database import were not performed.

## Completed wizard redirect — 2026-10-26

The theme stops registering pxlart-setup once pxl_import_demo_id is saved. Reloading that URL after import therefore caused the WordPress access-denied page. The addon now navigates to wp-admin after confirmed import completion and redirects stale setup GET requests for authorized administrators after import. AJAX, POST, other admin pages, incomplete imports and unauthorized users are unaffected. No theme files changed.

Verification: six isolated PHP redirect scenarios per addon, JavaScript success/failure navigation checks, changed PHP/JS syntax checks. Version remains 1.3.5.

## Legacy Maiko popup and checkbox compatibility — 2026-10-30

- Maiko uses #pxl-popup, #pxl-progress-popup and #pxl-loader templates. The addon capture handler previously stopped the theme import handler but read only .pxl-demo-content, yielding no selected components. Both addons now support both markup generations, including close and manual-upload transitions.
- WordPress renders white checkbox ticks, but the standalone Merlin document omits --wp-admin-theme-color. Add a scoped checked-background fallback for Skip existing posts and Crop image controls; load it before admin_print_styles output.
- Live Firefox / Maiko: checkbox state toggles; both checked controls compute rgb(34, 113, 177). With AJAX temporarily stubbed, Import Demo renders the legacy progress template and requests import_start followed by import_media, with demo=maiko, skip_posts=yes, content=1 and media=1. A simulated failure displays the error and retry control. No real import/start request or destructive database operation was sent. Reload clears the temporary browser stub.
- PHP syntax and JavaScript syntax pass for both addons. Shared JS/CSS files match byte-for-byte. Bravis source compatibility was checked; a live Bravis theme import and full demo import were not performed. Theme files remain unchanged; distribution ZIPs were not rebuilt.

## Legacy SCSS memory reduction — 2026-10-30

Maiko development SCSS compilation is enabled by THEME_DEV_MODE_SCSS in the local wp-config.php. Deep widget submenu selector lists expand to thousands of selectors; the legacy compiler copied ancestor arrays repeatedly and retained unused selectors on empty blocks. The full Maiko compile alone previously peaked at 255,229,952 bytes (about 243 MiB), exhausting a 256 MiB WordPress request after other plugins loaded.

Both addons now cache selector expansions within immutable environments, share unchanged parent parts using PHP copy-on-write, and discard selectors on empty output blocks. No theme or PHP memory-limit configuration was edited.

Validation: PHP 8.4 syntax passes; ten before/after CSS hash comparisons per addon cover nested selectors, multiple parent references, siblings, late/chained extends, placeholders, empty blocks, media queries, mixin content, loops and root directives. Full Maiko compilation succeeds at a 128 MiB CLI limit with a 121,012,224-byte peak (about 115 MiB), producing the same 3,872,521-byte CSS and SHA-256 d23f183a5326b28abbf53d1939aebd30cb7a0cb48d7eeecf53738275bb5d0842. The user confirmed the site runs again and is resetting it to retest setup. No site reset or database operation was performed by Codex; live Firefox checks stopped to avoid interfering with the user. Distribution ZIPs were not rebuilt.

## Wizard completion screen restored — 2026-10-30

Supersedes the earlier redirect-to-wp-admin behavior. Wizard imports now navigate to admin.php?page=pxlart-setup&step=ready only after confirmed finish success. Standalone imports navigate to the theme dashboard (page=pxlart). Completed setup GET requests for other steps redirect to ready. For an authorized administrator with a finished demo import, the ready request temporarily filters Merlin's completed option to false before theme initialization so the theme can register and render its final screen again; persisted setup state is not cleared. AJAX, POST, unauthorized users, incomplete imports and unrelated pages do not receive the override.

Both addons pass PHP syntax and 11 isolated routing/page-access/configuration checks each. Live Firefox Maiko test on the user-reset site: all six import components selected, Skip existing posts off, Crop image on; real import progressed through 100% and navigated to the wizard ready screen displaying “All done. Have fun!” and “View your website”. The user was interacting with Firefox during the reload check, so no claim is made of an independently completed live reload test. No additional reset was performed. Bravis received equivalent source changes and isolated checks; a full live Bravis import was not run. Theme files were not edited.

## Wizard Extras destinations — 2026-10-30

Both addons override the final wizard screen's Help center destination to https://casethemes.net/support/ and its second support link to https://support.casethemes.net/, labeled Submit a Ticket. The changes are scoped to the admin pxlart-setup ready request, using the existing pxl_server_info and gettext filters, without theme edits. Other dashboard destinations remain unchanged. Both modified PHP files pass syntax checks.
