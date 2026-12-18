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
 * Copyright (c) 2018-2026 (original work) Open Assessment Technologies SA ;
 */
/**
 * @author Bertrand Chevrier <bertrand@taotesting.com>
 */
define([

    'taoQtiTest/controller/creator/helpers/qtiTest',
    'taoQtiTest/controller/creator/helpers/rubricBlockAudience',
    'json!taoQtiTest/test/creator/helpers/qtiTest/sample.json'
], function(qtiTestHelper, rubricBlockAudience, sampleModel) {
    'use strict';

    QUnit.module('API');

    QUnit.test('module', function(assert) {
        assert.expect(1);
        assert.equal(typeof qtiTestHelper, 'object', 'The module exposes an object');
    });

    QUnit.cases.init([
        {title: 'getIdentifiers'},
        {title: 'getIdentifiersOf'},
        {title: 'getAvailableIdentifier'},
        {title: 'consolidateModel'},
    ]).test('method ', function(data, assert) {
        assert.expect(1);
        assert.equal(typeof qtiTestHelper[data.title], 'function', 'The helper exposes a "' + data.title + '" method');
    });

    QUnit.module('identifiers');

    QUnit.test('get all identifiers', function(assert) {
        assert.expect(2);

        const identifiers = qtiTestHelper.getIdentifiers(sampleModel);

        assert.ok(identifiers.length > 0, 'The identifiers are exported as an array');
        assert.deepEqual(identifiers, [
            'T1',
            'SCORE_TOTAL',
            'SCORE_TOTAL_MAX',
            'SCORE_RATIO',
            'PASS_ALL',
            'PASS_ALL_RENDERING',
            'TP1',
            'TS1',
            'ITEM-1',
            'WEIGHT',
            'ITEM-2',
            'ITEM-3',
            'ITEM-4',
            'ITEM-5',
            'ITEM-6'
        ], 'All unique identifiers have been extracted');
    });

    QUnit.test('get test, parts, section and items identifiers', function(assert) {
        assert.expect(2);

        const identifiers = qtiTestHelper.getIdentifiers(sampleModel, ['assessmentTest', 'testPart', 'assessmentSection', 'assessmentItemRef']);

        assert.ok(identifiers.length > 0, 'The identifiers are exported as an array');
        assert.deepEqual(identifiers, [
            'T1',
            'TP1',
            'TS1',
            'ITEM-1',
            'ITEM-2',
            'ITEM-3',
            'ITEM-4',
            'ITEM-5',
            'ITEM-6'
        ], 'All unique identifiers have been extracted');
    });

    QUnit.test('get items identifiers', function(assert) {
        assert.expect(2);

        const identifiers = qtiTestHelper.getIdentifiersOf(sampleModel, 'assessmentItemRef');

        assert.ok(identifiers.length > 0, 'The identifiers are exported as an array');
        assert.deepEqual(identifiers, [
            'ITEM-1',
            'ITEM-2',
            'ITEM-3',
            'ITEM-4',
            'ITEM-5',
            'ITEM-6'
        ], 'All unique identifiers have been extracted');

    });

    QUnit.test('get items identifiers', function(assert) {
        assert.expect(4);

        let identifier = qtiTestHelper.getAvailableIdentifier(sampleModel, 'assessmentItemRef', 'item');
        assert.equal(identifier, 'item-7', 'The ids item-1 to item-6 are already in use');

        identifier = qtiTestHelper.getAvailableIdentifier(sampleModel, 'assessmentSection', 'section');
        assert.equal(identifier, 'section-1', 'The 1st id is available');

        identifier = qtiTestHelper.getAvailableIdentifier(sampleModel, 'testPart');
        assert.equal(identifier, 'testPart-1', 'By default the suggestion is the qti type');

        identifier = qtiTestHelper.getAvailableIdentifier(sampleModel, 'weight', 'WEIGHT');
        assert.equal(identifier, 'WEIGHT-1');

    });

    QUnit.module('consolidation');

    QUnit.test('preserve configured rubricBlock view on section and subsection levels', function (assert) {
        assert.expect(2);

        const model = {
            testParts: [
                {
                    assessmentSections: [
                        {
                            rubricBlocks: [
                                {
                                    content: [{ 'qti-type': 'p', content: [] }],
                                    view: 'scorer'
                                }
                            ],
                            sectionParts: [
                                {
                                    rubricBlocks: [
                                        {
                                            content: [{ 'qti-type': 'p', content: [] }],
                                            view: 'author'
                                        }
                                    ]
                                }
                            ]
                        }
                    ]
                }
            ]
        };

        qtiTestHelper.consolidateModel(model);

        assert.equal(
            model.testParts[0].assessmentSections[0].rubricBlocks[0].view,
            'scorer',
            'The rubric block view is preserved on section level'
        );
        assert.equal(
            model.testParts[0].assessmentSections[0].sectionParts[0].rubricBlocks[0].view,
            'author',
            'The rubric block view is preserved on subsection level'
        );
    });

    QUnit.test('fallback to default view and migrate legacy views array', function (assert) {
        assert.expect(3);

        const model = {
            testParts: [
                {
                    assessmentSections: [
                        {
                            rubricBlocks: [
                                {
                                    content: [{ 'qti-type': 'p', content: [] }],
                                    views: ['tutor']
                                },
                                {
                                    content: [{ 'qti-type': 'p', content: [] }],
                                    view: 'not-supported'
                                }
                            ]
                        }
                    ]
                }
            ]
        };

        qtiTestHelper.consolidateModel(model);

        assert.equal(
            model.testParts[0].assessmentSections[0].rubricBlocks[0].view,
            'tutor',
            'Legacy views[0] is migrated to view'
        );
        assert.deepEqual(
            model.testParts[0].assessmentSections[0].rubricBlocks[0].views,
            ['tutor'],
            'The existing audience list is retained'
        );
        assert.equal(
            model.testParts[0].assessmentSections[0].rubricBlocks[1].view,
            'candidate',
            'Unsupported view falls back to default'
        );
    });

    QUnit.test('preserve all selected audiences at section and subsection level', function (assert) {
        const sectionRubric = {
            content: [{ 'qti-type': 'p', content: [] }],
            views: ['scorer', 'candidate']
        };
        const subsectionRubric = {
            content: [{ 'qti-type': 'p', content: [] }],
            view: 'candidate',
            views: ['candidate', 'scorer']
        };
        const model = {
            title: 'Edited test title',
            testParts: [{
                assessmentSections: [{
                    rubricBlocks: [sectionRubric],
                    sectionParts: [{ rubricBlocks: [subsectionRubric] }]
                }]
            }]
        };

        qtiTestHelper.consolidateModel(model);
        assert.deepEqual(sectionRubric.views, ['scorer', 'candidate']);
        assert.strictEqual(sectionRubric.view, 'scorer');
        assert.deepEqual(subsectionRubric.views, ['candidate', 'scorer']);

        subsectionRubric.views = ['scorer', 'proctor'];
        qtiTestHelper.consolidateModel(model);
        assert.deepEqual(subsectionRubric.views, ['scorer', 'proctor']);
        assert.strictEqual(subsectionRubric.view, 'scorer', 'The compatibility value follows the selection');

        rubricBlockAudience.setViews(subsectionRubric, []);
        assert.throws(
            () => qtiTestHelper.consolidateModel(model),
            /Select at least one audience/,
            'Clearing the last audience does not default to Candidate on Save'
        );

        rubricBlockAudience.setViews(subsectionRubric, ['proctor']);
        qtiTestHelper.consolidateModel(model);
        assert.deepEqual(subsectionRubric.views, ['proctor'], 'Save accepts a replacement audience');
    });

    QUnit.test('default an unconfigured audience without opening rubric properties', function (assert) {
        const content = [{ 'qti-type': 'p', content: [] }];
        const rubricBlocks = [
            { content },
            { content, views: [] },
            { content, views: [], view: 'scorer' }
        ];
        const model = {
            testParts: [{ assessmentSections: [{ rubricBlocks }] }]
        };

        qtiTestHelper.consolidateModel(model);
        assert.deepEqual(rubricBlocks.map(rubric => rubric.views), [['candidate'], ['candidate'], ['scorer']]);
        assert.deepEqual(rubricBlocks.map(rubric => rubric.view), ['candidate', 'candidate', 'scorer']);
    });

});
