# Mankai CRM: readable source of the staff screens

This is the readable, unminified source of the staff screens that the Mankai CRM WordPress plugin draws in the
browser, with the one build script that turns it into the scripts the plugin ships. The plugin has been submitted to WordPress.org
(https://wordpress.org/plugins/mankai-crm/ once it is listed). Its zip carries only the built scripts, in `assets/js/dist/app/`, and its
readme points here.

## Which version

- Plugin version: **1.1.8**
- Taken from the plugin repository at commit **80894f1c7**

Use the copy that matches the plugin version you have installed.

## What is here

- `assets/js/src/app/`: the source. `boot.js` starts the app, `shell/` is the frame (router, dialogs, notices),
  `kit/` holds the shared pieces, and `screens/<name>/` holds one folder per staff screen.
- `assets/build/bundle-app.mjs`: the build. It is the same file the plugin ships.
- `package.json` and `package-lock.json`: the one build tool, esbuild, at an exact version.
- `LICENSE`: GNU General Public License, version 2 or later, the same as the plugin.

Nothing else is needed. There is no other dependency, and no library is bundled into the scripts.

## How to build

You need Node 18 or newer (the output was checked with Node 24).

```
npm ci
node assets/build/bundle-app.mjs
```

The build writes the scripts into `assets/js/dist/app/`: `boot-<hash>.js`, one file per screen in `screens/`, the
shared pieces in `chunks/`, and `manifest.json`, which says which file is which. `node assets/build/bundle-app.mjs
--check` builds in memory and only reports the sizes.

## What you will see compared with the plugin zip

The scripts you build here do the same as the ones in the zip, but they are not byte for byte the same files.
In the plugin's own repository the screens of the paid add-on are built in the same run as these, and esbuild splits
the code the screens share into pieces according to who uses it. Without the paid screens the pieces split another way,
so the file names (they carry a hash of their content) and the contents of the shared pieces differ, and about 0.4 KB
of code that only paid screens use is left out. The code of the free screens is the same, line for line.

## Questions

Use the support forum on the plugin page at WordPress.org.
