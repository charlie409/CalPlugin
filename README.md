# CalPlugin Event Calendar

A self-contained WordPress plugin for publishing events. Visitors can browse month, week, day, list, grid, masonry, carousel, and slider layouts, filter the schedule, and open an event for the time, place, address, map, description, and a registration link. Owners can import events from CSV, an ICS file, or a public calendar URL, manage venues and hosts, choose a language, edit interface text, add a Google Analytics measurement ID, and add a Google Maps key or fall back to OpenStreetMap.

## Install

The uploadable plugin is `dist/calplugin.zip`.

1. In WordPress, open **Plugins → Add New → Upload Plugin**.
2. Choose `dist/calplugin.zip`, then **Install Now** and **Activate**.
3. Open **Event Calendar** to add or edit events.
4. Put the calendar on a page with the **Event Calendar** block, or paste a shortcode:

```
[calplugin]
[calplugin view="month"]
[calplugin view="week"]
[calplugin view="list"]
[calplugin view="grid"]
[calplugin view="day"]
[calplugin view="masonry"]
[calplugin view="carousel"]
[calplugin view="slider"]
[calplugin id="2"]
```

Activation adds sample events so the calendar is visible immediately. The admin screens show which calendar you are editing, the shortcode to copy, and the next step. Display options are under **Event Calendar → Settings**, grouped into short sections, including checkboxes that hide the title, caption, and other widget chrome. Additional calendars are created under **Event Calendar → Calendars**. Creating a calendar shows its shortcode straight away. Each calendar has its own events, settings, and shortcode. `[calplugin]` shows the default calendar. `[calplugin id="2"]` shows the calendar with that id. The block has a calendar picker. Copy a shortcode from **Event Calendar → Publish**.

## Rebuild the ZIP

```
./scripts/build-zip.sh
```

The ZIP root folder is `calplugin/`, and `calplugin/calplugin.php` contains the WordPress plugin header.
