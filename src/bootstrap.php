<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_portal_src_root = __DIR__ . DIRECTORY_SEPARATOR;

$mankai_portal_files = array(
	'core/constants.php',
	// The prefixed names the plugin stores its records under, the one-time move of older sites' data to them, and the
	// reads that keep working while it runs. Before anything that reads or writes a record.
	'core/stored-names.php',
	'core/stored-names-migration.php',
	'core/stored-names-fallback.php',
	// The posts' share of the move to prefixed names (the rest ran as the main file loaded).
	'core/prefixed-names-batches.php',
	// The capabilities the plugin adds to roles and users, moved to their prefixed names once.
	'core/prefixed-names-capabilities.php',
	// The one diagnostic log (mankai_log), used by payment, webhook, document and workflow code below.
	'core/log.php',
	// Which language the plugin's words are in for staff and for clients, and the loading of its text domain: before any string is read.
	'features/language/choice.php',
	'features/language/scope.php',
	'features/language/name-order.php',
	'features/language/client-language.php',
	'features/language/english.php',
	'features/language/stored-titles.php',
	'features/language/settings.php',
	// Markup printed once per page (the account panel, the quick-create dialogs), but whole in every shell read.
	'shared/print-once.php',
	'core/secrets.php',
	// Audit A7-16: encryption at rest for gateway credentials. Must load with
	// core/secrets.php, before any module that reads a gateway secret.
	'shared/gateway-secrets.php',
	'core/lifecycle.php',
	// The plugin's own folder in uploads (uploads/mankai-crm/), where everything it writes goes.
	'core/uploads-folders.php',
	// Addresses of the plugin's own CSS and JS for scripts that load them, and the one removal of the copies of them
	// that versions before 1.2.1 could keep in uploads. After lifecycle.php, whose folder removal it reuses.
	'core/static-urls.php',
	// Which settings start differently on a new site than on one that already had the plugin.
	'core/install-defaults.php',
	// A new studio that just pressed Activate lands in Setup Wizard, once.
	'core/activation-wizard.php',
	'core/jobs.php',
	// Unified outbound transport: hooks phpmailer_init, so it must load before
	// anything can send. Depends on core/secrets.php and core/jobs.php above.
	'core/mail.php',
	// No mail goes to the placeholder address an erased client's account is given. Core, not staff-only: mail is sent on public requests and in cron too.
	'features/privacy/placeholder-mail.php',
	'features/privacy/claim-mail.php',
	// Consent to marketing email and the suppression list mankai_mail() asks before every send, and the unsubscribe link.
	'features/consent/load.php',
	'core/rollups.php',
	// 2026-09 multi-currency audit: pins `currency` = USD on legacy money rows
	// that never had the meta. Cron-driven + `wp mankai currency-backfill`.
	'core/currency-backfill.php',
	// 2026-11: once, moves invoice statuses and session paid flags that lagged a payment behind forward (System health lists them).
	'core/payment-status-repair.php',
	// 2026-11: once, moves to the trash the New-stage leads the New session wizard made for sessions staff booked (System health lists them).
	'features/clients/staff-session-lead-repair.php',
	'core/cli.php',
	'integrations/email-events-loader.php',
	// A save of the email settings keeps the rows of events not registered right now (an email an add-on registered, while that add-on is not active).
	'features/email-events/saved-config.php',
	// The emails an add-on sends in Mankai's place (the mankai_api_email_takeover slot): the sender below skips them.
	'features/email-events/takeover.php',
	// The one entry every email event is sent through: it writes the email in the language of who it is for.
	'features/email-events/send-scope.php',
	// Studio notices when a client books, pays, signs, accepts a quote or orders prints.
	'features/email-events/studio-activity.php',
	// Eager: mankai_portal_email_build_html() reads tokens on the send path.
	// renderer.php stays lazy (staff route only); this file must not.
	'features/email-customizer/palettes.php',
	'features/email-customizer/style-hero.php',
	'features/email-customizer/style-prose.php',
	// [ELB-A] Eager for the same reason: mankai_portal_email_build_html() calls the
	// layout renderer for every body it assembles, on the send path. schema
	// before themes before default-layout (each uses the previous), then the
	// renderer and the required-block derivation.
	'features/email-layout/schema.php',
	'features/email-layout/themes.php',
	'features/email-layout/default-layout.php',
	'features/email-layout/renderer.php',
	'features/email-layout/required.php',
	'core/defaults-stock-text.php',
	'core/defaults.php',
	'core/settings.php',
	'core/post-update-cache-notice.php',
	'core/deploy-detect.php',
	'core/settings-invoicing.php',
	'core/logos.php',
	'core/lazy-boot.php',
	'core/modules.php',
	// Whether Mankai changes WordPress's own screens (Posts, the way in, its logo).
	'features/wp-changes/switch.php',
	'features/payment-records/plan-presets.php',
	'core/meta.php',
	'core/compatibility.php',
	'shared/shortcode-detect.php',
	'shared/intl-format.php',
	'shared/money-locale.php',
	'shared/date-locale.php',
	'shared/time-span.php',
	'shared/formatting.php',
	// Times in exports: the site's clock, its time zone named.
	'shared/export-time.php',
	'shared/dialog-labels.php',
	'shared/unsaved-guard.php',
	'shared/document-instance.php',
	// Before shared/ledger.php: the ledger reads entity status directly.
	'shared/entity-status.php',
	'shared/record-cache.php',
	'shared/ledger-query.php',
	'shared/ledger.php',
	// Right after ledger.php, which calls it: what a payment was (partial, final, paid in full), stored and shown.
	'shared/payment-kind.php',
	// Right after ledger.php, which calls it: standalone invoice due dates.
	'shared/invoice-due-date.php',
	// Right after ledger.php, which calls it: what a checkout coupon changes on the books.
	'shared/coupon-credit.php',
	// After ledger.php: the phase-billing engine Sessions bill milestones with.
	'shared/billing-mode.php',
	'shared/milestones.php',
	// After milestones.php: a booking retainer on a phase-billed session pays phase 1, once.
	'shared/phase-retainer.php',
	// Entity domain reads (reminder scripts, class lists).
	'shared/entity-domain.php',
	'shared/admin-table-headers.php',
	'shared/users.php',
	'shared/assets.php',
	// Which bundled font families are installed (the pickers and font stylesheets ask it).
	'shared/installed-fonts.php',
	// Whether another plugin is installed, from WordPress's list of plugins.
	'shared/installed-plugins.php',
	'shared/toast-words.php',
	'shared/script-files.php',
	'shared/inline-assets.php',
	'shared/style-files.php',
	'shared/person-avatar.php',
	'shared/illustrations.php',
	'shared/general.php',
	// The JSON answer of an AJAX handler whose work runs inside its own output buffer (the calendar's and the booking form's).
	'shared/ajax-reply.php',
	// WordPress's media upload functions, loaded from core the standard way (forms, avatars, the JetFormBuilder profile).
	'shared/media-upload-api.php',
	// The small display cookies the page's own script reads: SameSite=Lax, Secure on https.
	'shared/display-cookie.php',
	'shared/query-pagination.php',
	'shared/crm-list-pagination.php',
	'shared/get-form-fields.php',
	'shared/crm-list-kpi-cards.php',
	'shared/crm-ux.php',
	'shared/context-action-sheet.php',
	'shared/job-helpers.php',
	'shared/quick-create-client-modal.php',
	'shared/quick-create-expense-modal.php',
	'shared/quick-create-payment-modal.php',
	// Audit A6-08: present on disk but required nowhere, so every
	// [data-cp-open-quick-session] trigger had neither modal nor handler.
	'shared/quick-create-modules-registry.php',
	// Audit A7-15: atomic lock primitive shared by the capture, gift-card,
	// coupon and contact-merge paths.
	'shared/locks.php',
	// Audit A7-29: unserialize() with allowed_classes disabled, for values read
	// straight from the database rather than through the meta API.
	'shared/serialization.php',
	'shared/urls.php',
	// Defines DONOTCACHEPAGE for the portal and the sign-in screens, which cache plugins read.
	'shared/page-cache.php',
	// Agent 2 integration request IR-1 (privacy manifest): protected-media
	// service must boot on every request (serve endpoint + REST filtering),
	// after core/constants.php and before CPT/REST registration.
	'features/private-media/service.php',
	// Uploads sent into a private folder are checked to have landed there.
	'features/private-media/upload-placement.php',
	'features/private-media/migration.php',
	// The media library's smaller photo copies lose their camera data (Exif, XMP); originals are never touched.
	'features/light-images/light-images.php',
	'cpts/all.php',
	'cpts/delete-cleanup.php',
	// D15: the one builder-exposure gate. Before post-types.php — the marketing
	// visibility args call it at init priority 11.
	'features/website/builder-exposure.php',
	'features/website/post-types.php',
	'features/website/term-stock-text.php',
	// The two marketing post types are edited in MkPortal, never in a page builder.
	'features/website/editor-lock.php',
	'features/website/post-status.php',
	'features/website/rest-users.php',
	'features/website/routes.php',
	'features/website/retired-hub-routes.php',
	'features/website/editor-chrome.php',
	'features/website/testimonials.php',
	'features/website/testimonial-incentives.php',
	'features/website/testimonial-incentive-staff.php',
	'features/website/blog.php',
	'features/website/portfolio.php',
	'features/website/session-packages.php',
	'features/website/offerings.php',
	// Reads saved post content back into editor HTML for the blog editor.
	'features/website/blog-content.php',
	// The one name the companion Photography Theme looks for in the CRM's website code.
	'features/website/theme-compat.php',
	// D15: the locked-state explainer screen for both Website sections.
	'features/website/builder-explainer.php',
	// D15: front-end preview mode for the MkPortal editors (unsaved-edit overlay).
	'features/website/builder-preview.php',
	// D14: 301s for the retired offering/portfolio URLs. Any-theme mode only.
	'features/website/legacy-redirects.php',
	// D15: the one sentence an exposed single prints when no template claims it.
	'features/website/builder-empty-state.php',
	'features/website/archives.php',
	'features/website/admin-redirects.php',
	'features/website/shortcodes.php',
	'features/website/public-query.php',
	'features/expenses/domain.php',
	'features/invoices/domain.php',
	'features/invoices/sales-tax.php',
	'features/invoices/appointment-invoicing.php',
	'features/invoices/line-enforcement.php',
	'features/invoices/milestone-service.php',
	// The Sessions workspace chat pane.
	'shared/job-chat-pane.php',
	'features/sessions/next-action.php',
	'features/sessions/open-action-cards-memo.php',
	// Eager, so the lazily loaded edit panels and sessions page can lay out session money with it.
	'features/sessions/value-summary.php',
	'features/clients/financial-standing.php',
	'shared/pricing-lines.php',
	'features/calendar/appointments.php',
	'features/appointment-types/domain.php',
	'features/calendar/domain.php',
	// The weekly hours and the home location that Settings saves (the handlers and the browser-drawn pages call them).
	'features/calendar/settings-save.php',
	// The credit link sunrise-sunset.org asks for beside its sun times (the calendar's golden hour card and the session page's golden hour row).
	'features/calendar/sun-times-credit.php',
	// Calendar quick-create's last step: the session type's questionnaire, then the created hook.
	'features/calendar/quick-session-create.php',
	// Booking confirmation for sessions staff or a quote create; online booking sends through it too.
	'features/sessions/booking-confirmation-staff.php',
	// The event pane's Paperwork & money rows, also listed on the phone's session detail.
	'features/calendar/paperwork-rows.php',
	'features/calendar/pdf.php',
	'features/calendar/booking-occupancy.php',
	// A session type's own weekly hours or limited dates, honoured by booking with or without an add-on.
	'features/calendar/session-type-availability.php',
	'features/calendar/session-type-availability-booking.php',
	// What a session at a date, time and length would collide with: every staff save and time picker reads it.
	'features/calendar/slot-conflicts.php',
	// Time the owner blocked off as a conflict: a session cannot go into a block, a block cannot go over a session.
	'features/calendar/slot-blocks.php',
	// The dates a new block of time may have: a start in the past or an end before the start is refused with a message.
	'features/calendar/block-dates.php',
	// Remove a block of time and its Undo (the Undo request needs the kind on every admin request).
	'features/calendar/blocked-undo.php',
	// A fresh calendar nonce through Heartbeat for a Calendar left open long.
	'features/calendar/nonce-refresh.php',
	'features/payment-records/domain.php',
	'features/invoices/document.php',
	'features/invoices/pdf.php',
	// The document sheet the invoice and quote sheets are built from (their PDFs, staff views and editor previews).
	'shared/document-sheet.php',
	// The invoice sheet: one HTML invoice for the PDF, the staff view and the editor preview.
	'features/invoices/sheet.php',
	// Line items from the editor's posted rows, matched to the stored lines: the save and the preview.
	'features/invoices/line-items-input.php',
	'features/invoices/sheet-input.php',
	'features/invoices/sheet-html.php',
	'features/doc-templates/domain.php',
	'features/doc-templates/messages.php',
	'features/doc-templates/post-sign-banner.php',
	'features/doc-templates/pdf.php',
	'shared/activity-log.php',
	'shared/entity-updates.php',
	'shared/activity-log-hooks.php',
	// The activity log's other parts: what each type is, the sentence a row reads as, the newer
	// listeners, the version 2 backfill, and the studio-wide feed (Overview card, Activity page).
	'shared/activity-types.php',
	'shared/activity-lines.php',
	'shared/activity-line-sentences.php',
	'shared/activity-line-sentences-more.php',
	'shared/stored-text.php',
	'shared/activity-stored-formats.php',
	'shared/activity-log-hooks-more.php',
	'shared/activity-log-upgrade.php',
	'shared/activity-feed.php',
	'features/workflows/post-type.php',
	'features/workflows/domain.php',
	'features/workflows/seed-guard.php',
	'features/workflows/engine.php',
	'features/login-customizer/domain.php',
	'features/login-customizer/fonts.php',
	// The token that lets the site's own sign-in POST through at wp-login.php.
	'features/login-customizer/entry-token.php',
	// Failed sign-in lockout, lost-password account hiding, reserved login slugs.
	'features/login-customizer/login-guard.php',
	// With the custom login address on, the password reset runs on wp-login.php, where its cookie survives.
	'features/login-customizer/reset-password.php',
	'features/login-customizer/screen-text.php',
	'features/login-customizer/login-code.php',
	'features/login-customizer/login-code-screen.php',
	'features/login-customizer/staff-landing.php',
	// Someone signed in who opens the sign-in screen goes on to the portal or the CRM.
	'features/login-customizer/signed-in-visit.php',
	'features/galleries/domain.php',
	// A client's first look at their gallery, for the studio's activity log. Core: the gallery is a client page.
	'features/galleries/views.php',
	'features/galleries/image-proxy.php',
	'features/galleries/preview-warm.php', // A gallery's photo sizes made ahead of time, after uploads and publishing.
	// Audit A6-03: rate limiting, slot holds (double-booking) and capture
	// locks (double-charge). Loaded only as a side effect of 9 unrelated
	// files; loader.php stays idempotent via MANKAI_PI_LOADED, so those guarded
	// call sites simply no-op now.
	'features/payment-integrity/loader.php',
	'features/payment-integrity/rate-limit.php',
	'features/payment-integrity/slot-holds.php',
	'features/payment-integrity/capture-locks.php',
	'features/payment-integrity/paypal.php',
	'features/payment-integrity/reconciliation.php',
	'features/payment-integrity/stripe-pending.php',
	// An online booking that reached Pay and was never paid: its hook, and the slim copy kept while the API listens.
	'features/payment-integrity/abandoned-checkouts.php',
	'features/print-orders/domain.php',
	'features/print-catalog/renderer.php',
	'features/print-catalog/stock-text.php',
	'features/print-catalog/shops.php',
	'features/print-catalog/editor.php',
	'features/forms/domain.php',
	'features/forms/stock-text.php',
	'features/forms/lead-status-labels.php',
	'features/forms/sanitize-keep-percent.php',
	'features/forms/redirect-url.php',
	// Delete an intake form and its Undo (the Undo request needs the kind on every admin request).
	'features/forms/delete-undo.php',
	'features/forms/file-uploads.php',
	// A lead's status hook, a lead's language, and the marketing box on the contact and booking forms with its Settings card.
	'features/forms/lead-status-changed.php',
	'features/forms/lead-locale.php',
	'features/forms/consent-box.php',
	'features/forms/consent-box-settings.php',
	'features/coupons/domain.php',
	'features/gift-cards/domain.php',
	'features/gift-cards/apply-guards.php',
	'features/gift-cards/messages.php',
	'features/gift-cards/held-balance-email.php',
	'features/gift-cards/column-filter-source.php',
	'features/gift-cards/purchase-refunds.php',
	'features/gift-cards/history-text.php',
	'features/calendar/booking-settings.php',
	'features/sessions/type-addons.php',
	// Whether the booking page offers a type's add-ons (only when the add-ons module is present).
	'features/sessions/booking-addons-offered.php',
	// A session staff create takes its type's price and deposit, as a booking does (hooked to session creation).
	'features/sessions/type-price.php',
	'features/session-types/colors.php',
	// Extra photos on a session type; the foundation sanitizer and the save handler call its helper.
	'features/session-types/extra-images.php',
	// Sessions keep their type's details from booking on. Core: bookings are made on the public site.
	'features/sessions/package-lock.php',
	// Session-type categories + the `category` / `portfolio_url` helpers the
	// foundation sanitizer calls. Core, not staff-only: the `/book/` services
	// page is a public route and groups its rows through these.
	'features/session-types/categories.php',
	// Its request checks and per-category counts (the manager's handler and the browser-drawn page share them).
	'features/session-types/categories-requests.php',
	// Session-type archive (the `archived` / `archived_at` flags). Core for the
	// same reason: every public picker filters archived rows out through it.
	'features/session-types/archive.php',
	// A type's own availability (the add-on's settings) carried over untouched by the save paths.
	'features/session-types/availability-storage.php',
	// Saving one session type: the editor's form handler and the browser app's save both call it.
	'features/session-types/save.php',
	// The shared package card. Core, not staff-only: the offering single and the
	// public /book/ services page both render through it, and it must work with
	// the public widget kit absent.
	'features/session-types/package-card.php',
	// Booking app branding, FAQ data and the session-type picker grid. Eager,
	// not lazy: the booking app is a public route, and these read the
	// session-type add-on and booking-URL helpers above.
	'features/booking-app/branding.php',
	'features/booking-app/faq.php',
	'features/booking-app/render.php',
	'portal/booking-picker.php',
	// Canonical contact identity. The mankai_comm_* aliases it carries are now the
	// only definitions of those names — src/features/inbox/communication.php,
	// imap.php, smtp.php and the provider layer were deleted in CONV-03.
	'features/contacts/schema.php',
	'features/contacts/identity.php',
	'features/contacts/lead-email-match.php',
	// Conversation cron schedules + the one-minute tick. Owns mankai_every_5min and
	// mankai_every_15min, which the deleted inbox module used to register.
	'features/conversations/cron.php',
	// Conversations: the communication source of truth. schema before events,
	// events before domain (domain logs on every write), participants last.
	'features/conversations/schema.php',
	'features/conversations/events.php',
	'features/conversations/domain.php',
	'features/conversations/messages-window.php',
	'features/conversations/participants.php',
	// Token security: tokens issue/validate, access exchanges them for a scoped
	// session cookie, media signs participant-bound attachment URLs.
	'features/conversations/tokens.php',
	// Email claims: anonymous visitor proves an address without enumeration.
	'features/conversations/claims.php',
	// Merge: two conversations that turn out to be the same person.
	'features/conversations/merge.php',
	'features/conversations/access.php',
	'features/conversations/media.php',
	// Notifications: rules, queueing, workers, and the tokenized mute endpoint.
	'features/conversations/notify.php',
	// The staff Messages tabs and their counts. Core, not staff-only: every Messages badge reads the
	// Needs Reply count, and a push built while a client posts (a public request) carries it.
	'features/conversations/staff-buckets.php',
	'features/conversations/unread-summary.php',
	'features/conversations/mute.php',
	// Satisfaction rating on a closed thread. After notify.php: reads its settings.
	'features/conversations/csat.php',
	// Close vs archive: how a thread ends and whether it can come back.
	'features/conversations/lifecycle.php',
	// Away message. Business hours come from the calendar's weekday availability,
	// never from a second schedule of its own.
	'features/conversations/availability.php',
	// Transcript download. Eager so admin_post_mankai_conv_transcript is registered on
	// every admin request, not only on the conversations route.
	'features/conversations/transcript.php',
	// The chat bubble's colour: the choice and what the launcher works out from it.
	'features/conversations/widget-color.php',
	// Live-chat settings form + its admin_post save handler.
	'features/conversations/widget-settings.php',
	// Tokenized portal URLs: parsed on template_redirect. Not a managed page —
	// extra segments break exact relative_path matching in routing.php.
	'features/conversations/route.php',
	// Conversation REST under mankai-crm/v1 — first production caller of
	// mankai_conv_post_message(), which is what wakes the notification engine.
	'features/conversations/rest.php',
	'features/conversations/thread-pops-assets.php',
	'features/conversations/public-rest.php',
	'features/conversations/widget.php',
	// The guided chat inside the chat bubble: topics from the studio's own setup, no conversation until a visitor writes or a person joins.
	'features/guided-chat/load.php',
	'features/conversations/context.php',
	'features/conversations/context-asserted.php',
	'features/conversations/script-words.php',
	// Leads that automated mail made: marked when created and by a one-time sweep, left out of New inquiries. Core: leads are made on public requests and in cron.
	'features/clients/automated-leads.php',
	// One write API for staff Remind: card + one typed email. After cards + action items.
	'shared/client-obligation.php',
	'features/conversations/legacy-requests-migrate.php',
	'features/conversations/portal-components.php',
	'features/conversations/portal-drawer.php',
	'features/quotes/domain.php',
	'features/quotes/pdf.php',
	// Once: the quote PDFs older versions kept in uploads/quote-pdfs move into the private folder.
	'features/quotes/pdf-migrate.php',
	'portal/routing.php',
	// The retired Deliverables page: its old address redirects to Galleries, and its leftover page is trashed once.
	'portal/retired-deliverables.php',
	'portal/managed-pages-guard.php',
	// Client portal pages refuse framing by other sites (clickjacking).
	'portal/frame-guard.php',
	'portal/theme-nav.php',
	'portal/pwa-surface.php',
	'portal/pwa-sheets.php',
	'portal/toast-labels.php',
	'portal/pwa-install.php',
	'portal/shell.php',
	'portal/settings-page.php',
	'portal/support-page.php',
	'portal/transactions.php',
	'portal/dashboard.php',
	'portal/dashboard-home.php',
	'portal/activity-list.php',
	'portal/sessions-list.php',
	'portal/session-view.php',
	'portal/session-view-page.php',
	'portal/session-view-bill.php',
	'portal/gallery-list.php',
	'portal/gallery-view-register.php',
	'portal/gallery-zip-download.php',
	'portal/print-shop.php',
	'portal/print-orders-page.php',
	'portal/unified-gallery.php',
	'portal/invoices-list.php',
	'portal/sheet-page.php',
	'portal/invoice-view-page.php',
	'portal/bill-pay.php',
	'portal/documents-page.php',
	'portal/booking-form-register.php',
	// Public booking route (D13). Eager: it owns a front-end URL and hooks
	// template_redirect, so it cannot wait for a shortcode to be rendered.
	'portal/booking-route.php',
	'shell/minibrain-register.php',
	// The day a session type is open, cut into start times: the booking page's times and the server's check of a submitted time read it.
	'features/calendar/quick-slot-grid.php',
	'features/calendar/quick-slots.php',
	// The staff calendar's week start and clock in a staff language that is not the site's.
	'features/calendar/week-clock.php',
	// Which days of a month have a free time: the staff pickers gray the rest.
	'features/calendar/quick-month.php',
	// A time staff choose themselves, outside the studio's hours: checked against sessions and time blocks only.
	'features/calendar/quick-chosen-time.php',
	'portal/gift-card-purchase.php',
	'portal/questionnaire-view.php',
	'portal/questionnaire-conditions.php',
	'portal/shortcodes.php',
	'portal/assets.php',
	'portal/quote-view.php',
	'portal/quote-view-parts.php',
	'portal/quote-view-answer.php',
	'portal/quote-view-ajax.php',
	'integrations/jetformbuilder.php',
	'integrations/stripe.php',
	'integrations/stripe-webhook-url.php',
	'integrations/stripe-refunds.php',
	'integrations/paypal-refunds.php',
	'integrations/paypal-webhooks.php',
	'integrations/webhooks-cron.php',
	// The public widget kit (studio details, design kit, widget renderers, their
	// stylesheets). Must load before the Elementor widget layer, which reuses its
	// asset registration helpers.
	'website/bootstrap.php',
	// The Brand (the website design kit, read and saved for the emails too) and the email Looks, after the kit.
	'features/brand/brand.php',
	'features/email-studio/looks.php',
	// Optional Elementor widget compatibility. Inert unless Elementor loads.
	'integrations/elementor/bootstrap.php',
	'features/dashboard/renderer.php',
	'shell/notices.php',
	'shell/system-pages.php',
	// features/bookkeeping/analytics.php intentionally NOT loaded. Its 22 functions
	// (chart series, top-clients widget, supplemental styles) only ran from the
	// removed Bookkeeping page renderer; calls in renderer.php are guarded by
	// function_exists() so this file is dead weight at runtime.
	// Bookkeeping shared helpers stay core: invoices/document.php and the
	// Assets & Files surfaces call its entity/label helpers at render time.
	'features/bookkeeping/renderer.php',
	// Filebase stays core: media-reference hooks must observe deletions from
	// every context (portal AJAX, cron cleanup, admin).
	'features/filebase/domain.php',
	'features/filebase/usage-table.php',
	'features/filebase/usage.php',
	// Public intake forms render on arbitrary frontend pages.
	'features/forms/intake-renderer.php',
	'features/system-health/health.php',
	'features/system-health/connectivity.php',
	// Which accounts run the site: the edit-user save in shell/actions.php refuses them, whichever caller loaded it.
	'features/clients/runs-site.php',
	// shell/actions.php stays core: it mixes staff handlers with URL/link
	// helpers referenced from portal render paths.
	'shell/actions.php',
	// Admin-bar shortcut must load on the public site (logged-in staff),
	// not only inside wp-admin (PERF-003 staff set is skipped on the front).
	'shell/admin-bar.php',
	// The staff phone app's services (login length, fresh nonces, push, offline pages, install prompt). Core: the
	// login hooks run on wp-login.php and push listens to what clients do on public pages.
	'phone-app/bootstrap.php',
	// The Mankai API (src/api/): only hooks on every request; its catalog is read the first time something asks.
	'api/boot.php',
);

/*
 * PERF-003: staff-surface modules. These register wp-admin pages, MkPortal
 * renderers, wp_ajax_/admin_post_ handlers, and workspace providers — none of
 * which are needed on public frontend requests (client portal pages, booking,
 * galleries, the WooCommerce shop, the blog…). They load only when the request
 * context can actually reach them:
 *   - any wp-admin request (covers admin-ajax.php and admin-post.php),
 *   - the /mkportal staff shell (frontend URI),
 *   - cron / WP-CLI / REST (background workers may need staff helpers).
 *
 * Rollback switch: define MANKAI_PORTAL_MONOLITHIC_BOOT (wp-config.php) or set
 * option mankai_portal_context_boot_disabled=1 to restore the old load-everything
 * behavior without a code change.
 */
$mankai_portal_staff_files = array(
	// Entity pickers for the native action-request and manual-payment forms.
	'shared/entity-choices.php',
	// Sessions native update form not yet migrated to src/features/sessions/ - kept under includes/admin/.
	'../includes/admin/native-session-update-form.php',
	'core/lazy-staff-map.php',
	// Setup wizard autosave / test email (admin-ajax) and Finish (admin-post).
	'features/setup-wizard/save.php',
	'shell/settings-tabs.php',
	'features/payment-records/user-account-picker.php',
	'features/payment-records/native-manual-form.php',
	// Record a payment, step by step: who paid, what it is for, then the form (the Overview's Quick actions open it).
	'features/payment-records/payment-chooser-data.php',
	'features/payment-records/payment-chooser-rows.php',
	'features/payment-records/payment-chooser-ajax.php',
	'features/payment-records/payment-chooser-dialog.php',
	'features/expenses/renderer.php',
	'features/payment-records/renderer.php',
	'features/billing-status/renderer.php',
	'features/workspace/workspace-shell.php',
	'features/workspace/script-words.php',
	'features/workspace/record-parts.php',
	'features/workspace/workspace-view-query.php',
	'features/workspace/workspace-ajax.php',
	'features/sessions/workspace-provider.php',
	// What "+ Session" on the Sessions page asks: a client session or a session type.
	'features/sessions/new-session-choice.php',
	// Delete session and its Undo (the Undo request needs the kind on every admin request).
	'features/sessions/delete-undo.php',
	// Cancel invoice and its Undo.
	'features/invoices/cancel-undo.php',
	// Delete an unpaid, unsent invoice and its Undo.
	'features/invoices/delete-undo.php',
	'features/clients/workspace-data.php',
	'features/clients/workspace-provider.php',
	// The quotes list (views, rows, headings) and the view (the quote sheet, its actions).
	'features/quotes/list-labels.php',
	'features/quotes/workspace-data.php',
	'features/quotes/workspace-provider.php',
	'features/quotes/workspace-detail.php',
	'features/quotes/workspace-actions.php',
	// Delete a quote and its Undo.
	'features/quotes/delete-undo.php',
	// The full-screen quote editor (route quotes-edit): page, tab panes, preview + save AJAX.
	'features/quotes/editor.php',
	'features/quotes/editor-panes.php',
	'features/quotes/editor-details.php',
	'features/quotes/editor-ajax.php',
	'features/invoices/workspace-data.php',
	'features/invoices/workspace-provider.php',
	// The invoice view: the invoice sheet under a staff-only strip.
	'features/invoices/workspace-detail.php',
	// The full-screen invoice editor (route invoices-edit): page, tab panes, preview + save AJAX.
	'features/invoices/editor.php',
	'features/invoices/editor-panes.php',
	'features/invoices/editor-ajax.php',
	'features/print-orders/workspace-data.php',
	'features/print-orders/workspace-provider.php',
	'features/clients/entity-panel-ajax.php',
	// Delete a lead and its Undo (the Undo request needs the kind on every admin request).
	'features/clients/lead-delete-undo.php',
	'features/clients/lead-quick-add.php',
	'features/session-types/renderer.php',
	'features/account-settings/renderer.php',
	'features/onboarding/onboarding.php',
	'features/onboarding/renderer.php',
	'features/import/clients-import.php',
	'features/import/import-step-nodes.php',
	'features/conversations/staff-list.php',
	'features/conversations/quick-responses.php',
	// Chat assistant settings cards (the topics and the wording editor) and the live chat request cards in the CRM.
	'features/guided-chat/settings-ui.php',
	'features/guided-chat/settings-presets.php',
	'features/guided-chat/settings-nodes.php',
	'features/guided-chat/settings-wording-nodes.php',
	'features/conversations/widget-settings-nodes.php',
	'features/guided-chat/staff-requests.php',
	'features/conversations/staff-workspace.php',
	'features/conversations/staff-workspace-assets.php',
	// A fresh Messages token through Heartbeat for a Messages tab left open long.
	'features/conversations/nonce-refresh.php',
	'features/conversations/staff-workspace-links.php',
	'features/conversations/staff-draft.php',
	'features/conversations/staff-archive.php',
	'features/calendar/appointments-hub.php',
	'features/appointment-types/renderer.php',
	'features/system-health/renderer-register.php',
	'features/studio-storage/page.php',
	// The walk-through page (Website analytics, Money review) and its PDF reports.
	'shared/deck.php',
	'shared/report-pdf.php',
	// The Overview (route _dashboard): data, page, sections, the To do card, Quick actions.
	'features/dashboard/overview-data.php',
	'features/dashboard/overview-page.php',
	'features/dashboard/overview-sections.php',
	'features/dashboard/overview-todo.php',
	'features/dashboard/overview-todo-sources.php',
	'features/dashboard/overview-todo-sessions.php',
	'features/dashboard/overview-todo-followups.php',
	'features/dashboard/overview-activity.php',
	'features/dashboard/quick-actions.php',
	// Activity: the list the Overview's Activity card opens (Overview > All activity), one of the records pages: its filters, its query, its table and its CSV export.
	'features/activity/rows.php',
	'features/activity/registration.php',
	'features/activity/list-request.php',
	'features/activity/list-query.php',
	'features/activity/list-columns.php',
	'features/activity/list-rows.php',
	'features/activity/activity-page.php',
	'features/activity/report.php',
	// The browser-drawn app: which routes the browser draws, the one data door (admin-ajax and REST) and the page's
	// mount. Its resources' files load only when a request asks for one of their operations.
	'app/load.php',
	// Website analytics read from Koko Analytics: the Overview card, Studio › Website › Analytics,
	// and the Settings › Integrations card.
	'features/website-analytics/providers.php',
	'features/website-analytics/koko.php',
	'features/website-analytics/summary.php',
	'features/website-analytics/registration.php',
	'features/website-analytics/overview-card.php',
	'features/website-analytics/analytics-page.php',
	'features/website-analytics/analytics-slides.php',
	'features/website-analytics/report.php',
	'features/website-analytics/settings-card.php',
	// Mileage log (free, so a studio keeps it whatever add-ons are active): trips, dated rates, the deduction the Money review shows.
	'features/mileage/storage.php',
	// Money review (Money › Bookkeeping): income, expenses, what sells, what's owed, and the reports to keep.
	'features/money-review/registration.php',
	'features/money-review/ledger.php',
	'features/money-review/figures.php',
	'features/money-review/summary.php',
	'features/money-review/review-page.php',
	'features/money-review/review-slides.php',
	'features/money-review/review-slides-more.php',
	'features/money-review/reports.php',
	'features/money-review/report-csv.php',
	'features/money-review/report-review-pdf.php',
	'features/money-review/report-review-pdf-more.php',
	'features/money-review/report-statement-pdf.php',
	'features/money-review/report-year-pdf.php',
	// WordPress's own privacy tools: Mankai's exporters and erasers (Tools > Export / Erase Personal Data) and the
	// suggested privacy policy text. Free. Only the registration loads here; each unit loads when WordPress calls it.
	'features/privacy/register.php',
	'shell/menu.php',
	// The staff CSS bundles built on the site when the zip ships no assets/css/dist/ (before the enqueue that uses them).
	'shell/desktop-assets-enqueue.php',
	'features/payment-records/ajax.php',
);

/*
 * Cut 2 lazy bodies. Listed for ARCH-001 / BootstrapManifestTest. Not in the
 * eager foreach. Loaded by mankai_portal_lazy_require() on the matching route, or
 * by mankai_portal_lazy_require_all() when MANKAI_PORTAL_MONOLITHIC_BOOT / option
 * mankai_portal_lazy_boot_disabled is on.
 *
 * Phase 07: staff page renderers. Registrar is core/lazy-staff-map.php (data
 * only). Fat paths stay here so the manifest still sees them. Do not put
 * these fats back in $mankai_portal_staff_files.
 */
$mankai_portal_lazy_files = array(
	'features/system-health/renderer.php',
	'features/sessions/sessions-page.php',
	'features/sessions/edit-panels.php',
	'features/sessions/reassign-client.php',
	'features/sessions/golden-hour.php',
	'features/sessions/details-panel.php',
	'features/sessions/details-edit-panel.php',
	'features/sessions/payment-panel.php',
	'features/sessions/balance-choice.php',
	'features/invoices/old-links.php',
	'features/invoices/workspace-ajax.php',
	'features/forms/form-builder-page.php',
	'features/galleries/renderer.php',
	'features/clients/leads-page.php',
	'features/clients/users-page.php',
	'features/doc-templates/renderer.php',
	'features/workflows/workflows-page.php',
	'features/calendar/calendar-page.php',
	'features/comm-settings/renderer.php',
	'features/quick-emails/stock-text.php',
	'features/quick-emails/renderer.php',
	'features/coupons/renderer.php',
	'features/gift-cards/renderer.php',
	'features/login-customizer/settings-renderer.php',
	'features/setup-wizard/renderer.php',
	'features/email-customizer/renderer.php',
	'../includes/admin/settings-page.php',
	'portal/booking-form.php',
	'portal/gallery-view.php',
	'features/print-orders/renderer.php',
	'features/print-orders/edit-panels.php',
	'shell/settings.php',
	'shell/settings-kit.php',
	'shell/settings-scripts.php',
	'shell/settings-invoicing-panel.php',
	'shell/minibrain.php',
	'features/clients/list-hub.php',
	// The personal-data tools in the Clients pane (export and erase through WordPress's privacy requests).
	'features/privacy/client-actions.php',
);

// Test/CI hook: return the FULL manifest (core + staff) without loading any
// module so the required-module list can be validated in isolation (ARCH-001).
if ( defined( 'MANKAI_PORTAL_BOOTSTRAP_MANIFEST_ONLY' ) && MANKAI_PORTAL_BOOTSTRAP_MANIFEST_ONLY ) {
	return array_merge( $mankai_portal_files, $mankai_portal_staff_files, $mankai_portal_lazy_files );
}

if ( ! function_exists( 'mankai_portal_boot_context_wants_staff' ) ) {
	/**
	 * Whether the current request can reach staff-surface code (PERF-003).
	 *
	 * Evaluated once at plugin load — deliberately conservative: any context
	 * that might dispatch staff pages, AJAX, background jobs, or CLI loads the
	 * full module set. Only plain public frontend requests skip it.
	 *
	 * @return bool
	 */
	function mankai_portal_boot_context_wants_staff() {
		if ( defined( 'MANKAI_PORTAL_MONOLITHIC_BOOT' ) && MANKAI_PORTAL_MONOLITHIC_BOOT ) {
			return true;
		}
		if ( get_option( 'mankai_portal_context_boot_disabled' ) ) {
			return true; // Runtime rollback switch (no code change needed).
		}
		if ( is_admin() ) {
			return true; // wp-admin, admin-ajax.php, admin-post.php.
		}
		if ( ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return true;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return true;
		}

		$uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( '' !== $uri ) {
			// Staff shell (frontend rewrite) — slug default 'mkportal'.
			$staff_slug = defined( 'MANKAI_ADMIN_PORTAL_SLUG' ) ? MANKAI_ADMIN_PORTAL_SLUG : 'mkportal';
			if ( false !== strpos( $uri, '/' . $staff_slug ) || false !== strpos( $uri, 'mankai_admin_portal' ) ) {
				return true;
			}
			// REST requests before REST_REQUEST is defined (Plain permalinks send them to ?rest_route=).
			$rest_prefix = function_exists( 'rest_get_url_prefix' ) ? rest_get_url_prefix() : 'wp-json';
			if ( false !== strpos( $uri, '/' . $rest_prefix . '/' ) || false !== strpos( $uri, 'rest_route=' ) ) {
				return true;
			}
		}

		return false;
	}
}

if ( mankai_portal_boot_context_wants_staff() ) {
	$mankai_portal_files = array_merge( $mankai_portal_files, $mankai_portal_staff_files );
}

if ( ! function_exists( 'mankai_portal_bootstrap_manifest' ) ) {
	/**
	 * Return the required-module manifest (relative to src/).
	 *
	 * Exposed so tests and System Health can validate that every entry exists on
	 * disk — a silently skipped module was the root cause of ARCH-001 (pricing
	 * lines disabled by a stale filename).
	 *
	 * @return string[]
	 */
	function mankai_portal_bootstrap_manifest() {
		global $mankai_portal_files, $mankai_portal_lazy_files;
		$eager = is_array( $mankai_portal_files ) ? $mankai_portal_files : array();
		$lazy  = is_array( $mankai_portal_lazy_files ) ? $mankai_portal_lazy_files : array();
		return array_values( array_unique( array_merge( $eager, $lazy ) ) );
	}
}

if ( ! function_exists( 'mankai_portal_bootstrap_missing_modules' ) ) {
	/**
	 * Modules listed in the manifest that are missing on disk.
	 *
	 * @return string[] Relative paths that failed to resolve.
	 */
	function mankai_portal_bootstrap_missing_modules() {
		global $mankai_portal_missing_modules;
		return is_array( $mankai_portal_missing_modules ) ? $mankai_portal_missing_modules : array();
	}
}

if ( ! function_exists( 'mankai_portal_bootstrap_flag_missing_module' ) ) {
	/**
	 * Record one missing required module (ARCH-001).
	 *
	 * Callable after the manifest loop has finished, so a subsystem that loads
	 * through its own entry point - the staff shell, for one - can report a
	 * missing file through the same channel instead of degrading silently or
	 * fataling. The admin notice reads the list when it renders, so entries
	 * flagged later still appear in it.
	 *
	 * @param string $rel Path relative to src/.
	 * @return void
	 */
	function mankai_portal_bootstrap_flag_missing_module( $rel ) {
		global $mankai_portal_missing_modules;
		if ( ! is_array( $mankai_portal_missing_modules ) ) {
			$mankai_portal_missing_modules = array();
		}
		$rel = (string) $rel;
		if ( in_array( $rel, $mankai_portal_missing_modules, true ) ) {
			return;
		}
		$mankai_portal_missing_modules[] = $rel;

		// Loud failure, safe degradation: log every miss, surface an admin
		// notice, and let System Health / CI assert on the same source of truth.
		if ( function_exists( 'mankai_log' ) ) { // core/log.php can itself be the module that is missing.
			mankai_log( 'Mankai CRM bootstrap: required module missing: src/' . $rel );
		}

		if ( ! function_exists( 'add_action' ) ) {
			return;
		}
		static $notice_registered = false;
		if ( $notice_registered ) {
			return;
		}
		$notice_registered = true;
		add_action(
			'admin_notices',
			function () {
				if ( ! current_user_can( 'manage_options' ) ) {
					return;
				}
				$missing = mankai_portal_bootstrap_missing_modules();
				echo '<div class="notice notice-error"><p><strong>'
				. esc_html__( 'Mankai CRM: required plugin modules are missing. The installation is incomplete or corrupted. Reinstall the plugin.', 'mankai-crm' )
				. '</strong></p><ul style="list-style:disc;margin-left:1.5em;">';
				foreach ( $missing as $rel ) {
					echo '<li><code>src/' . esc_html( $rel ) . '</code></li>';
				}
				echo '</ul></div>';
			}
		);
	}
}

$mankai_portal_missing_modules = array();

foreach ( $mankai_portal_files as $mankai_portal_rel ) {
	$mankai_portal_abs = $mankai_portal_src_root . str_replace( array( '/', '\\' ), DIRECTORY_SEPARATOR, $mankai_portal_rel );
	if ( file_exists( $mankai_portal_abs ) ) {
		require_once $mankai_portal_abs;
	} else {
		// ARCH-001: never skip a required Free module silently.
		mankai_portal_bootstrap_flag_missing_module( $mankai_portal_rel );
	}
}


if ( function_exists( 'mankai_portal_lazy_boot_disabled' ) && mankai_portal_lazy_boot_disabled() && function_exists( 'mankai_portal_lazy_require_all' ) ) {
	mankai_portal_lazy_require_all();
}

$mankai_portal_enhanced_loader = $mankai_portal_src_root . 'shell' . DIRECTORY_SEPARATOR . 'enhanced-nav' . DIRECTORY_SEPARATOR . 'enhanced-nav-loader.php';
if ( file_exists( $mankai_portal_enhanced_loader ) ) {
	require_once $mankai_portal_enhanced_loader;
} else {
	// Previously degraded silently: the staff shell simply never booted.
	mankai_portal_bootstrap_flag_missing_module( 'shell/enhanced-nav/enhanced-nav-loader.php' );
}

$mankai_portal_admin_shell_loader = $mankai_portal_src_root . 'shell' . DIRECTORY_SEPARATOR . 'loader.php';
if ( file_exists( $mankai_portal_admin_shell_loader ) ) {
	require_once $mankai_portal_admin_shell_loader;
} else {
	// Previously degraded silently, serving a decoy hub page with no log line.
	mankai_portal_bootstrap_flag_missing_module( 'shell/loader.php' );
}
