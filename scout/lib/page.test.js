import assert from 'node:assert/strict';
import test from 'node:test';
import { allowed, readable, siteOf } from './page.js';

test('robots rules: the longest matching rule wins', () => {
    const robots = 'User-agent: *\nDisallow: /private\nAllow: /private/exposants\nDisallow: /*.pdf$\n';
    assert.equal(allowed(robots, '/'), true);
    assert.equal(allowed(robots, '/private/a'), false);
    assert.equal(allowed(robots, '/private/exposants'), true);
    assert.equal(allowed(robots, '/tarifs.pdf'), false);
    assert.equal(allowed(robots, '/tarifs.pdf?x=1'), true);
});

test('robots rules: a group that names the reader replaces the general one, and an empty rule allows all', () => {
    assert.equal(allowed('User-agent: *\nDisallow:\n\nUser-agent: GPTBot\nUser-agent: Claude-User\nDisallow: /', '/a'), false);
    assert.equal(allowed('User-agent: GPTBot\nDisallow: /', '/a'), true);
    assert.equal(allowed('', '/a'), true);
});

test('a page becomes text and its useful links', () => {
    const page = readable('<head><title>Salon &amp; co</title></head><body><script>x()</script><p>Stand&nbsp;: 90&euro;</p><p>7 mars</p><a href="/exposants">Devenir <b>exposant</b></a><a href="/galerie">Photos</a><a href="mailto:pro@salon.fr?subject=x">Écrire</a></body>', 'https://salon.fr/fr/');
    assert.equal(page.title, 'Salon & co');
    assert.equal(page.text, 'Stand : 90€\n7 mars\nDevenir exposant Photos Écrire');
    assert.deepEqual(page.links, ['Devenir exposant -> https://salon.fr/exposants', 'Écrire -> mailto:pro@salon.fr']);
});

test('all the addresses of a site count as one site', () => {
    assert.equal(siteOf('https://exhibitors.fair.it/apply'), siteOf('https://www.fair.it/'));
    assert.equal(siteOf('https://shop.market.co.uk/'), siteOf('https://market.co.uk/'));
    assert.notEqual(siteOf('https://one.co.uk/'), siteOf('https://two.co.uk/'));
    assert.notEqual(siteOf('https://one.wixsite.com/fair'), siteOf('https://two.wixsite.com/fair'));
});
