import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { copyFileSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { Stage } from './stage.js';

// The video walkthrough on docs home (#890): one section leader's week, from Home to the sent weekly report, filmed in
// the hands-on tutorial so every trooper on screen is the practice section's made-up one. Run it with
// `npm run film:walkthrough` (see tests/walkthrough/README.md); it writes the video, its
// poster and the chapter list the page shows.

const OUT = fileURLToPath(new URL('../../public/guide-img/walkthrough/', import.meta.url));
const CHAPTERS = fileURLToPath(new URL('../../resources/js/lib/walkthrough.json', import.meta.url));
const LEADER = process.env.WALKTHROUGH_LEADER ?? 'Narrator.S';
// Wide enough that the sign and mark row shows all four attendance choices beside the sidebar.
const SIZE = { width: 1440, height: 900 };

test.use({ colorScheme: 'dark', viewport: SIZE, video: { mode: 'on', size: SIZE }, permissions: ['clipboard-read', 'clipboard-write'] });

test('a leader\'s week', async ({ page }, testInfo) => {
    const stage = new Stage(page);
    await stage.install();

    // Docs home: where the reader starts the hands-on tutorial.
    await page.goto(`/__e2e/login/${LEADER}?to=/docs`);
    await expect(page.getByTestId('docs-tutorial-practice')).toBeVisible();
    await stage.say('A section leader\'s week in the portal, from roll call to the weekly report.', { chapter: 'Start', hold: 3200 });
    await stage.say('Everything here is practice data: made-up troopers, and nothing goes to the forum.', { hold: 3000 });
    await stage.click(page.getByTestId('docs-tutorial-practice'));
    await expect(page.getByText('Create this week\'s roll call')).toBeVisible();
    // The tutorial's own coach would cover the page: the captions say the same.
    await page.getByTestId('tutorial-coach-toggle').click();

    // Home.
    await stage.click(page.getByRole('link', { name: 'Home', exact: true }).first());
    await expect(page).toHaveURL(/\/home/);
    await stage.say('Home shows your section\'s week: where the report stands and when it is due.', { chapter: 'Your week on Home', hold: 3400 });
    await stage.point(page.getByText('Last 30 days', { exact: true }));
    await stage.say('Below it, the last 30 days: strength, and the roll call and practice rates.', { hold: 3400 });
    await stage.click(page.getByRole('link', { name: 'Roll call', exact: true }).first());
    await expect(page.getByRole('link', { name: /^New roll call/ })).toBeVisible();

    // Create.
    await stage.say('Roll call lists your weeks. This week still needs one, so start a new roll call.', { chapter: 'Create the roll call', hold: 3200 });
    await stage.click(page.getByRole('link', { name: /^New roll call/ }));
    await expect(page.getByText('Create this week\'s roll call')).toBeVisible();
    await stage.say('The page walks you through four steps, listed on the left.', { hold: 2800 });
    await stage.point(page.getByText('Practice day', { exact: true }));
    await stage.say('The practice day and time come from your practice slot. Change them only for this week.', { hold: 3200 });
    await stage.type(page.getByPlaceholder('Type this week\'s training topic'), 'Clearing a building');
    await stage.say('Type the week\'s training topic, then create the roll call. Nothing goes to the forum yet.', { hold: 2600 });
    await stage.click(page.getByRole('button', { name: 'Create roll call' }));

    // Post.
    await expect(page.getByTestId('mark-posted')).toBeVisible();
    await stage.say('The portal builds the forum post for you and shows it the way the forum will.', { chapter: 'Post it on the forum', hold: 3200 });
    await stage.click(page.getByRole('button', { name: 'Copy the post' }));
    await stage.say('Copy it, start this week\'s thread in your roll call forum and paste it there. The portal never posts for you.', { hold: 3800 });
    await stage.type(page.getByLabel('Forum thread link'), 'https://7cav.us/threads/practice-roll-call.1/');
    await stage.say('Paste the thread\'s link here, so replies can be read from it, and mark it posted.', { hold: 3000 });
    await stage.click(page.getByTestId('mark-posted'), { after: 1500 });

    // Sign and mark.
    await expect(page.getByText('1 trooper still needs a choice')).toBeVisible();
    await stage.say('Replies in the thread sign troopers in, and the game server marks who was at practice.', { chapter: 'Sign and mark', hold: 3600 });
    await stage.say('Only the troopers the portal could not work out are left at the top, for you to choose.', { hold: 3400 });
    await stage.click(page.getByRole('radio', { name: /^Will attend/ }).first());
    await stage.click(page.getByRole('radio', { name: /^Attended/ }).first());
    await stage.say('Every click saves straight away. Everyone else is under Both chosen, if anything needs changing.', { hold: 1600 });
    // The poster: the step a leader spends the most time on.
    await page.screenshot({ path: testInfo.outputPath('poster.png') });
    await page.waitForTimeout(1800);

    // Confirm.
    await stage.say('Once practice is over, confirm it took place.', { chapter: 'Confirm the practice', hold: 2400 });
    await stage.click(page.getByTestId('rollcall-more'));
    await stage.click(page.getByTestId('menu-confirm-practice'), { after: 1500 });

    // Close.
    await stage.click(page.getByRole('button', { name: /Next: close for review/ }), { after: 1500 });
    await stage.say('Close for review checks what the report needs before it goes out.', { chapter: 'Close the week', hold: 3000 });
    await stage.say('Copy the post again and edit your thread, so the forum shows every mark.', { hold: 2400 });
    await stage.click(page.getByRole('button', { name: 'Copy the post' }));
    await stage.click(page.getByText('I edited it in the thread'));
    await stage.say('Write a short note for command. It goes out with the report.', { hold: 1200 });
    await stage.click(page.getByTestId('close-more-toggle'));
    await stage.type(page.locator('#close-notes'), 'Good room clearing drills. Comms on the stack still slow.');
    await page.waitForTimeout(1200);
    await stage.click(page.getByRole('button', { name: 'Close and send report' }), { after: 1800 });

    // Send.
    const dialog = page.getByRole('alertdialog');
    await expect(dialog).toBeVisible();
    await stage.say('The report opens ready to send, with the numbers command will see.', { chapter: 'Send the weekly report', hold: 3400 });
    await stage.click(dialog.getByText('I have read the preview and my notes as command will see them'));
    await stage.say('Read the preview, tick that you have, and send. The numbers freeze as they are.', { hold: 3200 });
    await stage.click(dialog.getByRole('button', { name: /^Send/ }), { after: 2000 });
    await stage.say('Sent. Reports are due by 2359Z on the Saturday after the week ends.', { hold: 3600 });
    await stage.say('Want to try it yourself? Choose Practise on made-up data on docs home.', { chapter: 'Try it yourself', hold: 3800 });
    await stage.quiet();
    await page.waitForTimeout(600);

    const seconds = Math.ceil(stage.elapsed());
    const raw = await page.video().path();
    await page.context().close();
    keep(raw, testInfo.outputPath('poster.png'), stage.chapters, seconds);
});

/**
 * Saves the recording under public/guide-img/walkthrough/: re-encoded small with ffmpeg when it is installed (the raw
 * recording is several times larger), else as recorded. The chapter list goes to resources/js/lib/walkthrough.json.
 */
function keep(raw, poster, chapters, seconds) {
    mkdirSync(OUT, { recursive: true });
    const video = `${OUT}leaders-week.webm`;
    try {
        execFileSync('ffmpeg', ['-y', '-loglevel', 'error', '-i', raw, '-c:v', 'libvpx-vp9', '-crf', '40', '-b:v', '0', '-row-mt', '1', '-an', video]);
    } catch {
        copyFileSync(raw, video);
    }
    copyFileSync(poster, `${OUT}leaders-week.png`);
    // Each address carries the file's hash: the files are served as immutable for a year (behind a CDN too), so a
    // re-filmed video needs a new address to reach anyone.
    const version = (file) => createHash('sha256').update(readFileSync(file)).digest('hex').slice(0, 12);
    const film = {
        video: `/guide-img/walkthrough/leaders-week.webm?v=${version(video)}`,
        poster: `/guide-img/walkthrough/leaders-week.png?v=${version(`${OUT}leaders-week.png`)}`,
        seconds,
        chapters,
    };
    writeFileSync(CHAPTERS, `${JSON.stringify(film, null, 4)}\n`);
}
