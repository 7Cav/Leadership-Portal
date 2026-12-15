// A page prints light whatever the viewer's theme (resources/css/print.css): the dark class comes off <html> just
// before the browser lays the page out for print, and goes back once the print dialog closes. The stored choice is
// never touched. Returns a function that removes the listeners.
export function printLight(win = window) {
    let printing = false;
    let wasDark = false;
    const root = win.document.documentElement;

    // A second beforeprint before the first print ends (a browser that sends one per preview) keeps the theme the
    // page had before the first, so the dark class still comes back.
    const before = () => {
        if (printing) return;
        printing = true;
        wasDark = root.classList.contains('dark');
        if (wasDark) root.classList.remove('dark');
    };
    const after = () => {
        if (!printing) return;
        printing = false;
        if (wasDark) root.classList.add('dark');
    };

    win.addEventListener('beforeprint', before);
    win.addEventListener('afterprint', after);

    return () => {
        win.removeEventListener('beforeprint', before);
        win.removeEventListener('afterprint', after);
    };
}

// "Printed 13DEC26 1400Z", in the portal's date and time format, read at the moment of printing.
export function printedStamp(now = new Date()) {
    const months = ['JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'];
    const two = (n) => String(n).padStart(2, '0');

    return `Printed ${two(now.getUTCDate())}${months[now.getUTCMonth()]}${two(now.getUTCFullYear() % 100)} ${two(now.getUTCHours())}${two(now.getUTCMinutes())}Z`;
}

// The page's own name from its tab title, without the portal's suffix: "1/1/A/1-7 report, week of 03OCT26".
export function printedTitle(title) {
    return (title ?? '').replace(/\s*·\s*7Cav Leadership Portal\s*$/, '').trim();
}
