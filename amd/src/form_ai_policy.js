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
 * Asks for the site's AI usage policy when the activity form is saved with an AI weight.
 *
 * The AI review runs later, from a scheduled task, with nobody to ask: the teacher who gives the AI a weight is the
 * one who sends the student code to a provider, so the policy is asked when the form is saved.
 *
 * @module     mod_codereview/form_ai_policy
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {ensure as ensureAiPolicy} from 'mod_codereview/ai_policy';

/**
 * Watches the activity form.
 *
 * @param {string} formid The id of the form element.
 */
export const init = (formid) => {
    const form = document.getElementById(formid);
    if (!form || !form.elements.weightai) {
        return;
    }

    let confirmed = false;
    form.addEventListener('submit', async(event) => {
        const submitter = event.submitter;
        const cancelled = submitter && submitter.name === 'cancel';
        const weight = parseInt(form.elements.weightai.value, 10) || 0;
        if (confirmed || cancelled || weight <= 0) {
            return;
        }

        event.preventDefault();
        if (!await ensureAiPolicy()) {
            return;
        }
        confirmed = true;
        form.requestSubmit(submitter);
    });
};
