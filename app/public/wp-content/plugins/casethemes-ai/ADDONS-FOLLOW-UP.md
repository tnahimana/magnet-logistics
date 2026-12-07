# Separate follow-up task: Case/Bravis Addons importer

This file records importer work intentionally kept outside the CaseThemes AI task. Do not solve these items by coupling AI code to the importer.

- WP Reset 2.08 can be interrupted by an active Elementor kit callback during database recreation (`Invalid post`). Reproduce and define a reset-safe integration before changing either addon.
- Await `pxlart_import_start` before media/content. The current Monospace admin script starts it without waiting.
- Continue only after a validated successful response. The current importer advances from jQuery `complete`, including failed requests.
- Validate unzip results and all required package files. Do not accept `attachment.zip` alone as proof of a complete cached package.
- Return structured stage results and support retry/resume without repeating destructive initialization.
- Finish with homepage, menu, Elementor kit, attachment-file and pretty-URL checks. Regenerate WordPress rewrite rules when required and verify a real child URL over HTTP.
- Remove PHP 8.4 deprecations in the legacy XML parser where compatible.

Per repository policy, any applicable Case Addons fix must be inspected and mirrored in Bravis Addons while preserving their prefixes, names, endpoints and functional differences. This task needs its own tests and version/changelog update.
