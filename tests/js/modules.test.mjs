// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Every module loads, and the landing page reports to the builder.
 *
 * @module     qtype_multistage/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {load, modules, page, seen} from './kit/moodle.mjs';

test('Every module loads and does nothing on a page without its elements', async() => {
    page('<p>Nothing here</p>');
    for (const name of modules()) {
        const {init} = await load(name);
        init?.(name === 'runtime' ? {id: 'none'} : undefined);
    }
    assert.deepEqual(seen.exceptions, []);
});

test('The saved question is sent to the window above, and nothing happens without one', async() => {
    page('');
    const sent = [];
    const {init} = await load('childsaved');
    init({id: 5});
    window.parent = {postMessage: (...all) => sent.push(all)};
    init({id: 5, name: 'A & B'});
    init(null);
    assert.deepEqual(sent.map(([data]) => data.question), [{id: 5, name: 'A & B'}, null]);
    assert.ok(sent.every(([, origin]) => origin === 'https://moodle.test'));
});
