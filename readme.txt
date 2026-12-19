=== Withdraw - Right of Withdrawal Button for WooCommerce ===
Contributors: motylanogha
Tags: withdrawal button, right of withdrawal, eu withdrawal button, withdrawal, consumer rights
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Requires Plugins: woocommerce
Stable tag: 1.15.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

One-click EU withdrawal button (Directive 2023/2673) in My Account and order emails, for full or partial withdrawal, with a request log.

== Description ==

Withdraw adds an easy withdrawal function to WooCommerce, aligned with **EU Directive 2023/2673** (the "withdrawal button", Art. 11a): a clear way for customers to declare that they withdraw from a distance contract, in full or per item, within the statutory withdrawal period.

It is a **request-and-log** plugin: it records the customer's withdrawal declaration, emails a confirmation to the customer and a notification to the shop, and tracks the request status in the admin. It never moves money on its own, you process any refund in the normal WooCommerce order screen, matching the legal model where the customer declares and the trader acts.

= What it does =

* **Withdrawal form**: the `[withdraw_form]` shortcode renders the whole flow: look up an order by number and billing email (works for guests too), select items and quantities, then confirm on a step of its own, because Art. 11a(3) wants the confirmation to be a separate control labelled only "confirm withdrawal".
* **Full or partial withdrawal**: the customer chooses how many of each item to withdraw from, and can come back for the rest of the order later: each line offers only what earlier declarations do not already cover.
* **Withdrawal button in My Account**: a "Withdraw from contract here" button under the order details and the same action on the orders list, both linking to your withdrawal page with the order pre-filled, while the order is within the withdrawal period. The link also goes into the processing and completed order emails.
* **Withdrawals tab in My Account**: signed-in customers see their own withdrawal requests (date, order, items and status), with a link to withdraw from the rest of an order while that is still possible. Only requests on orders placed under their own account are listed.
* **Status page with cancel**: each request has a status page showing what was declared, the steps (received, under review, accepted or rejected, processed), the date it was received and the date of its last change. Signed-in customers open it from the Withdrawals tab, guests through the link in their acknowledgement or status-change emails or the one-time order link, which lists every request already made on that order. While the shop has not decided yet, the customer can cancel the request in two steps; the shop gets an email and the goods can be declared again.
* **PDF copy of the acknowledgement**: a PDF with the shop's name and address, the request number, the date and time received, the order, the items, the declaration as submitted and the current status. Download it from the status page or the confirmation screen; it is also attached to the acknowledgement email. Built in, no PDF library needed, and it prints Polish, German and other EU letters as they are.
* **Withdrawal link block**: a "Withdrawal link" block for the block editor and the Site Editor, so a block theme can carry the link in its footer on every page. It follows the same form page and link text settings as the shortcode, and the text can be changed per block.
* **Withdrawal-period check**: configurable period (statutory minimum 14 days), measured from delivery (order completion, or a real delivery date from the `withdraw/delivery_date` filter) or, if never completed, from the order date. An order of only virtual products (services, digital content) counts from the order date, the day the contract is concluded (Directive 2011/83/EU Art. 9(2)(a) and (c)). Counted under Regulation 1182/71 Art. 3: the start day does not count, the period ends at midnight of its last day, and a last day on a Saturday or Sunday moves to the Monday. Optional grace days, and an advisory mode that accepts a late declaration and flags it instead of refusing it.
* **Products the right does not cover (Art. 16(c) to (e))**: mark a product or a whole category as made to specification, perishable or sealed for hygiene reasons. The product page says so before purchase (Art. 6(1)(k)); made-to-specification and perishable items drop out of the withdrawal form, sealed items stay in it with a notice, because the right is only lost once the seal is broken after delivery.
* **Declarations that match no order (optional)**: off by default. With it on, a customer whose order number or email does not match can still send the declaration with a description of the goods. It is logged as not matched, the shop is emailed, the customer gets a short acknowledgement (date, time and receipt code, none of the typed text), and you match it by hand.
* **Admin log**: a WooCommerce > Withdrawal Requests screen lists every request with its items, customer and status (pending, accepted, partially accepted, rejected, processed, or cancelled by the customer), filterable by status, searchable by email or order number and paged, with a detail screen per request showing the stored declaration and the reason the customer gave. When a customer cancels a pending request by post or phone, the shop marks it cancelled there; no email goes out.
* **A rejection has to say why**: the reason is required before a request can be rejected, is kept with the request, and is printed in the email the customer receives.
* **Decide item by item**: on the request's detail screen, accept or reject each declared item, with a required reason for every item you reject. All accepted makes the request accepted, all rejected makes it rejected, a mix makes it partially accepted. The customer sees each item's decision and reason on the status page and in the status email, and a rejected item no longer counts as declared. Each save fires the `withdraw/items_resolved` action (request id, resulting status), so another plugin can follow the decisions; Redono Pro uses it to drop rejected items from the return request it opened.
* **Declarations received by phone, post, email or in person**: record them from the order screen (a "Withdrawal declarations" box with an "Add declaration" button) or from the request log. Choose the items and quantities, the channel and the date and time you received it; your refund deadline counts from that date (Directive 2011/83/EU, Art. 13(1)). A declaration flagged as late was still in time if it was sent before the period ended (Art. 11(2)), so check when it was sent. It writes an order note, appears in the log like any other request, fires the same `withdraw/declared` action, and can send the customer the usual acknowledgement (a checkbox, on by default).
* **Optional "Withdrawal" order status**: off by default. Turn it on and the order moves to a "Withdrawal" status, with an order note, when a declaration is accepted in full or when it is marked processed, whichever you choose. Works with HPOS and with posts storage. A partly accepted declaration never moves the order, also not when it is later marked processed. WooCommerce only allows downloads on completed orders, so downloads of an order in Withdrawal stop. WooCommerce Analytics are left as they are; the refund you make is what changes the figures.
* **WooCommerce emails**: eight of them, each with its own entry under WooCommerce > Settings > Emails, using your store template, logo and footer. The declaration acknowledgement, the shop notification, one per request status, the guest access link, and the shop notice when a customer cancels. Any of them can be reworded, restyled or switched off on its own.
* **The acknowledgement is a record**: it repeats the declaration back in the exact words the customer confirmed, stored at the time, with the date and time of submission, which is what Art. 11a(4) asks for.
* **Return information (Art. 14(1))**: the acceptance message states where to send the goods, taken from a return address field or your store address, the deadline counted from the day the customer declared, and who bears the direct cost of the return. That last one says nothing until you choose it, because you may only charge the customer if you told them before the sale.
* **Your own refund deadline (Art. 13(1))**: the request log shows the date you owe the refund by, 14 days from the declaration, and marks it once it has passed.
* **Digital content consent (Art. 16(m))**: optional. One unticked checkbox at checkout, on both the classic and the block checkout, asking the customer to start supply immediately and acknowledging that the right of withdrawal is lost once it has. What was agreed, when, in which exact words and for which products is stored with the order and confirmed back on the order screen and in the order email. Once WooCommerce has actually served a download, that item drops out of the withdrawal form, server side.
* **Emailed one-time link (optional)**: off by default. With it on, step one asks for the order number and billing email and emails a single-use link to the address on the order instead of opening the form, so knowing an order number is not enough to read what somebody bought. The answer is the same whether the order exists or not, requests are rate limited, and signed-in customers arriving from My Account skip the link entirely.
* **The statutory texts, generated**: the model withdrawal form (Annex I.B) is built from your seller details and printed on the form, and `[withdraw_instructions]` renders the model instructions on withdrawal (Annex I.A) for your terms page, both translatable and both in step with your configured withdrawal period. Pick goods, services or digital content and both use the Annex I wording for that contract. Type your own wording and it wins.
* **Guest friendly**: no account needed; the order-number + billing-email lookup works for guest orders.
* **HPOS + Blocks compatible**: reads orders through the WooCommerce order API.

= Bundled font =

The PDF uses a subset of DejaVu Sans (Bitstream Vera and Arev font licenses, GPL-compatible, see `assets/fonts/LICENSE-dejavu.txt`).

= Requirements =

* WordPress 6.5 or later
* PHP 8.1 or later
* WooCommerce 8.0 or later

Reporting a security issue: email security@wppoland.com, and under our [coordinated disclosure policy](https://plogins.com/security/) we acknowledge reports within 72 hours, assess within 5 working days, and aim to patch or withdraw a confirmed critical issue within 7 days. Security updates are provided for 5 years from the release of each major version.

== Installation ==

1. Install and activate WooCommerce.
2. Install and activate Withdraw.
3. On a fresh install the plugin creates a draft page called "Withdrawal" with the `[withdraw_form]` shortcode, selects it as the withdrawal form page and turns the footer link on. Review that page and publish it: until it is published no withdrawal link is shown anywhere. On an existing install nothing changes; create a page with the `[withdraw_form]` shortcode yourself if you have none.
4. Go to **WooCommerce > Withdrawal**, check the withdrawal form page, set the withdrawal period and eligible order statuses, and adjust the notification email and legal texts.
5. Still on that screen, fill in the return address and say who pays to send goods back, so the acceptance message can carry the Art. 14(1) information.
6. Optionally reword or restyle any of the messages under **WooCommerce > Settings > Emails**.

== Frequently Asked Questions ==

= Does it issue refunds automatically? =
No. This records the withdrawal request and tracks its status. Process any refund in the normal WooCommerce order screen; the request status is managed on the Withdrawal Requests screen.

= Does it work for guest orders? =
Yes. Customers look up their order with the order number and the billing email used at checkout, so guests can submit a withdrawal without an account.

= Should I turn the emailed one-time link on? =
Only if your outgoing email is reliable, which is why it ships off. With it off, anyone holding an order number and the billing address can open the form, which is the same pair WooCommerce itself accepts for guest order tracking. With it on, the form emails a single-use link valid for one hour instead, so the address has to actually be reachable by the person asking. That makes the withdrawal function depend on your shop being able to send mail: if SMTP breaks, a guest cannot withdraw at all.

= Is this legal advice? =
No. The plugin provides the technical withdrawal function and editable legal texts. Configure the period and wording to match your jurisdiction and the statutory model withdrawal form.

= What does the digital content consent do, and does it block anything? =
It is off until you turn it on, and even then it never blocks a purchase. The checkbox is optional and never pre-ticked, because consent that is a condition of buying is not freely given and would not hold up as an exclusion. A customer who leaves it unticked still receives the download and still keeps the right of withdrawal. The exclusion only applies to items the customer consented to AND that WooCommerce has recorded as downloaded.

= My files are delivered by email or by an external portal. Will the exclusion work? =
No, not on its own. The plugin decides that supply has begun by reading WooCommerce download logs, so a file WooCommerce never served reads as not downloaded and the item stays withdrawable. Erring towards the customer is deliberate. If you deliver outside WooCommerce, the `withdraw/digital_supply_begun` filter lets you supply the truth.

= Does the customer hear from me when I accept or reject a request? =
Yes. Each of the four request statuses has its own WooCommerce email, sent when you change the status in the request log. The acceptance one also carries the return address, the return deadline and who pays for the return. Switch any of them off under WooCommerce > Settings > Emails if you would rather write yourself.

= Who pays to send the goods back? =
Whoever you say, and the plugin says nothing until you choose. Article 14(1) only lets you put the direct cost of the return on the customer if you told them so before the contract, in your withdrawal information. If you did not, it is yours, so a plugin that assumed the customer pays would be making a claim on your behalf that might not hold.

= Can a customer take back a withdrawal? =
Yes, while the request is still pending. The status page offers "Cancel this withdrawal", asks once more, and then marks the request as cancelled and emails you. Once you have accepted, rejected or processed a request, the button is gone. A cancellation that reaches you by post or phone while the request is pending you record yourself with "Customer cancelled (by post or phone)" in the request log.

= Is it compatible with HPOS? =
Yes. Orders are read through the WooCommerce order API, which is HPOS-compatible.

== Screenshots ==

1. The withdrawal request form: order lookup by number and billing email (guest-friendly), with the 14-day right-of-withdrawal notice.
2. Item selection: full or partial withdrawal with per-item quantities, the model withdrawal text and the declaration.
3. Settings (WooCommerce > Withdrawal): withdrawal period, form page, eligible statuses, notification email and legal texts, with the request log.
4. My Account > Orders: the withdrawal action next to View, shown while the order is within the withdrawal period.
5. The withdrawal link in the customer's completed-order email.

== Translations ==

Withdraw is fully translatable and ships the `plogins-withdraw.pot` template. Translations are delivered by WordPress.org language packs from translate.wordpress.org, which is where Polish, German and Spanish are being contributed; the package itself carries no compiled translation files.

== Privacy ==

Withdraw stores each withdrawal declaration (name, email, items, reason, declaration text) in its own table in your WordPress database, keeps short-lived hashed rate-limit counters, and emails customers and the shop through WooCommerce's mailer; it sets no cookies and sends no data off-site. Deleting the plugin removes the declarations table and settings, but keeps the digital content consent recorded on each order and the exclusion reason on order items, because they are legal records of what the customer agreed to.

Full details: [plogins.com/plogins-withdraw/privacy/](https://plogins.com/plogins-withdraw/privacy/)

== Changelog ==

= 1.15.3 =
* Fixed: the withdrawal form shows product names in the language the customer is reading, not the language the order was placed in. It runs the name through `woocommerce_order_item_name`, which WPML and Polylang for WooCommerce hook, and otherwise uses the translation of the product when the plugin reports one. A product renamed after the order, or one with no translation, keeps the name the order recorded; a variation keeps its attributes. The name saved with the declaration matches what the customer saw, so the confirmation and the PDF agree.

= 1.15.2 =
* Fixed: the privacy notes now say that deleting the plugin keeps the digital content consent saved on each order and the exclusion reason on order items, as legal records.

= 1.15.1 =
* Uninstall moves orders out of the Withdrawal status in batches of 100 instead of loading them all at once.

= 1.15.0 =
* New: the `withdraw/items_resolved` action fires each time the shop saves item decisions, also when the request status stays the same, with the request id and the status the decisions add up to. Redono Pro uses it so a return request opened from a declaration follows the decisions.
* The developer README and code comments use the current name, Withdraw.

= 1.14.0 =
* New: per-item decisions. Accept or reject each declared item on the request's detail screen, with a required reason for each rejected item. A mix sets the new "Partially accepted" status. The status page, the acceptance email (which now also answers a partial acceptance, with its own subject) and the other status emails list each item's decision. Rejected items no longer count as declared. A whole-request decision still works and now applies to every item.
* New: record a declaration received by phone, post, email or in person, from a box on the order screen (HPOS and posts) or with "Add declaration" in the request log. Stores the channel and the date and time received, writes an order note, fires `withdraw/declared`, and sends the acknowledgement unless you untick it (new `withdraw/send_acknowledgement` filter). The shop notification is not sent for these.
* New: optional "Withdrawal" order status (`wc-withdrawal`), set on full acceptance or on processing, with an order note. Stays registered once used; uninstalling moves such orders back to Completed.
* Changed: the display name is now "Withdraw - Right of Withdrawal Button for WooCommerce". The slug and text domain are unchanged.
* CSV export gains a Channel column and each item's decision.

= 1.13.2 =
* Plugins list shows shortcuts to the settings screens.

= 1.13.1 =
* New: the four status-change emails sent to the customer (accepted, rejected, processed and under review) now link to the request's status page, with the guest key, when the request belongs to an order.
* Fixed: the request log and detail screen no longer repeat `id="_wpnonce"` across status and cancel forms.

= 1.13.0 =
* New: the shop can mark a pending request as cancelled by the customer, for a cancellation that arrived by post or phone ("Customer cancelled (by post or phone)" in the request log, after a confirmation). It fires `withdraw/cancelled` like the customer's own cancel, with a third argument `'shop'`, adds an order note and sends no email: no customer message answers a cancellation, and the shop notice is skipped because the shop made the change.
* New: the one-time order link (emailed to guests) now lists every withdrawal request already made on that order, each linked to its status page, so a guest without the acknowledgement email can follow or cancel a request. Shown with the form, or with the reason when every item is already declared. Not on the order number plus email lookup.
* New: the `withdraw/request_view` action under a request on its status page and on the confirmation screen, fired only after the viewer was authorised for that request, so an add-on can add a section there.

= 1.12.0 =
* New: a Withdrawals tab in My Account, placed after Orders, lists the signed-in customer's withdrawal requests with date, order, items and status, and links to a new withdrawal while part of the order can still be withdrawn from. Rows are scoped to the customer's own orders, never matched by email.
* New: a "Withdrawal link" block (`plogins-withdraw/button`) for posts, pages and block theme footers, rendered on the server from the existing form page and link text settings.
* New: a status page per request, reached from the Withdrawals tab (signed in, own orders only) or from a keyed link in the acknowledgement email (guests), with the declared items, the steps, the date received and the date of the last change.
* New: customers can cancel a request while it is still pending. Two steps, no script needed; a request the shop has already decided on cannot be cancelled. New status "Cancelled" in the request log and filter (only the customer can set it, and the shop cannot change it afterwards), a new "Withdrawal cancelled by the customer" email to the shop, and the `withdraw/cancelled` action. A cancelled request no longer counts against the order, so the goods can be declared again.
* New: the acknowledgement as a PDF, downloadable from the status page and the confirmation screen and attached to the acknowledgement email. Generated in memory with a bundled DejaVu Sans subset; the email copy is written to the WordPress temp directory (`get_temp_dir()`) and deleted after sending.

= 1.11.0 =
* New: with "Accept declarations that match no order" on, the customer now gets an acknowledgement email too (Directive 2011/83/EU Annex I(A), completion instruction 3). Because the address is unverified, it states only that a declaration arrived, when, and its receipt code, without the order number, goods or reason they typed.

= 1.10.1 =
* Fixed: the "withdrawal accepted" email no longer asks the customer to send goods back, or prints the return address and return cost, when every withdrawn line is a virtual product. A deleted product still counts as goods.

= 1.10.0 =
* New: a "Your contracts are for" setting (goods, services, digital content). For services and digital content the generated model instructions count the period from the conclusion of the contract and leave out the paragraphs about sending goods back (Directive 2011/83/EU Annex I(A), completion instructions 1(a), 4 and 5). Services also get the paragraph on paying for what was provided (instruction 6) and the service wording of the model form (Annex I(B)). Goods, the default, is unchanged.

= 1.9.0 =
* Changed: an order of only virtual products (services, digital content) counts its withdrawal period from the order date, the day the contract is concluded (Directive 2011/83/EU Art. 9(2)(a) and (c)), instead of from completion. Orders with any physical product still count from delivery.

= 1.8.2 =
* Security (low): the default recipient address in the New request email settings is escaped for HTML text instead of an attribute.

= 1.8.1 =
* New: SHA-256 receipt verification hash (Directive 2011/83/EU Art. 11a(4)) shown on the confirmation screen, included in the customer acknowledgement email, and displayed in the admin detail view.
* New: CSV export of the withdrawal requests log with status/date filters and CSV formula injection protection.
* New: WooCommerce Orders list column displaying the withdrawal request status with a direct link to the request log and a late submission warning indicator.

= 1.8.0 =
* New: the withdrawal deadline is counted under Regulation 1182/71 Art. 3: the start day is not counted, the period ends at midnight of its last day, and a last day on a Saturday or Sunday moves to the following Monday. Deadlines only get longer, never shorter.
* New: `withdraw/delivery_date` filter for a real delivery date, a grace days setting, and an advisory mode that accepts a late declaration and flags it in the log and the order note.
* New: after a partial withdrawal the rest of the order stays withdrawable. Quantities already covered by a pending, accepted or processed declaration are no longer offered; a rejected one frees its quantities.
* New: per-product and per-category marking for Art. 16(c), (d) and (e), with a notice on the product page.
* New: the Art. 16 mark is saved on each order line at checkout, so changing a product or category later does not change the right of withdrawal for orders already placed.
* New: optional recording of declarations that match no order, for the shop to match by hand.

= 1.7.5 =
* Fixed: deleting the plugin on a multisite network now removes its requests table, settings and access-link data from every site, not only the main one.

= 1.7.4 =
* Security (low): with emailed links off, the order number and email lookup on the withdrawal form is limited to 15 attempts per address and 30 per visitor each hour.

= 1.7.3 =
* The Redono line under Ecosystem integrations links to the plugin search on the Add Plugins screen when Redono is not installed.

= 1.7.2 =
* Changed: the settings screen names the Redono returns plugin correctly and no longer credits its free version with store credit, which is a Redono PRO feature.

= 1.7.1 =
* Changed: the plugin is now called Plogins Withdraw - Right of Withdrawal Button for WooCommerce, so shops searching for a withdrawal button find it. Nothing else changes: same slug, settings and data.

= 1.7.0 =
* New: a fresh install creates a draft "Withdrawal" page holding the form, selects it as the form page and turns the footer link on. The page is not published; an admin notice links to it until it is. Existing installs are not touched.
* New: the withdrawal action on the My Account orders list, shown only while the order is within the withdrawal period.
* New: the withdrawal link in the customer processing and completed order emails, HTML and plain text, while the order is within the withdrawal period and a form page is published.
* Changed: the order-view button now also disappears once the withdrawal period has ended, and no longer shows on the order-received page.
* Changed: no withdrawal link is printed while the form page is not published, because its address leads customers nowhere.

= 1.6.6 =
* Fixed: an order number that is not a plain number, such as "INV-1001" from a renumbering plugin, was turned into 0 before the lookup ran, so the form and the emailed-link step refused it and the `withdraw/resolve_order_number` filter never saw it. The number is now read as typed.
* Fixed: the privacy eraser cleared the email and reason columns but left the customer's name and email inside the stored declaration text, while reporting the email as cleared. It now removes both from the declaration too and clears the name. The exporter now includes the name and the declaration.
* Fixed: uninstalling left three kinds of option behind: the schema revision, the text sweep flag and the per-email WooCommerce settings. All are removed now.

= 1.6.5 =
* Hardening: the item quantities posted by the withdrawal form are now sanitised as integers at the moment they are read, instead of being read raw and cast later.

= 1.6.4 =
* Display name drops the "Plogins " prefix. The slug, the text domain and every option key are unchanged, so nothing on an existing install moves.

= 1.6.3 =
* Fixed: arrow glyphs in the admin menu paths, and in the strings handed to translators. An arrow inside a translatable string makes the glyph every translator's problem and changes the layout in any locale that drops it.

= 1.6.2 =
* Fixed: the **Link text** setting did not reach the button on the My Account order view. That button printed the statutory English sentence directly, so a shop that reworded the link saw its own wording on the shortcode and the footer link and the untouched default on the order. All three now resolve the label the same way.

= 1.6.1 =
* Renamed to "Plogins Withdraw - Right of Withdrawal Button for WooCommerce". The old name led on the word "button", which four other withdrawal plugins in the directory also use, and it undersold a plugin that carries the form, the request log, seven emails and the Annex I texts. The slug, the text domain and every setting are unchanged; nothing needs reconfiguring.

= 1.6.0 =
* Fixed: the form intro and the model withdrawal text shipped as English sentences in a config file and were printed to the customer word for word. A config default cannot be translated, so every non-English shop showed its customers English until an admin noticed and rewrote it by hand. Both are now generated and translatable.
* New: the model withdrawal form (Annex I.B) is built from your own details, the seller name, the WooCommerce store address, the email and the phone, in the language of the site. Leave the setting empty to use it; anything you type still wins.
* New: seller name, email and phone settings for those texts. Empty falls back to the site title and the admin email, so the form always names somebody. The screen warns when the WooCommerce store address is empty, because without it there is no geographical address to state.
* New: a `[withdraw_instructions]` shortcode rendering the model instructions on withdrawal (Annex I.A) for your terms or returns page, generated from the same details and from your withdrawal period, so it cannot drift out of step with what the form enforces. Attributes `heading="no"` and `form="no"` trim it. The `withdraw/model_instructions` filter is there for the service-contract and digital-content paragraphs a particular catalogue needs.
* The return-cost sentence appears in those instructions only once you have set the rule. It is the very notice Article 6(1)(i) requires before the contract, so generating it by default would create the notice a shop then relies on.
* On update, an intro or model text left exactly as it shipped is cleared so the generated wording takes over. Anything you edited, including a hand translation, is matched exactly and kept.

= 1.5.0 =
* Fixed: the request log stopped at the newest 100 rows with no way past them, so on a busy shop older declarations were unreachable from wp-admin. It now pages 25 at a time, and a bookmarked page that no longer exists lands on the last one instead of an empty table.
* Fixed: the log accepted a search argument that nothing ever passed to it. There is now a search box, matching on customer email or order number, and it works together with the status filter.
* New: a detail screen per request, reached from the ID column. It shows what the list could not: the reason the customer gave, the declaration they confirmed, both timestamps and your own refund deadline. The access token stays off the page, because it is a credential rather than a record.
* New: a note field next to the status control, and a rejection now requires one. "Your withdrawal request could not be accepted" with no reason gives the customer nothing to act on and leaves you no record of why you refused. The note is printed in the email, for every status, so it also works as "your parcel arrived, the refund goes out on Tuesday".
* Fixed: re-saving a status without retyping the note no longer wipes it, and editing the note alone no longer sends the customer a second identical message.
* The status counts on the filter links are now real numbers rather than plain labels.

= 1.4.0 =
* New: every message the plugin sends is now a WooCommerce email. They use your store template, logo and footer, and each one has its own entry under WooCommerce, Settings, Emails where it can be reworded, restyled or switched off on its own. Seven of them: the declaration acknowledgement, the shop notification, one per request status, and the guest access link.
* New: the shop notification keeps its own recipient field. Left empty it uses the notification address already set under WooCommerce, Withdrawal, so nothing moves for a shop that never opens the emails screen.
* New: the acknowledgement stores the declaration as the customer confirmed it and repeats back those exact words, rather than rebuilding the sentence when the mail is sent. A later translation, a renamed product or a reworded template can no longer change what a past customer is told they declared.
* New: the acceptance message carries the Article 14(1) information. Where to send the goods back, taken from a new return address field or from your WooCommerce store address, the deadline counted from the day the customer declared rather than from the day you accepted, and who bears the direct cost of the return.
* New: a setting for who pays to send the goods back. It says nothing until you choose, because Article 14(1) only lets you charge the customer if you told them so before the sale, and a default that assumed otherwise would have the plugin make a claim on your behalf that may not hold.
* New: the request log shows your own Article 13(1) deadline, 14 days from the day the customer told you they were withdrawing, and marks it in red once it has passed. It counts from the declaration, not from your acceptance, which is the clock the law actually puts you on.
* Changed: the acceptance message no longer says the 14 days run from that message. They run from the declaration, so a shop that took a week to accept was quietly giving the customer a week too long.

= 1.3.0 =
* Fixed: saving a request's status twice sent the customer a second identical email, and a status outside the allowed list still mailed them the generic "being reviewed" message for a write the database had refused. Both introduced with the status emails in 1.0.8.
* New: Article 16(m) consent for digital content, off by default. When switched on, a cart holding a downloadable product gets one optional, unticked checkbox at checkout carrying both halves of the statement: the request to begin supply immediately and the acknowledgement that the right of withdrawal is lost once supply has begun. It renders on the classic checkout and on the block checkout, and the block version hides itself on carts with no downloadable item.
* New: the consent is recorded on the order with the moment it was given, the exact wording shown at the time, and the products that were downloadable when the order was placed, so editing the wording later cannot rewrite what an earlier customer agreed to. Nothing is written unless the order really holds a downloadable item, whatever the checkout posted.
* New: the consent is confirmed back to the customer on the order screen and in the order email. Article 16(m) only excludes the right if the trader also gave that confirmation, so it is part of the feature rather than an option.
* New: an order screen panel showing whether consent was given, declined or never offered, in which words, and whether each covered product has actually been downloaded, which is what decides whether the exclusion applies at all.
* New: once supply has begun for a consented item, that item is dropped from the withdrawal form and refused on the server, not merely hidden. If every item in the order is covered, the order is refused with its own reason. WooCommerce cannot see downloads it did not serve, so files delivered by email or an external portal always read as not begun and stay withdrawable; the `withdraw/digital_supply_begun` filter is there for those shops.

* New: an optional emailed one-time link for guest access, off by default. Turned on, the lookup step mails a single-use token to the billing address on the order rather than opening the form, answers identically whether the order exists or not, and rate limits requests per address and per IP. Only the hash of a token is stored, tokens expire after an hour, and one is spent when a declaration is actually submitted. Leave it off and the form behaves exactly as it did.
* New: on the keyed flow the form no longer emits an order or address field the customer could edit, so whoever holds a link cannot redirect the acknowledgement email somewhere else, and a link stops working if the shop changes the order's billing address after sending it.
* Fixed: the panel shown after requesting a link printed a nonce that nothing ever verified, on a button that did not send a second link. The nonce is gone and the button says what it does.
* Fixed: the rate limiter restarted its window on every attempt, so it never drained while attempts kept coming. Anyone who knew a customer's billing address could have kept that address over the cap indefinitely, silently, because the flow answers the same either way. The window is now fixed.

= 1.2.0 =
* Fixed: the form asked for the order number and then looked the order up by its database id. On a stock WooCommerce install those are the same value, so nothing looked wrong, but any plugin that renumbers orders breaks the pair: the shop printed a number in its own emails that its own withdrawal form then rejected. The lookup now resolves the displayed number, falling back to the id, with a `withdraw/resolve_order_number` filter for other numbering schemes.
* Fixed: the status email addressed the order by its database id rather than the number the customer sees, for the same reason.
* New: withdrawals are written into the order's own notes, both when the declaration arrives and when its status changes. The request log is a separate screen nobody has open; whoever opens the order next now sees what happened without knowing this plugin exists.

= 1.1.0 =
* New: a separate confirmation step. Choosing items and declaring withdrawal used to be one click. Article 11a(3) requires a confirmation control carrying no wording other than "confirm withdrawal", which only means something if the customer can read the declaration first, so the declaration is now shown back in full on a step of its own before anything is stored.
* New: the declaration carries the customer's name, the contract it refers to and their electronic contact details, which is what Article 11a(2) asks a withdrawal statement to contain. The name is prefilled from the order and stored with the request.
* New: the acknowledgement email is now a durable record under Article 11a(4). It repeats the declaration in full and states the date and time it was submitted, instead of only saying the request arrived.
* New: `[withdraw_link]` shortcode and an optional footer link. Article 11a(1) requires the function to be easily accessible for the whole withdrawal period, and the My Account control only reaches a signed-in customer already looking at that order, so a guest had no way in.
* Changed: the control now reads "Withdraw from contract here", the wording Article 11a(1) prescribes, instead of "Withdraw from this order".

= 1.0.8 =
* Fixed: a withdrawal could be recorded without the customer ever ticking the declaration. The checkbox carried only the browser's `required` attribute and the server never looked at it, so a request posted without it was stored as a valid declaration. That record is the whole point of the plugin, so it is now refused server-side and nothing is written.
* Fixed: the order link in the request log used the classic post editor URL, which does not open an order once HPOS is on, while the plugin declares HPOS compatibility. It now picks the right URL for whichever order storage the shop uses.
* Fixed: the confirmation sent to the customer ended with "We will confirm the next steps by email" and no code ever sent that email. Changing a request's status now writes to the customer, and the accepted message carries the 14-day return deadline and the refund method, which is information the trader owes anyway.

= 1.0.7 =
* Renamed to Plogins Withdraw so the name leads with the brand rather than a generic word, as the plugin review asked.
* Removed the "Tested up to" header from the main PHP file. It belongs in readme.txt only, where it is already declared; in both places the header can override the readme and show a compatibility version that was never intended.

= 1.0.6 =
* Translations: refreshed the bundled `plogins-withdraw.pot`, which had fallen behind the code. It was missing five strings from the withdrawal declarations admin screen and the privacy eraser, and still carried the plugin's pre-rename name. That template is what translators work from.
* Translations: corrected the Spanish catalogue, which called the right of withdrawal "retiro" throughout. Spanish consumer law calls it *desistimiento*, and the plugin's own description already used that term while its interface did not.

= 1.0.5 =
* Tested against WordPress 7.1. Verified by activating this build on a clean 7.1 install with WooCommerce 11.1, not by editing the header.

= 1.0.4 =
* New: withdrawal declarations are now covered by the WordPress personal-data tools. A privacy export includes a shopper's declarations, and an erasure request removes them, so a subject access or deletion request can be answered from the standard screen instead of by hand.
* Declared compatibility with WooCommerce 10.9.
* Copy: replaced long dashes with plain punctuation across the interface.
* Housekeeping: the release package no longer carries the translation catalogues, which come from the WordPress.org language packs.

= 1.0.3 =
* Corrected the German and Polish translations: "withdrawal" was rendered as "Auszahlung" (payout) in German and "wypłata" (payout) in Polish; both now use the correct right-of-withdrawal terms (Widerruf / odstąpienie od umowy). Also fixed a German grammar slip and standardised the Polish wording.

= 1.0.2 =
* Added bundled Polish, German and Spanish translations for the plugin interface.

= 1.0.1 =
* First stable release.

= 0.1.1 =
* Plugin Check: escaping/sanitisation/i18n/hygiene fixes (table-name identifiers now passed via %i placeholders in prepared statements).

= 0.1.0 =
* Initial release: `[withdraw_form]` shortcode (order lookup + full/partial item selection), My Account withdrawal button, configurable withdrawal period and eligible statuses, admin request log with statuses, customer and shop emails, editable model withdrawal text. HPOS + Blocks compatible.

== Upgrade Notice ==

= 1.14.0 =
Decide a request item by item, record declarations received by phone or post, and an optional Withdrawal order status. Adds a database column.

= 1.13.0 =
The shop can record a cancellation received by post or phone, and the one-time order link now leads guests to their existing requests.

= 1.12.0 =
Adds a Withdrawals tab and status page with cancel, a PDF copy of the acknowledgement, and a Withdrawal link block for block theme footers.

= 1.11.0 =
Shops that accept declarations matching no order now also send the customer a short acknowledgement, without the text they typed.

= 1.10.1 =
The withdrawal accepted email leaves out the return paragraphs when only virtual products were withdrawn.

= 1.10.0 =
New setting for shops selling services or digital content: the generated withdrawal instructions and model form use the Annex I wording for those contracts. Nothing changes until you pick it.

= 1.9.0 =
Orders of only virtual products now count the withdrawal period from the order date, as Article 9(2) requires for services and digital content. Their deadline can be earlier than before; add grace days if you want to keep the longer period.

= 1.8.2 =
Security release. Default installations are not exposed; the change only escapes an address shown on the admin email settings screen. Update, nothing else to do.

= 1.8.1 =
SHA-256 receipt verification codes for Article 11a(4) compliance, CSV export for the requests log, and WooCommerce Orders list column integration.

= 1.8.0 =
Withdrawal deadlines now end at midnight and a deadline falling on a weekend moves to the Monday, partial withdrawals leave the rest of the order open, and products can be marked as excluded under Art. 16. The new options are off until you turn them on.

= 1.7.4 =
Security release. Default installations are exposed, because emailed links are off by default and the order number lookup had no attempt limit. Update, nothing else to do.

= 0.1.0 =
Initial release.
