## 1.1.8 - 2026-11-15

- Most staff screens are now drawn by your browser from your data: moving between them no longer reloads the page, and a screen you came from opens again at once. This is on for every site; a site that had saved its own list of screens keeps it.
- If a screen ever misbehaves, System Health has a Browser-drawn screens row with Turn off: it brings back the classic pages straight away (Turn on switches back). Then tell us which screen and what you did.
- The older page-by-page versions of 33 screens are removed, among them Invoices, Quotes, Calendar, Galleries, Messages, Coupons, Gift cards and Workflows. They stay drawn by your browser even with the switch off. Old links to them, in bookmarks and in emails you sent before, still open the right screen.
- A new loader: the Mankai flower that flows into a ring, shown only when a move takes more than a moment.
- The Overview's golden hour note is now the last line of Coming up.
- Phone app: the bar at the bottom is Home, Sessions, Messages, Calendar and More. More is its own page with Clients, Today's Tasks, Expenses, Mileage, Marketing and your account.
- Marketing on the phone is rebuilt: Photos, Words and Look open as pop-ups, Download and Share sit at the top, colours can be changed, and a photo can be dragged and pinched into place.
- Marketing no longer writes a caption, on the phone or the computer. Pieces saved with one still open. On light looks the text colour can be changed too.
- The chat bubble on your website has a new look, charcoal by default, and its colour is a setting: Chat bubble colour, on the Chat assistant page.
- A visitor's live chat request now reaches your screen within seconds.
- A permission check was tightened.
- A font is offered only when its files are installed; a saved choice for a font that is not there shows in Montserrat.
- Three sample photos without a recorded source are replaced with documented public domain and CC0 pictures.
- For developers: six Settings hooks that printed cards and panels now hand back nodes under new filter names (mankai_admin_portal_settings_booking_card_nodes, _gallery_uploads_card_nodes, _integrations_card_nodes, _login_look_start_nodes, _login_look_end_nodes, _login_drawer_nodes; the login rows filter is _login_summary_part_nodes); code still on the old names keeps working, printing in the same place with the same arguments.

## 1.1.7 - 2026-11-13

- The staff phone app is part of the free plugin. On a phone, staff get today's tasks, the calendar, sessions, clients, messages and expenses; the app can be added to the home screen, keeps saved pages readable offline, and can show notifications on the devices a staff member turns them on for. Phones no longer see a Pro note in its place.
- Every saved workflow that is switched on runs in the free plugin, including workflows written with Mankai Pro's workflow builder. The Workflows list turns one on or off, deletes it with Undo and shows what it does. Writing workflows stays in Pro. On a site without the builder, workflows that were switched on are paused once at this update so they do not suddenly start emailing clients; the Workflows list says which, with Turn on for each and Turn all on. A site with Mankai Pro keeps its workflows running.
- New sites keep private client files in a protected folder inside uploads (uploads/mankai-crm/). Existing sites keep their private files where they are, and nothing moves by itself. Move files in System Health tests the server first and asks before moving where that would weaken protection; a move copies every file, checks each copy, switches over only when all of them match, and leaves the old folder for the studio to delete. System Health also checks the protected folder and repairs a missing guard file.
- System Health no longer shows or copies the private folder's full path.
- System Health's Private media vault row says OK when the files are outside uploads and cannot be reached from the web, instead of a yellow warning.
- Address lookups (OpenStreetMap) and sun times (sunrise-sunset.org) are off until the studio switches each on under Settings, Golden hour. A site that had a home address or coordinates saved sees a one-time note on the Overview about it. The "Powered by Mankai CRM" line on the studio's login page has its own checkbox under Settings, General, off on every site.
- Latitude and longitude typed on the Golden hour settings are saved.
- A studio that has just installed Mankai CRM and presses Activate lands in the Setup Wizard once, instead of the Plugins list.
- Private client file pages are not reachable by the public: for anyone who is not staff or the file's owner, a private file's address answers "not found" however it is reached, and nobody can comment on a private file.
- A gallery in the Trash no longer opens for its client or by its link.
- The Clients screens and the edit-user form change clients and leads only; an administrator's details are changed by that person or on WordPress's own Users screen.
- Staff permissions carry Mankai's own names. The old names stay on each role for this release, so going back to 1.1.6 loses nobody's access.
- On the blog post editor, + Gallery and + Image work again, and quick responses can be edited and deleted again.
- Staff pages ask the server for less: the Today's Tasks count, the Messages unread summary and waiting chats are printed with the page instead of asked for right after it, a Messages tab nobody is using checks in less often, photos in the Galleries list and the gallery editor are kept by the browser between views, and every CRM page loads its stylesheets in bundles. System Health says whether PHP's code cache has room.
- A Stripe booking that cannot start (a gift card refused, the signed agreement changed, Stripe unavailable) gives the time slot and the gift card back at once instead of holding them until they expire. A guest sees the same gift card answer on the booking form as when the booking is sent. A client's reply sent without JavaScript no longer drops attachments without a word.
- A file sent into private storage lands there or is refused, even when a media-folder plugin changes where uploads go.
- The old Deliverables page keeps only its redirect: its address still opens Galleries, and gallery emails use {{galleries_url}} ({{deliverables_url}} still works in emails a studio saved).
- "Delete all CRM data too" also removes the plugin's folder in uploads and, after a move, the folder the files were moved from. It deletes only folders the plugin made and named.
- Removing the plugin with "Delete all CRM data too" also removes what Marketing and Tips keep (saved drafts and their pictures, brand settings and the marks they leave), and a scheduled Move files job is no longer left behind.
- Nothing in the free plugin mentions or asks about a licence: locked features are left out instead of shown with an upgrade note. A session type saved with weekly hours or limited dates keeps them for booking, and videos already in a gallery stay visible and playable, with or without Mankai Pro.
- The readme lists every outside service the plugin can contact, with what is sent, when, and links to each one's terms and privacy policy; the suggested privacy policy text does the same.
- Many small fixes and a tidier code base: requests are read and output escaped in one way throughout.
- Links in the contact form keep characters such as %20.
- A link a visitor pastes into the contact form reaches the studio's notification email whole, and the Clients drawer shows the enquiry's Notes as typed.
- The notices at the top of the CRM (the email-moving notice, the plain-permalinks alert and Mankai needs attention) now span the page on Sessions, Invoices and Quotes instead of sitting in the narrow list column.
- System Health tests the private folder again a minute after it said the folder was open, and always after Force refresh, and its notice no longer says its sentence twice.
- The setup wizard's welcome names the number of steps it really has.
- On a site with Mankai Pro installed but not licensed, the Workflows list says the licence is not active instead of calling Pro a separate plugin.
- Workflows, Run history shows a session title with a dash as typed. Two emails (the client message email and the setup wizard's test email) use the studio's name instead of the site title.
- A client who opens an invoice on a site with no payment processor connected reads one plain line, Online payment is not set up yet, with the Apply a gift card link, instead of a PayPal panel that says PayPal is not configured.

## 1.1.6 - 2026-11-09

- Galleries replaces the client's Deliverables page. It lists every gallery the client can open, proofing and delivered, with or without a session, and one past its closing date (its page offers Ask for more time). A card without a chosen cover shows the gallery's first photo, and files once attached to a session are listed with their downloads. Galleries sits in the portal header beside Overview and Messages and in the phone menu, and old Deliverables links, emails and bookmarks open it.
- The "Your photos are ready" email's button reads "View your photos" and opens the delivered gallery itself. A saved button text is updated only where it was still the stock "View deliverables", and a gallery email sent by a workflow links to its gallery the same way.
- A gallery made without a session shows on the client's Overview, with Open gallery, and in Activity.
- Client links that used to land on the Overview open what they name: Track your print order opens the latest order from that gallery (and shows only once there is one), print order cards and Activity lines open the order, a questionnaire card opens the questionnaire, a contract card opens the contract, and a gallery email's print shop link opens the gallery.
- Transactions is in the avatar's Account menu on the desktop and the phone.
- The client's activity page is called Activity everywhere: the page, the avatar menu and the greeting.
- Every client portal tab is titled with the page's name and the studio's name, as in "Galleries - Mankai Studio".
- A Galleries card shows no photo when the client cannot open the gallery's images, such as a closed or password-locked gallery, instead of a broken picture.

## 1.1.5 - 2026-11-08

- A chat visitor confirms their email by typing the 6-digit code the chat emails them, instead of opening a link, so typing a client's address into the chat can no longer open that client's conversation for someone else. An old confirm link asks for a new code, and Revoke access closes a chat for good.
- Chat guests' uploads, live chat requests and guided chat requests have hourly and daily limits.
- A Stripe checkout or a PayPal order books one session, for the time it was paid for, and the PayPal webhook records each payment once even when PayPal sends it twice.
- When a paid booking can never be made, for example because the time was taken while the client paid, the PayPal payment is refunded and the studio is told, instead of PayPal sending it again for days. Other refusals keep the payment and book the client when PayPal tries again.
- Once a day the studio is emailed about any Stripe or PayPal booking payment that is still neither booked nor fully refunded after three days: who paid, how much, when, and what to do. It never refunds anything by itself.
- Moving a session to another client also moves its milestone invoices, the payments made on them and the quote it came from.
- A paid-in-full booking with a coupon charges exactly what the session will bill.
- New bookings, sessions made by staff and sessions from an accepted quote show their balance due right away in the Sessions list and on the Overview.
- The Overview Past due card counts the accounts the Invoices list shows as Overdue.
- Balances, totals, tax and currency always come from the plugin's own money code: a loading problem stops with an error instead of showing a client a wrong amount.
- Dates show on the right day on US time zone sites: client updates, session payments, gallery selections, appointment cards, the Today and Up next labels, new invoice due dates, the booking notice day and the overdue count. A date saved in an unusual format still shows as that date.
- A session without a date yet, such as one from a quote accepted before a day was set, shows in the client's portal.
- Staff pages ask the server far less often (one shared check every 12 seconds, much less when the tab is hidden), load the media library only where a photo picker needs it, and the Clients, Overview, Sessions, Calendar and Invoices pages load their records in batches. The Clients list no longer shows a client as a lead when the studio has more than 2,000 sessions.
- Less background work on each page load, which helps on shared hosting.
- Safer handling of client photo addresses, booking form redirect addresses, messages shown from links and guest uploads (stored as they arrived, with no previews made), and the debug log masks email addresses.

## 1.1.4 - 2026-11-08

- First release on WordPress.org.
- Every name Mankai stores or registers in WordPress starts with its own prefix: sessions, payments, galleries, invoices, quotes, leads, forms, expenses, trips and workflows are `mankai_crm_` post types, record fields are stored as `mankai_` plus their name, and the options, custom tables, scheduled events, cookies, shortcodes, script and style handles and the REST namespace (`mankai-crm/v1`) all use `mankai_` or `mankai-`. A site that used Mankai before moves its data once, automatically; System health shows the result, and the webhook addresses and emailed links it already gave out keep working.
- Creating a client no longer sends WordPress's own Login Details email, and the New session wizard sends nothing when its confirmation box is unticked.
- Record payment asks whether to email the client a receipt, and opening an invoice asks first, since it emails the client.
- A contract signed while booking is kept exactly as the client read it.
- Quotes show tax the way the invoice they become will add it, and choosing a session type in a quote asks before adding its price.
- Payment Records and Expense Records CSV exports hold exactly what the lists show.
- Without a payment processor, clients are not offered prints and can still send their gallery extra picks.
- Message attachment links open only for the person they were shown to and for staff.
- Every Save button is green, and many smaller fixes across bookings, the chat bubble, the client portal and the phone app.

## 1.1.3 - 2026-11-04

- Adds WordPress's personal data export and erase tools for client records, and suggested privacy policy text.
- One setting, off on new installs, controls whether Mankai changes how the rest of WordPress looks and behaves. Sites that already used Mankai keep it on.
- The Messages chat bubble for visitors is off on new installs until you turn it on.
- Quotes, coupons, gift cards and expenses are in the free plugin.
- Upgrade notes for Mankai Pro are small, appear on the screen of the feature they describe, and can be dismissed.
- Freemius is opt-in: nothing is sent until you choose Allow & Continue.
- Code names (functions, hooks, constants and classes) now use the `mankai_` prefix, and the text domain is `mankai-crm`.

