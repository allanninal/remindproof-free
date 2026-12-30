=== Remindproof Renewal Notices and Cancellation for WooCommerce Subscriptions ===
Contributors: allanninal
Tags: woocommerce subscriptions, automatic renewal, renewal reminder, cancellation, consent
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.1
Requires Plugins: woocommerce
Stable tag: 0.10.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Records each customer's agreement to automatic renewal, sends renewal reminders timed by US state, and gives customers a way to cancel online.

== Description ==

Remindproof records consent, times reminders and provides a cancel path. It does not make a store compliant, and it is not legal advice. Your lawyer decides what your store must do.

Some states also expect cancellation by phone or mail when you enrol customers that way or publish a cancellation number. This plugin cannot provide that. You must.

US automatic-renewal laws ask a store selling subscriptions to get clear agreement at checkout, remind customers before certain renewals, and let them cancel the way they signed up. WooCommerce Subscriptions does the billing. Remindproof works inside it and does those three things, and keeps the record of each.

= Free, and paid with a 14-day trial =

The free edition does everything the law asks for, listed below up to the German cancellation button, with every screen it needs: the reminder dry run and log, the consent records and their exports, the rules with their statutes, and your texts. Download it from [the latest release on GitHub](https://github.com/allanninal/remindproof-free/releases/latest); it updates itself from there.

The paid edition adds what goes beyond those duties: save offers on the cancel page, one setting that applies every US rule to every US customer, and WP-CLI commands. Every plan starts with a 14-day trial that needs no card. Start the 14-day trial from the Remindproof screen under WooCommerce. Without a trial or licence it runs as the free edition: nothing locks and no data is removed.

= Agreement at checkout =

* A box under the renewal terms, on the classic checkout and the block checkout, shown only when the cart has a subscription. It is never ticked for the customer, and no setting can tick it.
* The terms say the price, how often it renews, the first renewal date and how to cancel. You can rewrite them; a text missing the price, the period or how to cancel is refused.
* Each agreement is stored per subscription: the exact words shown, the text version, the time, the checkout used, and a hash that shows later whether the record was changed.
* The terms change, the box unticks: if the price or the words change while the customer is on the checkout, they tick again for the new words.
* Express wallet buttons (Apple Pay, Google Pay) skip the checkout page, so they never show the box. By default those orders are placed and recorded as "missing", and the Overview counts them. One setting refuses them instead.
* Subscriptions made in the admin, imported, or bought before Remindproof show "no consent on file". Nothing is back-dated.

= Reminders, timed by state =

Each rule in the table has its state, what it asks for, its window in days before the renewal, the statute it comes from and how it was checked. Reminders go out inside the window, never after it has closed; a reminder that can no longer be sent in time is listed as too late, not sent late.

Rules on when you install it: California, New York, Massachusetts, Colorado, Virginia, Connecticut, Maryland, Minnesota and Maine. Shipped off until you turn them on: New York City and Louisiana. A rule that could not be checked against its source is off and needs a second confirmation to turn on.

* The customer's billing and shipping states decide which rules apply. Paid edition: One setting applies every US rule to every US customer instead.
* Where a rule applies, Remindproof sends the renewal or trial reminder in place of WooCommerce Subscriptions' own, so a customer never gets both. Turn that off and WooCommerce Subscriptions sends them as you set it.
* WooCommerce Subscriptions' expiration notice and, from 9.6, its UK cooling-off notice are never held back.
* When two states' rules allow no common day, each gets its own email.
* A failed send is tried once more the next day if the window is still open. Every send, skip and retry is logged in words.
* You can also send a renewal or trial reminder by hand from the subscription's Actions menu. The subscription notes whether it was sent.
* The Reminders screen shows, as a dry run, every reminder due in the next 30 to 400 days and what each email will say. It sends nothing.

= Cancelling online =

* The Cancel button in My Account, the "your agreement" panel and every reminder lead to a page with one button that cancels. It cancels through WooCommerce Subscriptions' own handler, so its hooks and emails still run.
* The customer gets a confirmation with the time the cancellation was received and the date the subscription ends.
* Paid edition: save offers, a message with a link or a pause, appear only in the US states you tick for each offer, and always below the cancel button. Minnesota customers are asked first whether they want to hear one; "No" cancels. In Germany offers never appear.

= German cancellation button =

For stores selling to Germany (§312k BGB): a "Verträge hier kündigen" button in the footer and the account page, leading to a page with the form and a "jetzt kündigen" button, usable without logging in. The customer sees the termination at once and gets it by email. A contract number and email that do not match get the same answer, so nothing is disclosed. On automatically for stores based in Germany, and a setting otherwise.

= For the merchant =

Under WooCommerce, Remindproof: an overview, the reminder dry run and log, the consent records (filter, CSV and JSON export, a printable record), the rules, the texts with their versions, and settings; with the paid edition, cancel and offers. Each subscription and each order shows its consent record on its edit screen.

= WP-CLI =

Paid edition. `wp remindproof export`, `schedule --dry-run`, `doctor` and `purge`. `purge` deletes nothing without `--yes`.

= Languages =

English and German (de_DE). The plugin follows the site language set in Settings → General, or a user's own language from their profile.

= Requirements =

WooCommerce and WooCommerce Subscriptions. Tested with WooCommerce Subscriptions 9.3, 9.4 and 9.6, on both order storage types. On a newer WooCommerce Subscriptions, consent, records and Remindproof's own reminders keep working, but WooCommerce Subscriptions' reminders are no longer held back until that version is tested, so a customer may get both; the Overview says so.

== Installation ==

1. Upload the plugin and activate it. WooCommerce and WooCommerce Subscriptions must be active.
2. Reminders and the checkout box work as soon as it is active. The free edition needs no account.
3. Read the Rules screen: which states are on, and why the ones that are off are off.
4. Read the checkout text on the Texts screen with your lawyer, and change it if they say so.
5. Fill in how customers can reach you, and how you handle cancelling by phone or mail, under Settings.

== Screenshots ==

1. The checkout box under the renewal terms.
2. The cancel page: one button (paid edition: offers below it).
3. The Rules screen: each state's rule, its source and how it was checked.

== External services ==

Remindproof contacts two external services.

**Freemius**: `api.freemius.com`, `wp.freemius.com`

Licensing, the trial and updates, provided by Freemius, which is also the reseller. On activation it asks whether you want to opt in; decline and it sends nothing beyond an anonymous activation record. Opt in and it sends your site URL, admin email and WordPress and PHP versions, so licences can be issued and updates delivered. It never receives consent records, order or customer data.

Their [terms of service](https://freemius.com/terms/) and [privacy policy](https://freemius.com/privacy/).

**GitHub**: `api.github.com`, `github.com` (free edition only)

The free edition asks GitHub for its latest release, at most every 12 hours, and downloads the update from there when you accept it. The request carries what any web request does (your server's IP address and a user agent naming WordPress and your site address), and no order, customer or consent data. [GitHub's terms](https://docs.github.com/en/site-policy/github-terms/github-terms-of-service) and [privacy statement](https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement).

The free edition's update details link to the plugin's page on `www.allanninal.dev`. The plugin sends nothing there; your browser opens it only if you click.

Remindproof does not contact any service for statutes, rules or addresses. The rule table ships inside the plugin and changes only with a release.

== Licensing and privacy ==

The free edition is on GitHub. The paid edition is sold through Freemius (freemius.com), which is also the reseller and delivers it. There is no wordpress.org listing.

Every paid plan starts with a 14-day trial that needs no card. Plans differ by the number of sites the licence covers, not by what the plugin does.

When a trial or licence ends, or in the free edition, agreements are still recorded, reminders are still sent and customers can still cancel: only save offers, the every-US-rule setting and WP-CLI stop. No record is removed.

What a consent record stores: the subscription and order, the customer's account, the words shown and their version, the amount, currency and period, the billing country and state, the time, the checkout used, the browser's user agent and the IP address. The IP address is stored in full for customers outside Europe and shortened for customers in the EEA, the UK and Switzerland by default; a setting stores it in full, shortened, or not at all. Records are kept 3 years from consent by default, and at least one year after the subscription ends, then deleted by a daily task. WordPress's personal-data export and erase tools cover them; erasing removes the IP address, user agent and account link and keeps the words, amounts and dates.

Remindproof is released under the GPL, version 2 or later, like WordPress itself.

== Frequently Asked Questions ==

= Does this make my store safe under the automatic-renewal laws? =

No. It records, reminds and gives customers a way to cancel online. Whether your texts, your prices and your phone or mail handling are right for your store is your lawyer's decision.

= What does the free edition not do? =

No save offers, no setting that applies every US rule to every US customer, and no WP-CLI. Nothing a state rule asks for is held back.

= Which states need phone or mail cancellation? =

Connecticut, Maryland and Virginia have rules on cancelling by phone or mail, which depend on how you enrol customers and whether you publish a number. Remindproof cannot take those cancellations. Settings has a field for how you handle them, and reminders under those rules carry it.

= Will my customers get two reminders? =

No. Where a Remindproof rule applies, WooCommerce Subscriptions' reminder for that renewal or trial is not sent. Everywhere else WooCommerce Subscriptions' reminders work as you set them.

= What about customers who subscribed before I installed it? =

They show "no consent on file", and their reminders follow the rules from now on. Remindproof never creates a record of an agreement it did not see.

= Can a customer cancel without logging in? =

On the German page, yes. In the US the cancel page is in My Account, where WooCommerce Subscriptions already asks the customer to log in.

== Changelog ==

= 0.10.2 =

* Fixed: where Remindproof sends a reminder in place of WooCommerce Subscriptions, the "send notification" action on the subscription's edit screen was gone from the menu, and run anyway it sent nothing. The menu now offers "Send renewal reminder (Remindproof)" or "Send trial reminder (Remindproof)", with the same text and email as the scheduled one.
* Each use is noted on the subscription: sent, or why not. Sent inside a state's reminder window, it is the reminder owed and the scheduled one is removed. Sent outside it, the scheduled one still goes.

= 0.10.1 =

* Works with WooCommerce Subscriptions 9.6. Where a state rule applies, Remindproof sends the renewal or trial reminder in place of WooCommerce Subscriptions' own again. With 0.10.0 on 9.6, such a customer could get two reminders, one from each.
* WooCommerce Subscriptions 9.6 can send a second renewal reminder. Where a rule applies it is held back with the first; where none does, it is sent as you set it, and the Reminders dry run lists it.
* On 9.6, WooCommerce Subscriptions is told which renewals and trials Remindproof has already reminded. If you turn the takeover off or deactivate Remindproof, or a customer moves to a state with no rule, it does not send its first reminder for those again. Its second reminder, if you turned it on, still goes.
* WooCommerce Subscriptions' UK cooling-off notice and its expiration notice are left to it.

= 0.10.0 =

* There is now a free edition. Everything the law asks for is in it, with no trial or licence: the agreement box and records, renewal, trial and yearly reminders, the online cancel page, the German button and every screen those need. A store whose trial or licence ends keeps all of it.
* The paid edition keeps save offers on the cancel page, the switch that applies every US rule to every US customer, and WP-CLI.
* Fixed: when two states' rules allow no common day (billing in one state, shipping in another), only the first of the emails owed was ever sent. All are sent now.
* Fixed: the line on cancelling by phone or mail was never added to reminders, although Connecticut, Maryland and Virginia rules call for it.
* Fixed: saving Settings switched off "Treat every US customer as covered by the strictest rule".
* Fixed: a trial that had ended before today was listed as a missed reminder.
* Fixed: after deactivating and activating again, reminders were not queued until the next daily check.

= 0.9.1 =

* The cancel, offer and German cancellation buttons use the theme's button style. On a block theme such as Twenty Twenty-Five the cancel button had been a small unstyled browser button.

= 0.9.0 =

* First version for review: agreement at checkout (classic and block) with stored records and exports; renewal, trial and yearly reminders timed by state, in place of WooCommerce Subscriptions' where a rule applies; the online cancel page with state-gated save offers; the German cancellation button; admin screens; WP-CLI; privacy export, erase and retention; English and German.
