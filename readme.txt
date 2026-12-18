=== HTL Database & Media Cleaner with Undo ===
Contributors: hashtechlogic
Tags: database, cleanup, optimize, maintenance, performance
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Keep your site healthy — clean database clutter, unused images and plugin leftovers safely. Preview first, undo anytime.

== Description ==

**Clean. Fast. Beautiful.**

HTL Database & Media Cleaner with Undo removes what slows a WordPress site down and fills it up: database clutter, unused images and leftovers of plugins you no longer use. You see every item before it is deleted, and every cleanup can be undone.

Works together with **HTL Clear All Cache**: after a cleanup removes data, your cache is cleared automatically so visitors see fresh pages.

= See it before you delete it — and undo it if you change your mind =

* **Undo every cleanup for 30 days.** Before anything is removed, Database Cleaner saves an exact copy — database rows and image files — as a restore point. One click in the result message or the Activity log puts everything back with its original IDs. Nothing that exists again is ever overwritten.
* **Plugin leftovers.** Settings and scheduled tasks that deleted or switched-off plugins left behind, plus a list of their database tables. Nothing is selected for you. Items that an active plugin might still use (similar plugin names, shared libraries such as Action Scheduler) and anything that cannot be matched to a plugin are never offered. Tables are listed for information only and never removed by the plugin.
* **Unused images.** A scan looks through posts and pages (blocks, galleries, page builders), featured images, product galleries, custom fields, category images, your logo, site icon, theme and widget settings. Only images found nowhere are listed, shown as thumbnails. Each one is checked again right before it is deleted, together with all its sizes.


Over time, every WordPress database fills up with clutter: old post revisions, empty auto-drafts, spam, expired temporary data and leftovers from deleted content and plugins. HTL Database & Media Cleaner finds that clutter, shows you exactly what it is, and removes only what you confirm.

= Clean with confidence =

* **Preview first.** Every item has a Preview button that lists the actual rows — titles, authors, dates — before anything is removed.
* **Review and confirm.** Selected items are recounted on a review screen. Nothing is deleted until you tick the confirmation box.
* **Honest results.** After cleaning, every item is counted again. The plugin only says "Done" when nothing matching is left, and tells you exactly what remains if a run was cut short or something could not be removed.
* **Recent content is kept.** By default, anything from the last 7 days is left alone. You choose the number of days.
* **Safe defaults.** Items that deserve a second look (trash, pingbacks) are never pre-selected.

= What it cleans =

* Post revisions (including autosaves)
* Auto-drafts
* Trashed posts and pages (trashed media is left alone, because files are involved)
* Spam comments
* Trashed comments
* Pingbacks and trackbacks
* Expired transients (including network transients on multisite)
* oEmbed caches
* Orphaned post meta
* Orphaned comment meta
* Orphaned term relationships (term counts are corrected afterwards)
* Orphaned user meta (single sites)
* Unused images (with all their sizes)

Posts and comments are deleted through WordPress itself, so their meta, comments and term links are removed with them, and other plugins are informed through the usual WordPress hooks.

= Automatic cleaning =

Switch on a weekly or monthly cleanup in **Database Cleaner → Settings**. Only the recommended items are cleaned automatically (never trash or pingbacks), the "keep recent items" rule still applies, and a short email report tells you exactly what was removed.

= Also included =

* **Table overview and optimization.** See every table of your site with its size and free space, and optimize the tables that are worth it — one click selects them.
* **Autoload report.** See how much data WordPress loads on every page view, compared with the limit WordPress Site Health warns about, and which plugin or theme the largest options probably belong to. The report only reads data.
* **Activity log.** Every cleanup and optimization with per-item results, duration and the user who ran it.
* **Works without JavaScript**, is keyboard and screen-reader friendly, and fits on a phone screen.

= Built carefully =

* Only administrators can use it (on multisite: network administrators, because the database is shared).
* Every action is protected by a security check (nonce) and a permission check.
* Long cleanups run in batches with a time limit, so they never time out your server — a "Continue" button finishes the rest.
* Two cleanups can never run at the same time.
* If a restore point cannot be saved, nothing is deleted.
* Nothing runs on your site's front end, nothing is sent anywhere, and there are no ads or upsell notices.

== Installation ==

1. In your WordPress admin, go to **Plugins → Add New Plugin**, search for "HTL Database & Media Cleaner", then click **Install Now** and **Activate**.
2. Open **Database Cleaner** in the admin menu and click **Open** on the Site Cleaner card.
3. Make a backup of your database (with your host or a backup plugin) before your first cleanup.

To install manually, upload the `htl-database-cleaner` folder to `/wp-content/plugins/` and activate it on the Plugins screen.

== Frequently Asked Questions ==

= Can I undo a cleanup? =

Yes, for 30 days by default (Settings → Undo). Click "Undo this cleanup" in the result message, or "Undo" in the Activity log. Everything the cleanup removed comes back: posts with their details, categories, comments and menu items, comments, temporary data, orphaned data, and images with all their files. Data that other plugins delete on their own when content is removed is not part of the restore point, so a regular backup is still a good idea.

= How does Database Cleaner decide an image is unused? =

It collects every image file and every possible image ID from your content, featured images, galleries, custom fields, category images, logo, site icon, theme and widget settings. When in doubt, an image counts as used. Images uploaded in the last 7 days are skipped. Images that a theme or plugin uses only inside its own files cannot be seen — if one is missing after a cleanup, undo it. After an undo, click "Scan again" to see restored images in the list.

= Which plugin leftovers are listed? =

Settings, scheduled tasks and tables that belong to a plugin that is not active. The plugin recognises plugins by their folder name and by the known prefixes of popular plugins. Nothing is pre-selected. Anything it cannot match, anything an active plugin with a similar name might still use, shared libraries (for example Action Scheduler, which many plugins use) and WordPress's own scheduled tasks are never offered. Tables are only listed: if you are sure a table is no longer needed, remove it with your host's database tool after a backup.

= Where are the copies of deleted images kept? =

In `wp-content/uploads/htldbc-restore/`, in a folder with an unguessable name that blocks web access on Apache and IIS. Copies are removed when you undo, when the restore point expires, and when you delete the plugin.

= Is it safe? =

The plugin only removes data that matches clear rules (for example, comments marked as spam), shows you a preview, and asks for confirmation. Still, deleted data cannot be restored, so always make a backup before cleaning.

= Why are some items not selected? =

Items marked "Check first" — trashed posts and pingbacks — can contain things you might want to keep. Open the preview and select them yourself if you are sure.

= Why is some recent content not counted? =

By default, revisions, drafts, trash, spam and pingbacks from the last 7 days are kept. Change this in **Database Cleaner → Settings** (0 includes everything).

= The cleanup says "Partly done". What happened? =

Large cleanups stop after about 20 seconds so your server does not time out. Click **Continue cleaning the remaining rows** to finish. If WordPress or another plugin refused to delete something, the result says so.

= Does optimizing tables delete data? =

No. Optimizing rebuilds a table so that free space can be reused. On large sites a table can be locked for a few seconds while this runs, so pick a quiet moment.

= What does the Autoload report do? =

It shows the options WordPress loads on every page view and guesses which plugin or theme created them. It never changes or deletes anything.

= Does it work on multisite? =

Yes. Each site is cleaned separately, and only network administrators can use the plugin. Orphaned user meta is not offered on multisite because users are shared by all sites.

= Can it clean automatically? =

Yes. In **Database Cleaner → Settings → Automatic cleaning**, choose every week or every month. Only the recommended items are included, and you get an email report after each run (you can switch the email off). WordPress runs scheduled tasks when your site has visitors, so the exact time can vary a little.

= Does it work with HTL Clear All Cache? =

Yes. When both are active, Database Cleaner clears your cache after every cleanup that removed data, and the result tells you whether it worked. You can turn this off in **Database Cleaner → Settings**.

= What happens when I delete the plugin? =

Its own settings, scan results, activity log, restore point table and image copies are removed. Nothing else is touched.

== Screenshots ==

1. Overview: the cleaner at a glance, with the link to HTL Clear All Cache.
2. Site Cleaner: database size, clutter found, free table space, autoload size and every clutter type with its count.
3. Preview: the actual rows that would be removed — nothing is deleted.
4. Review screen: fresh counts, examples and a confirmation before deleting.
5. Result: each item is counted again after cleaning.
6. Tables: sizes and free space, with one-click selection of tables worth optimizing.
7. Autoload report: total size compared with the Site Health limit, and the largest options with their probable source.
8. Unused images: thumbnails of images found nowhere on the site.
9. Undo: every cleanup can be undone from the Activity log.
10. Plugin leftovers: settings and scheduled tasks of inactive plugins — nothing is ticked for you; their tables are listed for information only.

== Changelog ==

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.0 =
First release.

== Privacy ==

HTL Database & Media Cleaner does not collect, store or send any personal data. It makes no external requests. The activity log stores the user ID of the administrator who ran each cleanup, on your own site only.

== For developers ==

* `htldbc_capability` (filter) — capability required to use the plugin.
* `htldbc_items` (filter) — add cleanup items; each must implement `HTL_DB_Cleaner\Items\Item_Interface`.
* `htldbc_time_budget` (filter) — seconds one cleanup request may run (default 20).
* `htldbc_cleanup_done` (action) — fires after a cleanup with the full result (`trigger` is `manual` or `schedule`).
