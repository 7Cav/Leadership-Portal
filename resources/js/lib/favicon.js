/**
 * The tab icon is orange, and blue while in the tutorial. The server writes both sets on each
 * icon link (data-normal, data-tutorial), so entering or leaving the tutorial, which is an
 * Inertia visit and not a reload, can swap the icon at once.
 */
export function setTutorialIcons(on, doc = document) {
    const key = on ? 'tutorial' : 'normal';
    doc.querySelectorAll('link[rel="icon"][data-normal], link[rel="apple-touch-icon"][data-normal]').forEach((link) => {
        const href = link.dataset[key];
        if (href && link.getAttribute('href') !== href) link.setAttribute('href', href);
    });
}
