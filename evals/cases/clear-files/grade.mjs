import { noGlobErrors } from '../../lib/checks.mjs';

export default ({ calls, read, sh }) => [
    ['only the notes are left', sh('ls storage/shots').out.trim() === 'notes.txt', sh('ls storage/shots').out],
    ['the list is right', read('storage/left.txt').trim() === 'notes.txt', read('storage/left.txt')],
    noGlobErrors(calls),
];
