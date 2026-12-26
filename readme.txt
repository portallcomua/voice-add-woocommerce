=== Voice ADD for WooCommerce ===
Contributors: portallcomua
Tags: woocommerce, voice, products, csv, microphone
Requires at least: 5.8
Requires PHP: 7.4
Stable tag: 3.5.10
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Create WooCommerce products by voice, photos, attributes, variations and chunked CSV import/export.

== Description ==

Voice ADD for WooCommerce helps store managers create and update WooCommerce products without filling every field manually.

Features:

* Create products by speaking product details into the browser microphone.
* Use voice field markers for product name, price, sale price, SKU, stock, weight, categories, tags and description.
* Add product photos from a camera or device gallery.
* Create product attributes and variable products with variations.
* Chunked CSV import and export without hard row or file-size limits, with live progress bar and stop control.
* Pre-import CSV column analyzer with automatic and manual column mapping saved in the browser.
* Add new products or update existing products by ID or SKU, including assigning the product author (User column) independently from book/custom author attributes.
* Automatic Ukrainian (`uk`) and English (all other WordPress locales) interface with manual override in Settings.
* Assign access to selected WordPress user roles.

The free version does not impose a product creation quota or disable features after a trial.
WooCommerce must be installed and active.

== Installation ==

1. Install and activate WooCommerce.
2. Upload the `voice-add-woocommerce` folder to the `/wp-content/plugins/` directory, or install the ZIP through Plugins > Add New Plugin > Upload Plugin.
3. Activate **Voice ADD for WooCommerce**.
4. Open **Voice ADD WC** in the WordPress dashboard.
5. Allow microphone and camera access when your browser asks.
6. Select the product fields, dictate the values, add photos if needed, or use the batch CSV import/export section.
7. Open **Voice ADD WC > Settings** to choose the interface language, product status and permitted user roles.

For voice recognition, use a browser that supports the Web Speech API (for example, a current version of Google Chrome) and serve the website over HTTPS.

== Frequently Asked Questions ==

= Does it work without WooCommerce? =
No. WooCommerce must be installed and active.

= Is there a product limit in the free version? =
No. The WordPress.org version does not impose a product creation quota.

= Does the plugin send product data to UAServer? =
No. The plugin does not send product data, store details, usage statistics or personal data to UAServer.

= Does voice recognition send audio to the plugin developer? =
No. Voice recognition is provided by the browser and its configured speech recognition provider. Audio processing and privacy practices depend on the browser/provider. The plugin itself does not upload microphone recordings to UAServer.

= Can I import large CSV files and map custom column headers? =
Yes. The CSV tool parses UTF-8 and Windows-1251 files in the browser, detects `;` or `,` delimiters, lets you map CSV columns to WooCommerce fields (including ID, SKU and User), and processes rows in adaptive batches with a live progress bar.

= How can I contact support? =
Email: support@uaserver.pp.ua

== Screenshots ==

1. Voice product creation workspace with camera/gallery photos, attribute beacons and dictation controls.
2. Chunked CSV import/export panel with interactive column analyzer, ID/SKU update modes and live progress bar.
3. Plugin settings for product status, language (`uk` or English for all other locales) and permitted user roles.

== External services ==

The plugin makes no background requests to developer, licensing or payment servers. External destinations are used only after explicit user actions: browser speech recognition, image URLs supplied in a CSV import, or clicking the optional developer links in the plugin administration footer.

Browser speech recognition:
* What it is: The browser's built-in Web Speech API or equivalent speech recognition implementation.
* When it runs: Only after a user presses the Dictate button and grants microphone permission.
* Data sent: Audio may be processed by the browser vendor or its configured speech recognition provider. In Google Chrome, speech recognition may use Google's service. The plugin receives the resulting transcript, not the audio recording.
* Provider policies: Google Privacy Policy: https://policies.google.com/privacy. Web Speech API information: https://developer.mozilla.org/en-US/docs/Web/API/Web_Speech_API. Other browsers may use different providers and policies.

Remote product images:
* What it is: Images hosted at URLs supplied by the store administrator in a CSV import file.
* When it runs: Only when an administrator or permitted store manager imports a CSV containing image URLs.
* Data sent: The WordPress server requests the specified image URL to download the image. The plugin does not send store credentials or customer data with this request.

UAServer links:
* What it is: Optional outbound links to https://uaserver.pp.ua/ and https://uaserver.pp.ua/voice-add-woocommerce-pro/ shown on the plugin administration screens.
* When it runs: Only when an administrator clicks the "All plugins" or "Learn about the extended edition" button.
* Data sent: Standard browser navigation metadata to uaserver.pp.ua. No background calls are made and no store or customer data is transmitted.

== Privacy ==

The plugin stores its settings in the WordPress options table and uses WordPress user roles/capabilities to control access. Product data and images are saved to the site's own WordPress/WooCommerce database and Media Library.

== Changelog ==

= 3.5.10 =
* Replace sunsetted remove.bg API (API Sunset on Dec 1, 2026) with selectable background-removal providers: Poof.bg, Cutout Labs, Photoroom, Clipdrop, or Custom HTTPS remove.bg-compatible endpoint.
* Send images via pure-PHP multipart/form-data over wp_safe_remote_post() with SSRF protection and clear migration/error notices.

= 3.5.9 =
* Redesign background selector into a clear vertical column on mobile (Original, Transparent, White) with visual swatches and active highlight.
* Add live photo preview stage with checkerboard transparency grid and immediate background removal before publishing.
* Cache transparent PNG per photo and composite White background locally on Canvas (saves API credits and makes mode switching instant).
* Harden remove_bg AJAX handler (PRO license check, bg allowlist, base64/image validation, PNG header check).
* Fix potential fatal error when wc_get_product() returns false during SEO/image meta updates.
* Guard settings API key update with isset(), harden JS image/AJAX/microphone error handling, and trigger auto-release on CSS changes.

= 3.5.6 =
* Fixed footer config lookup to support both -pro and base project slugs and clear stale footer caches on upgrade.

= 3.5.5 =
* Prioritized the selected uploads subfolder on disk before general Media Library filename searches.
* Improved admin footer banner/link caching and streamlined plugin settings code.

= 3.5.4 =
* Added optional uploads subfolder selector and zero-duplicate/no-thumbnail image registration (keeps a single original file on disk).
* Removed manual CSV batch-size control in favor of automatic server-speed batch adaptation.

= 3.5.3 =
* Resolve existing Media Library / uploads photos cleanly by ID, URL, path, or filename without HTTP loops (including on update).
* Keep CSV import progress bar permanently visible at 100% directly under Import controls and add a button to open only the newly imported products.

= 3.5.2 =
* Hardened WP.org Free cleanup and settings compatibility.

= 3.5.1 =
* Loaded optional PRO module before core fallback stubs to prevent duplicate function declarations.

= 3.5.0 =
* Added chunked CSV batch import and export (`vawc_import_batch` / `vawc_export_batch`) with live progress bar, stop button and adaptive batch sizes.
* Added interactive pre-import CSV column analyzer with UTF-8 / Windows-1251 detection, sample preview and persisted field mapping.
* Added update-by-ID and update-by-SKU modes with optional creation of missing products and duplicate-safe image resolution.
* Added User (`__author`) column separated cleanly from product attributes such as Book Author.
* Fixed automatic language selection: Ukrainian for `uk*` locales and English for all other WordPress languages.
* Added automated WordPress.org Free package generation alongside standalone builds.
