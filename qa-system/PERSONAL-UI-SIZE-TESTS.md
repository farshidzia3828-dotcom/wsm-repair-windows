# Personal Windows UI size parity

The canonical Club renderer inserts desktop-only sizing rules into its shadow
stylesheet. Packaged-mode rules also override the host font and card/table
padding. The document shell has a separate desktop readability stylesheet that
changes text and control dimensions in the administration routes and lockers.
The personal overlay removes only the identified size overrides, retaining the
existing shadow lifecycle, layout and scoped document repairs. The document
stylesheet is restored byte-for-byte when leaving affected routes. Store/Site
and canonical source files are not edited.

The personal native zoom resource requests a 1.0 zoom for the known native
webviews. Its capability grants only `core:webview:allow-set-webview-zoom` to
those windows. The main window explicitly disables zoom hotkeys; child windows
use Tauri's default disabled zoom hotkeys. The scripts do not change CSP.

Local tests use the real packaged assets and CSP, with synthetic API responses.
They compare web plugin-path and personal desktop computed styles. The three
Playwright deviceScaleFactor values are browser emulation on Linux, **not**
Windows display-scaling or WebView2 tests. Native zoom and close have only stub
coverage locally. The Windows runner build and end-user Windows behavior must
be verified independently; do not interpret Chromium results as Windows DPI
or complete 17-tab interaction acceptance.
