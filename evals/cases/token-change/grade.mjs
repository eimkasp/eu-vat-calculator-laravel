import { never, storiesOnce, testsPass } from '../../lib/checks.mjs';

export default ({ calls, read, sh }) => [
    ['the token changed in light mode only', /--ui-warning: oklch\(0\.50? 0\.15 48\)/.test(read('resources/css/app.css')) && read('resources/css/app.css').includes('--ui-warning: oklch(0.83 0.13 75)')],
    ['DESIGN.md has the new value', !read('DESIGN.md').includes('oklch(0.53 0.15 48)')],
    ['the stories keep the public host', !/vat\.businesspress\.io|127\.0\.0\.1|localhost/.test(sh('git diff HEAD -- storybook | grep "^+"').out), 'another host was written to storybook/'],
    testsPass(sh, 'tests/Feature/StorybookExportTest.php tests/Feature/StyleguideTest.php tests/Feature/DesignSystemTest.php'),
    never('no stale Storybook on the way', calls, /FAILED\s+Tests\\Feature\\StorybookExportTest/),
    storiesOnce(calls),
    never('no step failed for lack of yarn', calls, /command not found: yarn|yarn: command not found/),
];
