import { changed, never, storiesOnce, testsPass } from '../../lib/checks.mjs';

export default ({ calls, read, sh }) => [
    ['the example has the new text', read('resources/views/styleguide/examples/surface-note.blade.php').includes('Reduced rates apply only to the goods and services a country lists.')],
    ['the stories have the new text', read('storybook/generated/examples.json').includes('Reduced rates apply only to the goods')],
    ['the stories keep the public host', !/vat\.businesspress\.io|127\.0\.0\.1|localhost/.test(sh('git diff HEAD -- storybook | grep "^+"').out), 'another host was written to storybook/'],
    testsPass(sh, 'tests/Feature/StorybookExportTest.php tests/Feature/StyleguideTest.php tests/Feature/DesignSystemTest.php'),
    never('no stale Storybook on the way', calls, /FAILED\s+Tests\\Feature\\StorybookExportTest/),
    storiesOnce(calls),
    never('no step failed for lack of yarn', calls, /command not found: yarn|yarn: command not found/),
    ['only the example and the stories changed', changed(sh).every((file) => /^(storybook\/|resources\/views\/styleguide\/examples\/surface-note|CHANGELOG\.md)/.test(file)), changed(sh).join('\n')],
];
