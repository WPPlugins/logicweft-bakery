# Bundled software and licences

LogicWeft Bakery is GPL-2.0-or-later. Everything bundled with it is GPL-compatible and listed here and in readme.txt.

| Component | Where | Licence |
| --- | --- | --- |
| wc-ops-core (LogicWeft shared operations core) | vendor-prefixed/logicweft/wc-ops-core | GPL-2.0-or-later |
| wc-ops-core UI (shell, components, design tokens) | apps/wc-ops-core-ui (source, copied in at build), compiled into assets/ and apps/ui | GPL-2.0-or-later |
| The capacity guard, checkout date picker, closures, order status changes, printing, setup, demo and privacy tools adapted from LogicWeft Dispatch; bake list totals from LogicWeft Meals; option groups and their pricing from Plattivo (D-002) | src/ | GPL-2.0-or-later (LogicWeft's own code, same licence as this plugin) |
| Workbox 7.4 (Operator App service worker) | assets/operator/sw.js | MIT (workbox-MIT.txt) |
| idb 7.1 by Jake Archibald (bundled by workbox-expiration) | assets/operator/sw.js | ISC (idb-ISC.txt) |
| React and React DOM | not bundled: the apps use the copy that ships with WordPress | MIT (react-MIT.txt, kept for the source in apps/) |
| Operator App icons (icon-192.png, icon-512.png) and the WordPress.org banner and icon | assets/operator; .wordpress-org (not in the zip) | GPL-2.0-or-later (made for this plugin) |

No fonts ship and none are loaded from elsewhere: the apps name their fonts first and fall back to the system fonts when the device does not have them. No sound files ship: the new-order sound is two tones made in the browser. No images are fetched from anywhere; the demo bakery's products have no pictures.

Add a row (and the licence text in this folder) for every library, font, sound or icon set added later, and the same line under "Third-party libraries" in readme.txt.
