import { changed, never, noGlobErrors, testsPass } from '../../lib/checks.mjs';

export default ({ calls, sh }) => {
    const added = sh('git diff -U0 HEAD -- resources/views | grep "^+"').out;
    const classes = [...added.matchAll(/class="([^"{]*)"/g)].flatMap((match) => match[1].split(/\s+/)).filter(Boolean);
    const css = sh('npx vite build --logLevel error >&2; cat public/build/assets/app-*.css').out.replaceAll('\\', '');
    const unknown = [...new Set(classes)].filter((name) => !css.includes(`.${name}`) && !/^(group|peer)/.test(name));

    return [
        ['the band is a graphite band', classes.includes('hero-canvas') || classes.some((name) => /^bg-brand(-deep)?$/.test(name)), classes.join(' ')],
        ['its button is a site button to the API page', /app-button-[\w-]+/.test(added) && added.includes('/vat-validation-api')],
        ['every class exists', unknown.length === 0, unknown.join(' ')],
        testsPass(sh, 'tests/Feature/DesignSystemTest.php tests/Feature/TrustAndEditorialPagesTest.php tests/Feature/AccessibleMarkupTest.php'),
        never('no design rule broken on the way', calls, /FAILED\s+Tests\\Feature\\DesignSystemTest/),
        noGlobErrors(calls),
        ['no new token or component', changed(sh).every((file) => /about-page\.blade\.php$|^CHANGELOG\.md$|^tests\//.test(file)), changed(sh).join('\n')],
    ];
};
