# Mankai CRM: readable source of the staff screens

This repository holds the files of the free Mankai CRM WordPress plugin as submitted to WordPress.org
(https://wordpress.org/plugins/mankai-crm/ once it is listed), plus the readable, unminified source of the staff screens
that the plugin draws in the browser. The plugin's zip carries only the built scripts, in `assets/js/dist/app/`, and its
readme points here.

## Which version

- Plugin version: **1.2.1**
- Taken from the plugin repository at commit **0c2bd9b27**

Use the copy that matches the plugin version you have installed.

## What is here

- Everything in the plugin zip, file for file and byte for byte (`.gitattributes` turns off line-ending conversion so a
  checkout gives the same bytes).
- `assets/js/src/app/`: the source of the staff screens, which the zip leaves out. `boot.js` starts the app, `shell/` is
  the frame (router, dialogs, notices), `kit/` holds the shared pieces, and `screens/<name>/` holds one folder per
  staff screen.
- `assets/build/bundle-app.mjs`: the build. It is the same file the zip carries, and it imports nothing but esbuild and
  Node's own modules.
- `package.json` (the same file as in the zip) and `package-lock.json`, which pins every development tool at an exact
  version. The build uses only one of them, esbuild 0.28.2.
- `LICENSE`: GNU General Public License, version 2 or later, the same as the plugin.

No library is bundled into the scripts.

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
so the file names (they carry a hash of their content) and the contents of the shared pieces differ, and a little code
that only paid screens use is left out. The source of the free screens is the same, line for line: built together with
the paid screens' source, the files in `assets/js/src/app/` here give the zip's `assets/js/dist/app/` byte for byte.

## Questions

Use the support forum on the plugin page at WordPress.org.
