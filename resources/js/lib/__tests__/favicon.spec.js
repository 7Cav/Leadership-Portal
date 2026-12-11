import { describe, expect, it } from 'vitest';
import { setTutorialIcons } from '../favicon';

function head() {
    document.head.innerHTML = `
        <link rel="icon" href="/tutorial-icons/favicon.ico?v=b" data-normal="/favicon.ico?v=a" data-tutorial="/tutorial-icons/favicon.ico?v=b">
        <link rel="apple-touch-icon" href="/tutorial-icons/apple-touch-icon.png?v=b" data-normal="/apple-touch-icon.png?v=a" data-tutorial="/tutorial-icons/apple-touch-icon.png?v=b">`;
}

describe('setTutorialIcons', () => {
    it('puts the orange icons back on leaving the tutorial, and the blue ones on entering', () => {
        head();
        setTutorialIcons(false);
        expect([...document.querySelectorAll('link')].map((l) => l.getAttribute('href'))).toEqual(['/favicon.ico?v=a', '/apple-touch-icon.png?v=a']);
        setTutorialIcons(true);
        expect(document.querySelector('link[rel="icon"]').getAttribute('href')).toBe('/tutorial-icons/favicon.ico?v=b');
    });
});
