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
 * Copyright (c) 2014-2026 (original work) Open Assessment Technologies SA (under the project TAO-PRODUCT);
 */

/**
 * @author Bertrand Chevrier <bertrand@taotesting.com>
 */
define([
    'jquery',
    'lodash',
    'i18n',
    'ui/hider',
    'ui/dialog/alert',
    'util/namespace',
    'taoQtiTest/controller/creator/views/actions',
    'taoQtiTest/controller/creator/encoders/dom2qti',
    'taoQtiTest/controller/creator/helpers/qtiElement',
    'taoQtiTest/controller/creator/helpers/rubricBlockAudience',
    'taoQtiTest/controller/creator/qtiContentCreator',
    'ckeditor'
], function (
    $,
    _,
    __,
    hider,
    dialogAlert,
    namespaceHelper,
    actions,
    Dom2QtiEncoder,
    qtiElementHelper,
    rubricBlockAudience,
    qtiContentCreator
) {
    'use strict';

    /**
     * The rubricblockView setup RB related components and behavior
     *
     * @exports taoQtiTest/controller/creator/views/rubricblock
     */
    return {
        /**
         * Set up a rubric block: init action behaviors. Called for each one.
         *
         * @param {Object} creatorContext
         * @param {Object} rubricModel - the rubric block data
         * @param {jQueryElement} $rubricBlock - the rubric block to set up
         */
        setUp(creatorContext, rubricModel, $rubricBlock) {
            const modelOverseer = creatorContext.getModelOverseer();
            const areaBroker = creatorContext.getAreaBroker();
            const $rubricBlockContent = $('.rubricblock-content', $rubricBlock);
            const $rubricBlockOrigin = $('.rubricblock-origin-content', $rubricBlock);

            /**
             * Bind a listener only related to this rubric.
             * @param {jQuery} $el
             * @param {String} eventName
             * @param {Function} cb
             * @returns {jQuery}
             */
            function bindEvent($el, eventName, cb) {
                eventName = namespaceHelper.namespaceAll(eventName, rubricModel.uid);
                return $el.off(eventName).on(eventName, cb);
            }

            /**
             * Ensures an html content is wrapped by a container tag.
             * @param {String} html
             * @returns {String}
             */
            function ensureWrap(html) {
                html = (html || '').trim();
                if (html.charAt(0) !== '<' || html.charAt(html.length - 1) !== '>') {
                    html = '<div>' + html + '</div>';
                }
                if ($(html).length > 1) {
                    html = '<div>' + html + '</div>';
                }
                return html;
            }

            /**
             * Forwards the editor content into the model
             */
            function editorToModel(html) {
                const rubric = qtiElementHelper.lookupElement(rubricModel, 'rubricBlock', 'content');
                const wrapper = qtiElementHelper.lookupElement(rubricModel, 'rubricBlock.div.feedbackBlock', 'content');
                const content = Dom2QtiEncoder.decode(ensureWrap(html));

                if (wrapper) {
                    wrapper.content = content;
                } else {
                    rubric.content = content;
                }
            }

            /**
             * Forwards the model content into the editor
             */
            function modelToEditor() {
                const rubric = qtiElementHelper.lookupElement(rubricModel, 'rubricBlock', 'content') || {};
                const wrapper = qtiElementHelper.lookupElement(rubricModel, 'rubricBlock.div.feedbackBlock', 'content');
                const content = wrapper ? wrapper.content : rubric.content;
                const html = ensureWrap(Dom2QtiEncoder.encode(content));

                // Destroy any existing CKEditor instance
                qtiContentCreator.destroy(creatorContext, $rubricBlockContent).then(() => {
                    // update the editor content
                    $rubricBlockContent.html(html);

                    // Re-create the Qti-ckEditor instance
                    qtiContentCreator.create(creatorContext, $rubricBlockContent, {
                        change: function change(editorContent) {
                            editorToModel(editorContent);
                        }
                    });
                });
            }

            /**
             * Show the original content of the rubric block.
             */
            function showOriginContent() {
                const rubric = qtiElementHelper.lookupElement(rubricModel, 'rubricBlock', 'originContent') || {};
                const html = ensureWrap(Dom2QtiEncoder.encode(rubric.originContent));
                $rubricBlockOrigin.html(html);
                $rubricBlock.addClass('translation');
            }

            /**
             * Wrap/unwrap the rubric block in a feedback according to the user selection
             * @param {Object} feedback
             * @returns {Boolean}
             */
            function updateFeedback(feedback) {
                const activated = feedback && feedback.activated;
                const wrapper = qtiElementHelper.lookupElement(rubricModel, 'rubricBlock.div.feedbackBlock', 'content');

                if (activated) {
                    // wrap the actual content into a feedbackBlock if needed
                    if (!wrapper) {
                        rubricModel.content = [
                            qtiElementHelper.create('div', {
                                content: [
                                    qtiElementHelper.create('feedbackBlock', {
                                        outcomeIdentifier: feedback.outcome,
                                        identifier: feedback.matchValue,
                                        content: rubricModel.content
                                    })
                                ]
                            })
                        ];
                    } else {
                        wrapper.outcomeIdentifier = feedback.outcome;
                        wrapper.identifier = feedback.matchValue;
                    }
                    modelToEditor();
                } else {
                    // remove the feedbackBlock wrapper, just keep the actual content
                    if (wrapper) {
                        rubricModel.content = wrapper.content;
                        modelToEditor();
                    }
                }

                return activated;
            }

            function getAudienceOptions() {
                const options = _.map(rubricBlockAudience.getOptions(), option => ({
                    value: option.value,
                    label: __(option.label)
                }));
                const legacyViews = _.difference(rubricModel.views, _.map(options, 'value'));
                return options.concat(legacyViews.map(value => ({ value, label: value })));
            }

            /**
             * Perform some binding once the property view is created
             * @private
             * @param {propView} propView - the view object
             */
            function propHandler(propView) {
                const $view = propView.getView();
                const $feedbackOutcomeLine = $('.rubric-feedback-outcome', $view);
                const $feedbackMatchLine = $('.rubric-feedback-match-value', $view);
                const $feedbackOutcome = $('[name=feedback-outcome]', $view);
                const $feedbackActivated = $('[name=activated]', $view);
                const $viewSelect = $('[name=views]', $view);
                const $audienceError = $('.rubricblock-audience-error', $view);

                // toggle the feedback panel
                function changeFeedback(activated) {
                    hider.toggle($feedbackOutcomeLine, activated);
                    hider.toggle($feedbackMatchLine, activated);
                }

                // should be called when the properties panel is removed
                function removePropHandler() {
                    rubricModel.feedback = {};
                    if (propView !== null) {
                        propView.destroy();
                    }
                }

                // take care of changes in the properties view
                function changeHandler(e, changedModel) {
                    if (e.namespace === 'binder' && changedModel['qti-type'] === 'rubricBlock') {
                        changeFeedback(updateFeedback(changedModel.feedback));
                    }
                }

                // update the list of outcomes the feedback can target
                function updateOutcomes() {
                    const activated = rubricModel.feedback && rubricModel.feedback.activated;
                    // build the list of outcomes in a way select2 can understand
                    const outcomes = _.map(modelOverseer.getOutcomesNames(), name => {
                        return {
                            id: name,
                            text: name
                        };
                    });

                    // create/update the select field
                    $feedbackOutcome.select2({
                        minimumResultsForSearch: -1,
                        width: '100%',
                        data: outcomes
                    });

                    // update the UI to reflect the data
                    if (!activated) {
                        $feedbackActivated.prop('checked', false);
                    }
                    changeFeedback(activated);
                }

                $viewSelect.select2({
                    minimumResultsForSearch: -1,
                    width: '100%'
                });
                const $audienceInput = $viewSelect.select2('container').find('.select2-input');
                $audienceInput.attr({ 'aria-describedby': $audienceError.attr('id'), 'aria-required': 'true' });

                function updateAudienceError() {
                    const invalid = !rubricModel.views.length;
                    $viewSelect.add($audienceInput).attr('aria-invalid', String(invalid));
                    $audienceError
                        .toggleClass('feedback-error small', invalid)
                        .text(invalid ? __('Select at least one audience for each rubric block.') : '');
                }

                $viewSelect.on('change', () => {
                    // Older jQuery returns null when the last choice is removed.
                    rubricBlockAudience.setViews(rubricModel, $viewSelect.val() || []);
                    updateAudienceError();
                });
                updateAudienceError();

                $view.on('change.binder', changeHandler);
                bindEvent($rubricBlock.parents('.testpart'), 'delete', removePropHandler);
                bindEvent($rubricBlock.parents('.section'), 'delete', removePropHandler);
                bindEvent($rubricBlock, 'delete', removePropHandler);
                bindEvent($rubricBlock, 'outcome-removed', () => {
                    $feedbackOutcome.val('');
                    updateOutcomes();
                });
                bindEvent($rubricBlock, 'outcome-updated', () => {
                    updateFeedback(rubricModel.feedback);
                    updateOutcomes();
                });

                changeFeedback(rubricModel.feedback);
                updateOutcomes();
            }

            rubricModel.orderIndex = (rubricModel.index || 0) + 1;
            rubricModel.uid = _.uniqueId('rb');
            rubricBlockAudience.syncViews(rubricModel);
            rubricModel.audienceOptions = getAudienceOptions();
            rubricModel.feedback = {
                activated: !!qtiElementHelper.lookupElement(rubricModel, 'rubricBlock.div.feedbackBlock', 'content'),
                outcome: qtiElementHelper.lookupProperty(
                    rubricModel,
                    'rubricBlock.div.feedbackBlock.outcomeIdentifier',
                    'content'
                ),
                matchValue: qtiElementHelper.lookupProperty(
                    rubricModel,
                    'rubricBlock.div.feedbackBlock.identifier',
                    'content'
                )
            };

            modelOverseer
                .before('scoring-write.' + rubricModel.uid, () => {
                    const feedbackOutcome = rubricModel.feedback && rubricModel.feedback.outcome;
                    if (feedbackOutcome && _.indexOf(modelOverseer.getOutcomesNames(), feedbackOutcome) < 0) {
                        // the targeted outcome has been removed, so remove the feedback
                        modelOverseer.changedRubricBlock = (modelOverseer.changedRubricBlock || 0) + 1;
                        rubricModel.feedback.activated = false;
                        rubricModel.feedback.outcome = '';
                        updateFeedback(rubricModel.feedback);
                        $rubricBlock.trigger('outcome-removed');
                    } else {
                        // the tageted outcome is still here, just notify the properties panel to update the list
                        $rubricBlock.trigger('outcome-updated');
                    }
                })
                .on('scoring-write.' + rubricModel.uid, () => {
                    // will notify the user of any removed feedbacks
                    if (modelOverseer.changedRubricBlock) {
                        /** @todo: provide a way to cancel changes */
                        dialogAlert(
                            __('Some rubric blocks have been updated to reflect the changes in the list of outcomes.')
                        );
                        modelOverseer.changedRubricBlock = 0;
                    }
                });

            actions.properties($rubricBlock, 'rubricblock', rubricModel, propHandler);

            modelToEditor();
            if (rubricModel.translation) {
                showOriginContent();
            }

            // destroy CK instance on rubric bloc deletion.
            // todo: find a way to destroy CK upon destroying rubric bloc parent section/part
            bindEvent($rubricBlock, 'delete', () => {
                qtiContentCreator.destroy(creatorContext, $rubricBlockContent);
            });

            $rubricBlockContent.on('editorfocus', () => {
                // close all properties forms and turn off their related button
                areaBroker.getPropertyPanelArea().children('.props').hide().trigger('propclose.propview');
            });

            //change position of CKeditor toolbar on scroll
            areaBroker
                .getContentCreatorPanelArea()
                .find('.test-content')
                .on('scroll', () => {
                    CKEDITOR.document.getWindow().fire('scroll');
                });
        }
    };
});
