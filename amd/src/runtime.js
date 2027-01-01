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
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* eslint-disable promise/no-nesting */

import ModalEvents from 'core/modal_events';
import ModalSaveCancel from 'core/modal_save_cancel';
import Pending from 'core/pending';
import Prefetch from 'core/prefetch';
import {add as addToast} from 'core/toast';
import {getStrings} from 'core/str';
import {request, sessionEnded, showError} from 'qtype_multistage/request';

/** @type {number} Milliseconds of quiet typing before a draft is saved. */
const DRAFT_DELAY = 2000;

/** @type {number} Milliseconds until a draft that could not be saved is sent again. */
const RETRY_DELAY = 10000;

/** @type {string[]} Errors after which the server will never take the answer. */
const REFUSED = ['erroutofdate', 'errnotactive', 'errnoactivestage', 'errtimeup', 'attemptalreadyclosed'];

/** @type {Object} Texts that are needed when the server cannot be reached, loaded with the page. */
const texts = {saving: '', draftsaved: '', draftfailed: '', leaveunsaved: '', leaveanyway: '', confirmlocktitle: '',
    confirmlock: '', lockandcontinue: '', confirmreopentitle: '', confirmreopen: '', reopen: ''};

/** @type {Promise|null} The texts on their way. */
let loading = null;

/**
 * Load the texts once. After a failure the next call tries again.
 *
 * @returns {Promise}
 */
const loadTexts = () => {
    const keys = Object.keys(texts);
    loading = loading ?? getStrings(keys.map((key) => ({key, component: 'qtype_multistage'}))).then((values) => {
        keys.forEach((key, i) => {
            texts[key] = values[i];
        });
        return texts;
    }).catch((error) => {
        loading = null;
        throw error;
    });
    return loading;
};

/**
 * Call the web service.
 *
 * @param {Object} args arguments
 * @returns {Promise<Object>}
 */
const advance = (args) => request('qtype_multistage_advance_stage', args);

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
     * @param {Object} config {qubaid, slot, needsync, rev}
     */
    constructor(root, config) {
        this.root = root;
        this.config = config;
        this.form = root.closest('form');
        this.timer = null;
        this.dirty = false;
        this.saving = null;
        this.busy = false;
        this.lastsent = null;
        this.typed = null;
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
                const typed = serialise(active);
                if (typed === this.typed) {
                    // Leaving a field reports a change that is already known. Clearing the status now would move the
                    // button while it is being pressed, and the click would be lost.
                    return;
                }
                this.typed = typed;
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
            const stay = this.rememberNavigation();
            this.form.addEventListener('submit', (e) => {
                const pending = Runtime.instances.filter((r) => r.form === this.form && (r.dirty || r.saving)
                    && document.contains(r.root));
                if (this.form.dataset.qmsFlushed || (!pending.length && !this.form.dataset.qmsHeld)) {
                    return;
                }
                // This submission is only held back. Nothing else may act on it: the question engine would disable the
                // buttons, and the real submission below would lose the button that was pressed.
                e.preventDefault();
                e.stopImmediatePropagation();
                if (this.form.dataset.qmsHeld) {
                    return;
                }
                this.form.dataset.qmsHeld = '1';
                const submitter = e.submitter || null;
                const waiting = new Pending('qtype_multistage/leave');
                // Without anything new to save the promises resolve before this event has ended, and the browser ignores
                // a submission requested during a submit event. The timeout waits for the end of the event.
                Promise.all(pending.map((r) => r.saveDraft())).then(() => pending.some((r) => r.dirty)
                    ? this.confirmLeave(waiting) : true).then((leave) => window.setTimeout(() => {
                    delete this.form.dataset.qmsHeld;
                    waiting.resolve();
                    if (!leave) {
                        stay();
                        // A question that wanted to load the page again has switched off its buttons.
                        Runtime.instances.filter((r) => r.form === this.form && !r.busy).forEach((r) => r.enableButtons(true));
                        return;
                    }
                    this.form.dataset.qmsFlushed = '1';
                    if (typeof this.form.requestSubmit === 'function') {
                        this.form.requestSubmit(submitter);
                    } else {
                        this.form.submit();
                    }
                    // If the page stays (for example a validation message), save again next time.
                    window.setTimeout(() => delete this.form.dataset.qmsFlushed, 1000);
                })).catch((error) => {
                    delete this.form.dataset.qmsHeld;
                    waiting.resolve();
                    return showError(error);
                });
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
     * Remember what the navigation of the quiz changes in the form before it leaves the page: the page to show next, the
     * name of the button and the address.
     *
     * @returns {Function} puts everything back, else the next save on this page would lead to the page that was not opened
     */
    rememberNavigation() {
        const page = this.form.querySelector('#followingpage');
        const button = this.form.querySelector('input[name="next"]');
        const number = page?.value;
        const address = this.form.getAttribute('action');
        return () => {
            if (page) {
                page.value = number;
            }
            if (button) {
                button.name = 'next';
            }
            if (address !== null) {
                this.form.setAttribute('action', address);
            }
        };
    }

    /**
     * Save the active stage without locking it. The question stays "dirty" when that was not possible.
     *
     * A finished question has nothing to save. After a lost reply it still needs the sequence check of the quiz.
     *
     * @returns {Promise}
     */
    saveDraft() {
        window.clearTimeout(this.timer);
        if (this.saving) {
            // One request at a time. What was typed since then is sent afterwards.
            return this.saving.then(() => this.failed ? null : this.saveDraft());
        }
        const active = this.active();
        if (!this.dirty) {
            return Promise.resolve();
        }
        const formdata = active ? serialise(active) : '';
        if (active && formdata === this.lastsent) {
            this.dirty = false;
            return Promise.resolve();
        }
        this.dirty = false;
        this.failed = false;
        const pending = new Pending('qtype_multistage/draft');
        this.status(texts.saving);
        // If the reply is lost, nobody knows which answer the server has.
        this.lastsent = null;
        this.saving = advance({qubaid: this.config.qubaid, slot: this.config.slot, action: active ? 'draft' : 'sync', formdata,
            rev: this.config.rev})
            .then((result) => {
                this.lastsent = formdata;
                this.updateSequence(result.sequencecheck);
                return this.status(texts.draftsaved);
            })
            .catch((error) => this.draftFailed(error))
            .finally(() => {
                this.saving = null;
                pending.resolve();
            });
        return this.saving;
    }

    /**
     * Say next to the button why the answer was not saved. The page stays as it is.
     *
     * @param {Error|Object} error
     * @returns {Promise|undefined}
     */
    draftFailed(error) {
        this.failed = true;
        if (REFUSED.includes(error?.errorcode)) {
            return this.refresh(error).then(() => this.status(error.message));
        }
        this.retryLater(error);
        return this.status(texts.draftfailed + ': ' + error.message);
    }

    /**
     * Keep an answer that did not reach the server and send it again after a while. When the time of the quiz ends, the
     * page is sent without a chance to save it.
     *
     * @param {Error|Object} error the reason; after a refusal or an ended session another try is no use
     */
    retryLater(error) {
        this.dirty = true;
        window.clearTimeout(this.timer);
        if (!sessionEnded(error) && !REFUSED.includes(error?.errorcode)) {
            this.timer = window.setTimeout(() => this.saveDraft(), RETRY_DELAY);
        }
    }

    /**
     * Let the student use the buttons of the stages, or not.
     *
     * @param {boolean} enabled
     */
    enableButtons(enabled) {
        this.root.querySelectorAll('[data-action^="qms-"]').forEach((button) => {
            button.disabled = !enabled;
        });
    }

    /**
     * When the page shows an older state than the server has, take over the sequence check, so the quiz accepts the page.
     *
     * @param {Object} refusal
     * @returns {Promise<boolean>} whether the page was out of date and can be loaded again
     */
    refresh(refusal) {
        if (refusal?.errorcode !== 'erroutofdate') {
            return Promise.resolve(false);
        }
        return advance({qubaid: this.config.qubaid, slot: this.config.slot, action: 'sync'}).then((result) => {
            this.updateSequence(result.sequencecheck);
            return true;
        }).catch(() => {
            // Without the sequence check the quiz would refuse the page: ask again before the page is left.
            this.dirty = true;
            return false;
        });
    }

    /**
     * Ask before a page with an unsaved answer is left.
     *
     * @param {Pending} waiting resolved when the question is on the screen
     * @returns {Promise<boolean>}
     */
    confirmLeave(waiting) {
        return this.ask(texts.draftfailed, texts.leaveunsaved, texts.leaveanyway, () => waiting.resolve());
    }

    /**
     * Ask a question.
     *
     * @param {string} title
     * @param {string} body
     * @param {string} label text of the button that says yes
     * @param {Function} shown called when the question is on the screen
     * @returns {Promise<boolean>}
     */
    ask(title, body, label, shown = () => null) {
        return ModalSaveCancel.create({title, body, buttons: {save: label}, show: true, removeOnClose: true})
            .then((modal) => new Promise((resolve) => {
                modal.getRoot().on(ModalEvents.save, () => resolve(true));
                modal.getRoot().on(ModalEvents.hidden, () => resolve(false));
                shown();
            }));
    }

    /**
     * Ask before an action that cannot be taken back. A second click while the question opens does nothing.
     *
     * @param {string[]} keys texts of the title, the question and the button
     * @param {Function} action what to do after a yes
     * @returns {Promise}
     */
    confirm(keys, action) {
        if (this.asking || this.busy) {
            return Promise.resolve();
        }
        this.asking = true;
        return loadTexts()
            .then(() => this.ask(...keys.map((key) => texts[key])))
            .finally(() => {
                this.asking = false;
            })
            .then((yes) => yes ? action() : null)
            .catch(showError);
    }

    /**
     * Ask before locking: a locked answer cannot be changed in strict mode.
     *
     * @returns {Promise}
     */
    confirmCommit() {
        return this.confirm(['confirmlocktitle', 'confirmlock', 'lockandcontinue'],
            () => this.run('commit', {formdata: this.active() ? serialise(this.active()) : ''}));
    }

    /**
     * Ask before reopening an earlier stage.
     *
     * @param {string} stagekey stage
     * @returns {Promise}
     */
    confirmReopen(stagekey) {
        return this.confirm(['confirmreopentitle', 'confirmreopen', 'reopen'], () => this.run('reopen', {stagekey}));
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
        this.enableButtons(false);
        const args = Object.assign({qubaid: this.config.qubaid, slot: this.config.slot, action, stagekey: '', formdata: '',
            rev: this.config.rev}, extra);
        // Only a reload may leave the buttons disabled. A sync stays on the page, so the student must be able
        // to lock the stage afterwards (the first visit to a question always syncs).
        let reloading = false;
        return Promise.resolve(this.saving)
            .then(() => {
                this.lastsent = null;
                return advance(args);
            })
            .then((result) => {
                this.updateSequence(result.sequencecheck);
                if (action !== 'sync') {
                    reloading = true;
                    this.reload(result.message);
                }
                return result;
            })
            .catch((error) => this.refresh(error).then((outofdate) => {
                if (outofdate) {
                    reloading = true;
                    return this.reload(error.message);
                }
                // The answer is still on the page and has to be saved before the page is left. If only the reply was lost,
                // saving brings the sequence check up to date.
                this.retryLater(error);
                // Nobody asked for a sync: it says so next to the button and does not open a window over the question.
                return action === 'sync' ? this.status(error.message) : showError(error);
            }))
            .catch(showError)
            .finally(() => {
                if (!reloading) {
                    this.enableButtons(true);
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
 * @param {Object} config {id, qubaid, slot, needsync, rev}
 */
export const init = (config) => {
    const root = document.getElementById(config.id);
    if (!root || root.dataset.qmsReady) {
        return;
    }
    root.dataset.qmsReady = '1';
    if (!Runtime.instances.length) {
        Prefetch.prefetchTemplate(ModalSaveCancel.TEMPLATE);
        // Without them the page works: the next button that needs them loads them again.
        loadTexts().catch(() => null);
    }
    Runtime.instances = Runtime.instances.filter((r) => document.contains(r.root));
    Runtime.instances.push(new Runtime(root, config));
};
