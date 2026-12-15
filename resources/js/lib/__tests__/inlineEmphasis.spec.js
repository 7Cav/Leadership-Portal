import { describe, expect, it } from 'vitest';
import { emphasisHtml, plainText } from '../inlineEmphasis';

describe('inline emphasis', () => {
    it('renders italic and bold', () => {
        expect(emphasisHtml('Security: Fixed checks where *Act as* meets the milpac page')).toBe('Security: Fixed checks where <em>Act as</em> meets the milpac page');
        expect(emphasisHtml('The _Roll call_ page')).toBe('The <em>Roll call</em> page');
        expect(emphasisHtml('A **big** one')).toBe('A <strong>big</strong> one');
    });

    it('keeps HTML escaped and leaves links and lone markers as text', () => {
        expect(emphasisHtml('<script>x</script> *<b>hi</b>*')).toBe('&lt;script&gt;x&lt;/script&gt; <em>&lt;b&gt;hi&lt;/b&gt;</em>');
        expect(emphasisHtml('[link](javascript:alert(1))')).toBe('[link](javascript:alert(1))');
        expect(emphasisHtml('2 * 3 and snake_case_name')).toBe('2 * 3 and snake_case_name');
    });

    it('renders backticks as code, escaped and without emphasis inside', () => {
        expect(emphasisHtml('Added: The `{{classes}}` template code, and `{{events}}` leaves them out.')).toBe(
            'Added: The <code>{{classes}}</code> template code, and <code>{{events}}</code> leaves them out.',
        );
        expect(emphasisHtml('The `*not italic*` and *italic*')).toBe('The <code>*not italic*</code> and <em>italic</em>');
        expect(emphasisHtml('`<b>x</b>` & `a_b_c`')).toBe('<code>&lt;b&gt;x&lt;/b&gt;</code> &amp; <code>a_b_c</code>');
        expect(emphasisHtml('``a ` b`` and `` `x` ``')).toBe('<code>a ` b</code> and <code>`x`</code>');
        expect(emphasisHtml('A lone ` backtick and ``` fences')).toBe('A lone ` backtick and ``` fences');
    });

    it('strips the markers for plain text', () => {
        expect(plainText('Fixed *Act as* and **bold** and _Roll call_')).toBe('Fixed Act as and bold and Roll call');
        expect(plainText('The `{{classes}}` code and `*x*`')).toBe('The {{classes}} code and *x*');
    });
});
