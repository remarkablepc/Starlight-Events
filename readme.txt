=== Starlight Events ===
Contributors: remarkablepc
Donate link: https://www.paypal.com/ncp/payment/EKH76RTYHH24S
Tags: events, google calendar, ics, featured events, starred events
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.3.0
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
