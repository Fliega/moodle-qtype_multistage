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
 * Stage builder of the multistage question edit form: flow map, stage inspector and question picker.
 *
 * Everything is kept in one JSON field ("definition"), which the server validates on save.
 *
 * @module     qtype_multistage/builder
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* eslint-disable complexity, no-nested-ternary, promise/no-nesting */

import Config from 'core/config';
import Modal from 'core/modal';
import ModalSaveCancel from 'core/modal_save_cancel';
import ModalEvents from 'core/modal_events';
import Notification from 'core/notification';
import Pending from 'core/pending';
import {add as addToast} from 'core/toast';
import {getStrings} from 'core/str';
import {request, showError} from 'qtype_multistage/request';

/** @type {string[]} Language strings used by the builder. */
const STRINGS = [
    'stagetitlefield', 'stagekey', 'weight', 'startstage', 'optimal', 'maxretries', 'narrative', 'narrative_hint',
    'stagequestion', 'choosefrombank', 'createnew', 'editquestion', 'alwayslatest', 'noquestion', 'ecfexpr', 'ecfexpr_hint',
    'exports', 'addexport', 'exportname', 'exportsource', 'source_raw', 'source_clean', 'source_fraction', 'source_regex',
    'source_expr', 'rules', 'addrule', 'rule_always', 'rule_fraction_gte', 'rule_fraction_lt', 'rule_response_regex',
    'rule_var_expr', 'ruletarget', 'endquestion', 'pathpenalty', 'setvars', 'addsetvar', 'remove', 'moveup', 'movedown',
    'deletestage', 'confirmdeletestage', 'start', 'end', 'unconnected', 'issues', 'ready', 'searchbank', 'searchplaceholder',
    'nomatches', 'morematches', 'pickquestion', 'editwindow', 'importjson', 'exportjson', 'importhelp', 'importdone',
    'importfailed', 'presetconfirm', 'presetdone', 'creatingquestions', 'needsmodule', 'variables', 'novariables',
    'issue_key', 'issue_keyempty', 'issue_duplicate', 'issue_title', 'issue_titledup', 'issue_question', 'issue_start',
    'issue_startmany', 'issue_target', 'issue_unreachable', 'issue_weight', 'issue_retries', 'issue_nototalweight',
    'issue_valueempty', 'issue_fraction', 'issue_regex', 'issue_afteralways', 'issue_penalty', 'issue_varempty',
    'issue_varname', 'issue_vardup', 'issue_varstage', 'issue_exprempty', 'issue_cycle', 'issue_serverrors',
    'issue_stage', 'issue_general', 'issuesshow', 'issueshide', 'warning', 'issue_qtypemissing', 'issue_ecfunsupported',
    'issue_samequestion',
    'selectstage', 'stagenumber', 'value', 'expression', 'questiontypes', 'version', 'ownquestion', 'bankquestion',
    'conditionvalue', 'showjson', 'hidejson', 'penaltyshort', 'presets',
];

/** @type {RegExp} Names teachers may give to stages and variables. */
const NAME = /^[a-z][a-z0-9_]{0,39}$/;

/**
 * Put a value into a text. Nothing in the value is special, not even "$&".
 *
 * @param {string} text text with {$a}
 * @param {string|number} a value
 * @returns {string}
 */
const fill = (text, a) => text.replace('{$a}', () => String(a));

/**
 * Create an element.
 *
 * @param {string} tag tag name
 * @param {Object} attrs attributes; "text" sets textContent, "on" an object of listeners
 * @param {Array} children child nodes or strings
 * @returns {HTMLElement}
 */
const el = (tag, attrs = {}, children = []) => {
    const node = document.createElement(tag);
    Object.entries(attrs).forEach(([name, value]) => {
        if (value === null || value === undefined || value === false) {
            return;
        }
        if (name === 'text') {
            node.textContent = value;
        } else if (name === 'on') {
            Object.entries(value).forEach(([event, fn]) => node.addEventListener(event, fn));
        } else if (name === 'value') {
            node.value = value;
        } else if (name === 'checked') {
            node.checked = !!value;
        } else {
            node.setAttribute(name, value === true ? '' : value);
        }
    });
    children.forEach((child) => {
        if (child !== null && child !== undefined && child !== false) {
            node.append(child);
        }
    });
    return node;
};

/**
 * Whether something is a list of stages, or at least looks like one.
 *
 * @param {*} stages
 * @returns {boolean}
 */
const isList = (stages) => Array.isArray(stages) && stages.every((s) => s && typeof s === 'object' && !Array.isArray(s));

/**
 * The objects of a list, without anything else a file written by hand may have there.
 *
 * @param {*} list
 * @returns {Object[]}
 */
const objects = (list) => (Array.isArray(list) ? list : []).filter((one) => one && typeof one === 'object');

/** @type {Object} Blueprints used by the presets. Students see titles and keys, so branches must not say which one was right. */
const PRESETS = {
    linear: [
        {key: 's1', title: 'Step 1: Set up', weight: 1, question: {qtype: 'numerical', name: 'Set up',
            text: 'Enter the value you get from the given data.', answers: [{answer: '10', fraction: 1, tolerance: 0.1}]},
        exports: [{name: 'step1', source: 'raw'}], transitions: [{to: 's2', type: 'always'}]},
        {key: 's2', title: 'Step 2: Calculate', weight: 2, ecf: 'num(step1) * 2', question: {qtype: 'numerical',
            name: 'Calculate', text: 'Using your value {{step1}}, calculate twice the value.',
            answers: [{answer: '20', fraction: 1, tolerance: 0.2}]}, transitions: [{to: 's3', type: 'always'}]},
        {key: 's3', title: 'Step 3: Explain', weight: 1, question: {qtype: 'essay', name: 'Explain',
            text: 'Explain how you got your result.'}, transitions: []},
    ],
    branching: [
        {key: 's1', title: 'Initial decision', weight: 1, question: {qtype: 'multichoice', name: 'Initial decision',
            text: 'Which action do you take first?', answers: [{answer: 'Option A', fraction: 1},
                {answer: 'Option B', fraction: 0}, {answer: 'Option C', fraction: 0}]},
        transitions: [{to: 's2a', type: 'fraction_gte', value: '1'}, {to: 's2b', type: 'always'}]},
        {key: 's2a', title: 'Next step', weight: 2, optimal: 1, question: {qtype: 'shortanswer',
            name: 'Next step after the best choice', text: 'You chose {{s1.clean}}. What do you do next?',
            answers: [{answer: 'monitor', fraction: 1}]},
        transitions: [{to: 's3', type: 'always'}]},
        {key: 's2b', title: 'Next step', weight: 2, question: {qtype: 'shortanswer',
            name: 'Next step after another choice', text: 'You chose {{s1.clean}}. What do you do next?',
            answers: [{answer: 'rollback', fraction: 1}]},
        transitions: [{to: 's3', type: 'always', penalty: 0.1}]},
        {key: 's3', title: 'Reflection', weight: 1, optimal: 1, question: {qtype: 'essay', name: 'Reflection',
            text: 'Reflect on your decisions.'}, transitions: []},
    ],
    ecf: [
        {key: 's1', title: 'Total resistance', weight: 1, question: {qtype: 'numerical', name: 'Total resistance',
            text: 'Two resistors of 20 Ω and 30 Ω are in series. What is the total resistance in Ω?',
            answers: [{answer: '50', fraction: 1, tolerance: 0.5}]},
        exports: [{name: 'r_total', source: 'raw'}], transitions: [{to: 's2', type: 'always'}]},
        {key: 's2', title: 'Current', weight: 1, ecf: '12 / num(r_total)', question: {qtype: 'numerical', name: 'Current',
            text: 'A 12 V source is connected. Using your total resistance of {{r_total}} Ω, what current flows in A?',
            answers: [{answer: '0.24', fraction: 1, tolerance: 0.01}]}, transitions: []},
    ],
};

/**
 * The builder.
 */
class Builder {

    /**
     * Constructor.
     *
     * @param {HTMLElement} host builder element
     * @param {HTMLTextAreaElement} field JSON field
     * @param {Object} config settings from the form
     * @param {Object} str strings
     */
    constructor(host, field, config, str) {
        this.host = host;
        this.field = field;
        this.config = config;
        this.str = str;
        this.canvas = host.querySelector('[data-qms-canvas]');
        this.inspector = host.querySelector('[data-qms-inspector]');
        this.validity = host.querySelector('[data-qms-validity]');
        this.model = this.read();
        this.selected = this.model.stages.length ? this.model.stages[0].key : null;
        if (!this.model.stages.length && !this.unreadable) {
            this.addStage();
        }
        this.bind();
        this.render();
    }

    /**
     * Read the JSON field.
     *
     * @returns {Object}
     */
    read() {
        /** @type {boolean} The field has a text that is no definition. It is shown and stays as it is. */
        this.unreadable = false;
        try {
            const data = JSON.parse(this.field.value.trim() || '{}');
            data.stages = data.stages ?? [];
            if (isList(data.stages)) {
                data.stages.forEach((stage) => this.normalise(stage));
                return data;
            }
        } catch (e) {
            // Invalid JSON typed by hand, see below.
        }
        this.unreadable = true;
        return {stages: []};
    }

    /**
     * Fill missing properties of a stage.
     *
     * @param {Object} stage stage
     * @returns {Object}
     */
    normalise(stage) {
        const text = (value) => value === undefined || value === null || typeof value === 'object' ? '' : String(value);
        return Object.assign(stage, {
            key: text(stage.key),
            title: text(stage.title),
            childquestionid: parseInt(stage.childquestionid, 10) || 0,
            child: stage.child && typeof stage.child === 'object' ? stage.child : null,
            alwayslatest: stage.alwayslatest ? 1 : 0,
            intro: text(stage.intro),
            weight: stage.weight === undefined ? 1 : stage.weight,
            initial: stage.initial ? 1 : 0,
            maxretries: parseInt(stage.maxretries, 10) || 0,
            ecf: text(stage.ecf),
            exports: objects(stage.exports).map((x) => Object.assign(x, {name: text(x.name), source: text(x.source)})),
            optimal: stage.optimal ? 1 : 0,
            transitions: objects(stage.transitions).map((t) => Object.assign({to: null, penalty: 0}, t, {
                type: text(t.type) || 'always', value: text(t.value),
                setvars: objects(t.setvars).map((v) => Object.assign(v, {name: text(v.name), expr: text(v.expr)}))})),
        });
    }

    /**
     * Whether a stage has no title of its own yet: it takes over the name of its question.
     *
     * @param {Object} stage
     * @returns {boolean}
     */
    isUntitled(stage) {
        const title = stage.title.trim();
        const number = /\d+/.exec(title);
        return !title || (number !== null && title === fill(this.str.stagenumber, number[0]));
    }

    /**
     * Store the model in the JSON field.
     */
    write() {
        this.field.value = JSON.stringify(this.model);
        this.field.dispatchEvent(new Event('change', {bubbles: true}));
        this.showValidity();
    }

    /**
     * Stage by key.
     *
     * @param {string} key key
     * @returns {Object|undefined}
     */
    stage(key) {
        return this.model.stages.find((s) => s.key === key);
    }

    /**
     * A key not used yet.
     *
     * @returns {string}
     */
    newKey() {
        let n = this.model.stages.length + 1;
        while (this.stage('s' + n)) {
            n++;
        }
        return 's' + n;
    }

    /**
     * Add an empty stage after the selected one and link it.
     */
    addStage() {
        if (this.model.stages.length >= this.config.maxstages) {
            return;
        }
        const key = this.newKey();
        const stage = this.normalise({key, title: fill(this.str.stagenumber, key.slice(1)),
            initial: this.model.stages.length ? 0 : 1});
        const from = this.stage(this.selected);
        // Link from the selected stage only where the new rule can match: an "Always" rule already
        // there would hide it, so the teacher connects the stage instead (the builder says so).
        if (from && !from.transitions.some((t) => t.type === 'always')) {
            from.transitions.push({to: key, type: 'always', value: '', setvars: [], penalty: 0});
        }
        this.model.stages.push(stage);
        this.selected = key;
        this.write();
        this.render();
        const title = this.inspector.querySelector('[data-qms-field="title"]');
        if (title) {
            title.focus();
            title.select();
        }
    }

    /**
     * Listen to toolbar buttons and messages from the editing window.
     */
    bind() {
        this.host.addEventListener('click', (e) => {
            const preset = e.target.closest('[data-qms-preset]');
            if (preset) {
                this.applyPreset(preset.dataset.qmsPreset);
                return;
            }
            const action = e.target.closest('[data-qms-action]');
            if (!action) {
                return;
            }
            if (action.dataset.qmsAction === 'addstage') {
                this.addStage();
            } else if (action.dataset.qmsAction === 'import') {
                this.importDialog();
            } else if (action.dataset.qmsAction === 'export') {
                this.exportDialog();
            }
        });
        window.addEventListener('message', (e) => {
            if (e.origin !== window.location.origin || !e.data || e.data.source !== 'qtype_multistage') {
                return;
            }
            if (this.editModal) {
                this.editModal.destroy();
                this.editModal = null;
            }
            const question = e.data.question;
            const stage = this.model.stages.find((one) => one === this.editing);
            if (question && stage) {
                stage.childquestionid = question.id;
                stage.child = question;
                if (this.isUntitled(stage)) {
                    stage.title = question.name;
                }
                this.write();
                this.render();
            }
        });
        window.addEventListener('resize', () => this.drawEdges());
    }

    /**
     * Draw the map and the inspector.
     */
    render() {
        this.renderMap();
        this.renderInspector();
        this.showValidity();
    }

    /**
     * Depth of each stage from the start, by the longest path, so branches line up.
     *
     * @returns {Object} key => depth, unreachable stages missing
     */
    layers() {
        const depth = {};
        const start = this.model.stages.find((s) => s.initial) || this.model.stages[0];
        if (!start) {
            return depth;
        }
        depth[start.key] = 0;
        // Relax edges a bounded number of times: safe even if the teacher made a loop.
        for (let round = 0; round < this.model.stages.length; round++) {
            let changed = false;
            this.model.stages.forEach((s) => {
                if (depth[s.key] === undefined) {
                    return;
                }
                s.transitions.forEach((t) => {
                    const deeper = depth[t.to] === undefined || depth[t.to] < depth[s.key] + 1;
                    if (t.to && this.stage(t.to) && t.to !== start.key && deeper
                            && depth[s.key] + 1 < this.model.stages.length) {
                        depth[t.to] = depth[s.key] + 1;
                        changed = true;
                    }
                });
            });
            if (!changed) {
                break;
            }
        }
        return depth;
    }

    /**
     * Short text of a rule for the map.
     *
     * @param {Object} t rule
     * @returns {string}
     */
    ruleLabel(t) {
        switch (t.type) {
            case 'fraction_gte':
                return '≥ ' + Math.round(parseFloat(t.value || 0) * 100) + '%';
            case 'fraction_lt':
                return '< ' + Math.round(parseFloat(t.value || 0) * 100) + '%';
            case 'response_regex':
                return '/' + t.value + '/';
            case 'var_expr':
                return t.value;
            default:
                return '';
        }
    }

    /**
     * Draw the flow map.
     */
    renderMap() {
        const depth = this.layers();
        const rows = [];
        const loose = [];
        this.model.stages.forEach((s) => {
            if (depth[s.key] === undefined) {
                loose.push(s);
            } else {
                (rows[depth[s.key]] = rows[depth[s.key]] || []).push(s);
            }
        });
        const node = (s) => {
            const ends = !s.transitions.some((t) => t.to);
            const tags = [];
            if (s.initial) {
                tags.push(el('span', {'class': 'badge text-bg-success', text: this.str.start}));
            }
            if (ends) {
                tags.push(el('span', {'class': 'badge text-bg-dark', text: this.str.end}));
            }
            if (s.optimal) {
                tags.push(el('span', {'class': 'badge text-bg-warning', text: '★', title: this.str.optimal}));
            }
            return el('button', {
                'type': 'button',
                'class': 'qms-node' + (s.key === this.selected ? ' is-selected' : '') + (s.childquestionid ? '' : ' is-empty'),
                'data-key': s.key,
                'aria-pressed': s.key === this.selected ? 'true' : 'false',
                'on': {click: () => {
                    this.selected = s.key;
                    this.render();
                }},
            }, [
                el('span', {'class': 'qms-node-tags'}, tags),
                el('span', {'class': 'qms-node-title', text: s.title || s.key}),
                el('span', {'class': 'qms-node-meta', text: (s.child ? s.child.qtypename : this.str.noquestion)
                    + ' · ' + this.str.weight + ' ' + s.weight}),
            ]);
        };
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('class', 'qms-edges');
        svg.setAttribute('aria-hidden', 'true');
        const children = [svg];
        rows.forEach((row) => children.push(el('div', {'class': 'qms-row'}, row.map(node))));
        if (loose.length) {
            children.push(el('div', {'class': 'qms-row-label small text-body-secondary', text: this.str.unconnected}));
            children.push(el('div', {'class': 'qms-row qms-row-loose'}, loose.map(node)));
        }
        this.canvas.replaceChildren(...children);
        this.mark();
        window.requestAnimationFrame(() => this.drawEdges());
    }

    /**
     * Draw arrows between the stage boxes.
     */
    drawEdges() {
        const svg = this.canvas.querySelector('svg.qms-edges');
        if (!svg) {
            return;
        }
        const box = this.canvas.getBoundingClientRect();
        svg.setAttribute('width', this.canvas.scrollWidth);
        svg.setAttribute('height', this.canvas.scrollHeight);
        const ns = 'http://www.w3.org/2000/svg';
        const parts = [];
        const defs = document.createElementNS(ns, 'defs');
        defs.innerHTML = '<marker id="qms-arrow" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" ' +
            'orient="auto-start-reverse"><path d="M0,0 L10,5 L0,10 z" fill="currentColor"/></marker>';
        parts.push(defs);
        this.model.stages.forEach((s) => {
            const from = this.canvas.querySelector('[data-key="' + CSS.escape(s.key) + '"]');
            s.transitions.forEach((t) => {
                const to = t.to && this.canvas.querySelector('[data-key="' + CSS.escape(t.to) + '"]');
                if (!from || !to) {
                    return;
                }
                const a = from.getBoundingClientRect();
                const b = to.getBoundingClientRect();
                const x1 = a.left + a.width / 2 - box.left + this.canvas.scrollLeft;
                const y1 = a.bottom - box.top + this.canvas.scrollTop;
                const x2 = b.left + b.width / 2 - box.left + this.canvas.scrollLeft;
                const y2 = b.top - box.top + this.canvas.scrollTop;
                const down = y2 > y1;
                const path = document.createElementNS(ns, 'path');
                const mid = (y1 + y2) / 2;
                path.setAttribute('d', down ? `M${x1},${y1} C${x1},${mid} ${x2},${mid} ${x2},${y2 - 2}`
                    : `M${x1},${y1} C${x1 + 60},${y1 + 40} ${x2 + 60},${y2 - 40} ${x2},${y2 - 2}`);
                path.setAttribute('class', 'qms-edge' + (s.key === this.selected ? ' is-selected' : ''));
                path.setAttribute('marker-end', 'url(#qms-arrow)');
                parts.push(path);
                const label = this.ruleLabel(t);
                if (label) {
                    const text = document.createElementNS(ns, 'text');
                    text.setAttribute('x', (x1 + x2) / 2 + 4);
                    text.setAttribute('y', mid - 2);
                    text.setAttribute('class', 'qms-edge-label');
                    text.textContent = label.length > 18 ? label.slice(0, 17) + '…' : label;
                    parts.push(text);
                }
            });
        });
        svg.replaceChildren(...parts);
    }

    /**
     * All variable names, for the {{ picker.
     *
     * @returns {string[]}
     */
    variables() {
        const names = [];
        this.model.stages.forEach((s) => {
            ['clean', 'raw', 'fraction'].forEach((p) => names.push(s.key + '.' + p));
            s.exports.forEach((x) => x.name && names.push(x.name));
            s.transitions.forEach((t) => t.setvars.forEach((v) => v.name && names.push(v.name)));
        });
        return [...new Set(names)];
    }

    /**
     * A labelled form row.
     *
     * @param {string} label label
     * @param {HTMLElement} control control
     * @param {string} hint optional help text
     * @returns {HTMLElement}
     */
    row(label, control, hint = '') {
        const id = control.id || ('qms-' + Math.random().toString(36).slice(2));
        control.id = id;
        const hintid = hint ? id + '-hint' : null;
        if (hintid) {
            control.setAttribute('aria-describedby', hintid);
        }
        return el('div', {'class': 'mb-3'}, [
            el('label', {'class': 'form-label', 'for': id, text: label}),
            control,
            hint ? el('div', {'class': 'form-text', id: hintid, text: hint}) : null,
        ]);
    }

    /**
     * A text input bound to a property.
     *
     * @param {Object} target object
     * @param {string} prop property
     * @param {Object} attrs extra attributes
     * @returns {HTMLInputElement}
     */
    input(target, prop, attrs = {}) {
        return el('input', Object.assign({'type': 'text', 'class': 'form-control form-control-sm', 'value': target[prop] ?? '',
            'on': {input: (e) => {
                target[prop] = attrs.type === 'number' ? (e.target.value === '' ? 0 : parseFloat(e.target.value)) : e.target.value;
                this.write();
                if (attrs['data-redraw']) {
                    this.renderMap();
                }
            }}}, attrs));
    }

    /**
     * Inspector of the selected stage.
     */
    renderInspector() {
        const s = this.stage(this.selected);
        if (!s) {
            this.inspector.replaceChildren(el('p', {'class': 'p-3 text-body-secondary', text: this.str.selectstage}));
            return;
        }
        const str = this.str;
        const parts = [];
        parts.push(el('h5', {'class': 'h6', text: s.title || s.key}));
        parts.push(this.row(str.stagetitlefield, this.input(s, 'title', {'data-qms-field': 'title', 'maxlength': 255,
            'data-redraw': 1, 'data-qms-issue': 'title', 'required': true})));
        const keyinput = el('input', {'type': 'text', 'class': 'form-control form-control-sm', 'value': s.key, 'maxlength': 40,
            'pattern': '[a-z][a-z0-9_]*', 'data-qms-issue': 'key', 'required': true,
            'on': {change: (e) => {
                this.renameStage(s, e.target.value.trim());
                e.target.value = s.key;
            }}});
        parts.push(el('div', {'class': 'row g-2'}, [
            el('div', {'class': 'col-6'}, [this.row(str.stagekey, keyinput)]),
            el('div', {'class': 'col-3'}, [this.row(str.weight, this.input(s, 'weight', {'type': 'number', 'min': 0, 'step': 0.5,
                'data-redraw': 1, 'data-qms-issue': 'weight'}))]),
            el('div', {'class': 'col-3'}, [this.row(str.maxretries, this.input(s, 'maxretries', {'type': 'number', 'min': 0,
                'max': 10, 'step': 1, 'data-qms-issue': 'retries'}))]),
        ]));
        parts.push(el('div', {'class': 'd-flex flex-wrap gap-3 mb-3', 'data-qms-issue': 'initial'}, [
            this.check(str.startstage, s.initial, (on) => {
                this.model.stages.forEach((x) => {
                    x.initial = 0;
                });
                s.initial = on ? 1 : 0;
                this.write();
                this.render();
            }),
            this.check(str.optimal, s.optimal, (on) => {
                s.optimal = on ? 1 : 0;
                this.write();
                this.renderMap();
            }),
        ]));

        const intro = el('textarea', {'class': 'form-control form-control-sm', 'rows': 4, 'value': s.intro, 'data-qms-vars': 1,
            'data-qms-issue': 'intro',
            'on': {input: (e) => {
                s.intro = e.target.value;
                this.write();
            }}});
        intro.value = s.intro;
        parts.push(this.row(str.narrative, intro, str.narrative_hint));
        this.attachPicker(intro);

        parts.push(this.questionBox(s));

        const ecf = this.input(s, 'ecf', {'data-qms-vars': 1, 'class': 'form-control form-control-sm font-monospace',
            'data-qms-issue': 'ecf'});
        parts.push(this.row(str.ecfexpr, ecf, str.ecfexpr_hint));
        this.attachPicker(ecf);

        parts.push(this.exportsBox(s));
        parts.push(this.rulesBox(s));
        parts.push(el('div', {'class': 'text-end'}, [el('button', {'type': 'button', 'class': 'btn btn-outline-danger btn-sm',
            'text': str.deletestage, 'disabled': this.model.stages.length < 2,
            'on': {click: () => this.deleteStage(s)}})]));
        // The fields are made again: whoever works with the keyboard stays at the same place.
        const place = this.controls().indexOf(document.activeElement);
        this.inspector.replaceChildren(el('div', {'class': 'p-3'}, parts));
        this.mark();
        if (place >= 0) {
            this.controls().slice(0, place + 1).reverse().find((control) => !control.disabled)?.focus();
        }
    }

    /**
     * Fields and buttons of the inspector.
     *
     * @returns {HTMLElement[]}
     */
    controls() {
        return Array.from(this.inspector.querySelectorAll('input, select, textarea, button'));
    }

    /**
     * A checkbox.
     *
     * @param {string} label label
     * @param {boolean|number} value state
     * @param {Function} onchange callback(bool)
     * @returns {HTMLElement}
     */
    check(label, value, onchange) {
        const id = 'qms-' + Math.random().toString(36).slice(2);
        return el('div', {'class': 'form-check'}, [
            el('input', {'type': 'checkbox', 'class': 'form-check-input', id, 'checked': !!value,
                'on': {change: (e) => onchange(e.target.checked)}}),
            el('label', {'class': 'form-check-label', 'for': id, text: label}),
        ]);
    }

    /**
     * Box showing the stage question and how to change it.
     *
     * @param {Object} s stage
     * @returns {HTMLElement}
     */
    questionBox(s) {
        const str = this.str;
        const info = s.child
            ? el('div', {}, [
                el('span', {'class': 'badge text-bg-info me-2', text: s.child.qtypename}),
                el('strong', {text: s.child.name}),
                el('span', {'class': 'small text-body-secondary ms-2',
                    text: str.version + ' ' + (s.child.version || '') + ' · '
                        + (s.child.own ? str.ownquestion : str.bankquestion)}),
            ])
            : el('div', {'class': 'text-body-secondary', text: str.noquestion});
        const types = el('ul', {'class': 'dropdown-menu qms-typegrid'}, this.config.qtypes.map((qt) => el('li', {}, [
            el('button', {'type': 'button', 'class': 'dropdown-item', text: qt.label,
                'on': {click: () => this.openEditor(s, null, qt.name)}}),
        ])));
        const nomodule = !this.config.cmid;
        return el('fieldset', {'class': 'qms-qbox border rounded p-2 mb-3', 'data-qms-issue': 'question'}, [
            el('legend', {'class': 'fs-6 float-none w-auto px-1 mb-1', text: str.stagequestion}),
            info,
            el('div', {'class': 'd-flex flex-wrap gap-2 mt-2'}, [
                el('button', {'type': 'button', 'class': 'btn btn-outline-primary btn-sm', text: str.choosefrombank,
                    'on': {click: () => this.pickFromBank(s)}}),
                el('div', {'class': 'dropdown'}, [
                    el('button', {'type': 'button', 'class': 'btn btn-outline-secondary btn-sm dropdown-toggle',
                        text: str.createnew,
                        'data-bs-toggle': 'dropdown', 'aria-expanded': 'false', 'disabled': nomodule}),
                    types,
                ]),
                el('button', {'type': 'button', 'class': 'btn btn-outline-secondary btn-sm', text: str.editquestion,
                    'disabled': !s.childquestionid || nomodule || !(s.child && s.child.cmid),
                    'on': {click: () => this.openEditor(s, s.childquestionid, null)}}),
            ]),
            nomodule ? el('div', {'class': 'form-text', text: str.needsmodule}) : null,
            el('div', {'class': 'mt-2'}, [this.check(str.alwayslatest, s.alwayslatest, (on) => {
                s.alwayslatest = on ? 1 : 0;
                this.write();
            })]),
        ]);
    }

    /**
     * Exported variables of a stage.
     *
     * @param {Object} s stage
     * @returns {HTMLElement}
     */
    exportsBox(s) {
        const str = this.str;
        const sources = ['raw', 'clean', 'fraction', 'regex', 'expr'];
        const list = el('div', {});
        s.exports.forEach((x, i) => {
            const kind = sources.includes(x.source) ? x.source : (x.source || '').split(':')[0];
            const detail = (x.source || '').includes(':') ? x.source.slice(x.source.indexOf(':') + 1) : '';
            const select = el('select', {'class': 'form-select form-select-sm', 'aria-label': str.exportsource,
                'on': {change: (e) => {
                    x.source = ['regex', 'expr'].includes(e.target.value) ? e.target.value + ':' : e.target.value;
                    this.write();
                    this.renderInspector();
                }}}, sources.map((k) => el('option', {'value': k, text: str['source_' + k], 'selected': k === kind})));
            const name = el('input', {'type': 'text', 'class': 'form-control form-control-sm font-monospace', 'value': x.name,
                'aria-label': str.exportname, 'placeholder': str.exportname, 'data-qms-issue': 'export-name:' + i,
                'on': {input: (e) => {
                    x.name = e.target.value.trim();
                    this.write();
                }}});
            const extra = ['regex', 'expr'].includes(kind) ? el('input', {'type': 'text',
                'class': 'form-control form-control-sm font-monospace', 'value': detail,
                'aria-label': kind === 'regex' ? str.source_regex : str.expression, 'data-qms-vars': kind === 'expr' ? 1 : null,
                'data-qms-issue': 'export-source:' + i,
                'on': {input: (e) => {
                    x.source = kind + ':' + e.target.value;
                    this.write();
                }}}) : null;
            if (extra && kind === 'expr') {
                this.attachPicker(extra);
            }
            list.append(el('div', {'class': 'd-flex gap-1 mb-1 align-items-center'}, [
                el('span', {'class': 'font-monospace small', text: '{{'}), name, el('span', {'class': 'font-monospace small',
                    text: '}} ='}), select, extra,
                el('button', {'type': 'button', 'class': 'btn btn-link btn-sm text-danger', text: '×', 'aria-label': str.remove,
                    'on': {click: () => {
                        s.exports.splice(i, 1);
                        this.write();
                        this.renderInspector();
                    }}}),
            ]));
        });
        return el('fieldset', {'class': 'border rounded p-2 mb-3'}, [
            el('legend', {'class': 'fs-6 float-none w-auto px-1 mb-1', text: str.exports}),
            list,
            el('button', {'type': 'button', 'class': 'btn btn-link btn-sm px-0', text: '+ ' + str.addexport,
                'on': {click: () => {
                    s.exports.push({name: '', source: 'raw'});
                    this.write();
                    this.renderInspector();
                }}}),
        ]);
    }

    /**
     * Branching rules of a stage.
     *
     * @param {Object} s stage
     * @returns {HTMLElement}
     */
    rulesBox(s) {
        const str = this.str;
        const types = ['always', 'fraction_gte', 'fraction_lt', 'response_regex', 'var_expr'];
        const list = el('ol', {'class': 'list-unstyled mb-1'});
        s.transitions.forEach((t, i) => {
            const redraw = () => {
                this.write();
                this.renderMap();
            };
            const type = el('select', {'class': 'form-select form-select-sm', 'aria-label': str.rules, 'on': {change: (e) => {
                t.type = e.target.value;
                redraw();
                this.renderInspector();
            }}}, types.map((k) => el('option', {'value': k, text: str['rule_' + k], 'selected': k === t.type})));
            const value = t.type === 'always' ? null : el('input', {'type': 'text',
                'class': 'form-control form-control-sm font-monospace', 'value': t.value, 'aria-label': str.conditionvalue,
                'placeholder': t.type.startsWith('fraction') ? '0.8' : '', 'data-qms-vars': t.type === 'var_expr' ? 1 : null,
                'data-qms-issue': 'rule-value:' + i,
                'on': {input: (e) => {
                    t.value = e.target.value;
                    redraw();
                }}});
            if (value && t.type === 'var_expr') {
                this.attachPicker(value);
            }
            const target = el('select', {'class': 'form-select form-select-sm', 'aria-label': str.ruletarget,
                'data-qms-issue': 'rule-target:' + i,
                'on': {change: (e) => {
                    t.to = e.target.value || null;
                    redraw();
                }}}, [el('option', {'value': '', text: '→ ' + str.endquestion, 'selected': !t.to})].concat(
                this.model.stages.filter((x) => x.key !== s.key).map((x) => el('option', {'value': x.key,
                    text: '→ ' + (x.title && x.title !== x.key ? `${x.title} (${x.key})` : x.key),
                    'selected': x.key === t.to}))));
            const penalty = el('input', {'type': 'number', 'class': 'form-control form-control-sm qms-penalty', 'min': 0,
                'max': 1, 'step': 0.05, 'value': t.penalty || 0, 'aria-label': str.pathpenalty, 'title': str.pathpenalty,
                'data-qms-issue': 'rule-penalty:' + i,
                'on': {input: (e) => {
                    t.penalty = parseFloat(e.target.value || 0);
                    this.write();
                }}});
            const move = (delta) => {
                const j = i + delta;
                if (j < 0 || j >= s.transitions.length) {
                    return;
                }
                [s.transitions[i], s.transitions[j]] = [s.transitions[j], s.transitions[i]];
                redraw();
                this.renderInspector();
            };
            const setvars = el('div', {'class': 'ms-3 mt-1'});
            t.setvars.forEach((v, k) => {
                const expr = el('input', {'type': 'text', 'class': 'form-control form-control-sm font-monospace',
                    'value': v.expr, 'aria-label': str.expression, 'data-qms-vars': 1,
                    'data-qms-issue': 'setvar-expr:' + i + ':' + k,
                    'on': {input: (e) => {
                        v.expr = e.target.value;
                        this.write();
                    }}});
                this.attachPicker(expr);
                setvars.append(el('div', {'class': 'd-flex gap-1 mb-1 align-items-center'}, [
                    el('input', {'type': 'text', 'class': 'form-control form-control-sm font-monospace qms-varname',
                        'value': v.name, 'aria-label': str.exportname, 'data-qms-issue': 'setvar-name:' + i + ':' + k,
                        'on': {input: (e) => {
                            v.name = e.target.value.trim();
                            this.write();
                        }}}),
                    el('span', {text: '='}), expr,
                    el('button', {'type': 'button', 'class': 'btn btn-link btn-sm text-danger', text: '×',
                        'aria-label': str.remove, 'on': {click: () => {
                            t.setvars.splice(k, 1);
                            this.write();
                            this.renderInspector();
                        }}}),
                ]));
            });
            setvars.append(el('button', {'type': 'button', 'class': 'btn btn-link btn-sm px-0', text: '+ ' + str.addsetvar,
                'on': {click: () => {
                    t.setvars.push({name: '', expr: ''});
                    this.write();
                    this.renderInspector();
                }}}));
            list.append(el('li', {'class': 'qms-rule border rounded p-2 mb-2', 'data-qms-issue': 'rule:' + i}, [
                el('div', {'class': 'd-flex flex-wrap gap-1 align-items-center'}, [
                    el('span', {'class': 'small fw-bold', text: (i + 1) + '.'}), type, value, target,
                    el('span', {'class': 'small text-body-secondary', text: str.penaltyshort}), penalty,
                    el('button', {'type': 'button', 'class': 'btn btn-link btn-sm', text: '↑', 'aria-label': str.moveup,
                        'disabled': i === 0, 'on': {click: () => move(-1)}}),
                    el('button', {'type': 'button', 'class': 'btn btn-link btn-sm', text: '↓', 'aria-label': str.movedown,
                        'disabled': i === s.transitions.length - 1, 'on': {click: () => move(1)}}),
                    el('button', {'type': 'button', 'class': 'btn btn-link btn-sm text-danger', text: '×', 'aria-label': str.remove,
                        'on': {click: () => {
                            s.transitions.splice(i, 1);
                            redraw();
                            this.renderInspector();
                        }}}),
                ]),
                setvars,
            ]));
        });
        return el('fieldset', {'class': 'border rounded p-2 mb-3'}, [
            el('legend', {'class': 'fs-6 float-none w-auto px-1 mb-1', text: str.rules}),
            list,
            el('button', {'type': 'button', 'class': 'btn btn-link btn-sm px-0', text: '+ ' + str.addrule,
                'on': {click: () => {
                    s.transitions.push({to: null, type: 'always', value: '', setvars: [], penalty: 0});
                    this.write();
                    this.renderMap();
                    this.renderInspector();
                }}}),
        ]);
    }

    /**
     * Rename a stage, every rule pointing at it and the variables of the stage.
     *
     * The field is left at this moment, by a click on something else or by the tab key. So nothing on the page is replaced:
     * the click or the focus would be lost.
     *
     * @param {Object} s stage
     * @param {string} key new key
     */
    renameStage(s, key) {
        const old = s.key;
        if (key === old) {
            return;
        }
        if (!NAME.test(key) || this.stage(key)) {
            addToast(fill(!NAME.test(key) ? this.str.issue_key : this.str.issue_duplicate, key), {type: 'danger'});
            return;
        }
        // For example "s1.clean" in a calculation, and {{s1.clean}} in a text.
        const variable = NAME.test(old)
            ? new RegExp('(^|[^a-z0-9_.])' + old + '(?=\\.(?:clean|raw|fraction)(?![a-z0-9_]))', 'g') : null;
        const calculation = (text) => variable ? String(text).replace(variable, (all, before) => before + key) : text;
        this.model.stages.forEach((x) => {
            x.intro = x.intro.replace(/\{\{.*?\}\}/g, calculation);
            x.ecf = calculation(x.ecf);
            x.exports.forEach((one) => {
                one.source = one.source.startsWith('expr:') ? calculation(one.source) : one.source;
            });
            x.transitions.forEach((t) => {
                t.to = t.to === old ? key : t.to;
                t.value = t.type === 'var_expr' ? calculation(t.value) : t.value;
                t.setvars.forEach((v) => {
                    v.expr = calculation(v.expr);
                });
            });
        });
        const node = this.canvas.querySelector('[data-key="' + CSS.escape(old) + '"]');
        s.key = key;
        this.selected = this.selected === old ? key : this.selected;
        if (node) {
            node.dataset.key = key;
            node.querySelector('.qms-node-title').textContent = s.title || key;
        }
        this.write();
        this.showTexts(s);
        this.drawEdges();
    }

    /**
     * Show texts and calculations of the selected stage that were changed by a new key.
     *
     * @param {Object} s stage
     */
    showTexts(s) {
        const fields = {ecf: s.ecf, intro: s.intro};
        s.exports.forEach((x, i) => {
            fields['export-source:' + i] = x.source.slice(x.source.indexOf(':') + 1);
        });
        s.transitions.forEach((t, i) => {
            fields['rule-value:' + i] = t.value;
            t.setvars.forEach((v, k) => {
                fields['setvar-expr:' + i + ':' + k] = v.expr;
            });
        });
        Object.entries(fields).forEach(([name, value]) => {
            const field = this.inspector.querySelector('[data-qms-issue="' + name + '"]');
            if (field && field.value !== value) {
                field.value = value;
            }
        });
    }

    /**
     * Delete a stage after asking.
     *
     * @param {Object} s stage
     */
    deleteStage(s) {
        Notification.saveCancelPromise(this.str.deletestage, this.str.confirmdeletestage, this.str.deletestage).then(() => {
            this.model.stages = this.model.stages.filter((x) => x !== s);
            this.model.stages.forEach((x) => {
                x.transitions = x.transitions.filter((t) => t.to !== s.key);
            });
            if (s.initial && this.model.stages.length) {
                this.model.stages[0].initial = 1;
            }
            this.selected = this.model.stages.length ? this.model.stages[0].key : null;
            this.write();
            this.render();
            return null;
        }).catch(() => null);
    }

    /**
     * The {{ variable picker on a text field.
     *
     * @param {HTMLInputElement|HTMLTextAreaElement} field field
     */
    attachPicker(field) {
        let menu = null;
        let index = 0;
        let items = [];
        const close = () => {
            if (menu) {
                menu.remove();
                menu = null;
                field.removeAttribute('aria-activedescendant');
                field.setAttribute('aria-expanded', 'false');
            }
        };
        const insert = (name) => {
            const pos = field.selectionStart;
            const before = field.value.slice(0, pos);
            const open = before.lastIndexOf('{{');
            const start = open >= 0 && open > before.lastIndexOf('}}') ? open : pos;
            const wrap = field.tagName === 'TEXTAREA';
            const text = wrap ? '{{' + name + '}}' : name;
            field.value = field.value.slice(0, start) + text + field.value.slice(pos);
            const caret = start + text.length;
            field.setSelectionRange(caret, caret);
            field.dispatchEvent(new Event('input', {bubbles: true}));
            close();
            field.focus();
        };
        const show = (filter) => {
            items = this.variables().filter((n) => n.toLowerCase().includes(filter.toLowerCase()));
            close();
            menu = el('ul', {'class': 'qms-picker dropdown-menu show', 'role': 'listbox', 'id': field.id + '-vars',
                'aria-label': this.str.variables});
            if (!items.length) {
                menu.append(el('li', {'class': 'dropdown-item-text small', text: this.str.novariables}));
            }
            index = 0;
            items.forEach((name, i) => menu.append(el('li', {'role': 'option', 'id': field.id + '-var-' + i,
                'class': 'dropdown-item font-monospace' + (i === 0 ? ' active' : ''), 'aria-selected': i === 0 ? 'true' : 'false',
                text: '{{' + name + '}}', 'on': {mousedown: (e) => {
                    e.preventDefault();
                    insert(name);
                }}})));
            field.parentNode.style.position = 'relative';
            field.parentNode.append(menu);
            field.setAttribute('aria-expanded', 'true');
            field.setAttribute('aria-controls', menu.id);
            if (items.length) {
                field.setAttribute('aria-activedescendant', field.id + '-var-0');
            }
        };
        const move = (delta) => {
            if (!menu || !items.length) {
                return;
            }
            index = (index + delta + items.length) % items.length;
            menu.querySelectorAll('[role="option"]').forEach((li, i) => {
                li.classList.toggle('active', i === index);
                li.setAttribute('aria-selected', i === index ? 'true' : 'false');
            });
            field.setAttribute('aria-activedescendant', field.id + '-var-' + index);
        };
        field.setAttribute('aria-autocomplete', 'list');
        field.setAttribute('aria-expanded', 'false');
        if (!field.id) {
            field.id = 'qms-' + Math.random().toString(36).slice(2);
        }
        field.addEventListener('input', () => {
            const before = field.value.slice(0, field.selectionStart);
            const open = before.lastIndexOf('{{');
            const shut = before.lastIndexOf('}}');
            if (field.tagName === 'TEXTAREA' && open > shut) {
                show(before.slice(open + 2).replace(/^=\s*/, ''));
            } else {
                close();
            }
        });
        field.addEventListener('keydown', (e) => {
            if (!menu) {
                if (e.key === ' ' && e.ctrlKey) {
                    e.preventDefault();
                    show('');
                }
                return;
            }
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                move(e.key === 'ArrowDown' ? 1 : -1);
            } else if ((e.key === 'Enter' || e.key === 'Tab') && items.length) {
                e.preventDefault();
                insert(items[index]);
            } else if (e.key === 'Escape') {
                e.preventDefault();
                close();
            }
        });
        field.addEventListener('blur', () => window.setTimeout(close, 150));
    }

    /**
     * Everything that would stop the question from saving, and a few warnings, checked as the teacher types.
     *
     * Each issue names its stage and field, so the builder can mark the field and jump to it.
     *
     * @returns {Object[]} list of {key, field, text, level}
     */
    issues() {
        const str = this.str;
        const out = [];
        const add = (key, field, name, a, level = 'error') => out.push({key, field, level,
            text: fill(str[name] || name, a === undefined ? '' : a)});
        const keys = {};
        const titles = {};
        this.model.stages.forEach((s) => {
            keys[s.key] = (keys[s.key] || 0) + 1;
            const t = s.title.trim().toLowerCase();
            if (t) {
                titles[t] = (titles[t] || 0) + 1;
            }
        });
        const validRegex = (pattern) => {
            try {
                new RegExp(pattern, 'iu');
                return pattern !== '';
            } catch (e) {
                return false;
            }
        };
        this.model.stages.forEach((s) => {
            const k = s.key;
            if (!s.key) {
                add(k, 'key', 'issue_keyempty');
            } else if (!NAME.test(s.key)) {
                add(k, 'key', 'issue_key', s.key);
            } else if (keys[s.key] > 1) {
                add(k, 'key', 'issue_duplicate', s.key);
            }
            if (!s.title.trim()) {
                add(k, 'title', 'issue_title');
            } else if (titles[s.title.trim().toLowerCase()] > 1) {
                add(k, 'title', 'issue_titledup', s.title.trim(), 'warning');
            }
            if (!s.childquestionid) {
                add(k, 'question', 'issue_question');
            } else if (s.child && s.child.installed === false) {
                add(k, 'question', 'issue_qtypemissing', s.child.qtype);
            }
            const sameq = this.model.stages.filter((x) => x !== s && x.childquestionid && x.childquestionid === s.childquestionid);
            if (s.childquestionid && sameq.length) {
                add(k, 'question', 'issue_samequestion', sameq.map((x) => this.label(x.key)).join(', '), 'warning');
            }
            if (s.ecf.trim() && s.child && s.child.qtype && !this.config.ecfqtypes.includes(s.child.qtype)) {
                add(k, 'ecf', 'issue_ecfunsupported', s.child.qtypename || s.child.qtype, 'warning');
            }
            const weight = Number(s.weight);
            if (!Number.isFinite(weight) || weight < 0 || weight > 1000) {
                add(k, 'weight', 'issue_weight');
            }
            const retries = Number(s.maxretries);
            if (!Number.isInteger(retries) || retries < 0 || retries > 10) {
                add(k, 'retries', 'issue_retries');
            }
            const exportnames = {};
            s.exports.forEach((x, i) => {
                if (!x.name) {
                    add(k, 'export-name:' + i, 'issue_varempty');
                } else if (!NAME.test(x.name)) {
                    add(k, 'export-name:' + i, 'issue_varname', x.name);
                } else if (exportnames[x.name]) {
                    add(k, 'export-name:' + i, 'issue_vardup', x.name);
                } else if (keys[x.name]) {
                    add(k, 'export-name:' + i, 'issue_varstage', x.name);
                }
                exportnames[x.name] = true;
                const source = x.source || '';
                if (source.startsWith('regex:') && !validRegex(source.slice(6))) {
                    add(k, 'export-source:' + i, 'issue_regex');
                } else if (source.startsWith('expr:') && !source.slice(5).trim()) {
                    add(k, 'export-source:' + i, 'issue_exprempty');
                }
            });
            let afteralways = false;
            s.transitions.forEach((t, i) => {
                if (afteralways) {
                    add(k, 'rule:' + i, 'issue_afteralways', i + 1);
                }
                if (t.type === 'always') {
                    afteralways = true;
                } else if (!String(t.value).trim()) {
                    add(k, 'rule-value:' + i, 'issue_valueempty');
                } else if (t.type.startsWith('fraction')) {
                    const v = Number(t.value);
                    if (!Number.isFinite(v) || v < 0 || v > 1) {
                        add(k, 'rule-value:' + i, 'issue_fraction');
                    }
                } else if (t.type === 'response_regex' && !validRegex(t.value)) {
                    add(k, 'rule-value:' + i, 'issue_regex');
                }
                if (t.to && !this.stage(t.to)) {
                    add(k, 'rule-target:' + i, 'issue_target');
                }
                const penalty = Number(t.penalty || 0);
                if (!Number.isFinite(penalty) || penalty < 0 || penalty > 1) {
                    add(k, 'rule-penalty:' + i, 'issue_penalty');
                }
                const setnames = {};
                t.setvars.forEach((v, j) => {
                    const field = 'setvar-name:' + i + ':' + j;
                    if (!v.name) {
                        add(k, field, 'issue_varempty');
                    } else if (!NAME.test(v.name)) {
                        add(k, field, 'issue_varname', v.name);
                    } else if (setnames[v.name]) {
                        add(k, field, 'issue_vardup', v.name);
                    } else if (keys[v.name]) {
                        add(k, field, 'issue_varstage', v.name);
                    }
                    setnames[v.name] = true;
                    if (!String(v.expr).trim()) {
                        add(k, 'setvar-expr:' + i + ':' + j, 'issue_exprempty');
                    }
                });
            });
        });
        const starts = this.model.stages.filter((s) => s.initial).length;
        if (starts !== 1 && this.model.stages.length) {
            const first = (this.model.stages.find((s) => s.initial) || this.model.stages[0]).key;
            add(first, 'initial', starts ? 'issue_startmany' : 'issue_start');
        }
        if (this.model.stages.length && this.model.stages.reduce((sum, s) => sum + (Number(s.weight) || 0), 0) <= 0) {
            add('', 'graph', 'issue_nototalweight');
        }
        const cycle = this.cycle();
        if (cycle) {
            add(cycle, 'graph', 'issue_cycle', this.label(cycle));
        }
        const depth = this.layers();
        this.model.stages.forEach((s) => {
            if (depth[s.key] === undefined && starts === 1) {
                add(s.key, 'initial', 'issue_unreachable');
            }
        });
        return out;
    }

    /**
     * A stage that the rules lead back to, if any.
     *
     * @returns {string|null}
     */
    cycle() {
        const colour = {};
        let found = null;
        const visit = (key) => {
            colour[key] = 1;
            (this.stage(key) || {transitions: []}).transitions.forEach((t) => {
                if (found || !t.to || !this.stage(t.to)) {
                    return;
                }
                if (colour[t.to] === 1) {
                    found = t.to;
                } else if (!colour[t.to]) {
                    visit(t.to);
                }
            });
            colour[key] = 2;
        };
        this.model.stages.forEach((s) => {
            if (!colour[s.key] && !found) {
                visit(s.key);
            }
        });
        return found;
    }

    /**
     * Name of a stage for messages.
     *
     * @param {string} key stage key
     * @returns {string}
     */
    label(key) {
        const s = this.stage(key);
        return s && s.title.trim() ? s.title.trim() : key;
    }

    /**
     * Show the problems: count in the toolbar, list with links, marks on the map and next to the fields.
     */
    showValidity() {
        const issues = this.issues();
        this.lastissues = issues;
        const errors = issues.filter((i) => i.level === 'error');
        const warnings = issues.filter((i) => i.level !== 'error');
        const list = this.host.querySelector('[data-qms-issuelist]');
        if (!errors.length && !warnings.length) {
            this.validity.replaceChildren(el('span', {'class': 'badge text-bg-success', text: this.str.ready}));
            list.hidden = true;
        } else {
            const badge = el('button', {'type': 'button',
                'class': 'btn btn-sm ' + (errors.length ? 'btn-warning' : 'btn-outline-secondary'),
                'aria-expanded': list.hidden ? 'false' : 'true', 'aria-controls': list.id,
                text: errors.length ? fill(this.str.issues, errors.length)
                    : this.str.warning + ' (' + warnings.length + ')',
                'on': {click: () => {
                    list.hidden = !list.hidden;
                    badge.setAttribute('aria-expanded', list.hidden ? 'false' : 'true');
                }}});
            this.validity.replaceChildren(badge);
            // Emphasis text on a subtle background of the same colour is the pair Bootstrap tunes for contrast,
            // in light and dark mode. Grey links on the red background could not be read.
            list.classList.toggle('is-warning', !errors.length);
            list.replaceChildren(el('ul', {'class': 'list-unstyled mb-0 small'}, issues.map((issue) => el('li', {}, [
                el('button', {'type': 'button', 'class': 'btn btn-link btn-sm p-0 text-start' +
                    (issue.level === 'error' ? ' text-danger-emphasis' : ' text-warning-emphasis'),
                text: (issue.key ? fill(this.str.issue_stage, this.label(issue.key)) : this.str.issue_general) + ' '
                    + issue.text,
                'on': {click: () => this.goTo(issue)}}),
            ]))));
        }
        this.mark();
    }

    /**
     * Select the stage of an issue and focus its field.
     *
     * @param {Object} issue issue
     */
    goTo(issue) {
        if (issue.key && this.stage(issue.key) && issue.key !== this.selected) {
            this.selected = issue.key;
            this.render();
        }
        const field = this.inspector.querySelector('[data-qms-issue="' + CSS.escape(issue.field) + '"]');
        if (field) {
            const target = field.matches('input, select, textarea, button') ? field
                : field.querySelector('input, select, textarea, button');
            field.scrollIntoView({block: 'center'});
            if (target) {
                target.focus();
            }
        }
    }

    /**
     * Mark stages on the map and fields in the inspector that have problems.
     */
    mark() {
        const issues = this.lastissues || [];
        this.canvas.querySelectorAll('.qms-node').forEach((node) => {
            const own = issues.filter((i) => i.key === node.dataset.key && i.level === 'error');
            node.classList.toggle('has-issue', own.length > 0);
            let flag = node.querySelector('.qms-node-issue');
            if (own.length && !flag) {
                flag = el('span', {'class': 'qms-node-issue badge text-bg-danger'});
                node.append(flag);
            }
            if (flag) {
                if (own.length) {
                    flag.textContent = '!';
                    flag.title = own.map((i) => i.text).join('\n');
                    node.setAttribute('aria-description', own.map((i) => i.text).join(' '));
                } else {
                    flag.remove();
                    node.removeAttribute('aria-description');
                }
            }
        });
        this.inspector.querySelectorAll('.qms-feedback').forEach((n) => n.remove());
        this.inspector.querySelectorAll('[data-qms-issue]').forEach((n) => {
            n.classList.remove('is-invalid', 'qms-invalid', 'qms-warned');
            n.removeAttribute('aria-invalid');
        });
        issues.filter((i) => i.key === this.selected).forEach((issue, n) => {
            const field = this.inspector.querySelector('[data-qms-issue="' + CSS.escape(issue.field) + '"]');
            if (!field) {
                return;
            }
            const control = field.matches('input, select, textarea');
            const id = 'qms-fb-' + n + '-' + Math.random().toString(36).slice(2, 7);
            field.classList.add(issue.level === 'error' ? (control ? 'is-invalid' : 'qms-invalid') : 'qms-warned');
            if (control) {
                field.setAttribute('aria-invalid', issue.level === 'error' ? 'true' : 'false');
                field.setAttribute('aria-describedby', id);
            }
            const message = el('div', {id,
                'class': 'qms-feedback small ' + (issue.level === 'error' ? 'text-danger' : 'text-body-secondary'),
                text: issue.text});
            const host = control && field.parentNode.classList.contains('d-flex') ? field.parentNode : field;
            host.after(message);
        });
    }

    /**
     * Search the bank and pick a question.
     *
     * @param {Object} s stage
     */
    pickFromBank(s) {
        const str = this.str;
        const search = el('input', {'type': 'search', 'class': 'form-control', 'placeholder': str.searchplaceholder,
            'aria-label': str.searchbank});
        const results = el('div', {'class': 'qms-results list-group mt-2', 'aria-live': 'polite'});
        const body = el('div', {}, [search, results]);
        let timer = null;
        let modal = null;
        let turn = 0;
        const say = (text, small = '') => el('div', {'class': 'list-group-item text-body-secondary' + small, text});
        const load = () => {
            // Only the reply to the last search counts.
            const mine = ++turn;
            const pending = new Pending('qtype_multistage/search');
            request('qtype_multistage_search_questions', {contextid: this.config.contextid, query: search.value, qtype: ''})
                .then((data) => {
                    if (mine !== turn) {
                        return null;
                    }
                    results.replaceChildren(...data.questions.map((q) => el('button', {'type': 'button',
                        'class': 'list-group-item list-group-item-action', 'on': {click: () => {
                            s.childquestionid = q.id;
                            s.child = {id: q.id, name: q.name, qtype: q.qtype, qtypename: q.qtypename, version: q.version,
                                own: false, cmid: 0};
                            if (this.isUntitled(s)) {
                                s.title = q.name;
                            }
                            this.write();
                            this.render();
                            modal.destroy();
                        }}}, [
                        el('div', {'class': 'd-flex justify-content-between gap-2'}, [el('strong', {text: q.name}),
                            el('span', {'class': 'badge text-bg-info', text: q.qtypename})]),
                        el('div', {'class': 'small text-body-secondary', text: q.bank + ' › ' + q.category + ' · ' + str.version
                            + ' ' + q.version}),
                    ])));
                    if (!data.questions.length) {
                        results.append(say(str.nomatches));
                    }
                    if (data.more) {
                        results.append(say(str.morematches, ' small'));
                    }
                    return null;
                })
                .catch((error) => {
                    // Next to the field: a window for every letter typed without a connection would be in the way.
                    if (mine === turn) {
                        results.replaceChildren(say(error.message));
                    }
                })
                .finally(() => pending.resolve());
        };
        search.addEventListener('input', () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(load, 300);
        });
        const options = {title: str.pickquestion, body, large: true, show: true, removeOnClose: true};
        this.once('search', () => Modal.create(options).then((m) => {
            modal = m;
            m.getRoot().on(ModalEvents.hidden, () => window.clearTimeout(timer));
            load();
            window.setTimeout(() => search.focus(), 200);
            return m;
        }));
    }

    /**
     * Open the question editor in a window inside the page.
     *
     * @param {Object} s stage
     * @param {number|null} questionid question to edit, or null for a new one
     * @param {string|null} qtype type of the new question
     */
    openEditor(s, questionid, qtype) {
        const params = new URLSearchParams({returnurl: this.config.returnurl});
        if (questionid) {
            params.set('id', questionid);
            params.set('cmid', (s.child && s.child.cmid) || this.config.cmid);
        } else {
            params.set('qtype', qtype);
            params.set('category', this.config.childcategory);
            params.set('cmid', this.config.cmid);
        }
        const url = Config.wwwroot + '/question/bank/editquestion/question.php?' + params.toString();
        const frame = el('iframe', {'class': 'qms-editframe w-100 border-0', 'src': url, 'title': this.str.editwindow});
        frame.addEventListener('load', () => {
            try {
                // Same-origin page: hide the page chrome so only the form shows.
                const doc = frame.contentDocument;
                doc.documentElement.classList.add('qms-embedded');
                const style = doc.createElement('style');
                style.textContent = 'nav.navbar, #page-header, .secondary-navigation, .drawer, .drawer-toggles, #page-footer,'
                    + ' .btn-footer-popover, #top-footer {display: none !important;} #page {margin-top: 0 !important;'
                    + ' padding-top: 0 !important;} #page-wrapper #page {margin-left: 0 !important; margin-right: 0 !important;}';
                doc.head.append(style);
            } catch (e) {
                // Different origin or not loaded: the full page still works.
            }
        });
        const options = {title: this.str.editwindow, body: frame, large: true, show: true, removeOnClose: true};
        this.once('editor', () => Modal.create(options)
            .then((modal) => {
                this.editing = s;
                this.editModal = modal;
                modal.getRoot().addClass('qms-editmodal');
                modal.getRoot().on(ModalEvents.hidden, () => {
                    this.editModal = null;
                });
                return modal;
            }));
    }

    /**
     * Do something that takes a moment, and ignore further clicks on the same button until it is done.
     *
     * @param {string} name
     * @param {Function} action returns a promise
     * @returns {Promise}
     */
    once(name, action) {
        if (this.running?.has(name)) {
            return Promise.resolve();
        }
        this.running = (this.running ?? new Set()).add(name);
        return action().catch(showError).finally(() => this.running.delete(name));
    }

    /**
     * Create questions for blueprint stages, then add the stages.
     *
     * @param {Object[]} stages blueprint stages
     * @param {boolean} replace replace the current stages
     * @returns {Promise}
     */
    loadBlueprint(stages, replace) {
        const pending = new Pending('qtype_multistage/blueprint');
        addToast(this.str.creatingquestions);
        const jobs = stages.map((b) => {
            if (b.question && !b.childquestionid) {
                return request('qtype_multistage_create_child', {contextid: this.config.contextid,
                    blueprint: JSON.stringify(b.question)}).then((q) => {
                    b.childquestionid = q.id;
                    b.child = {id: q.id, name: q.name, qtype: q.qtype, qtypename: q.qtypename, version: 1, own: true,
                        cmid: this.config.cmid};
                    return b;
                });
            }
            return Promise.resolve(b);
        });
        return Promise.all(jobs).then((done) => {
            done.forEach((b) => {
                delete b.question;
                this.normalise(b);
            });
            if (replace) {
                this.model.stages = done;
            } else {
                this.model.stages = this.model.stages.concat(done);
            }
            this.unreadable = false;
            if (!this.model.stages.some((x) => x.initial) && this.model.stages.length) {
                this.model.stages[0].initial = 1;
            }
            this.selected = done.length ? done[0].key : this.selected;
            this.write();
            this.render();
            return done;
        }).finally(() => pending.resolve());
    }

    /**
     * Start from a preset.
     *
     * @param {string} name preset
     */
    applyPreset(name) {
        const stages = JSON.parse(JSON.stringify(PRESETS[name])).map((b) => Object.assign(b, {initial: b.key === 's1' ? 1 : 0}));
        const go = () => this.loadBlueprint(stages, true).then(() => addToast(this.str.presetdone));
        this.once('blueprint', () => this.model.stages.some((s) => s.childquestionid)
            ? Notification.saveCancelPromise(this.str.presets, this.str.presetconfirm, this.str.presets)
                .then(() => true, () => false)
                .then((yes) => yes ? go() : null)
            : go());
    }

    /**
     * Paste a JSON blueprint.
     */
    importDialog() {
        const area = el('textarea', {'class': 'form-control font-monospace', 'rows': 14, 'aria-label': this.str.importjson});
        const body = el('div', {}, [el('p', {'class': 'small', text: this.str.importhelp}), area]);
        ModalSaveCancel.create({title: this.str.importjson, body, large: true, show: true, removeOnClose: true,
            buttons: {save: this.str.importjson}}).then((modal) => {
            modal.getRoot().on(ModalEvents.save, (e) => {
                let data;
                try {
                    data = JSON.parse(area.value);
                } catch (err) {
                    e.preventDefault();
                    addToast(this.str.importfailed, {type: 'danger'});
                    return;
                }
                const stages = Array.isArray(data) ? data : (data && data.stages);
                if (!isList(stages) || !stages.length) {
                    e.preventDefault();
                    addToast(this.str.importfailed, {type: 'danger'});
                    return;
                }
                this.once('blueprint', () => this.loadBlueprint(stages.slice(0, this.config.maxstages), true)
                    .then(() => addToast(this.str.importdone)));
            });
            return modal;
        }).catch(Notification.exception);
    }

    /**
     * Show the definition as JSON for copying.
     */
    exportDialog() {
        const copy = JSON.parse(JSON.stringify(this.model));
        copy.stages.forEach((s) => delete s.child);
        const area = el('textarea', {'class': 'form-control font-monospace', 'rows': 16, 'readonly': true,
            'aria-label': this.str.exportjson});
        area.value = JSON.stringify(copy, null, 2);
        Modal.create({title: this.str.exportjson, body: area, large: true, show: true, removeOnClose: true}).then((m) => {
            window.setTimeout(() => area.select(), 200);
            return m;
        }).catch(Notification.exception);
    }
}

/**
 * Start the builder on the edit form. Settings come from the builder's data-qms-config attribute.
 */
export const init = () => {
    const host = document.querySelector('[data-qms-builder]');
    const field = document.querySelector('[data-qms-definition]');
    if (!host || !field || host.dataset.qmsReady) {
        return;
    }
    let config;
    try {
        config = JSON.parse(host.dataset.qmsConfig || '{}');
    } catch (e) {
        config = {};
    }
    config = Object.assign({contextid: 0, cmid: 0, childcategory: 0, qtypes: [], returnurl: '', maxstages: 50,
        ecfqtypes: []}, config);
    host.dataset.qmsReady = '1';
    const pending = new Pending('qtype_multistage/builder');
    getStrings(STRINGS.map((key) => ({key, component: 'qtype_multistage'}))).then((values) => {
        const str = {};
        STRINGS.forEach((key, i) => {
            str[key] = values[i];
        });
        host.hidden = false;
        // The JSON field stays available behind a toggle, for experts and as a fallback.
        const row = field.closest('.fitem') || field.parentNode;
        // Errors found by the server on save sit under the hidden JSON field: show them in the builder.
        const servererror = row.querySelector('.invalid-feedback, .form-control-feedback, [id^="id_error_"]');
        if (servererror && servererror.textContent.trim()) {
            const box = host.querySelector('[data-qms-servererrors]');
            const alert = el('div', {'class': 'alert alert-danger m-2 mb-0', 'role': 'alert', 'tabindex': '-1'}, [
                el('strong', {text: str.issue_serverrors}),
            ]);
            alert.append(servererror.cloneNode(true));
            alert.lastChild.removeAttribute('id');
            alert.lastChild.className = 'mt-1';
            alert.lastChild.hidden = false;
            box.replaceChildren(alert);
            alert.focus();
        }
        const builder = new Builder(host, field, config, str);
        // A text that is no definition is shown: only there it can be put right.
        row.hidden = !builder.unreadable;
        const toggle = el('button', {'type': 'button', 'class': 'btn btn-link btn-sm',
            text: row.hidden ? str.showjson : str.hidejson,
            'aria-expanded': row.hidden ? 'false' : 'true', 'on': {click: () => {
                row.hidden = !row.hidden;
                toggle.textContent = row.hidden ? str.showjson : str.hidejson;
                toggle.setAttribute('aria-expanded', row.hidden ? 'false' : 'true');
            }}});
        host.after(toggle);
        field.addEventListener('change', (e) => {
            if (e.isTrusted) {
                // Edited by hand: reload the builder from the JSON.
                builder.model = builder.read();
                if (builder.unreadable) {
                    addToast(str.importfailed, {type: 'danger'});
                }
                if (!builder.stage(builder.selected)) {
                    builder.selected = builder.model.stages.length ? builder.model.stages[0].key : null;
                }
                builder.render();
            }
        });
        return builder;
    }).catch(Notification.exception).finally(() => pending.resolve());
};
