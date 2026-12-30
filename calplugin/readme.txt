=== CalPlugin Event Calendar ===
Contributors: charlie
Tags: calendar, events, event calendar, agenda
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.1.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Publish upcoming events in month, week, day, list, grid, masonry, carousel, and slider layouts, with filters and an event details popup.

== Description ==

CalPlugin Event Calendar lets a site owner create events in WordPress and show them on any page.

Visitors can:

* Browse month, week, day, list, grid, masonry, carousel, and slider layouts
* Search and filter by date, event type, venue, host, and tags
* Open an event to see the time, venue, full address, map, description, and a ticket or registration link
* Add an event to their own calendar or share the page

Site owners can set the title, date and time, all-day flag, time zone, venue, address, description, image, video, category and color, and link for each event. They can import a CSV file, an ICS file, or a public Google Calendar or ICS URL. Display options live under Event Calendar → Settings, including layout counts, event elements, theme, popup contents, and carousel or slider controls. A Google Maps key shows Google Maps in the popup; otherwise the popup uses OpenStreetMap.

== Installation ==

1. In WordPress, go to Plugins → Add New → Upload Plugin.
2. Choose the CalPlugin ZIP and click Install Now, then Activate.
3. Open Event Calendar to review or add events.
4. Add the calendar to a page with the Event Calendar block, or paste the shortcode `[calplugin]`.

== Frequently Asked Questions ==

= Which shortcode attributes are supported? =

`[calplugin view="month" title="Upcoming events"]`

`view` can be `month`, `week`, `day`, `list`, `grid`, `masonry`, `carousel`, or `slider`.

= Does this plugin need an external calendar service? =

No. Events are stored in WordPress.

== Changelog ==

= 1.1.4 =
* List dates are a tall light-gray column the height of the card, with the month and day near the top and a smaller thumbnail. Grid and masonry date badges are larger, with a clearer month above the day.

= 1.1.3 =
* Grid, masonry, and list dates show the month above the day. List dates are a shorter block beside the card, and the Event Type filter stays fully visible.

= 1.1.2 =
* Date badges hang off the left edge of grid, masonry, carousel, and slider cards. List dates are a larger column set apart from the card. The popup photo runs edge to edge under the header.

= 1.1.1 =
* Month, list, grid, masonry, carousel, and slider layouts are closer to the reference calendar. Owners can set the language, edit interface texts, add a Google Analytics ID, and manage venues and hosts.

= 1.1.0 =
* Public layouts follow the same visitor patterns as a full event calendar: start and end times on month events, overlay carousel arrows, an overlapping slider date, a day title such as 30 December 2026, and a current-time label in the time gutter.
* Owners can group events, set separate page counts, choose event and popup elements, import CSV or calendar files and URLs, and add a Google Maps key.

= 1.0.3 =
* The public calendar shows one owner-chosen layout. Owners can turn the view switcher, search, and extra filters on, change colors and event elements, and choose carousel, slider, or day layouts.

= 1.0.2 =
* Visitor calendar uses a centered title, pill filters, colored list and grid cards, a masonry view, and a details popup with when, where, map, and share actions.

= 1.0.1 =
* Sample events use illustrated covers, month titles wrap, and week events stay fully visible.

= 1.0.0 =
* First release.
