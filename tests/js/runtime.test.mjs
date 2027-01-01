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
 * The attempt: saving, locking and reopening stages, also without a connection.
 *
 * @module     qtype_multistage/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {load, page, refusal, seen, server, settle, template, texts, type} from './kit/moodle.mjs';

const ACTIVE = {number: 2, key: 's2', title: 'Recovery', active: true, editable: true, worth: 'Worth 1', commitlabel: 'Lock answer and continue'};

/**
 * Opens a quiz page with multistage questions.
 *
 * @param {Object} options
 * @returns {Promise<Object>}
 */
const open = async({needsync = false, slots = [1], state = 'ok'} = {}) => {
    page('<form action="processattempt.php"><input name="slots" value="1"><input id="followingpage" name="followingpage" value="1">'
        + slots.map((slot) => template('attempt', {qubaid: 5, slot, stages: [
            {number: 1, key: 's1', title: 'Triage', locked: true, canreopen: true, reopenlabel: 'Reopen Triage'},
            {...ACTIVE, content: `<input type="text" name="q5:${slot}_s2_answer" value="">`}]}).replaceAll('uniq1', 'qms' + slot)
            + `<input type="hidden" name="q5:${slot}_:sequencecheck" value="3">`).join('')
        + '<input type="submit" name="next" value="Next page"></form>');
    // A missing delay is 0 in a browser; the clock of the tests would wait for ever.
    window.setTimeout = (run, delay = 0) => setTimeout(run, delay);
    server.state = state;
    server.answers({qtype_multistage_advance_stage: {sequencecheck: 4, message: 'Stage locked.'}});
    const runtime = await load('runtime');
    slots.forEach((slot) => runtime.init({id: 'qms' + slot, qubaid: 5, slot, needsync, rev: 2}));
    await settle();
    const at = (slot) => document.querySelector('#qms' + slot);
    return {
        at, form: document.querySelector('form'),
        answer: (slot = 1) => at(slot).querySelector('input'),
        status: (slot = 1) => at(slot).querySelector('[data-qms-status]').textContent,
        press: async(action, slot = 1) => {
            at(slot).querySelector(`[data-action="qms-${action}"]`).click();
            await settle();
        },
        sent: () => server.named('advance_stage').map((one) => one.args),
    };
};

test('Typing saves the stage once, after a pause', async(t) => {
    t.mock.timers.enable({apis: ['setTimeout']});
    const quiz = await open();
    type(quiz.answer(), '4');
    type(quiz.answer(), '42');
    t.mock.timers.tick(2000);
    await settle();
    assert.equal(quiz.sent().length, 1);
    assert.equal(quiz.sent()[0].action, 'draft');
    assert.equal(quiz.sent()[0].formdata, 'q5%3A1_s2_answer=42');
    assert.equal(quiz.sent()[0].rev, 2);
    assert.equal(quiz.status(), texts.draftsaved);
    assert.equal(document.querySelector('[name="q5:1_:sequencecheck"]').value, '4');
});

for (const state of ['refused', 'down', 'garbage']) {
    test(`Without a proper answer (${state}) the student reads plain words and the answer is sent again`, async(t) => {
        t.mock.timers.enable({apis: ['setTimeout']});
        const quiz = await open();
        server.state = state;
        type(quiz.answer(), '42');
        t.mock.timers.tick(2000);
        await settle();
        assert.equal(quiz.status(), `${texts.draftfailed}: ${texts.noanswer}`);
        server.state = 'ok';
        t.mock.timers.tick(10000);
        await settle();
        assert.equal(quiz.status(), texts.draftsaved);
        assert.match(quiz.sent().at(-1).formdata, /42/);
    });
}

test('An ended session is named and not tried again and again', async(t) => {
    t.mock.timers.enable({apis: ['setTimeout']});
    const quiz = await open();
    server.state = 'loggedout';
    type(quiz.answer(), '42');
    t.mock.timers.tick(2000);
    await settle();
    assert.match(quiz.status(), /logged out/);
    const before = quiz.sent().length;
    t.mock.timers.tick(60000);
    await settle();
    assert.equal(quiz.sent().length, before);
});

test('The first visit does not open a window when the server cannot be reached', async() => {
    for (const state of ['refused', 'down']) {
        const quiz = await open({needsync: true, state});
        assert.deepEqual(seen.exceptions, []);
        assert.deepEqual(seen.alerts, []);
        assert.equal(seen.modals.length, 0);
        assert.equal(quiz.status(), texts.noanswer);
        assert.equal(quiz.at(1).querySelector('[data-action="qms-commit"]').disabled, false);
    }
});

test('A stage is locked after a question, and the page is loaded again', async() => {
    const quiz = await open();
    quiz.answer().value = '42';
    await quiz.press('commit');
    assert.equal(seen.modals.length, 1);
    assert.equal(quiz.sent().length, 0);
    assert.equal(seen.modals[0].buttons.save, texts.lockandcontinue);
    seen.modals[0].press('save');
    await settle();
    assert.equal(quiz.sent()[0].action, 'commit');
    assert.match(quiz.sent()[0].formdata, /42/);
    assert.equal(document.submitted.length, 1);
});

test('A double click asks once and locks once', async() => {
    const quiz = await open();
    const button = quiz.at(1).querySelector('[data-action="qms-commit"]');
    button.click();
    button.click();
    await settle();
    assert.equal(seen.modals.length, 1);
    seen.modals[0].press('save');
    await settle();
    assert.equal(quiz.sent().length, 1);
});

test('After a no the button asks again', async() => {
    const quiz = await open();
    await quiz.press('commit');
    seen.modals[0].hide();
    await settle();
    await quiz.press('commit');
    assert.equal(seen.modals.length, 2);
    assert.equal(quiz.sent().length, 0);
});

test('Without a connection the button still asks, says what is wrong, and works later', async() => {
    const quiz = await open();
    server.state = 'refused';
    await quiz.press('commit');
    assert.equal(seen.modals.length, 1);
    seen.modals[0].press('save');
    await settle();
    assert.deepEqual(seen.exceptions, []);
    assert.equal(seen.alerts[0].message, texts.noanswer);
    const button = quiz.at(1).querySelector('[data-action="qms-commit"]');
    assert.equal(button.disabled, false);
    server.state = 'ok';
    await quiz.press('commit');
    seen.modals[1].press('save');
    await settle();
    assert.equal(document.submitted.length, 1);
});

test('A refusal is shown in the words of the server', async() => {
    const quiz = await open();
    server.answers({qtype_multistage_advance_stage: refusal('errstrictnav', texts.errstrictnav)});
    await quiz.press('reopen');
    seen.modals[0].press('save');
    await settle();
    assert.equal(seen.alerts[0].message, texts.errstrictnav);
    assert.deepEqual(seen.exceptions, []);
});

test('A page that is out of date is loaded again', async() => {
    const quiz = await open();
    server.answers({qtype_multistage_advance_stage: (args) => args.action === 'sync' ? {sequencecheck: 9, message: ''}
        : refusal('erroutofdate', texts.erroutofdate)});
    await quiz.press('commit');
    seen.modals[0].press('save');
    await settle();
    assert.equal(document.querySelector('[name="q5:1_:sequencecheck"]').value, '9');
    assert.equal(document.submitted.length, 1);
});

test('Two questions on one page send only their own fields', async(t) => {
    t.mock.timers.enable({apis: ['setTimeout']});
    const quiz = await open({slots: [1, 2]});
    type(quiz.answer(1), 'one');
    type(quiz.answer(2), 'two');
    t.mock.timers.tick(2000);
    await settle();
    assert.deepEqual(quiz.sent().map(({slot, formdata}) => [slot, formdata]),
        [[1, 'q5%3A1_s2_answer=one'], [2, 'q5%3A2_s2_answer=two']]);
});

test('Leaving the page saves first, and asks when that is not possible', async(t) => {
    t.mock.timers.enable({apis: ['setTimeout']});
    const quiz = await open();
    type(quiz.answer(), '42');
    server.state = 'refused';
    quiz.form.requestSubmit(quiz.form.querySelector('[name="next"]'));
    await settle();
    assert.equal(document.submitted.length, 0);
    assert.equal(seen.modals.length, 1);
    seen.modals[0].hide();
    await settle();
    t.mock.timers.tick(1);
    assert.equal(document.submitted.length, 0);
    server.state = 'ok';
    quiz.form.requestSubmit(quiz.form.querySelector('[name="next"]'));
    await settle();
    t.mock.timers.tick(1);
    await settle();
    assert.equal(document.submitted.length, 1);
    assert.match(quiz.sent().at(-1).formdata, /42/);
});
