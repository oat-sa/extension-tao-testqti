<?php

/**
 * This program is free software; you can redistribute it and/or
 * modify it under the terms of the GNU General Public License
 * as published by the Free Software Foundation; under version 2
 * of the License (non-upgradable).
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 31 Milk St # 960789 Boston, MA 02196 USA.
 *
 * Copyright (c) 2021-2025 (original work) Open Assessment Technologies SA;
 */

declare(strict_types=1);

namespace oat\taoQtiTest\model\Infrastructure;

use common_Exception;
use common_ext_ExtensionException;
use oat\tao\model\featureFlag\FeatureFlagChecker;
use oat\taoQtiTest\model\Domain\Model\ItemResponse;
use oat\taoQtiTest\model\Domain\Model\ItemResponseRepositoryInterface;
use oat\taoQtiTest\model\Infrastructure\Validation\ExtraQtiInteractionResponseValidator;
use oat\taoQtiTest\models\classes\runner\QtiRunnerInvalidResponsesException;
use oat\taoQtiTest\models\runner\QtiRunnerEmptyResponsesException;
use oat\taoQtiTest\models\runner\QtiRunnerItemResponseException;
use oat\taoQtiTest\models\runner\QtiRunnerService;
use oat\taoQtiTest\models\runner\RunnerServiceContext;
use qtism\runtime\tests\AssessmentTestSession;
use qtism\runtime\tests\AssessmentItemSessionException;
use taoQtiTest_helpers_TestRunnerUtils as TestRunnerUtils;

class QtiItemResponseRepository implements ItemResponseRepositoryInterface
{
    /** @var QtiRunnerService */
    private $runnerService;
    private FeatureFlagChecker $featureFlagChecker;
    private QtiItemResponseValidator $itemResponseValidator;
    private ExtraQtiInteractionResponseValidator $extraQtiInteractionResponseValidator;

    public function __construct(
        QtiRunnerService $runnerService,
        FeatureFlagChecker $featureFlagChecker,
        QtiItemResponseValidator $itemResponseValidator,
        ExtraQtiInteractionResponseValidator $extraQtiInteractionResponseValidator
    ) {
        $this->runnerService = $runnerService;
        $this->featureFlagChecker = $featureFlagChecker;
        $this->itemResponseValidator = $itemResponseValidator;
        $this->extraQtiInteractionResponseValidator = $extraQtiInteractionResponseValidator;
    }

    public function save(
        ItemResponse $itemResponse,
        RunnerServiceContext $serviceContext,
        bool $allowEmptyResponse = false
    ): void {
        if ($this->runnerService->isTerminated($serviceContext)) {
            return;
        }

        $this->endItemTimer($itemResponse, $serviceContext);
        $this->saveItemState($itemResponse, $serviceContext);
        $this->saveItemResponses($itemResponse, $serviceContext, $allowEmptyResponse);
    }

    private function endItemTimer(ItemResponse $itemResponse, RunnerServiceContext $serviceContext): void
    {
        if ($itemResponse->getDuration() === null) {
            return;
        }

        $this->runnerService->endTimer(
            $serviceContext,
            $itemResponse->getDuration(),
            $itemResponse->getTimestamp()
        );
    }

    private function saveItemState(ItemResponse $itemResponse, RunnerServiceContext $serviceContext): void
    {
        if (
            empty($itemResponse->getItemIdentifier())
            || $itemResponse->getState() === null
        ) {
            return;
        }

        $this->runnerService->setItemState(
            $serviceContext,
            $itemResponse->getItemIdentifier(),
            $itemResponse->getState()
        );
    }

    private function saveItemResponses(
        ItemResponse $itemResponse,
        RunnerServiceContext $serviceContext,
        bool $allowEmptyResponse = false
    ): void {
        if (
            empty($itemResponse->getItemIdentifier())
            || $itemResponse->getResponse() === null
        ) {
            return;
        }

        $itemDefinition = $this->runnerService->getItemHref($serviceContext, $itemResponse->getItemIdentifier());

        if (empty($itemDefinition)) {
            return;
        }

        if (
            $serviceContext->getCurrentAssessmentItemRef() === false
            || $serviceContext->getCurrentAssessmentItemRef()->getIdentifier() !== $itemResponse->getItemIdentifier()
        ) {
            throw new QtiRunnerItemResponseException(__('Item response identifier does not match current item'));
        }

        $responses = $this->runnerService->parsesItemResponse(
            $serviceContext,
            $itemDefinition,
            $itemResponse->getResponse()
        );
        /** @var AssessmentTestSession $testSession */
        $testSession = $serviceContext->getTestSession();

        if (
            !($allowEmptyResponse && $this->runnerService->emptyResponse($serviceContext, $responses))
            && $this->featureFlagChecker->isEnabled('FEATURE_FLAG_RESPONSE_VALIDATOR')
        ) {
            try {
                $constraintsChecked = $this->itemResponseValidator->validate($testSession, $responses);
                $this->extraQtiInteractionResponseValidator->validate(
                    $this->runnerService->getItemData($serviceContext, $itemDefinition),
                    $responses,
                    $constraintsChecked
                );
            } catch (AssessmentItemSessionException | QtiRunnerInvalidResponsesException $e) {
                throw new QtiRunnerInvalidResponsesException($e->getMessage());
            }

            $this->runnerService->storeItemResponse($serviceContext, $itemDefinition, $responses);
            return;
        }

        if (
            $this->runnerService->getTestConfig()->getConfigValue('enableAllowSkipping')
            && !TestRunnerUtils::doesAllowSkipping($testSession)
            && $this->runnerService->emptyResponse($serviceContext, $responses)
            && !($allowEmptyResponse && $this->runnerService->emptyResponse($serviceContext, $responses))
        ) {
            throw new QtiRunnerEmptyResponsesException();
        }

        $this->runnerService->storeItemResponse($serviceContext, $itemDefinition, $responses);
    }

    /**
     * @param RunnerServiceContext $serviceContext
     * @param mixed $responses
     * @return bool
     * @throws common_Exception
     * @throws common_ext_ExtensionException
     */
    protected function blockEmptyResponse(RunnerServiceContext $serviceContext, mixed $responses): bool
    {
        return $this->runnerService->getTestConfig()->getConfigValue('enableAllowSkipping')
            && !TestRunnerUtils::doesAllowSkipping($serviceContext->getTestSession())
            && $this->runnerService->emptyResponse($serviceContext, $responses);
    }
}
