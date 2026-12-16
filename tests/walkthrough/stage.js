// The stage the walkthrough is filmed on (#890): a pointer that glides to what is clicked, and a caption bar that says
// what is happening, both drawn into the page so the recording shows them. Each caption is noted with the time it
// appeared, for the chapter list under the video on docs home.

const CURSOR = 'wt-cursor';
const CAPTION = 'wt-caption';

// Runs in every document the recording opens, before the page's own scripts. The pointer and the caption live in the
// page itself, so a full page load needs them again; Inertia's visits keep the document and so keep them.
function installStage() {
    const ready = () => {
        if (document.getElementById('wt-cursor')) return;
        const cursor = document.createElement('div');
        cursor.id = 'wt-cursor';
        cursor.setAttribute('aria-hidden', 'true');
        cursor.style.cssText =
            'position:fixed;left:0;top:0;width:22px;height:22px;z-index:2147483647;pointer-events:none;' +
            'transform:translate(720px,450px);transition:transform 650ms cubic-bezier(.22,.61,.36,1);';
        cursor.innerHTML =
            '<svg width="22" height="22" viewBox="0 0 22 22"><path d="M3 2l14 8.5-6.2 1.3L7.6 18z" fill="#111" stroke="#fff" stroke-width="1.6" stroke-linejoin="round"/></svg>' +
            '<span style="position:absolute;left:-9px;top:-9px;width:22px;height:22px;border-radius:50%;background:rgba(37,99,235,.35);opacity:0;transition:opacity 120ms"></span>';
        const caption = document.createElement('div');
        caption.id = 'wt-caption';
        caption.setAttribute('aria-hidden', 'true');
        caption.style.cssText =
            'position:fixed;left:46%;bottom:22px;transform:translateX(-50%);width:max-content;max-width:760px;z-index:2147483646;pointer-events:none;' +
            'background:rgba(17,17,17,.88);color:#fff;font:500 17px/1.45 system-ui,sans-serif;padding:10px 18px;border-radius:8px;' +
            'box-shadow:0 6px 24px rgba(0,0,0,.25);text-align:center;opacity:0;transition:opacity 250ms;';
        // The practice game reads no server, yet the tutorial fills in a server read, so roll call and Home's Needs you
        // warn that reading is not set up (RC-103). A real section never shows both: the warning is left out of the film,
        // and with it Needs you, which holds nothing else.
        const style = document.createElement('style');
        style.textContent = '[data-testid="setup-gap"][data-code="RC-103"],[data-testid="needs-you"]{display:none!important}';
        document.head.append(style);
        document.body.append(cursor, caption);
    };
    if (document.body) ready();
    else document.addEventListener('DOMContentLoaded', ready);
}

export class Stage {
    constructor(page) {
        this.page = page;
        this.started = Date.now();
        this.chapters = [];
        this.at = { x: 720, y: 450 };
    }

    async install() {
        await this.page.addInitScript(installStage);
    }

    /** Seconds since the recording started. */
    elapsed() {
        return Math.round((Date.now() - this.started) / 100) / 10;
    }

    /** Shows a caption and, with `chapter`, starts a chapter of the video's chapter list. Holds it for `hold` ms. */
    async say(text, { chapter = null, hold = 2600 } = {}) {
        if (chapter) this.chapters.push({ title: chapter, start: this.elapsed(), captions: [] });
        this.chapters.at(-1)?.captions.push(text);
        await this.page.evaluate(([id, value]) => {
            const caption = document.getElementById(id);
            if (!caption) return;
            caption.textContent = value;
            caption.style.opacity = value ? '1' : '0';
        }, [CAPTION, text]);
        await this.page.waitForTimeout(hold);
    }

    async quiet() {
        await this.page.evaluate((id) => {
            const caption = document.getElementById(id);
            if (caption) caption.style.opacity = '0';
        }, CAPTION);
    }

    /** Glides the pointer to the middle of `locator`, then waits a beat so the viewer sees where it went. */
    async point(locator, { pause = 450 } = {}) {
        await locator.scrollIntoViewIfNeeded();
        const box = await locator.boundingBox();
        if (!box) return;
        this.at = { x: Math.round(box.x + box.width / 2), y: Math.round(box.y + box.height / 2) };
        await this.page.evaluate(([id, x, y]) => {
            const cursor = document.getElementById(id);
            if (cursor) cursor.style.transform = `translate(${x}px, ${y}px)`;
        }, [CURSOR, this.at.x, this.at.y]);
        await this.page.waitForTimeout(700 + pause);
    }

    async click(locator, options = {}) {
        await this.point(locator, options);
        await this.page.evaluate((id) => {
            const ring = document.getElementById(id)?.querySelector('span');
            if (!ring) return;
            ring.style.opacity = '1';
            setTimeout(() => (ring.style.opacity = '0'), 260);
        }, CURSOR);
        await locator.click();
        await this.page.waitForTimeout(options.after ?? 700);
    }

    /** Types like a person, a key at a time. */
    async type(locator, text) {
        await this.click(locator, { after: 200 });
        await locator.pressSequentially(text, { delay: 55 });
        await this.page.waitForTimeout(500);
    }
}
