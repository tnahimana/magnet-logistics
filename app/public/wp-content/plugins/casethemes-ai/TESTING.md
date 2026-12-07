# CaseThemes AI 0.3.0 verification

Validated on themecheck.local with imported Proactive and Monospace demos and Elementor 4.3.5, using Local PHP 8.4.

- 81 integration assertions passed on the final imported Monospace demo. All AI HTTP responses were intercepted in-process; no paid calls were made.
- Existing custom post type discovery, draft creation, native field scan/generation/selective apply/exact restore, stale-source rejection, HTML/block preservation and exclusions covered.
- Empty excerpts are eligible for generation; Elementor bodies are excluded from native-field changes.
- PHP syntax checks on all plugin PHP files and Node syntax check on admin.js passed.
- Browser: Elementor private preview rendered six mocked text replacements; Original rendered none of those replacements; mobile iframe width was 390px.
- Browser: native post preview rendered the generated title/body. Apply succeeded, then Restore succeeded. Database verification confirmed the original fields were restored byte-for-byte.
- Browser preview did not modify its source Elementor draft. Test drafts and their reviews were removed by exact ID and title checks.
- Unauthenticated preview request returned HTTP 403.
- Existing Elementor PHP 8.4 nullable-parameter deprecation was observed; this plugin does not modify Elementor.
- Monospace Home 1 exposes 132 editable fragments and 11 direct images across 71 widgets. Across 33 selectable Elementor documents, 1,240 text fragments and 99 images were detected after conditions and technical-field exclusions.
- Monospace-specific assertions verify Heading, Marquee, Box, List and Testimonial discovery while excluding CSS IDs/classes, animation delay, parallax and other technical controls.
- Demo installation, desktop/mobile frontend checks and representative pretty URLs were verified separately in TESTING-MONOSPACE.md.

Limits: live provider acceptance/billing remains untested without customer API keys. The authenticated Monospace admin preview needs a browser acceptance pass after the reset login is restored. Preview uses standard WordPress and Elementor render filters, so custom renderers need separate verification. Bravis live-theme compatibility, archive-card previews and full site-wide batch processing are not claimed by these checks.
