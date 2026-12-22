/**
 * This program is free software; you can redistribute it and/or
 * modify it under the terms of the GNU General Public License
 * as published by the Free Software Foundation; under version 2
 * of the License (non-upgradable).
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 31 Milk Street, # 960789, Boston, MA 02196, USA.
 *
 * Copyright (c) 2026 (original work) Open Assessment Technologies SA (under the project TAO-PRODUCT);
 */

define(function () {
    'use strict';

    const rubricBlockViewOptions = [
        { value: 'candidate', label: 'Candidate' },
        { value: 'author', label: 'Author' },
        { value: 'proctor', label: 'Proctor' },
        { value: 'scorer', label: 'Scorer' },
        { value: 'testConstructor', label: 'Test constructor' },
        { value: 'tutor', label: 'Tutor' }
    ];

    // Track explicit clears for this editing session without adding fields to the saved model.
    const clearedSelections = new WeakSet();

    return {
        getOptions() {
            return rubricBlockViewOptions.slice();
        },

        getDefaultView() {
            return rubricBlockViewOptions[0].value;
        },

        syncViews(rubricBlock) {
            if ((!Array.isArray(rubricBlock.views) || !rubricBlock.views.length) && !clearedSelections.has(rubricBlock)) {
                rubricBlock.views = [this.getValidView(rubricBlock.view)];
            }
            rubricBlock.view = rubricBlock.views[0];
        },

        setViews(rubricBlock, views) {
            rubricBlock.views = views;
            if (views.length) {
                clearedSelections.delete(rubricBlock);
            } else {
                clearedSelections.add(rubricBlock);
            }
            this.syncViews(rubricBlock);
        },

        getValidView(view) {
            return rubricBlockViewOptions.some(option => option.value === view) ? view : this.getDefaultView();
        }
    };
});
