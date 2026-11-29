=== Mankai CRM ===
Contributors: nullijah
Tags: crm, client portal, photography, invoices, booking
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Run a photography studio from your own WordPress site: booking, contracts, invoices, payments, client galleries and a client portal.

== Description ==

Mankai CRM is a client-management plugin for photography studios and other small creative businesses. The staff app, the client portal and the public booking page all run on your own WordPress site, and your clients' records stay on your own hosting.

It covers everything from first inquiry to delivered photos, with no trial period or expiry.

= What the free plugin includes =

* **Clients and leads.** One list for clients and leads. Turn a lead into a session, and see what each client owes.
* **Session types and the calendar.** Session types with a price, deposit or pay in full, length, buffers, minimum notice and daily limit, and an optional contract and questionnaire. Month, day and list calendar views, and a private one-way link for Google, Apple or Outlook Calendar.
* **Online booking.** Clients pick from times that fit your studio hours, notice period, buffers and existing sessions, sign the session type's contract if it has one, then pay the retainer through Stripe or PayPal while the time is held. Mankai checks for clashes with other sessions and blocked time when you book, move or lengthen a session.
* **Quotes.** Send a quote as a PDF with optional add-on lines. The client accepts, asks for changes or declines in the portal, and accepting books the session.
* **Contracts and documents.** Rich-text templates with merge fields. Clients sign by typing their name. Mankai keeps a signing record (name, time, IP address, browser and a fingerprint of the exact text) and prints it on the signed PDF.
* **Questionnaires and forms.** A form builder with file-upload questions (files go to private storage), automatic questionnaire reminders, and a contact form that creates a lead and a Messages thread.
* **Invoices and payments.** Invoices with line items and one tax rate, deposits and monthly payment plans, PDFs, reminders before and after the due date, hand-recorded cash, check and transfer payments, and refunds. Stripe (on its own checkout page) or PayPal, one at a time. Payment plans are tracked and reminded, but Mankai does not store cards or charge them automatically.
* **Coupons and gift cards.** Percentage coupons for the booking form. Gift cards sold from your site, emailed to the recipient and spent bit by bit on bookings and invoices.
* **Expenses and money review.** Record expenses with receipts. The money review shows money in, refunds, sales tax collected and expenses, with PDF and CSV exports.
* **Galleries.** Proofing and finished-photo galleries. Clients mark favorites, add notes and submit their picks, which you copy as file names for Lightroom Classic, Capture One or Photo Mechanic. Optional password, view-only share link, preview watermark, a closing date with reminder emails and full-size downloads on delivery.
* **Print shop.** Clients choose a photo, product and size from your price list, crop it and pay. You fulfil orders yourself and download an order ZIP; there is no print-lab integration.
* **Client portal.** Each client gets an account on your site with their sessions, what they owe, invoices, quotes, documents, galleries and messages, and signs in with a password or a six-digit code emailed to them.
* **Messages.** A conversation thread per client with attachments, internal notes and quick replies. An optional chat bubble for visitors on your public site (off until you turn it on). Replies sent by email are not synced back into Messages.
* **Automatic emails and reminders.** Booking, payment, document, questionnaire, gallery and gift card emails and reminders, each of which can be switched off, sent through WordPress's mail function and run on WP-Cron. Every saved workflow that is switched on runs, including ones written with Mankai Pro's workflow builder.
* **Staff phone app.** On a phone, staff get the CRM as a phone app: today's tasks, the calendar, sessions, clients, messages and expenses. It can be added to the home screen, keeps the pages a staff member saved readable offline, and can show notifications on the devices a staff member turns them on for. Screens the phone app does not have offer "Open the full page", which opens the full CRM.
* **Website analytics.** If the free Koko Analytics plugin is installed, Mankai shows where visitors came from and how many reached the booking page.
* **Setup and care.** A setup wizard, System Health checks with connection tests, a client CSV import, and WordPress's personal data tools.
* **For site builders.** Elementor widgets for testimonials, a contact form, a gift card page, studio identity, a call to action and session packages (Elementor 3.18 or newer), and the `[mankai_crm_booking_form]`, `[mankai_crm_intake_form]` and `[mankai_crm_contact_form]` shortcodes. On a site that ran Mankai 1.1.3 or earlier, the older `[booking_form]`, `[intake_form]` and `[contact_form]` tags in its pages are rewritten to these once, unless another plugin uses the same tag.

= Mankai Pro =

Mankai Pro is a separate paid version sold at https://mankaicrm.com/pricing/ and delivered outside WordPress.org. This plugin is complete without it. Pro adds:

* The workflow builder, to write custom workflows (the built-in automatic emails and workflows, and every workflow already saved, run in this plugin)
* The email template customizer
* Session add-ons (extra time, location, second shooter)
* Weekly hours and limited dates for each session type
* Advanced forms (hidden fields, show or hide rules) and field templates
* The forms lookbook
* Advanced login page design
* Gallery video
* Client self-service rescheduling
* Mileage log
* Session checklists
* Tips at checkout
* The document starter library

The free plugin names Mankai Pro in one place: a single line on the welcome step of the setup wizard. It shows no note, banner or locked screen anywhere else in WordPress.

= Privacy and changes to WordPress =

Your clients' information stays in your site's database and in a private folder on your hosting, and none of it is sent to Mankai. The FAQ sets out what is kept, where and for how long, and everything Mankai changes in the rest of WordPress, including the one setting for the admin changes, which is off on a new install.

== External services ==

Mankai CRM connects to the outside services below. Mankai itself operates no server that receives your clients' data, and nothing is sent to mankaicrm.com. A service that is off by default sends nothing until you switch it on, and none is needed to install or activate the plugin.

= Off until you switch them on (Settings, Golden hour) =

* **OpenStreetMap Nominatim** (nominatim.openstreetmap.org, run by the OpenStreetMap Foundation), to turn an address into coordinates. Off by default, on every site. When you switch on "Look up addresses", the address or place text you type for your studio's home address, and the location of a session, is sent when you save the address or when a session's location is needed for sun times. The request carries the plugin name and version as its User-Agent and not your site address. A place that was found is kept on your site for four weeks. [Usage Policy](https://operations.osmfoundation.org/policies/nominatim/) | [Privacy Policy](https://osmfoundation.org/wiki/Privacy_Policy)
* **sunrise-sunset.org** (api.sunrise-sunset.org), to get sunrise, sunset and golden hour times. Off by default, on every site. When you switch on "Show sun times and golden hour", a latitude, a longitude and a date are sent when golden hour is shown on the calendar, on a session page or on the Overview, and on your public booking page if you also turn on that form's golden hour helper. No name or client detail is sent. Answers are kept on your site for six hours. [Terms of use](https://sunrise-sunset.org/terms) | [Privacy Policy](https://sunrise-sunset.org/privacy)

= Payments, once you enter the keys =

* **Stripe** (api.stripe.com), card payments. Used only after you choose Stripe and enter your API keys. When a client pays, the plugin sends Stripe the amount, the currency, a description of what is being paid for, the client's email address and reference numbers (such as the booking token, user ID and gallery or session ID), then sends the client to Stripe's hosted payment page. The plugin later reads the payment back and sends refund requests when you refund a payment. While a Stripe booking checkout or payment is unfinished, a background task that runs every three hours asks Stripe for its status. Stripe also calls a webhook address on your site. Card numbers are typed on Stripe's page and never reach your site. The System Health connection test also contacts Stripe when you press it. [Terms](https://stripe.com/legal/ssa) | [Privacy](https://stripe.com/privacy)
* **PayPal** (api-m.paypal.com, or api-m.sandbox.paypal.com in test mode, and www.paypal.com), PayPal payments. Used only after you choose PayPal and enter your client ID and secret. A page that shows the PayPal button (the booking page and the gift card page) loads PayPal's JavaScript from www.paypal.com in the visitor's browser, so PayPal receives the visitor's IP address and browser details, with your client ID and currency. Your site sends PayPal the amount, currency, description, reference numbers and the return address to create, read and capture orders and to send refunds. While a PayPal order is unfinished, the same three-hourly background task asks PayPal for its status. PayPal also calls a webhook address on your site, and the plugin asks PayPal to verify each call. The System Health connection test also contacts PayPal when you press it. [User Agreement](https://www.paypal.com/us/legalhub/paypal/useragreement-full) | [Privacy Statement](https://www.paypal.com/us/legalhub/paypal/privacy-full)

= Account =

* **Freemius** (api.freemius.com and wp.freemius.com), the account library bundled with the plugin. This free version gets its updates from WordPress.org. On activation an opt-in screen offers "Allow & Continue" or "Skip". Nothing is sent to Freemius unless the site owner chooses Allow & Continue. If allowed, Freemius receives the administrator's first name, last name and email address, the site address, the WordPress and PHP versions, the site language and title, and when the plugin is activated, deactivated or uninstalled, plus (optional on that screen) the names, versions and active state of installed plugins and themes. It receives nothing about your clients. [Terms](https://freemius.com/terms/) | [Privacy Policy](https://freemius.com/privacy/)

= Services you point the plugin at =

* **Your email service.** All email goes through WordPress's `wp_mail()`, so each email, with its recipient and content, goes to whatever mail service your site uses (your host or an SMTP plugin). No email passes through a service operated by Mankai. The setup wizard and Settings link to FluentSMTP and Koko Analytics on WordPress.org; Mankai CRM never installs them itself.
* **Workflow webhook step.** A workflow can include a step that posts to a web address the studio entered. The step posts the record's ID, type and title, the client's ID and email address, the time and your site address to that address, and refuses redirects and private addresses. No workflow has one until the studio makes it. Who receives the data, and under what terms, is up to the address the studio chose.
* **Your own image host.** If a media offload or CDN plugin serves your photos from another host, the plugin downloads a photo from that host when it builds a ZIP of an order or gallery. The address is the one your own plugin gave the photo.
* **Browser push notifications (staff phone app and the CRM installed as an app).** Web Push, the standard way a browser receives notifications. Nothing is sent until a staff member turns notifications on for a device (Account, Notifications) and allows them in the browser's own prompt, and nothing is ever sent for clients; turning them off, signing out or removing the device stops it. For each notification (a new message, a booking, a payment, a session reminder) your site posts an encrypted message, with its title, a short line of text and the CRM address it opens, to the push address the browser gave for that device; it is encrypted for that one device (RFC 8291), so the push service cannot read it. The push service also receives your site's public push key and how long to keep the message. The push service is the one of the device's browser maker:
  * Google (Chrome, Edge on Android, most Android browsers), fcm.googleapis.com. [Terms](https://firebase.google.com/terms) | [Privacy Policy](https://policies.google.com/privacy)
  * Mozilla (Firefox), updates.push.services.mozilla.com. [Terms](https://www.mozilla.org/about/legal/terms/services/) | [Privacy Policy](https://www.mozilla.org/privacy/websites/)
  * Apple (Safari on iPhone, iPad and Mac), web.push.apple.com. [Terms](https://www.apple.com/legal/internet-services/terms/site.html) | [Privacy Policy](https://www.apple.com/legal/privacy/)
  * Microsoft (Edge on Windows), *.notify.windows.com. [Terms](https://www.microsoft.com/servicesagreement) | [Privacy Policy](https://privacy.microsoft.com/privacystatement)

= Apps you connect (the Mankai API, Settings, Connected apps) =

Nothing is sent to an app, and no app can read anything, until the studio connects one. Connecting is a choice the studio makes for each app, and pausing or removing the app stops everything below at once.

* **Outside services and AI assistants that sign in.** A service or an AI assistant (through WordPress's [Abilities API](https://developer.wordpress.org/apis/abilities-api/) and its [MCP adapter](https://github.com/WordPress/mcp-adapter), WordPress 6.9 or newer, or the plugin's REST address) signs in with a WordPress application password that the studio creates and approves. It then receives what it asks for, as answers to its own requests: only the records its approved permissions cover, and never more than the staff member it acts as may see. A client marked "Keep away from AI" never reaches an AI assistant. The data goes to wherever that service or assistant runs (for an AI assistant, usually the AI provider the studio uses), under that provider's terms.
* **Webhooks.** If the studio gives a connected app a web address, Mankai posts each event the app's permissions cover (for example a session booked or a payment received) to that address: the event's name and time and the record's IDs and plain facts, such as a status, a date or an amount. An event never carries a client's words, name or email address (an address appears only as a one-way hash). Each post is signed with the app's secret and sent from a background task, not while a page loads, and a failed one is tried again up to 5 times over about 15 hours. Only public https addresses are accepted, checked before every send, with redirects off. Who receives the data, and under what terms, is up to the address the studio chose.

Links that only open another site when clicked: "Add to Google Calendar" (calendar.google.com).

== Installation ==

1. Upload the plugin folder to `wp-content/plugins/`, or install it from Plugins, Add New.
2. Activate "Mankai CRM". An opt-in screen from Freemius may appear; you can choose Skip. Activating creates the client portal pages (see "What does Mankai change in the rest of WordPress?" in the FAQ).
3. Open Mankai CRM and run the Setup Wizard: studio name, branding, payments and email.
4. Connect Stripe or PayPal under Settings if you want to take payments online.
5. Check System Health, which tests permalinks, private storage, email, WP-Cron and the payment connections.
6. Add a session type, then open your booking page to see what clients see.

= Requirements =

* WordPress 6.4 or newer and PHP 8.1 or newer. On older versions the plugin stays inactive and shows an admin notice. Tests run on PHP 8.1, 8.2 and 8.3.
* A single site. Multisite is not supported: on a network, the plugin can be activated on the main site only (network activation is refused).
* Pretty permalinks (any setting except Plain).
* MySQL 5.7 or 8.0, or MariaDB 10.4 or newer.
* The PHP extensions GD or Imagick, ZipArchive and sodium. 256 MB of PHP memory is recommended.
* A Stripe or PayPal account to take payments online. Recording payments by hand needs neither.
* A mail plugin is strongly recommended (FluentSMTP is suggested in the setup wizard). Without one, mail leaves through your host's PHP mail. Reminders run on WP-Cron, so a low-traffic site should trigger WP-Cron from a real server cron job.

== Frequently Asked Questions ==

= Is the free plugin the whole plugin? =

It is complete for everything listed under "What the free plugin includes". Quotes, coupons, gift cards and expenses are in it. The features under "Mankai Pro" are a separate paid version.

= Do I need a Stripe or PayPal account? =

Only to take payments online. You can invoice and record cash, check and transfer payments without either. Only one processor is active at a time.

= Why do my emails not arrive, or arrive late? =

Mankai sends through WordPress's mail function. Many hosts send poorly or not at all, so use an SMTP plugin (the setup wizard suggests FluentSMTP). Reminders and scheduled emails run on WP-Cron, which needs site traffic or a real server cron job to run on time.

= Where are client photos and uploads stored? =

On your own hosting, in the private folder described under "What does Mankai keep about people, and where?". They are not stored in the Media Library and not sent to a cloud service.

= What does Mankai keep about people, and where? =

Mankai CRM keeps your clients' information in your site's database and in a private folder on your hosting. It does not send that information to Mankai.

* **Accounts.** Each client gets a WordPress user account with a client role, so they can sign in to the portal.
* **Private storage.** Client uploads, gallery photos and message attachments are stored in a protected folder in uploads, `wp-content/uploads/mankai-crm/mankai-vault-<random>/mankai-private`, with deny files for Apache and IIS and an `index.php` in every folder the plugin makes there (System Health writes back any that go missing); on a server that ignores the deny files, such as nginx, the unguessable folder name is the protection, System Health tests whether the folder can be fetched directly and shows the server rule to add if it can, and the folder's name is never shown or copied into a report. Files are opened through signed links, not public addresses. Everything Mankai writes goes under `wp-content/uploads/mankai-crm/`. On a site that used an earlier version, which kept client files beside WordPress or in `wp-content`, new files go to the folder in uploads and the old folder is only read from (a file used from it is copied into uploads first) until you move the rest from System Health, which copies and checks every file and leaves the old folder for you to delete.
* **Personal data export and erase.** Mankai registers exporters and erasers with WordPress's Export and Erase Personal Data tools for accounts, leads, sessions, invoices, quotes, payments, gift cards, galleries, messages, uploaded files, testimonials and activity. Erasing removes a person's details and keeps what business records need: invoices, payments, quotes and sessions stay in the books without the person's name, email address, notes and shipping address, and signed agreements stay as they were signed.
* **Suggested privacy policy text.** Mankai adds text to Settings, Privacy, Policy Guide listing what it stores, the cookies it sets and the services in External services.
* **Cookies and browser storage.** The chat (`mankai_conv_visitor`, up to 30 days, and a cookie that keeps a conversation open after an email link), a gallery unlock (30 days; a signed token, not the gallery password), a screen-size marker that picks the phone or desktop layout (1 day), the sign-out chat clear (5 minutes), a staff-only cookie that remembers the filters, sort and tab of the CRM's lists (`mankai_list_view`, up to one year, sent only to the CRM's own pages), a staff-only marker set when the CRM runs as an installed app or on a phone (`mankai_staff_app`, no secret, as long as the login), `mankai_announce_dismissed` (14 days by default, set when a visitor closes an announcement bar; Mankai prints none itself) and WordPress's own sign-in cookies. Booking, contact and questionnaire forms, and the Messages reply box, keep a draft of what was typed in the browser for up to 7 days.
* **Guided chat.** With the chat bubble on, its guided topics answer from your own settings and calendar and set no cookie. The page gets a visitor token that lasts 4 hours; short-lived records on your site (request counts by IP address, a held time, a live chat request with any name typed) expire within a day. A message left, or a live chat staff accept, becomes a Messages conversation.
* **What is kept about a person.** Signed agreements keep the typed name, time, IP address and browser. Messages keep a hashed form of the IP address and the browser type. The email log keeps one row for every email the site sends, from any plugin: a masked recipient (like `j***@example.com`) and a hash of it, the subject, who sent it, what caused it (a scheduled job, WP-CLI, a signed-in user's ID or a visitor), the From address and the result, never the message. Rows are deleted after 90 days.
* **Uninstall.** Deleting the plugin removes only scheduled tasks and cached data. Records and files stay unless you first switch on "Delete all CRM data too" under Settings, System Health, Data management, which erases the plugin's tables, settings and private folder (and, after a move, the folder it was moved from, when that is still the plugin's own `mankai-private` folder; a folder of any other name is left alone), removes `uploads/mankai-crm`, and trashes the portal pages you never changed.

= My host keeps serving old styles after an update. What can I do? =

Mankai loads its CSS and JS from the plugin folder, with `?ver=` on each address, and never copies them anywhere else. Some hosts cache static files without looking at `?ver=`: on such a host, clear the host's cache after an update (most hosting control panels have a button for it). Copies an earlier version made in `wp-content/uploads/mankai-crm-static/` or `wp-content/uploads/mankai-crm/static/` are removed once when you update.

= Can I use the CRM on my phone? =

Yes. On a phone the CRM opens as the staff phone app, which you can add to your home screen. Screens it does not have offer "Open the full page", which opens the full CRM. Your clients can use the client portal on any phone.

= What does Mankai change in the rest of WordPress? =

Mankai can change how the rest of WordPress looks and behaves. One setting controls the changes listed first, in the CRM under Settings, General, "WordPress admin": "Use Mankai in place of the WordPress screens". When it is on:

* signing in and the WordPress Dashboard open the CRM
* the Posts menu is hidden and the Posts screens open the CRM's Website > Blog
* the Mankai logo appears in the WordPress menu and toolbar
* long dashes in posts, pages and titles become hyphens
* accounts that are not administrators are sent to the client portal and have no toolbar
* privacy request emails use the studio's email style (those from a client's pane always do)

The setting is off on a new install. A site that already used Mankai CRM keeps it on. The "Powered by Mankai CRM" line under the form on the studio's own login page is not part of it: that has its own checkbox (Settings, General), off on every site until you turn it on. Not part of the setting: the CRM's own screens, the client portal, the sign-in lockout (five failed attempts in 15 minutes), the lost-password form that answers the same way for unknown and known accounts, and these:

* **Client portal pages.** On activation Mankai creates 18 published pages for the client portal: the home page at `/account/` and 17 pages under it. It hides them from theme menus, page lists, REST page queries, sitemaps and the front page choice, and the Pages screen groups them under "Mankai CRM System". They stay when you delete the plugin; with "Delete all CRM data too" on, the ones you never changed go to the Trash.
* **Theme styles and scripts.** On those pages Mankai removes the styles and scripts your theme and other plugins added, except a few it needs (jQuery, the toolbar, WordPress's block styles) and its own. The filter `mankai_portal_strip_theme_assets` turns this off. No other page is touched.
* **Service worker.** On those pages Mankai registers a service worker (by default at `/account/sw.js`) so clients can install the portal. Pages and admin-ajax, admin-post and REST requests always use the network; Mankai caches only its own styles, scripts and fonts and an offline page.
* **Staff app.** The staff phone app, and the CRM installed as an app on a desktop, register their own service worker for the CRM's pages, which keeps the pages a staff member saved for offline on that device. A staff member who signs in from the app with "Remember me" ticked stays signed in for 90 days while they keep opening it; client logins and ordinary browser logins keep WordPress's own lengths.
* **Email.** Mankai records every email the site sends through `wp_mail()`, from any plugin, in the email log (see "What does Mankai keep about people, and where?"). It adds a `text/html` Content-Type to a message whose body is a whole HTML document and has no Content-Type or a plain-text one. An SMTP account saved by an earlier version (there is no screen for it now) is applied to every email unless a known mail plugin, such as WP Mail SMTP or FluentSMTP, is active and set up.

= Does it work with my theme? =

The staff app, the client portal and the booking page are pages owned by the plugin, so they look the same on any theme. The Elementor widgets and the shortcodes go into pages in your own theme. Mankai does not include a theme or a website builder.

= Does Mankai send my clients' data to you? =

No. The only services contacted are the ones under "External services", and Freemius receives nothing unless the site owner opts in on its screen, and then only information about the site and its administrator.

= Is a typed-name signature legally binding? =

Mankai records who signed, when, from where and exactly what text. Whether a typed name satisfies the law where you work is a question for your own legal adviser.

= What happens when I delete the plugin? =

Your records stay in the database unless you switch on "Delete all CRM data too" under Settings, System Health, Data management first. That option also removes the private folder with client files and moves the client portal pages the plugin made to the Trash; a page you changed stays.

= Does it support other languages, currencies or multisite? =

The interface is in English. Most text is wrapped for translation with the text domain `mankai-crm`, but text written in JavaScript is not translatable yet, so a translation would be partial. Each site has one currency and one active payment processor. Multisite is not supported: on a network it runs on the main site only, and network activation is refused.

= Where is the source of the compiled files? =

Everything in the plugin is readable source, with two exceptions, both esbuild bundles. The first is `assets/js/cp-doc-tiptap-editor.js`, the rich-text editor for documents and blog posts, a bundle of TipTap and ProseMirror (MIT); its source is `assets/js/src/cp-doc-tiptap-editor.js`. The second is the staff screens the browser draws, in `assets/js/dist/app/`, described below.

To keep the download under WordPress.org's size limit, the plugin's own CSS and JavaScript files ship with their developer comments removed. Nothing else changes: the code is not minified, nothing is renamed, and every file is the same code as in our source.

To rebuild it, from the plugin folder: `npm install`, then `node assets/build/bundle-doc-tiptap.mjs`. The script and the esbuild settings are in `assets/build/`; the package list is in `package.json`, which ships in the plugin zip.

The scripts in `assets/js/dist/app/` (the staff screens the browser draws) are built, and minified, from the plugin's own readable source, which is not in this zip. It is public at https://github.com/eplemanski/mankai-crm-free for this version of the plugin, together with the build script and a short README. To build the scripts yourself: download that source, run `npm ci`, then `node assets/build/bundle-app.mjs`; the build writes the scripts into `assets/js/dist/app/`. The build is esbuild, and no library is bundled into the scripts. `assets/build/bundle-app.mjs` in this zip is the same build file. Because the scripts of the paid add-on are built in the same run, the file names and the way the shared pieces are split differ from the ones here; the code of the screens is the same.

The staff screens' combined stylesheets are not in the zip: the plugin joins the files under `assets/css/` at run time, in the order `assets/css/staff-css-bundles.json` lists (a development script, not in the zip, does the same). The email builder editor that belongs to Mankai Pro is built from source that ships with Pro.

= What third-party code and assets does it include? =

* Dompdf, with php-font-lib and php-svg-lib (LGPL), sabberworm/php-css-parser (MIT) and masterminds/html5 (MIT), for PDF files.
* DejaVu fonts, shipped with Dompdf, so PDFs can draw accented and non-Latin text.
* Freemius WordPress SDK (GPL-3.0).
* TipTap and ProseMirror (MIT), inside the compiled editor file.
* Web fonts, self-hosted so no request goes to Google Fonts, all under the SIL Open Font License 1.1: DM Sans, Great Vibes, Jost, Manrope, Montserrat, Oswald and Syne, and in some downloads also Cormorant Garamond, Fraunces and Source Sans 3. The plugin offers only the families whose files are in the plugin folder.
* Two photographs from the US National Park Service (public domain): a sunset mountain range (client portal background) and a wildflower meadow (watermark preview).
* The full list with license texts is in `licenses/THIRD-PARTY-NOTICES.md`.

= Where do I get help? =

Use the support forum on this plugin's page. Documentation is at https://mankaicrm.com/docs/.

== Screenshots ==

1. The Overview with today's tasks and recent activity.
2. The New session wizard: client, type, details and schedule.
3. The month calendar.
4. The invoice editor beside the invoice the client will see.
5. A proofing gallery with the client's favorites.
6. The client portal Overview.
7. The public booking page.
8. Messages with a client.

== Changelog ==

= 1.2.1 =

* Everything Mankai writes goes under `wp-content/uploads/mankai-crm/`. On a site that used an earlier version and kept client files beside WordPress or in `wp-content`, new files go to the folder in uploads and the old folder is only read from: a file used from it is copied into uploads first, and System Health moves the rest.
* Mankai loads its CSS and JS only from the plugin folder and never writes code into uploads. The copies in uploads that earlier versions could make, for hosts that ignore `?ver=`, are gone, and a site that has some has them removed once.
* The website chat and the booking chat check the visitor before answering anything that reads or changes a conversation.
* Page titles, excerpts and the sign-in page title that Mankai sets are escaped before WordPress prints them.
* Every function, class, constant, option, transient, meta key, shortcode, AJAX action, REST namespace, script handle, localized script object, scheduled event hook, post type, capability and cookie Mankai defines for itself carries its own prefix (`mankai_`, `mankai-`, `Mankai_` or `MANKAI_`): the trip records' capabilities are now `edit_mankai_trip` and the like, and the announcement bar cookie is now `mankai_announce_dismissed`. Two browser storage keys were renamed too, to `mankai_toast_duration_ms` and `mankai_onboarding_collapsed` (a choice saved under an old name moves over once). On a site that ran 1.1.3 or earlier, the old `[booking_form]`, `[intake_form]`, `[contact_form]` and `cp_` tags in its pages are rewritten to the prefixed tags once, and links already sent under the old names (unsubscribe links, calendar feeds, private file links, the Stripe and PayPal webhook addresses) are answered by the prefixed ones. A new install does none of this.
* The stored email Looks (the colour and font sets of studio emails) now accept new, renamed and deleted Looks by default: this was built but switched off. This plugin has no screen of its own for editing Looks. A site can turn the editing off with the `mankai_email_studio_editing_allowed` filter.
* The public booking page no longer shows a sunrise-sunset.org link under its golden hour times; the studio's own calendar and session pages credit it.
* For developers: WordPress's own admin files are loaded only when what they define is missing, every output buffer the plugin opens is closed by the function that opened it and buffers other code opened are left alone (only a gallery download ends them before it sends the file), the plugin reads none of WordPress's folder constants (language packs are found through WordPress's translation registry), and the Mankai API's REST routes check the caller's access to each ability in their permission callback. The readme's External services section describes the Mankai API's connected apps and webhooks.

= 1.2.0 =

* Contact and booking forms can show a Marketing emails box, so a client can agree to hear from you by email. It is off until you switch it on in Settings, it is never required, and each agreement is kept with the words the client saw.
* Every email Mankai sends first checks a list of addresses that asked to stop. An unsubscribe stops marketing email only; an address that bounces or is invalid stops every email. The list is on Settings, Email delivery, Unsubscribes and bounces.
* Unsubscribe links work the standard way, so Gmail, Yahoo and other mail apps can show their own Unsubscribe button. The unsubscribe page has a proper heading and button.
* Leads keep the language their form was shown in, and Mankai's emails about a lead reach them in that language.
* The privacy eraser keeps a checkout that can still be paid (started or changed in the last day) and says so, so a payment finished after an erase is never charged with nothing booked. Bookings left unpaid and checkouts waiting for payment are part of WordPress's privacy export and erase tools.
* For developers: the Mankai API is version 1.1. New abilities for leads, contacts, consent, email and payments.get, ten new events, add-ons that declare themselves and act as themselves, an hourly slot, add-on screens, emails an add-on can take over, and add-on text domains that follow Mankai's language switch. message.received also says whether the writer's identity is proven (identity_proven). Nothing that existed changes shape.

= 1.1.9 =

* On a phone, a screen the phone app does not have now offers Open the full page, which opens the computer version of the CRM. Back to the phone app, in the account menu, returns.
* Workflows: the Custom tab shows only when the site has custom workflows. A custom workflow shows what it does, with its switch and Delete.
* Workflows that were switched on but had never run are paused once when you update, on every site. A notice lists them with Turn on.
* A session type set to weekly hours or limited dates can be switched back to the studio calendar.
* Package cards show your own add-ons text, and add-ons already booked on a session still show and count.
* The CRM's menu address in WordPress changed from cp-ledger-portal to mankai-crm-menu. Old links and bookmarks still open the right page.
* The sign-in code link has a new address. A code sent just before the update stops working, as codes do after 15 minutes: ask for a new one.
* What is typed into forms and screens is cleaned as it arrives, saved form and print shop data is cleaned as it is read, and page titles are made safe before they are shown.
* The readme's privacy section and the list of changes to the rest of WordPress moved to the FAQ, so the plugin page shows the whole description.
* For developers: the phone app's functions are named mankai_phone_ (were mankai_portal_pro_), its filters mankai_phone_login_length and mankai_phone_login_renew_window, and its push events mankai_phone_push_ (moved automatically). Script globals that started with cp, CP or mk now start with mankai or MANKAI.

= 1.1.8 =

* Most staff screens are now drawn by your browser from your data: moving between them no longer reloads the page, and a screen you came from opens again at once. This is on for every site; a site that had saved its own list of screens keeps it.
* If a screen ever misbehaves, System Health has a Browser-drawn screens row with Turn off: it brings back the classic pages straight away (Turn on switches back). Then tell us which screen and what you did.
* The older page-by-page versions of 33 screens are removed, among them Invoices, Quotes, Calendar, Galleries, Messages, Coupons, Gift cards and Workflows. They stay drawn by your browser even with the switch off. Old links to them, in bookmarks and in emails you sent before, still open the right screen.
* A new loader: the Mankai flower that flows into a ring, shown only when a move takes more than a moment.
* The Overview's golden hour note is now the last line of Coming up.
* Phone app: the bar at the bottom is Home, Sessions, Messages, Calendar and More. More is its own page with Clients, Today's Tasks, Expenses, Mileage, Marketing and your account.
* Marketing on the phone is rebuilt: Photos, Words and Look open as pop-ups, Download and Share sit at the top, colours can be changed, and a photo can be dragged and pinched into place.
* Marketing no longer writes a caption, on the phone or the computer. Pieces saved with one still open. On light looks the text colour can be changed too.
* The chat bubble on your website has a new look, charcoal by default, and its colour is a setting: Chat bubble colour, on the Chat assistant page.
* A visitor's live chat request now reaches your screen within seconds.
* A permission check was tightened.
* A font is offered only when its files are installed; a saved choice for a font that is not there shows in Montserrat.
* Three sample photos without a recorded source are replaced with documented public domain and CC0 pictures.
* For developers: six Settings hooks that printed cards and panels now hand back nodes under new filter names (mankai_admin_portal_settings_booking_card_nodes, _gallery_uploads_card_nodes, _integrations_card_nodes, _login_look_start_nodes, _login_look_end_nodes, _login_drawer_nodes; the login rows filter is _login_summary_part_nodes); code still on the old names keeps working, printing in the same place with the same arguments.

= 1.1.7 =

* The staff phone app is part of the free plugin. On a phone, staff get today's tasks, the calendar, sessions, clients, messages and expenses; the app can be added to the home screen, keeps saved pages readable offline, and can show notifications on the devices a staff member turns them on for.
* Every saved workflow that is switched on runs in the free plugin, including workflows written with Mankai Pro's workflow builder. The Workflows list turns one on or off, deletes it with Undo and shows what it does. Writing new workflows is done in the separate Mankai Pro plugin. At this update, a custom workflow that is switched on but has never run is paused once, so it does not suddenly start emailing clients; the Workflows list names each one, with Turn on for each and Turn all on. A workflow that has run keeps running, with or without any add-on.
* New sites keep private client files in a protected folder inside uploads (uploads/mankai-crm/). Existing sites keep their private files where they are, and nothing moves by itself. Move files in System Health tests the server first and asks before moving where that would weaken protection; a move copies every file, checks each copy, switches over only when all of them match, and leaves the old folder for the studio to delete. System Health also checks the protected folder and repairs a missing guard file.
* System Health no longer shows or copies the private folder's full path.
* System Health's Private media vault row says OK when the files are outside uploads and cannot be reached from the web, instead of a yellow warning.
* Address lookups (OpenStreetMap) and sun times (sunrise-sunset.org) are off until the studio switches each on under Settings, Golden hour. A site that had a home address or coordinates saved sees a one-time note on the Overview about it. The "Powered by Mankai CRM" line on the studio's login page has its own checkbox under Settings, General, off on every site.
* Latitude and longitude typed on the Golden hour settings are saved.
* A studio that has just installed Mankai CRM and presses Activate lands in the Setup Wizard once, instead of the Plugins list.
* Private client file pages are not reachable by the public: for anyone who is not staff or the file's owner, a private file's address answers "not found" however it is reached, and nobody can comment on a private file.
* A gallery in the Trash no longer opens for its client or by its link.
* The Clients screens and the edit-user form change clients and leads only; an administrator's details are changed by that person or on WordPress's own Users screen.
* Staff permissions carry Mankai's own names. The old names stay on each role for this release, so going back to 1.1.6 loses nobody's access.
* On the blog post editor, + Gallery and + Image work again, and quick responses can be edited and deleted again.
* Staff pages ask the server for less: the Today's Tasks count, the Messages unread summary and waiting chats are printed with the page instead of asked for right after it, a Messages tab nobody is using checks in less often, photos in the Galleries list and the gallery editor are kept by the browser between views, and every CRM page loads its stylesheets in bundles. System Health says whether PHP's code cache has room.
* A Stripe booking that cannot start (a gift card refused, the signed agreement changed, Stripe unavailable) gives the time slot and the gift card back at once instead of holding them until they expire. A guest sees the same gift card answer on the booking form as when the booking is sent. A client's reply sent without JavaScript no longer drops attachments without a word.
* A file sent into private storage lands there or is refused, even when a media-folder plugin changes where uploads go.
* The old Deliverables page keeps only its redirect: its address still opens Galleries, and gallery emails use {{galleries_url}} ({{deliverables_url}} still works in emails a studio saved).
* "Delete all CRM data too" also removes the plugin's folder in uploads and, after a move, the folder the files were moved from. It deletes only folders the plugin made and named.
* Removing the plugin with "Delete all CRM data too" also removes what Marketing and Tips keep (saved drafts and their pictures, brand settings and the marks they leave), and a scheduled Move files job is no longer left behind.
* The free plugin has no licence check of any kind, and the screens of features that live in the separate Mankai Pro plugin are not part of it. A session type saved with weekly hours or limited dates keeps them for booking, and videos already in a gallery stay visible and playable, with or without that plugin.
* The readme lists every outside service the plugin can contact, with what is sent, when, and links to each one's terms and privacy policy; the suggested privacy policy text does the same.
* Many small fixes and a tidier code base: requests are read and output escaped in one way throughout.
* Links in the contact form keep characters such as %20.
* A link a visitor pastes into the contact form reaches the studio's notification email whole, and the Clients drawer shows the enquiry's Notes as typed.
* The notices at the top of the CRM (the email-moving notice, the plain-permalinks alert and Mankai needs attention) now span the page on Sessions, Invoices and Quotes instead of sitting in the narrow list column.
* System Health tests the private folder again a minute after it said the folder was open, and always after Force refresh, and its notice no longer says its sentence twice.
* The setup wizard's welcome names the number of steps it really has.
* Workflows, Run history shows a session title with a dash as typed. Two emails (the client message email and the setup wizard's test email) use the studio's name instead of the site title.
* A client who opens an invoice on a site with no payment processor connected reads one plain line, Online payment is not set up yet, with the Apply a gift card link, instead of a PayPal panel that says PayPal is not configured.

= 1.1.6 =
* Galleries replaces the client's Deliverables page. It lists every gallery the client can open, proofing and delivered, with or without a session, and one past its closing date (its page offers Ask for more time). A card without a chosen cover shows the gallery's first photo, and files once attached to a session are listed with their downloads. Galleries sits in the portal header beside Overview and Messages and in the phone menu, and old Deliverables links, emails and bookmarks open it.
* The "Your photos are ready" email's button reads "View your photos" and opens the delivered gallery itself. A saved button text is updated only where it was still the stock "View deliverables", and a gallery email sent by a workflow links to its gallery the same way.
* A gallery made without a session shows on the client's Overview, with Open gallery, and in Activity.
* Client links that used to land on the Overview open what they name: Track your print order opens the latest order from that gallery (and shows only once there is one), print order cards and Activity lines open the order, a questionnaire card opens the questionnaire, a contract card opens the contract, and a gallery email's print shop link opens the gallery.
* Transactions is in the avatar's Account menu on the desktop and the phone.
* The client's activity page is called Activity everywhere: the page, the avatar menu and the greeting.
* Every client portal tab is titled with the page's name and the studio's name, as in "Galleries - Mankai Studio".
* A Galleries card shows no photo when the client cannot open the gallery's images, such as a closed or password-locked gallery, instead of a broken picture.

= 1.1.5 =
* A chat visitor confirms their email by typing the 6-digit code the chat emails them, instead of opening a link, so typing a client's address into the chat can no longer open that client's conversation for someone else. An old confirm link asks for a new code, and Revoke access closes a chat for good.
* Chat guests' uploads, live chat requests and guided chat requests have hourly and daily limits.
* A Stripe checkout or a PayPal order books one session, for the time it was paid for, and the PayPal webhook records each payment once even when PayPal sends it twice.
* When a paid booking can never be made, for example because the time was taken while the client paid, the PayPal payment is refunded and the studio is told, instead of PayPal sending it again for days. Other refusals keep the payment and book the client when PayPal tries again.
* Once a day the studio is emailed about any Stripe or PayPal booking payment that is still neither booked nor fully refunded after three days: who paid, how much, when, and what to do. It never refunds anything by itself.
* Moving a session to another client also moves its milestone invoices, the payments made on them and the quote it came from.
* A paid-in-full booking with a coupon charges exactly what the session will bill.
* New bookings, sessions made by staff and sessions from an accepted quote show their balance due right away in the Sessions list and on the Overview.
* The Overview Past due card counts the accounts the Invoices list shows as Overdue.
* Balances, totals, tax and currency always come from the plugin's own money code: a loading problem stops with an error instead of showing a client a wrong amount.
* Dates show on the right day on US time zone sites: client updates, session payments, gallery selections, appointment cards, the Today and Up next labels, new invoice due dates, the booking notice day and the overdue count. A date saved in an unusual format still shows as that date.
* A session without a date yet, such as one from a quote accepted before a day was set, shows in the client's portal.
* Staff pages ask the server far less often (one shared check every 12 seconds, much less when the tab is hidden), load the media library only where a photo picker needs it, and the Clients, Overview, Sessions, Calendar and Invoices pages load their records in batches. The Clients list no longer shows a client as a lead when the studio has more than 2,000 sessions.
* Less background work on each page load, which helps on shared hosting.
* Safer handling of client photo addresses, booking form redirect addresses, messages shown from links and guest uploads (stored as they arrived, with no previews made), and the debug log masks email addresses.

= 1.1.4 =
* First release on WordPress.org.
* Every name Mankai stores or registers in WordPress starts with its own prefix: sessions, payments, galleries, invoices, quotes, leads, forms, expenses, trips and workflows are `mankai_crm_` post types, record fields are stored as `mankai_` plus their name, and the options, custom tables, scheduled events, cookies, shortcodes, script and style handles and the REST namespace (`mankai-crm/v1`) all use `mankai_` or `mankai-`. A site that used Mankai before moves its data once, automatically; System health shows the result, and the webhook addresses and emailed links it already gave out keep working.
* Creating a client no longer sends WordPress's own Login Details email, and the New session wizard sends nothing when its confirmation box is unticked.
* Record payment asks whether to email the client a receipt, and opening an invoice asks first, since it emails the client.
* A contract signed while booking is kept exactly as the client read it.
* Quotes show tax the way the invoice they become will add it, and choosing a session type in a quote asks before adding its price.
* Payment Records and Expense Records CSV exports hold exactly what the lists show.
* Without a payment processor, clients are not offered prints and can still send their gallery extra picks.
* Message attachment links open only for the person they were shown to and for staff.
* Every Save button is green, and many smaller fixes across bookings, the chat bubble, the client portal and the phone app.

= 1.1.3 =
* Adds WordPress's personal data export and erase tools for client records, and suggested privacy policy text.
* One setting, off on new installs, controls whether Mankai changes how the rest of WordPress looks and behaves. Sites that already used Mankai keep it on.
* The Messages chat bubble for visitors is off on new installs until you turn it on.
* The chat bubble can answer common questions on its own (dates, packages, booking, hours) from your own CRM data, with no AI, and hand the visitor to you live.
* Quotes, coupons, gift cards and expenses are in the free plugin.
* Freemius is opt-in: nothing is sent until you choose Allow & Continue.
* Code names (functions, hooks, constants and classes) now use the `mankai_` prefix, and the text domain is `mankai-crm`.

== Upgrade Notice ==

= 1.2.1 =
Client files are written only to the protected folder in uploads, and the chat checks every visitor request. Older sites keep reading their old private folder until it is moved, and their pages' old form tags are rewritten once. Back up first.

= 1.2.0 =
A Marketing emails box for your forms (off until you turn it on), a list of addresses that asked to stop that every email checks, standard unsubscribe links, and leads in their own language. Back up first.

= 1.1.9 =
Safer handling of everything typed in, clearer names throughout, and on a phone, screens the phone app does not have can open the full page. Back up first.

= 1.1.8 =
Staff screens are now drawn by your browser and switched on for every site; if one misbehaves, System Health > Browser-drawn screens > Turn off brings back the classic pages. The phone app has a new bottom bar and More page. Back up first.

= 1.1.7 =
The phone app and saved workflows are free now. Workflows that were switched on but had never run are paused once; address lookups, sun times and the login credit are off until you switch them on. Update at a quiet hour; back up first.

= 1.1.6 =
The client's Deliverables page becomes Galleries, and old Deliverables links open it. Updating from 1.1.3 or earlier moves the plugin's stored data to prefixed names once, automatically. Back up your site before updating.

= 1.1.4 =
First release on WordPress.org. Moves the plugin's stored data to prefixed names once, automatically, after the update. Back up your site before updating.
