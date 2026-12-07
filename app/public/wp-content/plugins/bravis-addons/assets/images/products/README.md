# Dashboard products

Edit `inc/admin/dashboard-products.php` to manage this section.

- `enabled`: set false to hide the entire section.
- Banner: change eyebrow, title, description, button_label and button_url.
- `products`: each array is one card; reorder, add or remove cards as needed.
- Product fields: title, description, badge (optional), image, url, button_label.
- Put JPG, PNG or WebP images in this folder; set image to the filename, e.g. `my-theme.webp`.
- Recommended image size: 800 x 500 px, compressed for the web. Cropping is top aligned.
- Empty/missing image shows a local CSS placeholder. Empty URL hides the card button.
- Replace sample content before distributing. Only use sales/discount claims you can verify.
- Maintain the same content/assets in case-addons and bravis-addons, then release both plugins.
- Content changes reach customers after a plugin update. There is no remote feed or API request.
- Collapse preference is stored per user in the current browser; it is not synced across devices.

Membership: edit the `membership` block in the same config; set its enabled field to false to hide only this banner. No prices or plan limits are hardcoded.
