=== Starlight Events ===
Contributors: remarkablepc
Donate link: https://www.paypal.com/ncp/payment/EKH76RTYHH24S
Tags: events, google calendar, ics, featured events, starred events
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.9.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.0.html

Lightweight Google Calendar & .ics events plugin with 1-click Starred highlights, Media Library photos, title placeholders, smart recurring-date grouping, and seasonal themes.

== Description ==

**Starlight Events** (**Star** for 1-click `★` starred events + **Light** for its ~86 KB, zero-CPT lightweight footprint) keeps Google Calendar (or any `.ics` / Outlook / Apple iCal feed) as your single source of truth while giving WordPress a fast, curated presentation layer—without database bloat or paid add-on subscriptions.

= Key Features =
* **Multi-Feed `.ics` & Google Calendar Sync:** Paste Google `cid=` links, `.ics` URLs, or Calendar IDs with optional source badges (`G | ...`, `ICS | ...`).
* **1-Click `★` Starred Highlights:** Star any synced or local event in the admin table to feature it in `[starlight_events starred="true"]` or `[starlight_starred]`.
* **1-Click Mute & Wildcard Exclude Rules:** Hide individual events or auto-exclude recurring internal meetings using `LIKE`-style wildcards (`*`, `%`, optional `BADGE:` prefix).
* **Next Date / Full Series Calendar Export:** Visitors can add either the next occurrence or the full recurring `RRULE` series to Google Calendar or Apple/Outlook `.ics`.
* **Local WordPress Events:** Add one-off or recurring local events and mix them seamlessly alongside synced calendar feeds.
* **Media Library Photos & Title Placeholders:** Attach custom photos to any event, or let clean title-overlay placeholder cards match your theme automatically.
* **Smart Recurring-Date Grouping:** Automatically collapses recurring series into compact stacked labels (e.g., `Weekly` / `Next: Dec 3`) or grouped date ranges.
* **11 Layouts & Live Shortcode Builder:** Compact List, Chevron Pills, Event Cards Carousel, Wide Media List, Image Card Grid, Horizontal Scroll Strip, Custom Powerfield HTML (`{drawer}`, `{drawer_toggle}`, `{calendar_actions}`), Month Grid, Masonry Grid, Vertical Timeline, and Minimal Hairline.
* **Seasonal & Media Backgrounds:** Built-in `Auto by Season` palettes, custom gradients, or WordPress Media Library background images with opacity and overlay controls.

== Shortcodes ==

* `[starlight_events]` — Full upcoming events list.
* `[starlight_events starred="true"]` — Curated starred highlights (or `[starlight_starred]`).

== Installation ==

1. Upload the `starlight-events` folder to `/wp-content/plugins/` or install the `.zip` file via **Plugins → Add New → Upload Plugin**.
2. Activate **Starlight Events** in WordPress.
3. Go to **Starlight Events → Settings & Live Preview**, paste your calendar feed URL(s), customize your layout, and copy your shortcode.

== Changelog ==

= 1.9.1 =
* Reorganized **Schedule, Filters & Links** in **Settings & Live Preview** into two clean rows (grouping **Recurring** + **Auto-Group Same Title & Venue** directly above the Auto-Group precedence note, and placing **Event Click** + **Add to Calendar Buttons** on their own row below) and removed the redundant **Add to Calendar dropdown** shortcut checkbox.

= 1.9.0 =
* Collapsed manually grouped and auto-grouped events behind a single lead row in **Starlight — Events** so the admin table matches the frontend 1-to-1.
* Added an expandable **Grouped (N) ▸** tray in the **Repeat** column (matching the recurring dates tray) to inspect, cancel, skip, edit, or individually ungroup any grouped event, while clicking the MS Publisher-style title icon ungroups the entire group at once.
* Renamed **Next Date & Time** to **Date & Time** and made the Cancel icon tooltip context-aware (`this date` for single events vs `next date` for recurring series).

= 1.8.2 =
* Added a subtle dashed left rail indicator for **auto-grouped** events in **Starlight — Events** so admins can immediately see which separate feed rows merge into one frontend card.
* Replaced the text grouping pills with a compact MS Publisher-style **Group / Ungroup icon button** next to the event title (with clear explanatory tooltips) supporting 1-click **Ungroup / Keep Separate / Allow Auto-Group** actions.

= 1.8.1 =
* Added **3-state grouping precedence** (`Manual Group > Keep Separate > Auto-Group`): running **Bulk Actions → Ungroup Selected** on auto-grouped events now marks them **Kept Separate** (`no_auto_group`) with a 1-click **Reset** pill so they stay unmerged even when Auto-Group is on.
* Added a clear precedence note beneath **Auto-Group Same Title & Venue** in **Settings & Live Preview**.

= 1.8.0 =
* Hardened **Auto-Group Same Title & Venue** (`merge_same_title`) in `SE_Query` to key by `title + location + status` so active and cancelled events with identical names/locations never accidentally merge together, and clarified the Settings & Preview label.
* Added **Manual Event Grouping & Ungrouping** (`group_id`): use **Bulk Actions → Group Selected / Ungroup Selected**, drag any row's `⋮⋮` handle onto another event row to combine them, or click **Ungroup** right on the row badge. Manual groups override auto-grouping even when auto-grouping is disabled.

= 1.7.0 =
* Simplified the recurring **Repeat** roll-up tray: removed the `"All (6)"` / month filter pills and `"Showing 6 of 6"` text counter, leaving clean Search + **Jump to Date** controls.
* Turned the date picker into a smart **Jump to Date** window across a **24-month recurring horizon** — defaults to the next 6 dates (with **Show 6 more dates**), and picking any date snaps to the nearest occurrence with the 6 surrounding dates centered around it.
* Modularized the Admin codebase by extracting recurring date roll-up logic into `assets/js/se-admin-dates.js` and AJAX endpoints into `includes/class-se-admin-ajax.php`, and added automated Node admin tests (`tests/test-admin.mjs`).

= 1.6.1 =
* Simplified the **Repeat** column roll-up trigger in **Starlight — Events** to a clean text link (`Monthly ▸`) without stacked-card borders or an upcoming occurrence count, while keeping the expanded 6-month dates tray and per-date editor unchanged.

= 1.6.0 =
* Added a Gmail-style **stacked upcoming dates roll-up** in the **Repeat** column of **Starlight — Events** showing the next 6 months of occurrences (up to 60 dates) inside a scrollable tray.
* Added **year & month selector pills**, live **search**, and a **date picker** filter inside the expanded dates tray.
* Added per-date **Cancel (`⊗`)**, **Skip/Hide (`👁`)**, and inline **Edit** cards directly inside the roll-up tray (`wp_ajax_se_save_instance_override`), and removed the old date dropdown from the Series Editor for clean separation.

= 1.5.0 =
* Fixed **Merge Same-Title** grouping to key by title + location so recurring events with the same title at different venues (e.g., *Chess Club* at Culver's vs Panera Bread) stay separate cards.
* Added a 1-click **Mark Next Date as Cancelled** column in **Starlight — Events** (cancels only the next date for recurring series so future months auto-resume).
* Added a 3-state **Date Status** selector (`Normal`, `Cancelled — Show Badge`, `Skip / Hide`) in the per-date editor, displaying a red **CANCELLED** badge + subtle strikethrough across all 11 layouts and automatically hiding Add to Google / iCal buttons for cancelled dates.

= 1.4.0 =
* Added automatic Calendar Feed Timezone (`X-WR-TIMEZONE`) detection & **Display Timezone** selector (with UTC mismatch notice banner).
* Fixed RFC 5545 DST-safe `RRULE` expansion across summer/winter transitions (including UTC `Z`-encoded recurring `DTSTART`s inside `X-WR-TIMEZONE` calendars) and timezone-safe window/date bounds.
* Added Google Calendar split-series (`_R<timestamp>`) UID canonicalization so renamed recurring series merge into one event and preserve stars, images, and metadata.
* Added **Always Open** (`click_mode="always"`) display mode across all 11 layouts and smart description deduplication between card excerpts and drawers.
* Added per-date single-occurrence overrides (customize title, notice pill, description, location, time, or skip a single date) and **Series Title Override** in **Starlight — Events**.
* Emptied default **Auto-Hide Calendar Buttons** keywords, moved examples below inputs, and fixed the 7-day past single-event leak in **All Upcoming**.

= 1.3.0 =
* Added 3 new layouts: Masonry Grid (`masonry`), Vertical Timeline (`timeline`), and Minimal Hairline (`minimal`).
* Added expandable drawer support to Image Card Grid (`grid`), Horizontal Scroll Strip (`scroll`), and Custom Powerfields (`custom` with `{drawer}`, `{drawer_toggle}`, and `{calendar_actions}` tokens).
* Added 1-click Event Mute/Unmute (with Muted filter tab & bulk actions) and `LIKE`-style wildcard Exclude Rules (`*`, `%`, optional source prefix).
* Added **Next Date / Full Series** toggle for recurring Google Calendar and `.ics` downloads, plus RFC 5545 `VALUE=DATE` formatting for all-day `.ics` exports.
* Added stacked recurring date labels, **Add to Calendar dropdown** builder toggle, `Escape` key drawer closing, and `:focus-visible` accessibility outlines.
* Completed rename from legacy `simple_events` identifiers to `starlight_events`.

= 1.2.0 =
* Rebranded to Starlight Events with `[starlight_events]` and `[starlight_events starred="true"]` shortcodes.
* Added Events table Bulk Actions, live search, calendar source filter, Placeholder Theme selector, and icon image controls.
* Added full-width Settings & Live Preview layout, collapsible rollups, Box Shadow options, WordPress Media Library background picker, and Divi Visual Builder inline CSS support.
