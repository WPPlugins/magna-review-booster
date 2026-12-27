=== Magna Review Booster ===
Contributors: magnawebworks
Tags: reviews, google reviews, customer feedback, testimonials, review request
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Get more Google reviews the fair way. Every customer can leave a public review or send you a private message, and you read it all in one inbox.

== Description ==

Magna Review Booster gives your business a simple review page. Share the link or QR code after a visit and customers can:

* **Leave a public review** on Google (or any review site you choose) with one tap.
* **Send you a private message** if they want to tell you something directly.
* **Pick a star rating** first if they like. It is always optional.

You read every private message in a clean feedback inbox in your WordPress dashboard, get an email when a new one arrives, and reply with one click.

= How it is different from other review plugins =

Most review plugins in the directory are **review widgets**: they pull reviews from Google, Yelp or Facebook and display them on your site, often through an outside service or API key. Magna Review Booster does the opposite job. It is the page you send customers to **after** a visit, so more of them leave a review and the rest can tell you privately what went wrong.

* **It collects, it does not display Google reviews.** It does not fetch, copy or embed reviews from any review site, so it works fine next to a review widget if you use one.
* **No review gating, by design.** Many "review funnel" tools show the Google button only to customers who rate 4 or 5 stars. This plugin shows every customer the same choices, whatever they rate, and has no setting to change that.
* **Built for the counter, not just the inbox.** QR code and a printable counter card are made in your browser, so a shop, salon, clinic or restaurant can ask in person without any outside QR service.
* **Everything stays on your site.** No account, no API key, no outside service, no tracking. Private messages land in a WordPress inbox you can reply to, export, or erase with the WordPress privacy tools.

= Fair by design (no review gating) =

Some review tools only show the Google button to happy customers and send unhappy ones to a private form. That is called review gating. Google's review policy does not allow it, and the FTC rule on consumer reviews targets review suppression.

Magna Review Booster never does this. Every customer sees the same two choices in the same order, whatever rating they pick. There is no setting to change that. The plugin also has no rewards, discounts or contests for reviews.

= Features =

* Review page in one click, or add the **Review Booster form** block or `[magna_review_booster]` shortcode to any page.
* Works with Google review links and Google Place IDs. Any other https review link works too (Facebook, Tripadvisor and others).
* Optional 1 to 5 star rating, built with real radio buttons so it works with a keyboard and screen readers.
* Private messages with optional name and email. Spam honeypot and rate limiting, no CAPTCHA service.
* Feedback inbox: new, read, on your site, hidden. Search, sort, bulk actions and CSV export.
* Email alert for each new private message, with Reply-To set to the customer.
* 30-day stats: average rating, star breakdown, public review taps and private messages.
* QR code, "copy link" and a printable counter card. The QR code is drawn in your browser.
* Testimonials block and `[magna_review_booster_testimonials]` shortcode. Only shows messages the customer agreed to share and you chose to show, with first name only.
* Light or dark card, plus your own accent color.
* WordPress privacy tools: suggested privacy policy text, personal data export and erase.
* Translation ready.

= Privacy =

The plugin does not phone home, does not track visitors, does not load any outside scripts, fonts or images, and sets no cookies. Private messages stay in your own WordPress database. When a customer taps the public review button, the plugin counts the tap and the optional star rating on your own site. It stores no IP address with it. The customer's browser then opens the review site you set up, which has its own privacy policy.

= Review Booster Pro =

Review Booster Pro is a separate plugin from Magna WebWorks for businesses that want automatic review request emails after WooCommerce orders, several locations, printable table tents and posters, and a weekly feedback summary. The free plugin is complete on its own and does not need Pro.

Plugin details and Pro plans: [Magna Review Booster](https://magnawebworks.com/plugins/review-booster/). For WordPress fixes, updates or care, see [WordPress help from Magna WebWorks](https://magnawebworks.com/wordpress-help-harrisonburg/).

== Installation ==

1. Install and activate the plugin from **Plugins > Add New**, or upload the `magna-review-booster` folder to `/wp-content/plugins/`.
2. Go to **Review Booster > Settings** and paste your Google review link. In your Google Business Profile, choose **Ask for reviews** and copy the link. A Google Place ID also works.
3. Go to **Review Booster > Overview** and click **Create my review page**, or add the **Review Booster form** block to any page.
4. Share the link or the QR code with your customers.

== Frequently Asked Questions ==

= Does this hide the Google button from unhappy customers? =

No. That practice is called review gating and Google does not allow it. Every customer sees the public review button and the private message form, whatever rating they choose.

= Where do I find my Google review link? =

Sign in to your Google Business Profile, choose **Ask for reviews** (or **Get more reviews**) and copy the link. You can also paste your Google Place ID, which starts with `ChIJ`.

= Can I use a review site other than Google? =

Yes. Any https link works. Change the review site name in settings so the button says, for example, "Review us on Facebook".

= Does the plugin send data to Magna WebWorks or anyone else? =

No. Nothing is sent to us or to any third party. Messages and counts are stored in your own database. Emails go through your site's normal WordPress mail.

= Will my Google reviews show on my site? =

No. The plugin does not copy or show Google reviews. The testimonials block shows private messages that customers agreed to share and that you chose to show. Please do not present them as all of your reviews.

= Can I offer a discount for a review? =

Please don't. Google's policy and the FTC rule both forbid rewards in exchange for reviews. The plugin has no reward features on purpose.

= I use page caching. Will the form still work? =

Yes, in most cases. If a cached page is more than a day old, the form may ask the customer to press send again. You can exclude your review page from the cache to avoid that.

= What happens to my data if I delete the plugin? =

By default your feedback is kept, in case you reinstall. Turn on **Remove data on delete** in settings if you want everything removed when you delete the plugin.

= Customers share one tablet in my shop. Is that OK? =

Yes. To stop spam, one device can send up to 10 private messages every 10 minutes. Developers can raise that with the `magna_rb_rate_limit` filter.

= Are there hooks for developers? =

Yes: `magna_rb_form_settings`, `magna_rb_form_fields`, `magna_rb_feedback_received`, `magna_rb_overview_after`, `magna_rb_menu_title`, `magna_rb_show_pro_box`, `magna_rb_rate_limit` and `magna_rb_capability`.

= Who can see the feedback inbox? =

Administrators. Developers can change the capability with the `magna_rb_capability` filter.

== Screenshots ==

1. The review page: optional star rating, public review button and private message form, shown to every customer.
2. The overview screen with 30-day stats, the review page link and its QR code.
3. The feedback inbox with status views, search, sorting and bulk actions.

== Changelog ==

= 1.0.1 =
* The printable counter card is now part of the overview screen and uses the plugin stylesheet. It no longer opens a pop-up window.
* The rating bars on the overview screen use a native progress element styled from the stylesheet.
* The settings screen color picker now loads from its own enqueued script file.
* The accent color is added once per page with wp_add_inline_style().
* "Remove data on delete" now also removes the saved review page setting. The review page itself is never deleted.
* Readme: explains how the plugin differs from review display widgets.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.1 =
Cleaner asset loading and an in-page printable counter card. No settings change.

= 1.0.0 =
First release.

== Third-party code ==

The QR code is drawn with QR Code Generator for JavaScript by Kazuhiko Arase (https://github.com/kazuhikoarase/qrcode-generator), MIT license, bundled in `assets/js/vendor/qrcode.js`. "QR Code" is a registered trademark of DENSO WAVE INCORPORATED.
