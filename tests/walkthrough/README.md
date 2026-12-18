# The video walkthrough

`leaders-week.walkthrough.js` films the video on docs home (#890): one section leader's week, from Home to the sent
weekly report, in the hands-on tutorial. Every trooper on screen is the tutorial's made-up practice section, and the
leader is SGT Narrator.S (`database/seeders/WalkthroughLeaderSeeder.php`), so no real name is ever in the picture.

Film it again when a screen it shows changes, or when the tutorial's practice data does:

```
npm run build
npm run film:walkthrough
```

It boots the browser tests' server and data (`tests/e2e`), takes about five minutes and writes:

- `public/guide-img/walkthrough/leaders-week.webm`, the video. With `ffmpeg` on the PATH it is re-encoded small (VP9),
  else kept as Playwright recorded it, several times larger.
- `public/guide-img/walkthrough/leaders-week.png`, the poster shown before it plays.
- `resources/js/lib/walkthrough.json`, the video's and poster's addresses, its length and chapters, each with the
  captions shown in it. Docs home lists the chapters and writes the captions out under the video.

The addresses end in `?v=` and the start of each file's SHA-256. The files are served as immutable for a year, and a
CDN in front of the portal keeps them that long too, so only a new address reaches anyone. Commit the JSON with the
files; a unit test fails when they don't match.

The pointer and the captions are drawn into the page by `stage.js`. To change what the video says, change the
`stage.say(...)` lines; a `chapter` starts a new entry in the chapter list. Keep it under ten minutes.

Watch the new video through before committing it: check that every name on screen is a practice one.
