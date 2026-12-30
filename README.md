# CalPlugin Event Calendar

A self-contained WordPress plugin for publishing events. Visitors can browse month, week, list, and grid views, filter the schedule, and open an event for the time, place, description, and a registration link.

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
```

Activation adds sample events so the calendar is visible immediately. Display options are under **Event Calendar → Settings**.

## Rebuild the ZIP

```
./scripts/build-zip.sh
```

The ZIP root folder is `calplugin/`, and `calplugin/calplugin.php` contains the WordPress plugin header.
