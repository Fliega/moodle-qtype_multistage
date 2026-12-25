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
 * Student side of a multistage question: saves the active stage, locks it and shows the next one.
 *
 * @module     qtype_multistage/runtime
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* eslint-disable promise/no-nesting */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import Pending from 'core/pending';
import {add as addToast} from 'core/toast';
import {getString, getStrings} from 'core/str';

/** @type {number} Milliseconds of quiet typing before a draft is saved. */
const DRAFT_DELAY = 2000;

/**
 * Call the web service. core/ajax returns jQuery promises, which have no finally(): wrap them.
 *
 * @param {Object} args arguments
 * @returns {Promise<Object>}
 */
const advance = (args) => Promise.resolve(Ajax.call([{methodname: 'qtype_multistage_advance_stage', args}])[0]);

/**
 * Fields of the active stage as a URL-encoded string.
 *
 * Only fields inside the stage are sent, so other questions on the quiz page are never touched.
 *
 * @param {HTMLElement} container active stage
 * @returns {string}
 */
const serialise = (container) => {
    if (window.tinymce && typeof window.tinymce.triggerSave === 'function') {
        window.tinymce.triggerSave();
    }
    const params = new URLSearchParams();
    container.querySelectorAll('input[name], select[name], textarea[name]').forEach((field) => {
        if (field.disabled || field.type === 'file' || field.type === 'submit' || field.type === 'button') {
            return;
        }
        if ((field.type === 'checkbox' || field.type === 'radio') && !field.checked) {
            return;
        }
        if (field.tagName === 'SELECT' && field.multiple) {
            Array.from(field.selectedOptions).forEach((option) => params.append(field.name, option.value));
            return;
        }
        params.append(field.name, field.value);
    });
    return params.toString();
};

/**
 * One multistage question on the page.
 */
class Runtime {

    /**
     * Constructor.
     *
     * @param {HTMLElement} root stage area
     * @param {Object} config {qubaid, slot, needsync}
     */
    constructor(root, config) {
        this.root = root;
        this.config = config;
        this.form = root.closest('form');
        this.timer = null;
        this.dirty = false;
        this.busy = false;
        this.lastsent = null;
        this.bind();
        this.welcome();
        if (config.needsync) {
            this.run('sync', {});
        }
    }

    /**
     * The active stage container.
     *
     * @returns {HTMLElement|null}
     */
    active() {
        return this.root.querySelector('[data-qms-active]');
    }

    /**
     * Listen to the stage area and the quiz form.
     */
    bind() {
        this.root.addEventListener('click', (e) => {
            const commit = e.target.closest('[data-action="qms-commit"]');
            if (commit) {
                e.preventDefault();
                this.confirmCommit();
                return;
            }
            const reopen = e.target.closest('[data-action="qms-reopen"]');
            if (reopen) {
                e.preventDefault();
                this.confirmReopen(reopen.dataset.stagekey);
            }
        });
        const changed = (e) => {
            const active = this.active();
            if (active && active.contains(e.target)) {
                if (!this.dirty && serialise(active) === this.lastsent) {
                    // Leaving a field reports a change that is already saved. Clearing the status now would move the
                    // button on a narrow screen while it is being pressed, and the click would be lost.
                    return;
                }
                this.dirty = true;
                this.status('');
                window.clearTimeout(this.timer);
                this.timer = window.setTimeout(() => this.saveDraft(), Runtime.delay());
            }
        };
        this.root.addEventListener('input', changed);
        this.root.addEventListener('change', changed);
        if (this.form && !this.form.dataset.qmsSubmitHook) {
            // One hook per form: it saves every multistage question on the page before the page is left.
            this.form.dataset.qmsSubmitHook = '1';
            this.form.addEventListener('submit', (e) => {
                const pending = Runtime.instances.filter((r) => r.form === this.form && r.dirty && document.contains(r.root));
                if (!pending.length || this.form.dataset.qmsFlushed) {
                    return;
                }
                // This submission is only held back. Nothing else may act on it: the question engine would disable the
                // buttons, and the real submission below would lose the button that was pressed.
                e.preventDefault();
                e.stopImmediatePropagation();
                const submitter = e.submitter || null;
                // Without anything new to save the promises resolve before this event has ended, and the browser ignores
                // a submission requested during a submit event. The timeout waits for the end of the event.
                Promise.all(pending.map((r) => r.saveDraft())).catch(() => null).finally(() => window.setTimeout(() => {
                    this.form.dataset.qmsFlushed = '1';
                    if (typeof this.form.requestSubmit === 'function') {
                        this.form.requestSubmit(submitter);
                    } else {
                        this.form.submit();
                    }
                    // If the page stays (for example a validation message), save again next time.
                    window.setTimeout(() => delete this.form.dataset.qmsFlushed, 1000);
                }));
            }, true);
        }
    }

    /**
     * Show a short status next to the button.
     *
     * @param {string} text text
     */
    status(text) {
        const node = this.root.querySelector('[data-qms-status]');
        if (node) {
            node.textContent = text;
        }
    }

    /**
     * Save the active stage without locking it.
     *
     * @returns {Promise}
     */
    saveDraft() {
        window.clearTimeout(this.timer);
        const active = this.active();
        if (!active || !this.dirty) {
            return Promise.resolve();
        }
        const formdata = serialise(active);
        if (formdata === this.lastsent) {
            this.dirty = false;
            return Promise.resolve();
        }
        this.dirty = false;
        const pending = new Pending('qtype_multistage/draft');
        return getString('saving', 'qtype_multistage')
            .then((text) => this.status(text))
            .then(() => advance({qubaid: this.config.qubaid, slot: this.config.slot, action: 'draft', formdata}))
            .then((result) => {
                this.lastsent = formdata;
                this.updateSequence(result.sequencecheck);
                return getString('draftsaved', 'qtype_multistage');
            })
            .then((text) => this.status(text))
            .catch((error) => {
                this.dirty = true;
                return getString('draftfailed', 'qtype_multistage').then((text) => {
                    this.status(text);
                    return Notification.exception(error);
                });
            })
            .finally(() => pending.resolve());
    }

    /**
     * Ask before locking: a locked answer cannot be changed in strict mode.
     */
    confirmCommit() {
        getStrings([
            {key: 'confirmlocktitle', component: 'qtype_multistage'},
            {key: 'confirmlock', component: 'qtype_multistage'},
            {key: 'lockandcontinue', component: 'qtype_multistage'},
        ]).then(([title, body, label]) => Notification.saveCancelPromise(title, body, label))
            .then(() => this.run('commit', {formdata: this.active() ? serialise(this.active()) : ''}))
            .catch(() => null);
    }

    /**
     * Ask before reopening an earlier stage.
     *
     * @param {string} stagekey stage
     */
    confirmReopen(stagekey) {
        getStrings([
            {key: 'confirmreopentitle', component: 'qtype_multistage'},
            {key: 'confirmreopen', component: 'qtype_multistage'},
            {key: 'reopen', component: 'qtype_multistage'},
        ]).then(([title, body, label]) => Notification.saveCancelPromise(title, body, label))
            .then(() => this.run('reopen', {stagekey}))
            .catch(() => null);
    }

    /**
     * Keep the quiz form's sequence check in step after the server changed the question.
     *
     * @param {number} value new value
     */
    updateSequence(value) {
        if (!this.form) {
            return;
        }
        const name = 'q' + this.config.qubaid + ':' + this.config.slot + '_:sequencecheck';
        const field = this.form.querySelector('input[name="' + name + '"]');
        if (field) {
            field.value = String(value);
        }
    }

    /**
     * Run an action that changes the stages, then reload the page.
     *
     * The page is reloaded the way the quiz saves and stays on a page (or simply reloaded elsewhere), so the
     * scripts of every question start once on a fresh page. Replacing questions in place would run question type
     * scripts a second time for the same ids, which many types do not expect.
     *
     * @param {string} action sync, commit or reopen
     * @param {Object} extra stagekey or formdata
     * @returns {Promise}
     */
    run(action, extra) {
        if (this.busy) {
            return Promise.resolve();
        }
        this.busy = true;
        window.clearTimeout(this.timer);
        this.dirty = false;
        const pending = new Pending('qtype_multistage/' + action);
        this.root.setAttribute('aria-busy', 'true');
        this.root.querySelectorAll('[data-action^="qms-"]').forEach((button) => {
            button.disabled = true;
        });
        const args = Object.assign({qubaid: this.config.qubaid, slot: this.config.slot, action, stagekey: '', formdata: ''},
            extra);
        // Only a reload may leave the buttons disabled. A sync stays on the page, so the student must be able
        // to lock the stage afterwards (the first visit to a question always syncs).
        let reloading = false;
        return advance(args)
            .then((result) => {
                this.updateSequence(result.sequencecheck);
                if (action !== 'sync') {
                    reloading = true;
                    this.reload(result.message);
                }
                return result;
            })
            .catch((error) => Notification.exception(error))
            .finally(() => {
                if (!reloading) {
                    this.root.querySelectorAll('[data-action^="qms-"]').forEach((button) => {
                        button.disabled = false;
                    });
                }
                this.busy = false;
                this.root.removeAttribute('aria-busy');
                pending.resolve();
            });
    }

    /**
     * Show the new state on a fresh page, keeping the other answers on the page and the scroll position.
     *
     * @param {string} message message to announce after the reload
     */
    reload(message) {
        try {
            window.sessionStorage.setItem('qtype_multistage:' + this.root.id, message || '');
        } catch (e) {
            // Storage can be unavailable (private mode): the page still reloads, without the message.
        }
        const form = this.form;
        const scroll = form && form.querySelector('input[name="mdlscrollto"]');
        if (scroll) {
            scroll.value = String(Math.round(window.scrollY));
        }
        // Quiz attempts and previews save every answer on the page and come back to the same page on a plain submit.
        if (form && form.querySelector('input[name="slots"]') && typeof form.requestSubmit === 'function') {
            form.requestSubmit();
        } else {
            window.location.reload();
        }
    }

    /**
     * After a reload: announce what happened and move focus to the stage the student works on.
     */
    welcome() {
        let message = null;
        try {
            const key = 'qtype_multistage:' + this.root.id;
            message = window.sessionStorage.getItem(key);
            window.sessionStorage.removeItem(key);
        } catch (e) {
            message = null;
        }
        if (message === null) {
            return;
        }
        if (message) {
            addToast(message);
        }
        const target = this.root.querySelector('.qms-active h4') || this.root.querySelector('.qms-stage:last-child h4');
        if (target) {
            target.setAttribute('tabindex', '-1');
            target.focus({preventScroll: true});
        }
    }
}

/**
 * How long to wait after typing before saving.
 *
 * The quiz timer submits the page without a submit event when time runs out, so in the last minute
 * every change is saved at once.
 *
 * @returns {number} milliseconds
 */
Runtime.delay = () => {
    const timer = window.M && window.M.mod_quiz && window.M.mod_quiz.timer;
    if (timer && timer.endtime && timer.endtime - Date.now() < 60000) {
        return 300;
    }
    return DRAFT_DELAY;
};

/** @type {Runtime[]} Instances on the page. */
Runtime.instances = [];

/**
 * Start the runtime for one question.
 *
 * @param {Object} config {id, qubaid, slot, needsync}
 */
export const init = (config) => {
    const root = document.getElementById(config.id);
    if (!root || root.dataset.qmsReady) {
        return;
    }
    root.dataset.qmsReady = '1';
    Runtime.instances = Runtime.instances.filter((r) => document.contains(r.root));
    Runtime.instances.push(new Runtime(root, config));
};
