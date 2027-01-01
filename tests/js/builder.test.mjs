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
 * The stage builder: editing, keyboard, question bank, presets and blueprints.
 *
 * @module     qtype_multistage/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {choose, load, page, seen, send, server, settle, stub, template, text, texts, type} from './kit/moodle.mjs';

const CONFIG = {contextid: 9, cmid: 4, childcategory: 3, qtypes: [{name: 'numerical', label: 'Numerical'}], returnurl: '/x', maxstages: 50, ecfqtypes: ['numerical']};

/**
 * Two stages that use each other.
 *
 * @returns {Object}
 */
const two = () => ({stages: [
    {key: 's1', title: 'Triage', childquestionid: 11, child: {id: 11, name: 'Q1', qtype: 'numerical', qtypename: 'Numerical'}, initial: 1, weight: 1,
        exports: [{name: 'lag', source: 'raw'}], transitions: [{to: 's2', type: 'fraction_gte', value: '0.5'}, {to: 's2', type: 'always'}]},
    {key: 's2', title: 'Recovery', childquestionid: 12, child: {id: 12, name: 'Q2', qtype: 'numerical', qtypename: 'Numerical'}, weight: 1,
        intro: 'You said {{s1.clean}} and {{= s1.raw * 2 + xs1.raw}}, not s1.clean.', ecf: 'num(s1.raw) + s10.raw',
        transitions: [{to: null, type: 'var_expr', value: 's1.fraction > 0.5', setvars: [{name: 'v', expr: 's1.raw + 1'}]}]},
]});

/**
 * Opens the editing form.
 *
 * @param {string} json content of the field
 * @returns {Promise<Object>}
 */
const open = async(json = JSON.stringify(two())) => {
    page(template('builder', {uniqid: 'b', config: JSON.stringify(CONFIG)})
        + '<div class="fitem"><textarea data-qms-definition></textarea></div>');
    // Moodle returns a text with its placeholder when no value is given.
    const raw = ({key, component, param}) => component === 'qtype_multistage' && param === undefined ? (texts[key] ?? text(key)) : text(key, component, param);
    stub('core/str', {getString: async(key, component, param) => raw({key, component, param}), getStrings: async(list) => list.map(raw)});
    const field = document.querySelector('[data-qms-definition]');
    field.value = json;
    server.answers({
        qtype_multistage_search_questions: {questions: [{id: 21, name: 'A & B, p<0.05', qtype: 'numerical', qtypename: 'Numerical', version: 1, bank: 'Bank', category: 'Top'}], more: false},
        qtype_multistage_create_child: () => ({id: 100 + server.named('create_child').length, name: 'New', qtype: 'numerical', qtypename: 'Numerical'}),
    });
    (await load('builder')).init();
    await settle();
    const host = document.querySelector('[data-qms-builder]');
    const button = (label, root = host) => [...root.querySelectorAll('button')].find((one) => one.textContent.trim() === label);
    return {
        host, field, button, row: field.parentNode,
        model: () => JSON.parse(field.value),
        inspector: host.querySelector('[data-qms-inspector]'),
        issue: (name) => host.querySelector(`[data-qms-issue="${name}"]`),
        press: async(label, root = host) => {
            button(label, root).click();
            await settle();
        },
    };
};

test('A stage is renamed everywhere, and nothing on the page is replaced', async() => {
    const form = await open();
    const nodes = [...form.host.querySelectorAll('.qms-node')];
    const title = form.issue('title');
    choose(form.issue('key'), 'triage');
    await settle();
    const [first, second] = form.model().stages;
    assert.equal(first.key, 'triage');
    assert.equal(second.intro, 'You said {{triage.clean}} and {{= triage.raw * 2 + xs1.raw}}, not s1.clean.');
    assert.equal(second.ecf, 'num(triage.raw) + s10.raw');
    assert.equal(second.transitions[0].value, 'triage.fraction > 0.5');
    assert.equal(second.transitions[0].setvars[0].expr, 'triage.raw + 1');
    assert.ok(form.issue('title') === title);
    assert.ok(nodes[1].isConnected);
    nodes[1].click();
    assert.equal(form.issue('title').value, 'Recovery');
    choose(form.issue('key'), 'rec');
    assert.deepEqual(form.model().stages[0].transitions.map((t) => t.to), ['rec', 'rec']);
});

test('A wrong key is refused and the old one comes back', async() => {
    const form = await open();
    for (const wrong of ['s2', 'Ä', '$&', '']) {
        choose(form.issue('key'), wrong);
        await settle();
        assert.equal(form.issue('key').value, 's1');
        assert.equal(form.model().stages[0].key, 's1');
    }
    assert.match(seen.toasts[2].message, /"\$&"/);
});

test('The keyboard stays at its place when the fields are made again', async() => {
    const form = await open();
    const select = form.inspector.querySelector(`select[aria-label="${texts.rules}"]`);
    select.focus();
    choose(select, 'var_expr');
    assert.ok(document.activeElement.isConnected);
    assert.equal(document.activeElement.getAttribute('aria-label'), texts.rules);
    const add = form.button('+ ' + texts.addexport);
    add.focus();
    add.click();
    assert.equal(document.activeElement.dataset.qmsIssue, 'export-name:1');
});

test('A text that is no definition stays and is shown', async() => {
    const wrong = '{"stages": [{"key": "s1",}]}';
    const form = await open(wrong);
    assert.equal(form.field.value, wrong);
    assert.equal(form.row.hidden, false);
    for (const empty of ['', '{}', '{"stages": []}']) {
        const fresh = await open(empty);
        assert.equal(fresh.row.hidden, true);
        assert.equal(fresh.model().stages.length, 1);
    }
});

test('Presets ask with a proper title and are made once on a double click', async() => {
    const form = await open();
    const preset = form.host.querySelector('[data-qms-preset="linear"]');
    preset.click();
    preset.click();
    await settle();
    assert.equal(seen.questions.length, 1);
    assert.equal(seen.questions[0].title, texts.presets);
    assert.equal(seen.questions[0].label, texts.presets);
    seen.questions[0].answer(true);
    await settle();
    assert.equal(server.named('create_child').length, 3);
    const empty = await open('');
    const again = empty.host.querySelector('[data-qms-preset="linear"]');
    again.click();
    again.click();
    await settle();
    assert.equal(server.named('create_child').length, 3);
    assert.equal(empty.model().stages.length, 3);
    assert.deepEqual(seen.pending, []);
});

test('A preset without a connection changes nothing and says why', async() => {
    const form = await open('');
    const before = form.field.value;
    server.state = 'refused';
    form.host.querySelector('[data-qms-preset="ecf"]').click();
    await settle();
    assert.equal(form.field.value, before);
    assert.equal(seen.alerts[0].message, texts.noanswer);
    assert.deepEqual(seen.exceptions, []);
    assert.deepEqual(seen.pending, []);
});

test('A blueprint with wrong parts is refused or put right, never half read', async() => {
    const form = await open();
    const paste = async(value) => {
        await form.press(texts.importjson);
        const modal = seen.modals.at(-1);
        modal.root.querySelector('textarea').value = value;
        modal.press('save');
        await settle();
        return modal;
    };
    const before = form.field.value;
    for (const wrong of ['x', '[]', '[null]', '{"stages": ["a"]}', '[[1]]']) {
        const modal = await paste(wrong);
        assert.ok(modal.isVisible(), wrong);
        modal.hide();
    }
    assert.equal(form.field.value, before);
    assert.equal(seen.toasts.filter(({message}) => message === texts.importfailed).length, 5);
    await paste(JSON.stringify([{key: 7, title: 42, intro: null, ecf: 3, exports: [null, {name: 'a'}], transitions: [null, {to: 's2'}], maxretries: 'x'}]));
    const [stage] = form.model().stages;
    assert.equal(stage.title, '42');
    assert.equal(stage.key, '7');
    assert.equal(stage.ecf, '3');
    assert.equal(stage.maxretries, 0);
    assert.deepEqual(stage.exports, [{name: 'a', source: ''}]);
    assert.equal(stage.transitions.length, 1);
    assert.deepEqual(seen.pending, []);
});

test('The list of questions follows the last search, whatever reply comes first', async(t) => {
    const form = await open();
    const waiting = [];
    server.answers({qtype_multistage_search_questions: ({query}) => new Promise((resolve) => {
        waiting.push(() => resolve({questions: [{id: 30, name: 'for ' + query, qtype: 'numerical', qtypename: 'N', version: 1, bank: 'B', category: 'C'}], more: false}));
    })});
    t.mock.timers.enable({apis: ['setTimeout']});
    await form.press(texts.choosefrombank);
    const {root} = seen.modals.at(-1);
    type(root.querySelector('input'), 'ohm');
    t.mock.timers.tick(300);
    await settle();
    waiting[1]();
    await settle();
    waiting[0]();
    await settle();
    assert.match(root.querySelector('.qms-results').textContent, /for ohm/);
    assert.doesNotMatch(root.querySelector('.qms-results').textContent, /for (?!ohm)/);
});

test('A search without a connection says so below the field', async() => {
    const form = await open();
    server.state = 'refused';
    await form.press(texts.choosefrombank);
    assert.equal(seen.modals.at(-1).root.querySelector('.qms-results').textContent, texts.noanswer);
    assert.deepEqual(seen.exceptions, []);
    assert.deepEqual(seen.alerts, []);
});

test('A chosen question gives its name to a stage without a title, in every language', async() => {
    texts.stagenumber = 'Abschnitt {$a}';
    try {
        const form = await open('');
        assert.equal(form.model().stages[0].title, 'Abschnitt 1');
        await form.press(texts.choosefrombank);
        seen.modals.at(-1).root.querySelector('.qms-results button').click();
        await settle();
        assert.equal(form.model().stages[0].title, 'A & B, p<0.05');
        assert.equal(form.model().stages[0].childquestionid, 21);
        assert.match(form.host.querySelector('.qms-node-title').textContent, /p<0\.05/);
    } finally {
        texts.stagenumber = 'Stage {$a}';
    }
});

test('A double click opens one editing window, and the saved question reaches its stage', async() => {
    const form = await open();
    const create = form.button('Numerical');
    create.click();
    create.click();
    await settle();
    assert.equal(seen.modals.length, 1);
    choose(form.issue('key'), 'first');
    send(window, 'message', {});
    window.postMessage({source: 'qtype_multistage', type: 'childsaved', question: {id: 77, name: 'Saved', qtype: 'numerical', qtypename: 'Numerical'}});
    await settle();
    assert.equal(form.model().stages[0].childquestionid, 77);
    assert.equal(form.model().stages[1].childquestionid, 12);
});

test('Problems name titles with special characters as they are', async() => {
    const form = await open(JSON.stringify({stages: [{key: 's1', title: 'Cost $& <b>', initial: 1, childquestionid: 1}, {key: 's2', title: 'Cost $& <b>', childquestionid: 2}]}));
    const list = form.host.querySelector('[data-qms-issuelist]');
    assert.match(list.textContent, /Cost \$& <b>/);
    assert.equal(list.querySelector('b'), null);
});
