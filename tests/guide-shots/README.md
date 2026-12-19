# The guide screenshots

`guides.shots.js` takes the pictures in the guides (`resources/docs`) and writes them to `public/guide-img/guides/`.
Every name on screen is made up. The leader pages (roll call, the weekly report, Home, the roster) are taken in the
hands-on tutorial's practice section as SGT Narrator.S (`database/seeders/WalkthroughLeaderSeeder.php`). The Admin and
command pages are taken on the browser tests' seeded data (`tests/e2e`), as Pike.S and Navarro.D.

Take them again when a screen a guide shows changes:

```
npm run build
npm run shoot:guides
```

It boots the browser tests' server and data, like the video walkthrough (`tests/walkthrough`), and takes about a minute.
Look at every picture before committing it: check that each name on screen is a made-up one, and that nothing a guide
says about the picture has changed. Each guide names its picture in plain markdown, such as
`![Step 1, Create: the practice day, the time and the topic](/guide-img/guides/rollcall-create.png)`, and a guide whose
picture is missing is left out of the docs.

The pictures are taken in dark mode, 1200 pixels wide with the sidebar folded, at twice the pixel density, and cut to
the page itself without the top bar. The tutorial's coach card, its frame and any pop-up notice are taken off first.

Images under `/guide-img/` are served as immutable for a year, and a CDN in front of the portal keeps them that long
too. A picture taken again under the same name can show the old one for a long while, so when a screen changed, save
the new picture under a new name (`rollcall-create-2.png`) and point the guide at it.

Take them on any day but a Saturday. On a Saturday, until that day's 2359Z report deadline, the tutorial's week is the
one that just ended, and its Create step refuses to create the roll call. `GUIDE_SHOTS_REUSE_SERVER=1` uses a
browser-test server already running on :8010, and `GUIDE_SHOTS_NOW` (an ISO time) sets the browser's clock to match a
server running on a set clock.
