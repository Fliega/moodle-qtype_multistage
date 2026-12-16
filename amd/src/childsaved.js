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
 * Tells the stage builder which question was saved in its editing window.
 *
 * @module     qtype_multistage/childsaved
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Send the saved question to the builder in the parent window.
 *
 * @param {Object|null} info question id, name and type, or null when editing was cancelled
 */
export const init = (info) => {
    if (window.parent && window.parent !== window) {
        // Same origin only: the builder checks the origin as well.
        window.parent.postMessage({source: 'qtype_multistage', type: 'childsaved', question: info},
            window.location.origin);
    }
};
